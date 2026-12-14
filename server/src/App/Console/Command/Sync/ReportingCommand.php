<?php
declare(strict_types=1);

namespace Loxya\Console\Command\Sync;

use Illuminate\Database\Eloquent\Collection;
use Loxya\Config\Config;
use Loxya\Mails;
use Loxya\Models\Enums\Group;
use Loxya\Models\InvoicePayment;
use Loxya\Models\InvoicePaymentReporting;
use Loxya\Models\InvoiceReporting;
use Loxya\Models\InvoiceReportingStatusEntry;
use Loxya\Models\User;
use Loxya\Services\Cloud;
use Loxya\Services\Cloud\Exceptions\UnavailableException;
use Loxya\Services\Cloud\Exceptions\UnusableResponseException;
use Loxya\Services\Mailer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use function Laravel\Prompts\confirm;

#[AsCommand(name: 'sync:reporting')]
final class ReportingCommand extends Command
{
    /**
     * Nom du verrou de la synchronisation, aussi tenu
     * pendant le dépôt d'une facture (`Invoice::report()`).
     */
    public const string LOCK = 'reporting.sync';

    /**
     * Nombre maximum de pages d'avancement récupérées par
     * passage, le reste l'étant aux exécutions suivantes.
     */
    private const int MAX_PAGES = 10;

    protected Mailer $mailer;

    public function __construct(Mailer $mailer, ?string $name = null)
    {
        parent::__construct($name);

        $this->mailer = $mailer;
    }

    protected function configure(): void
    {
        $this
            ->setDescription("Récupère l'avancement des transmissions électroniques.")
            ->setHelp(implode(PHP_EOL, [
                "Permet de récupérer l'avancement (les nouveaux statuts notamment) des",
                "transmissions électroniques (e-invoicing / e-reporting). Cette action",
                "nécessite un abonnement actif à Loxya ou Loxya Cloud.",
                "",
                "<info>bin/console sync:reporting</info>",
                "<info>bin/console sync:reporting --replay</info>",
            ]))
            ->addOption('replay', null, InputOption::VALUE_NONE, (
                "Force la récupération de tout l'avancement, utile notamment lors d'une restauration."
            ));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $cloud = container(Cloud::class);
        if (!$cloud->hasSubscription()) {
            $output->writeln(
                "<comment>La synchronisation des statuts de transmission est désactivée.</comment>",
            );
            return Command::SUCCESS;
        }

        // - NOTE: Demandée avant le verrou, pour ne pas bloquer
        //         les passages planifiés le temps de la réponse.
        $shouldReplay = (bool) $input->getOption('replay');
        if ($shouldReplay) {
            $output->writeln([
                "<comment>Vous vous apprêtez à récupérer à nouveau tout l'avancement des transmissions.</comment>",
                "",
                "Tout ce qui a déjà été reçu sera renvoyé par Loxya Cloud puis traité à nouveau.",
                "Cette opération est à réserver à la restauration d'une sauvegarde.",
            ]);

            $isConfirmed = confirm(
                label: "Confirmez-vous la récupération de tout l'avancement ?",
                default: false,
                yes: "Oui",
                no: "Non",
            );
            if (!$isConfirmed) {
                $output->writeln("<comment>Annulé, rien n'a été récupéré.</comment>");
                return Command::SUCCESS;
            }
        }

        // - On empêche plusieurs synchronisations simultanées, ou pendant une transmission.
        $lock = (new LockFactory(new FlockStore(CACHE_FOLDER)))
            ->createLock(static::LOCK, ttl: null);

        if (!$lock->acquire()) {
            $output->writeln("<comment>Une synchronisation est déjà en cours.</comment>");
            return Command::SUCCESS;
        }

        try {
            if ($shouldReplay) {
                try {
                    $cloud->replayInvoiceReportingEvents();
                } catch (\Throwable $e) {
                    $output->writeln(sprintf(
                        "<error>Impossible de récupérer à nouveau l'avancement : %s</error>",
                        $e->getMessage(),
                    ));
                    return Command::FAILURE;
                }
            }

            $synced = 0;
            $failed = 0;
            $issues = [];
            $isInterrupted = false;
            for ($page = 0; $page < static::MAX_PAGES; $page++) {
                try {
                    $events = $cloud->getInvoiceReportingEvents();
                } catch (UnusableResponseException $e) {
                    $output->writeln(sprintf(
                        "<error>Avancement inexploitable : %s</error>",
                        $e->getMessage(),
                    ));
                    $failed += 1;
                    break;
                } catch (UnavailableException $e) {
                    // - Loxya Cloud ne répond plus (indisponibilité, rythme d'appel
                    //   atteint) : le prochain passage reprendra là où celui-ci s'arrête.
                    $output->writeln(sprintf(
                        "<error>Synchronisation interrompue : %s</error>",
                        $e->getMessage(),
                    ));
                    $isInterrupted = true;
                    break;
                } catch (\Throwable $e) {
                    $output->writeln(sprintf(
                        "<error>Échec de la récupération de l'avancement : %s</error>",
                        $e->getMessage(),
                    ));
                    $failed += 1;
                    break;
                }

                $reportingXids = $events->getReportingXids();
                $reportings = InvoiceReporting::query()
                    ->whereIn('xid', $reportingXids)
                    ->whereHas('invoice')
                    ->with([
                        'invoice' => [
                            'payments' => ['reportings'],
                        ],
                    ])
                    ->get()
                    ->keyBy('xid');

                $readPaymentStatusXids = [];
                $readReportingStatusXids = $events->getUnsupportedReportingEventXids();
                foreach ($reportingXids as $reportingXid) {
                    ['reporting' => $steps, 'payments' => $failures] = $events->getByReportingXid($reportingXid);

                    /** @var InvoiceReporting|null $reporting */
                    $reporting = $reportings->get($reportingXid);
                    if ($reporting === null) {
                        $output->writeln(sprintf(
                            "<comment>Avancement reçu pour une transmission inconnue (%s), ignoré.</comment>",
                            $reportingXid,
                        ));
                    } else {
                        $invoice = $reporting->invoice;
                        try {
                            $issue = dbTransaction(static function () use ($reporting, $invoice, $steps, $failures) {
                                $problems = array_fill_keys(['step', 'payment'], null);

                                // - On n'enregistre que les étapes pas encore connues.
                                $knownXids = $reporting->statuses
                                    ->pluck('xid')
                                    ->all();

                                // - Les progrès de la facture elle-même.
                                $hasNewSteps = false;
                                foreach ($steps as $step) {
                                    if (in_array($step->getXid(), $knownXids, true)) {
                                        continue;
                                    }
                                    $knownXids[] = $step->getXid();

                                    InvoiceReportingStatusEntry::new([
                                        'reporting_id' => $reporting->id,
                                        'xid' => $step->getXid(),
                                        'date' => $step->getDate(),
                                        'status' => $step->getStatus(),
                                        'reason' => $step->getReason(),
                                        'message' => $step->getMessage(),
                                        'payload' => $step->getPayload(),
                                    ]);
                                    $hasNewSteps = true;
                                }
                                $reporting->unsetRelation('status');
                                if ($hasNewSteps && $reporting->has_issue) {
                                    $problems['step'] = $reporting->status;
                                }

                                // - Les éventuels échecs au niveau de ses encaissements.
                                $paymentReportings = $invoice->payments
                                    ->flatMap(static fn (InvoicePayment $payment) => $payment->reportings)
                                    ->filter(static fn (InvoicePaymentReporting $candidate) => (
                                        $candidate->xid !== null
                                    ))
                                    ->keyBy('xid');
                                foreach ($failures as $failure) {
                                    $paymentReporting = $paymentReportings->get($failure->getXid());
                                    if ($paymentReporting === null || $paymentReporting->is_failed) {
                                        continue;
                                    }

                                    $paymentReporting->is_failed = true;
                                    $paymentReporting->failure_status = $failure->getStatus();
                                    $paymentReporting->failure_reason = $failure->getReason();
                                    $paymentReporting->failure_date = $failure->getDate();
                                    $paymentReporting->failure_payload = $failure->getPayload();
                                    $paymentReporting->save();

                                    $problems['payment'] = $paymentReporting;
                                }

                                // - Une facture annulée n'alerte pas.
                                if ($invoice->is_cancelled) {
                                    return null;
                                }

                                $hasProblems = $problems['step'] !== null || $problems['payment'] !== null;
                                return !$hasProblems ? null : [
                                    'invoice' => $invoice,
                                    'step' => $problems['step'],
                                    'payment' => $problems['payment'],
                                    'has_routing_failure' => $reporting->has_routing_failure,
                                ];
                            });
                            if ($issue !== null) {
                                $issues[] = $issue;
                            }
                            $synced += 1;
                        } catch (\Throwable $e) {
                            // - Faute d'être marqué comme lu, cet avancement sera rendu à nouveau.
                            $output->writeln(vsprintf(
                                "<error>Échec de l'enregistrement de l'avancement de la facture %s : %s</error>",
                                [$invoice->number, $e->getMessage()],
                            ));
                            $failed += 1;
                            continue;
                        }
                    }

                    foreach ($steps as $step) {
                        $readReportingStatusXids[] = $step->getXid();
                    }
                    foreach ($failures as $failure) {
                        $readPaymentStatusXids[] = $failure->getXid();
                    }
                }

                // - Rien à marquer comme lu : récupérer la suite rendrait la même chose.
                if (empty($readReportingStatusXids) && empty($readPaymentStatusXids)) {
                    break;
                }

                // - On marque les événements comme lus.
                try {
                    $cloud->markInvoiceReportingEventsRead(
                        $readReportingStatusXids,
                        $readPaymentStatusXids,
                    );
                } catch (UnavailableException $e) {
                    $output->writeln(sprintf(
                        "<error>Synchronisation interrompue : %s</error>",
                        $e->getMessage(),
                    ));
                    $isInterrupted = true;
                    break;
                } catch (\Throwable $e) {
                    $output->writeln(sprintf(
                        "<error>Impossible de marquer l'avancement comme lu : %s</error>",
                        $e->getMessage(),
                    ));
                    $failed += 1;
                    break;
                }

                if (!$events->hasMore()) {
                    break;
                }
            }

            $output->writeln(sprintf(
                "<info>%d transmission(s) synchronisée(s).</info>",
                $synced,
            ));

            $hasFailed = $failed !== 0;
            if (!empty($issues) && !$this->notifyIssues($issues, $output)) {
                $hasFailed = true;
            }

            return !$isInterrupted && !$hasFailed
                ? Command::SUCCESS
                : Command::FAILURE;
        } finally {
            $lock->release();
        }
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes
    // -
    // ------------------------------------------------------

    private function notifyIssues(array $issues, OutputInterface $output): bool
    {
        if (empty($issues)) {
            return true;
        }

        $config = Config::get('notifications.reporting');
        if ($config['enabled'] === false) {
            $output->writeln(sprintf('<comment>%s</comment>', (
                "Les notifications d'anomalie de transmission " .
                "sont désactivées (voir configuration)."
            )));
            return true;
        }

        $output->writeln(sprintf(
            "Signalement de %d anomalie(s) de transmission...",
            count($issues),
        ));

        /** @var Collection<array-key, User> $recipients */
        $recipients = User::query()
            ->whereIn('group', [Group::ADMINISTRATION, Group::SUPERVISION])
            ->where('notifications_enabled', true)
            ->get();

        $sentCount = 0;
        foreach ($recipients as $recipient) {
            if ($recipient->email === null) {
                continue;
            }

            try {
                $mail = new Mails\ReportingIssue($recipient, $issues);
                $mail->setLocale($recipient->language);

                $this->mailer->sendMailable($recipient->email, $mail);
                $sentCount += 1;
            } catch (\Throwable $e) {
                $output->writeln(vsprintf(
                    "<error>L'envoi du signalement à %s a échoué.\nRaison: %s</error>",
                    [$recipient->email, $e->getMessage()],
                ));
            }
        }

        if ($sentCount === 0) {
            $output->writeln("<error>Aucun destinataire n'a pu être prévenu.</error>");
            return false;
        }

        $output->writeln(sprintf(
            "<info>%d signalement(s) envoyé(s).</info>",
            $sentCount,
        ));
        return true;
    }
}
