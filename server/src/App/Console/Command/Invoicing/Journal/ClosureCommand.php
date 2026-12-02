<?php
declare(strict_types=1);

namespace Loxya\Console\Command\Invoicing\Journal;

use Carbon\CarbonImmutable;
use Illuminate\Support\LazyCollection;
use Loxya\Config\Config;
use Loxya\Models\InvoiceJournalEntry;
use Loxya\Services\I18n;
use Loxya\Support\Invoicing\Journal\Archive;
use Loxya\Support\Invoicing\Journal\Closure;
use Loxya\Support\Invoicing\Journal\ClosurePeriod;
use Loxya\Support\Invoicing\Journal\Totals;
use Loxya\Support\Math\Decimal;
use Loxya\Support\Period;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

#[AsCommand(name: 'invoicing:journal:closure')]
final class ClosureCommand extends Command
{
    /** Le verrou de la commande. */
    private const string LOCK = 'invoicing.journal.close';

    /** Nombre de périodes clôturées par exécution, par défaut. */
    private const int DEFAULT_LIMIT = 500;

    protected function configure(): void
    {
        $this
            ->setDescription("Clôture les périodes de facturation échues.")
            ->addOption(
                name: 'limit',
                mode: InputOption::VALUE_REQUIRED,
                description: "Nombre maximum de périodes à clôturer en une fois.",
                default: (string) static::DEFAULT_LIMIT,
            )
            ->setHelp(implode(PHP_EOL, [
                "Arrête les cumuls de chaque période de facturation échue (jour,",
                "mois, année) et produit une archive autonome, lisible sans Loxya.",
                "",
                "<info>bin/console invoicing:journal:closure</info>",
            ]));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = (int) $input->getOption('limit');
        if ($limit < 1) {
            $output->writeln("<error>Le nombre de périodes à clôturer doit être positif.</error>");
            return Command::INVALID;
        }

        // - On empêche la création simultanée de plusieurs clôtures.
        $lock = (new LockFactory(new FlockStore(CACHE_FOLDER)))
            ->createLock(static::LOCK, ttl: null);

        if (!$lock->acquire()) {
            $output->writeln("<comment>Une clôture est déjà en cours.</comment>");
            return Command::SUCCESS;
        }

        $today = CarbonImmutable::now()->startOfDay();
        try {
            $closed = 0;
            $remaining = false;
            foreach (ClosurePeriod::cases() as $periodicity) {
                $start = $periodicity->getNextStart();
                if ($start === null) {
                    continue;
                }

                while ($periodicity->next($start)->lessThanOrEqualTo($today)) {
                    if ($closed >= $limit) {
                        $remaining = true;
                        break;
                    }

                    $this->close($periodicity, $start, $output);
                    $start = $periodicity->next($start);
                    $closed += 1;
                }
            }

            $output->writeln(sprintf('<info>%s</info>', (
                $closed !== 0
                    ? sprintf("%d période(s) clôturée(s).", $closed)
                    : "Aucune période à clôturer."
            )));

            if ($remaining) {
                $output->writeln(sprintf('<comment>%s</comment>', (
                    "Des périodes restent à clôturer, relancez la " .
                    "commande pour poursuivre."
                )));
            }

            return Command::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes
    // -
    // ------------------------------------------------------

    /**
     * Clôture une période.
     *
     * @param ClosurePeriod   $periodicity La périodicité de la clôture.
     * @param CarbonImmutable $start       Le début de la période.
     * @param OutputInterface $output      La sortie de la commande.
     */
    private function close(ClosurePeriod $periodicity, CarbonImmutable $start, OutputInterface $output): void
    {
        $period = new Period($start, $periodicity->next($start));

        $totals = dbTransaction(static function () use ($periodicity, $period) {
            $lastEntryId = InvoiceJournalEntry::query()
                ->inPeriod($period)
                ->max('id');

            $entries = $lastEntryId !== null
                ? InvoiceJournalEntry::query()
                    ->inPeriod($period)
                    ->where('id', '<=', $lastEntryId)
                    ->lazyById()
                : LazyCollection::empty();

            /** @var InvoiceJournalEntry|null $previous */
            $previous = InvoiceJournalEntry::query()
                ->where('periodicity', $periodicity->value)
                ->orderBy('id', \SortDirection::Descending)
                ->first();

            // - Écriture de l'archive.
            $archive = Archive::of($periodicity, $period);
            $archive->write($entries);

            // - Cumuls de la clôture.
            $totals = Totals::of($entries);
            $perpetual = Totals::fromArray($previous?->data['perpetual'] ?? []);

            try {
                InvoiceJournalEntry::addEntry(new Closure(
                    periodicity: $periodicity,
                    period: $period,
                    lastEntryId: $lastEntryId,
                    totals: $totals,
                    perpetual: $perpetual->plus($totals),
                    archive: $archive,
                ));
            } catch (\Throwable $exception) {
                $archive->delete();
                throw $exception;
            }

            return $totals;
        });

        // - Les montants se présentent dans la langue de l'opérateur, chaque
        //   devise gardant la sienne : un cumul peut en porter plusieurs.
        $formatter = new \NumberFormatter((new I18n())->getLocale(), \NumberFormatter::CURRENCY);
        $formatAmounts = static function (array $amounts) use ($formatter): string {
            if (empty($amounts)) {
                return $formatter->formatCurrency(0, Config::get('currency'));
            }

            return implode(' + ', array_map(
                static fn (string $amount, string $currency) => (
                    $formatter->formatCurrency(
                        Decimal::of($amount)->toFloat(),
                        $currency,
                    )
                ),
                array_values($amounts),
                array_keys($amounts),
            ));
        };
        $output->writeln(sprintf(
            "Période %s clôturée : %d facture(s) (%s), %d règlement(s) (%s).",
            $periodicity->format($start),
            $totals->invoices['count'],
            $formatAmounts($totals->invoices['total']),
            $totals->payments['count'],
            $formatAmounts($totals->payments['total']),
        ));
    }
}
