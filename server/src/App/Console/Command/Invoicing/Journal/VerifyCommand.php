<?php
declare(strict_types=1);

namespace Loxya\Console\Command\Invoicing\Journal;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Loxya\Models\Enums\InvoiceStatus;
use Loxya\Models\Invoice;
use Loxya\Models\InvoiceJournalEntry;
use Loxya\Models\InvoicePayment;
use Loxya\Services\I18n;
use Loxya\Support\Install;
use Loxya\Support\Invoicing\Journal\Archive;
use Loxya\Support\Invoicing\Journal\Chain;
use Loxya\Support\Invoicing\Journal\ClosurePeriod;
use Loxya\Support\Invoicing\Journal\EntryType;
use Loxya\Support\Invoicing\Journal\Totals;
use Loxya\Support\Period;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'invoicing:journal:verify')]
final class VerifyCommand extends Command
{
    /** Nombre d'écritures traitées par lot. */
    private const int CHUNK_SIZE = 500;

    protected function configure(): void
    {
        $this
            ->setDescription("Vérifie l'intégrité du journal de facturation.")
            ->addOption(
                name: 'all',
                mode: InputOption::VALUE_NONE,
                description: "Détaille aussi les anomalies qui précèdent les points de rupture.",
            )
            ->setHelp(implode(PHP_EOL, [
                "Contrôle le chaînage des écritures, leur concordance avec les",
                "factures et les règlements, et les clôtures avec leurs archives.",
                "",
                "<info>bin/console invoicing:journal:verify</info>",
                "<info>bin/console invoicing:journal:verify --all</info>",
            ]));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $withBreakpointAnomalies = (bool) $input->getOption('all');

        /** @var InvoiceJournalEntry|null $first */
        $first = InvoiceJournalEntry::query()
            ->orderBy('id')
            ->first();

        if ($first === null) {
            $output->writeln("<info>Le journal de facturation est vide.</info>");
            return Command::SUCCESS;
        }

        $anomalies = [];

        // - Les anomalies se signalent à la fin de la passe qui les relève, pour
        //   qu'elles se lisent dans leur contexte ; le verdict n'en garde que le
        //   compte.
        $report = static function (array $found) use ($output, &$anomalies): void {
            foreach ($found as $anomaly) {
                $output->writeln(sprintf('<error>  - %s</error>', $anomaly));
            }
            $anomalies = [...$anomalies, ...$found];
        };

        //
        // - Passe 1 : Vérification du chaînage.
        //

        $output->writeln("Vérification du chaînage du journal...");

        // - Sans le secret de scellement, les signatures ne sont plus recalculables.
        $found = [];
        $isSealVerifiable = !Install::hasLostIntegritySecret();
        if (!$isSealVerifiable) {
            $found[] = (
                "Le secret de scellement est absent : l'authenticité des écritures " .
                "n'est plus vérifiable, seul leur enchaînement a pu être contrôlé."
            );
        }

        $breakpoints = InvoiceJournalEntry::query()
            ->where('type', EntryType::BREAKPOINT->value)
            ->orderBy('id')
            ->get()
            ->all();

        $coveredUntil = !empty($breakpoints)
            ? end($breakpoints)->data['last_entry_id'] ?? null
            : null;

        $count = 0;
        $previous = Chain::GENESIS;
        foreach (InvoiceJournalEntry::query()->lazyById(static::CHUNK_SIZE) as $entry) {
            $isCovered = $coveredUntil !== null && $entry->id <= $coveredUntil;
            if ($isCovered && !$withBreakpointAnomalies) {
                $previous = $entry->signature;
                continue;
            }
            $count += 1;

            if ($entry->previous_signature !== $previous) {
                $found[] = vsprintf(
                    "Écriture #%d : N'est pas contiguë à l'écriture précédente.",
                    [$entry->id],
                );
            }

            if ($isSealVerifiable && !Chain::verify($entry)) {
                $found[] = vsprintf(
                    "Écriture #%d : La signature ne correspond pas au contenu.",
                    [$entry->id],
                );
            }

            $previous = $entry->signature;
        }

        $output->writeln(sprintf("<info>%d écriture(s) vérifiée(s).</info>", $count));
        $report($found);

        //
        // - Passe 2 : Concordance avec les factures et règlements.
        //

        $output->writeln("Vérification de la concordance avec les factures et règlements...");

        $found = [];
        InvoiceJournalEntry::query()
            ->whereIn('type', [EntryType::INVOICE->value, EntryType::PAYMENT->value])
            ->chunkById(static::CHUNK_SIZE, function (Collection $entries) use (&$found) {
                $invoices = Invoice::withTrashed()
                    ->findMany($entries->pluck('invoice_id')->filter()->unique())
                    ->keyBy('id');

                $payments = InvoicePayment::query()
                    ->findMany($entries->pluck('invoice_payment_id')->filter()->unique())
                    ->keyBy('id');

                /** @var InvoiceJournalEntry $entry */
                foreach ($entries as $entry) {
                    $anomaly = $entry->type === EntryType::INVOICE->value
                        ? $this->checkInvoice($entry, $invoices->get($entry->invoice_id))
                        : $this->checkPayment($entry, $payments->get($entry->invoice_payment_id));

                    if ($anomaly !== null) {
                        $found[] = $anomaly;
                    }
                }
            });

        // - Factures non journalisées.
        $unjournaledInvoices = Invoice::withTrashed()
            ->where('status', '!=', InvoiceStatus::DRAFT->value)
            // Note: C'est la date d'émission qui compte, et non celle de création :
            //       un brouillon de longue date finalisé depuis est bien une pièce
            //       émise après la mise en service du journal.
            ->where('date', '>=', $first->date)
            ->whereDoesntHave('journalEntries', static fn (Builder $journalQuery) => (
                $journalQuery->where('type', EntryType::INVOICE->value)
            ))
            ->pluck('number', 'id')
            ->all();
        foreach ($unjournaledInvoices as $id => $number) {
            $found[] = vsprintf(
                "Facture n° %s (#%d) : Absente du journal.",
                [$number, $id],
            );
        }

        // - Paiements non journalisés.
        $unjournaledPayments = InvoicePayment::query()
            ->where('created_at', '>=', $first->date)
            ->whereDoesntHave('journalEntries', static fn (Builder $journalQuery) => (
                $journalQuery->where('type', EntryType::PAYMENT->value)
            ))
            ->pluck('id')
            ->all();
        foreach ($unjournaledPayments as $id) {
            $found[] = vsprintf(
                "Règlement #%d : Absent du journal.",
                [$id],
            );
        }

        $report($found);

        //
        // - Passe 3 : Clôtures (cumuls et archives).
        //

        $output->writeln("Vérification des clôtures et de leurs archives...");

        $closures = InvoiceJournalEntry::query()
            ->where('type', EntryType::CLOSURE->value)
            ->lazyById(static::CHUNK_SIZE);

        $found = [];
        $count = 0;
        $perpetuals = [];
        foreach ($closures as $closure) {
            $count += 1;

            $found = [
                ...$found,
                ...$this->checkClosure($closure, $perpetuals),
            ];
        }
        $output->writeln(sprintf("<info>%d clôture(s) vérifiée(s).</info>", $count));
        $report($found);

        //
        // - Passe 4 : Avancement des clôtures.
        //

        $found = [];
        $today = CarbonImmutable::now()->startOfDay();
        foreach (ClosurePeriod::cases() as $period) {
            $start = $period->getNextStart();
            if ($start === null || $period->next($start)->isAfter($today)) {
                continue;
            }

            $found[] = vsprintf(
                "La période %s est échue mais n'a pas été clôturée.",
                [$period->format($start)],
            );
        }
        $report($found);

        //
        // - Verdict.
        //

        $output->writeln(
            !empty($anomalies)
                ? sprintf("<error>%d anomalie(s) relevée(s).</error>", count($anomalies))
                : sprintf('<info>%s</info>', (
                    !empty($breakpoints) && !$withBreakpointAnomalies
                        ? "Le journal de facturation est intègre depuis le point de rupture."
                        : "Le journal de facturation est intègre."
                )),
        );

        if (!empty($breakpoints)) {
            $formatter = new \IntlDateFormatter(
                (new I18n())->getLocale(),
                \IntlDateFormatter::SHORT,
                \IntlDateFormatter::MEDIUM,
                CarbonImmutable::now()->getTimezone(),
                \IntlDateFormatter::GREGORIAN,
            );

            $output->writeln("<comment>Pour rappel, les ruptures de chaînage actées :</comment>");
            foreach ($breakpoints as $breakpoint) {
                $output->writeln(sprintf('<comment>%s</comment>', vsprintf(
                    "Point de rupture déclaré le %s, jusqu'à l'écriture #%d : %s",
                    [
                        $formatter->format($breakpoint->date),
                        $breakpoint->data['last_entry_id'] ?? 0,
                        $breakpoint->data['reason'],
                    ],
                )));
            }

            if (!$withBreakpointAnomalies) {
                $output->writeln(sprintf('<comment>%s</comment>', (
                    "Les écritures qu'elles couvrent n'ont pas été vérifiées, " .
                    "relancez avec --all pour les inclure."
                )));
            }
        }

        return empty($anomalies) ? Command::SUCCESS : Command::FAILURE;
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes
    // -
    // ------------------------------------------------------

    private function checkInvoice(InvoiceJournalEntry $entry, ?Invoice $invoice): ?string
    {
        $number = $entry->data['number'] ?? '?';

        if ($invoice === null) {
            return vsprintf(
                "Écriture #%d : La facture n° %s correspondante a disparu.",
                [$entry->id, $number],
            );
        }

        if ($invoice->trashed()) {
            return vsprintf(
                "Écriture #%d : La facture n° %s a été mise à la corbeille.",
                [$entry->id, $number],
            );
        }

        $hasDifferences = (
            $invoice->number !== $entry->data['number'] ||
            $invoice->date?->format('Y-m-d H:i:s') !== $entry->data['date'] ||
            (string) $invoice->currency !== $entry->data['currency'] ||
            $invoice->is_credit_note !== $entry->data['is_credit_note'] ||
            !$invoice->total_without_taxes->isEqualTo($entry->data['total_without_taxes']) ||
            !$invoice->total_with_taxes->isEqualTo($entry->data['total_with_taxes'])
        );

        return !$hasDifferences ? null : vsprintf(
            "Écriture #%d : Les données de la facture n° %s ne correspondent plus à l'entrée de journal.",
            [$entry->id, $number],
        );
    }

    private function checkPayment(InvoiceJournalEntry $entry, ?InvoicePayment $payment): ?string
    {
        if ($payment === null) {
            return vsprintf(
                "Écriture #%d : Le règlement de la facture n° %s a disparu.",
                [$entry->id, $entry->data['invoice']['number'] ?? '?'],
            );
        }
        $invoice = $payment->invoice;

        $hasDifferences = (
            !$payment->amount->isEqualTo($entry->data['amount']) ||
            $payment->date->format('Y-m-d H:i:s') !== $entry->data['date'] ||
            $payment->method !== $entry->data['method'] ||
            $payment->invoice_id !== $entry->invoice_id ||
            $invoice->number !== $entry->data['invoice']['number'] ||
            $invoice->is_refund !== $entry->data['invoice']['is_refund']
        );

        return !$hasDifferences ? null : vsprintf(
            (
                "Écriture #%d : Les données du règlement #%d de la facture n° %s " .
                "ne correspondent plus à l'entrée de journal."
            ),
            [$entry->id, $payment->id, $entry->data['invoice']['number'] ?? '?'],
        );
    }

    private function checkClosure(InvoiceJournalEntry $entry, array &$perpetuals): array
    {
        $anomalies = [];

        $label = $entry->data['period']['label'] ?? '?';
        $kind = ClosurePeriod::tryFrom($entry->data['period']['kind'] ?? '');
        if ($kind === null) {
            $anomalies[] = vsprintf(
                "Écriture #%d : La périodicité de la clôture %s n'est pas reconnue.",
                [$entry->id, $label],
            );
            return $anomalies;
        }

        $start = CarbonImmutable::parse($entry->data['period']['start']);
        $end = CarbonImmutable::parse($entry->data['period']['end']);
        $lastEntryId = $entry->data['period']['last_entry_id'] ?? null;

        // - Vérification des cumuls.
        $totals = $lastEntryId === null ? new Totals() : (
            Totals::of(
                InvoiceJournalEntry::query()
                    ->inPeriod(new Period($start, $end))
                    ->where('id', '<=', $lastEntryId)
                    ->lazyById(static::CHUNK_SIZE),
            )
        );
        foreach ($totals->toArray() as $key => $value) {
            if (($entry->data['totals'][$key] ?? null) === $value) {
                continue;
            }

            $anomalies[] = vsprintf(
                "Clôture %s (écriture #%d) : Les cumuls ne correspondent plus.",
                [$label, $entry->id],
            );
        }

        // - ... puis le cumul perpétuel.
        $previous = $perpetuals[$kind->value] ?? new Totals();
        $expected = $previous->plus($totals);
        foreach ($expected->toArray() as $key => $value) {
            if (($entry->data['perpetual'][$key] ?? null) === $value) {
                continue;
            }

            $anomalies[] = vsprintf(
                "Clôture %s (écriture #%d) : Le cumul perpétuel ne s'enchaîne plus.",
                [$label, $entry->id],
            );
        }
        $perpetuals[$kind->value] = isset($entry->data['perpetual'])
            ? Totals::fromArray($entry->data['perpetual'])
            : $expected;

        // - Écritures dans une période déjà clôturée...
        $late = InvoiceJournalEntry::query()
            ->inPeriod(new Period($start, $end))
            ->whereIn('type', [EntryType::INVOICE->value, EntryType::PAYMENT->value])
            ->when($lastEntryId !== null, static fn (Builder $query) => (
                $query->where('id', '>', $lastEntryId)
            ))
            ->count();
        if ($late > 0) {
            $anomalies[] = vsprintf(
                "Clôture %s (écriture #%d) : %d écriture(s) de la période ont été " .
                "inscrites après sa clôture, elles n'entrent dans aucun cumul.",
                [$label, $entry->id, $late],
            );
        }

        // - L'archive, enfin, doit être là et intacte.
        $archive = $entry->data['archive'] ?? null;
        if ($archive === null) {
            return [...$anomalies, vsprintf(
                "Clôture %s (écriture #%d) : Aucune archive n'y est référencée.",
                [$label, $entry->id],
            )];
        }

        $file = Archive::named($kind, $archive['name']);
        if (!$file->exists()) {
            return [...$anomalies, vsprintf(
                "Clôture %s (écriture #%d) : L'archive \"%s\" liée est introuvable.",
                [$label, $entry->id, $archive['name']],
            )];
        }

        if ($file->getFingerprint() !== $archive['fingerprint']) {
            $anomalies[] = vsprintf(
                "Clôture %s (écriture #%d) : L'archive \"%s\" a été modifiée.",
                [$label, $entry->id, $archive['name']],
            );
        }

        return $anomalies;
    }
}
