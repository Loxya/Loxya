<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal;

use Loxya\Contracts\Journalable;
use Loxya\Support\Period;

/** La clôture d'une période comptable. */
final readonly class Closure implements Journalable
{
    /**
     * @param ClosurePeriod $periodicity La périodicité de la clôture.
     * @param Period        $period      La période clôturée.
     * @param int|null      $lastEntryId La dernière écriture que la clôture recouvre,
     *                                   ou `null` si la période est vide.
     * @param Totals        $totals      Les cumuls de la période.
     * @param Totals        $perpetual   Les cumuls perpétuels, à l'issue de la période.
     * @param Archive       $archive     L'archive de la période, déjà écrite.
     */
    public function __construct(
        public ClosurePeriod $periodicity,
        public Period $period,
        public ?int $lastEntryId,
        public Totals $totals,
        public Totals $perpetual,
        public Archive $archive,
    ) {}

    #[\Override]
    public function getJournalEntryType(): EntryType
    {
        return EntryType::CLOSURE;
    }

    #[\Override]
    public function getJournalData(): array
    {
        return [
            'period' => [
                'kind' => $this->periodicity->value,
                'label' => $this->periodicity->format($this->period->getStartDate()),
                'start' => $this->period->getStartDate()->format('Y-m-d'),
                'end' => $this->period->getEndDate()->format('Y-m-d'),
                'last_entry_id' => $this->lastEntryId,
            ],
            'totals' => $this->totals->toArray(),
            'perpetual' => $this->perpetual->toArray(),
            'archive' => [
                'name' => $this->archive->name,
                'fingerprint' => $this->archive->getFingerprint(),
            ],
        ];
    }
}
