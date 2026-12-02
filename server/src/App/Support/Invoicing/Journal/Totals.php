<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\Journal;

use Illuminate\Support\LazyCollection;
use Loxya\Models\InvoiceJournalEntry;
use Loxya\Support\Math\Decimal;

/**
 * Les cumuls d'un ensemble d'écritures du journal de facturation.
 *
 * @phpstan-type Cumul array{ count: int, total: array<string, string> }
 * @phpstan-type CumulInput array{ count?: int, total?: array<string, Decimal|string|int> }
 * @phpstan-type SerializedTotals array{ invoices: Cumul, payments: Cumul }
 */
final readonly class Totals
{
    /**
     * Le cumul concernant les factures.
     *
     * @var Cumul
     */
    public array $invoices;

    /**
     * Le cumul concernant les règlements.
     *
     * @var Cumul
     */
    public array $payments;

    /**
     * @param CumulInput $invoices Les factures, et le montant facturé par devise.
     * @param CumulInput $payments Les règlements, et le montant encaissé par devise.
     */
    public function __construct(array $invoices = [], array $payments = [])
    {
        $normalize = static fn (array $cumul) => [
            'count' => $cumul['count'] ?? 0,
            'total' => collect($cumul['total'] ?? [])
                ->sortKeys()
                ->map(static fn ($amount) => (
                    (string) Decimal::of($amount)->toScale(2)
                ))
                ->all(),
        ];
        $this->invoices = $normalize($invoices);
        $this->payments = $normalize($payments);
    }

    /**
     * Additionne deux jeux de cumuls.
     *
     * @param self $other Les cumuls à ajouter à ceux-ci.
     *
     * @return static L'instance correspondant aux cumuls additionnés.
     */
    public function plus(self $other): static
    {
        $sum = static function (array $cumul, array $addition): array {
            $total = array_map(static fn ($amount) => Decimal::of($amount), $cumul['total']);
            foreach ($addition['total'] as $currency => $amount) {
                $total[$currency] = (Decimal::of($total[$currency] ?? 0))->plus($amount);
            }

            return [
                'count' => $cumul['count'] + $addition['count'],
                'total' => $total,
            ];
        };

        return new static(
            $sum($this->invoices, $other->invoices),
            $sum($this->payments, $other->payments),
        );
    }

    /**
     * Met les cumuls sous leur forme inscriptible.
     *
     * @return SerializedTotals Les cumuls, mis en forme.
     */
    public function toArray(): array
    {
        return [
            'invoices' => $this->invoices,
            'payments' => $this->payments,
        ];
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes utilitaires
    // -
    // ------------------------------------------------------

    /**
     * Calcule les cumuls d'un ensemble d'écritures.
     *
     * @param iterable<InvoiceJournalEntry> $entries Les écritures concernées.
     *
     * @return static Les cumuls des écritures.
     */
    public static function of(iterable $entries): static
    {
        $cumulated = LazyCollection::make($entries)->reduce(
            static function (array $cumulated, InvoiceJournalEntry $entry): array {
                if ($entry->type === EntryType::INVOICE->value) {
                    $currency = $entry->data['currency'];
                    $total = Decimal::of($entry->data['total_with_taxes']);
                    $isCreditNote = $entry->data['is_credit_note'];

                    $cumulated['invoices']['count'] += 1;
                    $cumulated['invoices']['total'][$currency] = (
                        Decimal::of($cumulated['invoices']['total'][$currency] ?? 0)
                            ->plus($isCreditNote ? $total->negated() : $total)
                    );

                    return $cumulated;
                }
                if ($entry->type === EntryType::PAYMENT->value) {
                    $currency = $entry->data['currency'];
                    $amount = Decimal::of($entry->data['amount']);
                    $isRefundInvoice = $entry->data['invoice']['is_refund'];

                    $cumulated['payments']['count'] += 1;
                    $cumulated['payments']['total'][$currency] = (
                        Decimal::of($cumulated['payments']['total'][$currency] ?? 0)
                            ->plus($isRefundInvoice ? $amount->negated() : $amount)
                    );
                }
                return $cumulated;
            },
            [
                'invoices' => ['count' => 0, 'total' => []],
                'payments' => ['count' => 0, 'total' => []],
            ],
        );
        return new static($cumulated['invoices'], $cumulated['payments']);
    }

    /**
     * Retrouve des cumuls depuis leur forme inscrite au journal.
     *
     * @param SerializedTotals $data Les cumuls, tels qu'ils ont été inscrits.
     *
     * @return static L'instance représentant les cumuls.
     */
    public static function fromArray(array $data): static
    {
        return new static($data['invoices'] ?? [], $data['payments'] ?? []);
    }
}
