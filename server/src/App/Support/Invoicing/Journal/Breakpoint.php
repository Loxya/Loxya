<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal;

use Loxya\Contracts\Journalable;
use Loxya\Models\InvoiceJournalEntry;

/** Un point de rupture du chaînage du journal. */
final readonly class Breakpoint implements Journalable
{
    public function __construct(
        public string $reason,
        public InvoiceJournalEntry $lastEntry,
    ) {}

    #[\Override]
    public function getJournalEntryType(): EntryType
    {
        return EntryType::BREAKPOINT;
    }

    #[\Override]
    public function getJournalData(): array
    {
        return [
            'reason' => $this->reason,
            'last_entry_id' => $this->lastEntry->id,
            'last_signature' => $this->lastEntry->signature,
        ];
    }
}
