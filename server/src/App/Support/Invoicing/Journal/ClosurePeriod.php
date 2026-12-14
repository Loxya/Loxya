<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal;

use Carbon\CarbonImmutable;
use Loxya\Models\InvoiceJournalEntry;

/** Périodicité d'une clôture comptable. */
enum ClosurePeriod: string
{
    /** Clôture journalière. */
    case DAY = 'day';

    /** Clôture mensuelle. */
    case MONTH = 'month';

    /** Clôture annuelle. */
    case YEAR = 'year';

    //
    // - Méthodes
    //

    /**
     * Retourne le début de la période contenant la date donnée.
     *
     * @param CarbonImmutable $date La date concernée.
     *
     * @return CarbonImmutable Le début de la période.
     */
    public function startOf(CarbonImmutable $date): CarbonImmutable
    {
        return match ($this) {
            self::DAY => $date->startOfDay(),
            self::MONTH => $date->startOfMonth(),
            self::YEAR => $date->startOfYear(),
        };
    }

    /**
     * Retourne le début de la période suivant celle qui contient la date donnée.
     *
     * @param CarbonImmutable $date Une date de la période courante.
     *
     * @return CarbonImmutable Le début de la période suivante.
     */
    public function next(CarbonImmutable $date): CarbonImmutable
    {
        $start = $this->startOf($date);

        return match ($this) {
            self::DAY => $start->addDay(),
            self::MONTH => $start->addMonth(),
            self::YEAR => $start->addYear(),
        };
    }

    /**
     * Retourne une date à la précision de la périodicité.
     *
     * @param CarbonImmutable $date Une date de la période concernée.
     *
     * @return string La période désignée.
     */
    public function format(CarbonImmutable $date): string
    {
        return match ($this) {
            self::DAY => $date->format('Y-m-d'),
            self::MONTH => $date->format('Y-m'),
            self::YEAR => $date->format('Y'),
        };
    }

    /**
     * Retourne le début de la prochaine période à clôturer.
     *
     * @return CarbonImmutable|null Le début de la période, ou `null`
     *                              s'il n'y a encore rien à clôturer.
     */
    public function getNextStart(): ?CarbonImmutable
    {
        /** @var InvoiceJournalEntry|null $latest */
        $latest = InvoiceJournalEntry::query()
            ->where('type', EntryType::CLOSURE->value)
            ->where('periodicity', $this->value)
            ->orderBy('id', \SortDirection::Descending)
            ->first();

        // - À la suite de la dernière clôture de même périodicité...
        if ($latest !== null) {
            $latestPeriodStart = CarbonImmutable::parse($latest->data['period']['start']);
            return $this->next($latestPeriodStart);
        }

        // - ... ou, pour la première, à partir de la plus ancienne écriture.
        /** @var InvoiceJournalEntry|null $oldest */
        $oldest = InvoiceJournalEntry::query()
            ->orderBy('id')
            ->first();

        return $oldest !== null
            ? $this->startOf($oldest->date)
            : null;
    }
}
