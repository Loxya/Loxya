<?php
declare(strict_types=1);

use Illuminate\Support\Collection;
use Loxya\Config\Config;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Support\Arr;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Math\Decimal;
use Phinx\Migration\AbstractMigration;

final class FillPaymentTaxesBreakdown extends AbstractMigration
{
    public function up(): void
    {
        $prefix = Config::get('db.prefix');

        $invoicesPayments = (new Collection())
            ->concat(
                $this->getSelectBuilder()
                    ->select(['id', 'invoice_id', 'amount', 'taxes_breakdown'])
                    ->from($prefix . 'invoice_payments')
                    ->orderBy(['invoice_id' => 'ASC', 'id' => 'ASC'])
                    ->execute()->fetchAll('assoc'),
            )
            ->groupBy('invoice_id');

        if ($invoicesPayments->isEmpty()) {
            return;
        }

        // - Clé d'identité d'une entrée de taxe.
        $getTaxKey = static fn (array $tax): string => implode(':', [
            $tax['type'],
            $tax['type'] === TaxRegime::STANDARD->value
                ? (string) Decimal::of($tax['rate'])->toScale(3)
                : '',
            $tax['type'] !== TaxRegime::STANDARD->value
                ? implode(',', $tax['reason'] ?? [])
                : '',
        ]);

        $invoices = $this->getSelectBuilder()
            ->select([
                'id',
                'format',
                'total_taxes',
                'global_tax_regime',
                'global_tax_exemption_code',
                'global_tax_breakdown',
            ])
            ->from($prefix . 'invoices')
            ->where(['id IN' => $invoicesPayments->keys()->all()])
            ->execute()->fetchAll('assoc');

        foreach ($invoices as $invoice) {
            $payments = $invoicesPayments[$invoice['id']];

            // - Une facture "legacy" ne peut pas avoir de paiement.
            if ((int) $invoice['format'] < BillingFormat::V3->value) {
                throw new \LogicException(sprintf(
                    "Unexpected payment(s) on the legacy invoice #%d.",
                    $invoice['id'],
                ));
            }

            // - Si déjà migré, on ne va pas plus loin.
            $isMigrated = $payments->every(static function (array $payment): bool {
                $breakdown = $payment['taxes_breakdown'] !== null
                    ? json_decode($payment['taxes_breakdown'], true)
                    : null;

                return (
                    is_array($breakdown) &&
                    Arr::every($breakdown, static fn ($entry) => (
                        // Note: Le champ `type` est plus récent que `breakdown`
                        //       donc si on a `type`, on a `breakdown`.
                        array_key_exists('type', $entry)
                    ))
                );
            });
            if ($isMigrated) {
                continue;
            }

            // - Ventilation du paiement, par taux de T.V.A. et par nature.
            $taxEntries = [];
            if ($invoice['global_tax_regime'] !== null) {
                $globalTaxBreakdown = json_decode($invoice['global_tax_breakdown'], true);

                $taxEntries[] = [
                    'descriptor' => [
                        'type' => $invoice['global_tax_regime'],
                        'rate' => null,
                        'reason' => $invoice['global_tax_exemption_code'] !== null
                            ? [$invoice['global_tax_exemption_code']]
                            : [],
                    ],
                    'breakdown' => [
                        'service' => [
                            'base' => Decimal::of($globalTaxBreakdown['service']['base'])->toScale(2),
                            'total' => Decimal::of($globalTaxBreakdown['service']['total'])->toScale(2),
                        ],
                        'goods' => [
                            'base' => Decimal::of($globalTaxBreakdown['goods']['base'])->toScale(2),
                            'total' => Decimal::of($globalTaxBreakdown['goods']['total'])->toScale(2),
                        ],
                    ],
                ];
            } else {
                $totalTaxes = $invoice['total_taxes'] !== null
                    ? json_decode($invoice['total_taxes'], true)
                    : null;

                foreach ($totalTaxes ?? [] as $tax) {
                    $rate = $tax['type'] === TaxRegime::STANDARD->value
                        ? Decimal::of($tax['value'])->toScale(3)
                        : null;

                    $reason = $tax['type'] !== TaxRegime::STANDARD->value
                        ? ($tax['reason'] ?? [])
                        : null;

                    $taxEntries[] = [
                        'descriptor' => [
                            'type' => $tax['type'],
                            'rate' => $rate,
                            'reason' => $reason,
                        ],
                        'breakdown' => [
                            'service' => [
                                'base' => Decimal::of($tax['breakdown']['service']['base'])->toScale(2),
                                'total' => Decimal::of($tax['breakdown']['service']['total'])->toScale(2),
                            ],
                            'goods' => [
                                'base' => Decimal::of($tax['breakdown']['goods']['base'])->toScale(2),
                                'total' => Decimal::of($tax['breakdown']['goods']['total'])->toScale(2),
                            ],
                        ],
                    ];
                }
            }

            $rawBreakdown = [];
            foreach ($taxEntries as $taxEntry) {
                $key = $getTaxKey($taxEntry['descriptor']);
                foreach (['service', 'goods'] as $nature) {
                    $values = $taxEntry['breakdown'][$nature];
                    foreach (['base', 'total'] as $component) {
                        $entryKey = $key . ':' . $nature . ':' . $component;
                        if (!array_key_exists($entryKey, $rawBreakdown)) {
                            $rawBreakdown[$entryKey] = [
                                'descriptor' => $taxEntry['descriptor'],
                                'nature' => $nature,
                                'component' => $component,
                                'capacity' => Decimal::zero()->toScale(2),
                                'paid' => Decimal::zero()->toScale(2),
                            ];
                        }

                        $rawBreakdown[$entryKey]['capacity'] = $rawBreakdown[$entryKey]['capacity']
                            ->plus($values[$component]);
                    }
                }
            }

            // - Ventilation des paiements.
            foreach ($payments as $payment) {
                $amount = Decimal::of($payment['amount']);
                $isReversal = $amount->isNegative();

                $breakdown = null;
                if (!empty($rawBreakdown)) {
                    $rawBreakdownByTax = collect($rawBreakdown)
                        ->map(static fn ($entry) => (
                            !$isReversal
                                ? $entry['capacity']->minus($entry['paid'])
                                : $entry['paid']
                        ))
                        ->pipe(static fn ($weights) => collect(
                            Decimal::allocate($amount->abs(), $weights->all()),
                        ))
                        ->reduce(
                            static function (array $byTax, $share, $entryKey) use (&$rawBreakdown, $isReversal, $getTaxKey) {
                                $descriptor = $rawBreakdown[$entryKey]['descriptor'];
                                $nature = $rawBreakdown[$entryKey]['nature'];
                                $component = $rawBreakdown[$entryKey]['component'];
                                $signed = $share->multipliedBy($isReversal ? -1 : 1);

                                // - On alimente le `paid` cumulé, pour les paiements suivants.
                                $rawBreakdown[$entryKey]['paid'] = $rawBreakdown[$entryKey]['paid']
                                    ->plus($signed);

                                $key = $getTaxKey($descriptor);
                                if (!array_key_exists($key, $byTax)) {
                                    $byTax[$key] = [
                                        'descriptor' => $descriptor,
                                        'service' => [
                                            'base' => Decimal::zero()->toScale(2),
                                            'total' => Decimal::zero()->toScale(2),
                                        ],
                                        'goods' => [
                                            'base' => Decimal::zero()->toScale(2),
                                            'total' => Decimal::zero()->toScale(2),
                                        ],
                                    ];
                                }

                                $byTax[$key][$nature][$component] = $byTax[$key][$nature][$component]
                                    ->plus($signed);

                                return $byTax;
                            },
                            [],
                        );

                    $breakdown = [];
                    foreach ($rawBreakdownByTax as $entry) {
                        $isEmpty = (
                            $entry['service']['base']->isZero() &&
                            $entry['service']['total']->isZero() &&
                            $entry['goods']['base']->isZero() &&
                            $entry['goods']['total']->isZero()
                        );
                        if ($isEmpty) {
                            continue;
                        }

                        $descriptor = $entry['descriptor'];
                        $rateAmount = Decimal::zero()
                            ->plus($entry['service']['base'])
                            ->plus($entry['service']['total'])
                            ->plus($entry['goods']['base'])
                            ->plus($entry['goods']['total']);

                        $natureBreakdown = [
                            'service' => [
                                'base' => (string) $entry['service']['base'],
                                'total' => (string) $entry['service']['total'],
                            ],
                            'goods' => [
                                'base' => (string) $entry['goods']['base'],
                                'total' => (string) $entry['goods']['total'],
                            ],
                        ];

                        if ($descriptor['type'] !== TaxRegime::STANDARD->value) {
                            $breakdown[] = [
                                'type' => $descriptor['type'],
                                'reason' => $descriptor['reason'],
                                'amount' => (string) $rateAmount,
                                'breakdown' => $natureBreakdown,
                            ];
                            continue;
                        }

                        $breakdown[] = [
                            'type' => $descriptor['type'],
                            'rate' => (string) $descriptor['rate'],
                            'amount' => (string) $rateAmount,
                            'breakdown' => $natureBreakdown,
                        ];
                    }
                    if (empty($breakdown)) {
                        $breakdown = null;
                    }
                }

                $this->getUpdateBuilder()
                    ->update($prefix . 'invoice_payments')
                    ->set([
                        'taxes_breakdown' => $breakdown !== null
                            ? json_encode($breakdown, \JSON_PRESERVE_ZERO_FRACTION)
                            : null,
                    ])
                    ->where(['id' => $payment['id']])
                    ->execute();
            }
        }
    }

    public function down(): void
    {
        // - Pas de rollback pour ce fix.
    }
}
