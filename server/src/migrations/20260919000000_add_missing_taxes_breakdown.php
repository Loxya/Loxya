<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Loxya\Models\Enums\BillingFormat;
use Loxya\Support\Arr;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Math\Decimal;
use Loxya\Support\Math\RoundingMode;
use Phinx\Migration\AbstractMigration;

final class AddMissingTaxesBreakdown extends AbstractMigration
{
    public function up(): void
    {
        $prefix = Config::get('db.prefix');

        $getTaxIdentifier = static fn (array $tax): string => (
            $tax['type'] !== TaxRegime::STANDARD->value
                ? md5(serialize([$tax['type'], $tax['reason'] ?? []]))
                : md5(serialize([
                    $tax['type'],
                    $tax['name'] ?? null,
                    (string) Decimal::of($tax['value'])->toScale(3),
                ]))
        );

        $tables = [
            'estimates' => [
                'materials' => 'estimate_materials',
                'extras' => 'estimate_extras',
                'foreignKey' => 'estimate_id',
            ],
            'invoices' => [
                'materials' => 'invoice_materials',
                'extras' => 'invoice_extras',
                'foreignKey' => 'invoice_id',
            ],
        ];
        foreach ($tables as $tableName => $tableInfos) {
            $table = $this->table($tableName);
            $table
                ->addColumn('global_tax_breakdown', 'json', [
                    'null' => true,
                    'default' => null,
                    'after' => 'global_tax_exemption_reason',
                ])
                ->update();

            //
            // - Ventilation par nature.
            //

            $documents = $this->getSelectBuilder()
                ->select([
                    'id',
                    'global_tax_regime',
                    'total_taxes',
                    'global_discount_rate',
                    'total_without_taxes',
                    ...(
                        $tableName === 'invoices'
                            ? ['is_prepayment']
                            : []
                    ),
                ])
                ->from($prefix . $tableName)
                ->where(['format >=' => BillingFormat::V3->value])
                ->orderBy(['id' => 'ASC'])
                ->execute()->fetchAll('assoc');

            foreach ($documents as $document) {
                $materials = $this->getSelectBuilder()
                    ->select(['total_without_taxes', 'tax_regime', 'taxes'])
                    ->from($prefix . $tableInfos['materials'])
                    ->where([$tableInfos['foreignKey'] => $document['id']])
                    ->execute()->fetchAll('assoc');

                $extras = $this->getSelectBuilder()
                    ->select(['is_service', 'total_without_taxes', 'tax_regime', 'taxes'])
                    ->from($prefix . $tableInfos['extras'])
                    ->where([$tableInfos['foreignKey'] => $document['id']])
                    ->execute()->fetchAll('assoc');

                // - Devis parent d'une facture issue d'un devis.
                $parentEstimate = $tableName !== 'invoices' ? null : (
                    $this->getSelectBuilder()
                        ->select([
                            'estimate.total_without_taxes',
                            'estimate.total_taxes',
                            'estimate.global_tax_breakdown',
                        ])
                        ->from(['invoice' => $prefix . 'invoices'])
                        ->innerJoin(
                            ['estimate' => $prefix . 'estimates'],
                            ['estimate.id = invoice.parent_estimate_id'],
                        )
                        ->where(['invoice.id' => $document['id']])
                        ->execute()->fetch('assoc') ?: null
                );

                if ($document['global_tax_regime'] !== null) {
                    $base = Decimal::zero();
                    $service = Decimal::zero();
                    $deduction = Decimal::zero();
                    foreach (array_merge($materials, $extras) as $line) {
                        $lineTotal = Decimal::of($line['total_without_taxes']);
                        $isService = (bool) ($line['is_service'] ?? true);

                        $base = $base->plus($lineTotal);
                        if ($isService) {
                            $service = $service->plus($lineTotal);
                        }
                        if ($lineTotal->isNegative()) {
                            $deduction = $deduction->plus($lineTotal);
                        }
                    }

                    $total = Decimal::of($document['total_without_taxes'])->toScale(2);
                    $rawBase = $base->minus($deduction);
                    $serviceBase = $rawBase->isZero() ? $total : (
                        $total
                            ->multipliedBy($service->minus($deduction))
                            ->dividedBy($rawBase, 2, RoundingMode::HALF_UP)
                    );
                    $goodsBase = $total->minus($serviceBase);

                    // - Facture issue d'un devis :
                    // => On reprend la ventilation du devis, ramenée au total de la facture.
                    if (($parentEstimate['global_tax_breakdown'] ?? null) !== null) {
                        $estimateBreakdown = json_decode($parentEstimate['global_tax_breakdown'], true);
                        $estimateTotal = Decimal::of($parentEstimate['total_without_taxes']);
                        $serviceBase = $estimateTotal->isZero() ? $total : (
                            $total
                                ->multipliedBy($estimateBreakdown['service']['base'])
                                ->dividedBy($estimateTotal, 2, RoundingMode::HALF_UP)
                        );
                        $goodsBase = $total->minus($serviceBase);
                    }

                    $breakdown = [
                        'service' => [
                            'base' => (string) $serviceBase,
                            'total' => (string) Decimal::zero()->toScale(2),
                        ],
                        'goods' => [
                            'base' => (string) $goodsBase,
                            'total' => (string) Decimal::zero()->toScale(2),
                        ],
                    ];

                    $this->getUpdateBuilder()
                        ->update($prefix . $tableName)
                        ->set(['global_tax_breakdown' => json_encode($breakdown, \JSON_PRESERVE_ZERO_FRACTION)])
                        ->where(['id' => $document['id']])
                        ->execute();

                    continue;
                }

                $totalTaxes = json_decode($document['total_taxes'], true);
                if (!is_array($totalTaxes) || empty($totalTaxes)) {
                    continue;
                }

                // - Déjà ventilé partout : Rien à faire.
                $isMigrated = Arr::every($totalTaxes, static fn ($entry) => (
                    array_key_exists('breakdown', $entry)
                ));
                if ($isMigrated) {
                    continue;
                }

                $globalDiscountRateRatio = Decimal::of($document['global_discount_rate'])
                    ->dividedBy(100, 6);

                $lines = array_map(
                    static function (array $line): array {
                        $totalWithoutTaxes = Decimal::of($line['total_without_taxes']);

                        $taxes = collect(($line['taxes'] !== null ? json_decode($line['taxes'], true) : null) ?? [])
                            ->sort(static fn ($a, $b) => (
                                Decimal::of($a['value'])->compareTo($b['value'])
                            ))
                            ->values()
                            ->all();

                        if ($line['tax_regime'] === TaxRegime::STANDARD->value && !empty($taxes)) {
                            $taxesCount = count($taxes);
                            $distributedBase = $totalWithoutTaxes
                                ->dividedBy($taxesCount, 8, RoundingMode::DOWN);

                            $allocatedBase = Decimal::zero();
                            foreach ($taxes as $index => &$tax) {
                                $isLast = $index === $taxesCount - 1;

                                $tax['distributed_base'] = $distributedBase;
                                $allocatedBase = $allocatedBase->plus($distributedBase);

                                if ($isLast) {
                                    $tax['distributed_base'] = $tax['distributed_base']
                                        ->plus($totalWithoutTaxes->minus($allocatedBase));
                                }
                            }
                            unset($tax);
                        }

                        return [
                            'is_service' => (bool) ($line['is_service'] ?? true),
                            'total_without_taxes' => $totalWithoutTaxes,
                            'tax_regime' => $line['tax_regime'],
                            'taxes' => $taxes,
                        ];
                    },
                    array_merge($materials, $extras),
                );

                // - Facture d'acompte + solde.
                $prepaidTaxes = [];
                $estimateTaxes = [];
                if ($tableName === 'invoices') {
                    $prepaymentInvoices = $this->getSelectBuilder()
                        ->select(['invoice.total_taxes'])
                        ->from(['pivot' => $prefix . 'invoice_prepayments'])
                        ->innerJoin(
                            ['invoice' => $prefix . 'invoices'],
                            ['invoice.id = pivot.prepayment_invoice_id'],
                        )
                        ->where(['pivot.invoice_id' => $document['id']])
                        ->execute()->fetchAll('assoc');

                    // - Taxes déjà payées sur les acomptes.
                    foreach ($prepaymentInvoices as $prepaymentInvoice) {
                        foreach (json_decode($prepaymentInvoice['total_taxes'] ?? '[]', true) as $tax) {
                            $identifier = $getTaxIdentifier($tax);
                            if (!array_key_exists($identifier, $prepaidTaxes)) {
                                $prepaidTaxes[$identifier] = $tax;
                            } else {
                                /** @var Decimal $currentBase */
                                $currentBase = &$prepaidTaxes[$identifier]['base'];
                                $currentBase = Decimal::of($currentBase)->plus($tax['base']);
                                unset($currentBase);

                                if ($tax['type'] === TaxRegime::STANDARD->value) {
                                    /** @var Decimal $currentTotal */
                                    $currentTotal = &$prepaidTaxes[$identifier]['total'];
                                    $currentTotal = Decimal::of($currentTotal)->plus($tax['total']);
                                    unset($currentTotal);
                                }

                                $carriedBreakdown = &$prepaidTaxes[$identifier]['breakdown'];
                                $carriedBreakdown = [
                                    'service' => [
                                        'base' => Decimal::of($carriedBreakdown['service']['base'])
                                            ->plus($tax['breakdown']['service']['base']),
                                        'total' => Decimal::of($carriedBreakdown['service']['total'])
                                            ->plus($tax['breakdown']['service']['total']),
                                    ],
                                    'goods' => [
                                        'base' => Decimal::of($carriedBreakdown['goods']['base'])
                                            ->plus($tax['breakdown']['goods']['base']),
                                        'total' => Decimal::of($carriedBreakdown['goods']['total'])
                                            ->plus($tax['breakdown']['goods']['total']),
                                    ],
                                ];
                                unset($carriedBreakdown);
                            }
                        }
                    }

                    // - Taxes du devis parent
                    foreach (json_decode($parentEstimate['total_taxes'] ?? '[]', true) as $tax) {
                        $identifier = $getTaxIdentifier($tax);
                        $estimateTaxes[$identifier] = $tax;
                    }
                }

                foreach ($totalTaxes as &$entry) {
                    if (array_key_exists('breakdown', $entry)) {
                        continue;
                    }
                    $isStandard = ($entry['type'] ?? null) === TaxRegime::STANDARD->value;
                    $taxValue = $isStandard ? Decimal::of($entry['value']) : null;

                    $reconciled = array_fill_keys(['base', 'deduction', 'service'], Decimal::zero());
                    foreach ($lines as $line) {
                        // - On détermine la part de base de la ligne qui revient à la taxe courante.
                        $lineRegime = $line['tax_regime'] ?? TaxRegime::EXEMPTED->value;
                        if ($isStandard) {
                            if ($lineRegime !== TaxRegime::STANDARD->value || empty($line['taxes'])) {
                                continue;
                            }

                            $matchedTax = Arr::first($line['taxes'], static fn (array $lineTax) => (
                                ($entry['name'] ?? null) === ($lineTax['name'] ?? null) &&
                                Decimal::of($lineTax['value'])->isEqualTo($taxValue)
                            ));
                            if ($matchedTax === null) {
                                continue;
                            }
                            $contribution = $matchedTax['distributed_base'];
                        } else {
                            $effectiveRegime = $lineRegime !== TaxRegime::STANDARD->value ? $lineRegime : (
                                !empty($line['taxes']) ? TaxRegime::STANDARD->value : TaxRegime::EXEMPTED->value
                            );
                            if ($effectiveRegime !== $entry['type']) {
                                continue;
                            }
                            $contribution = $line['total_without_taxes'];
                        }

                        $reconciled['base'] = $reconciled['base']->plus($contribution);

                        if ($line['is_service']) {
                            $reconciled['service'] = $reconciled['service']->plus($contribution);
                        }

                        if ($line['total_without_taxes']->isNegative()) {
                            $reconciled['deduction'] = $reconciled['deduction']->plus($contribution);
                        }
                    }

                    $discountBase = $reconciled['base']->toScale(2, RoundingMode::UNNECESSARY);

                    $discountValue = Decimal::max($discountBase, 0)
                        ->multipliedBy($globalDiscountRateRatio)
                        ->toScale(2, RoundingMode::HALF_UP);

                    $discountTotal = $discountBase
                        ->minus($discountValue)
                        ->toScale(2, RoundingMode::UNNECESSARY);

                    $identifier = $getTaxIdentifier($entry);
                    $prepaidTax = $prepaidTaxes[$identifier] ?? null;
                    $estimateTax = $estimateTaxes[$identifier] ?? null;

                    // - La base reconstruite (moins la part déjà facturée en acompte) doit
                    //   retomber sur la base stockée sinon il y a corruption.
                    $taxBase = Decimal::of($entry['base'])->toScale(2, RoundingMode::UNNECESSARY);
                    if (!$discountTotal->minus($prepaidTax['base'] ?? 0)->isEqualTo($taxBase)) {
                        throw new \RuntimeException(vsprintf(
                            "Unable to reconstruct the tax breakdown for %s #%d.",
                            [$tableName, $document['id']],
                        ));
                    }

                    // - Base par nature.
                    $discountRawBase = $discountBase->minus($reconciled['deduction']);
                    $serviceBase = $discountRawBase->isZero() ? $discountTotal : (
                        $discountTotal
                            ->multipliedBy($reconciled['service']->minus($reconciled['deduction']))
                            ->dividedBy($discountRawBase, 2, RoundingMode::HALF_UP)
                    );
                    $goodsBase = $discountTotal->minus($serviceBase);

                    // - Totaux par nature.
                    $totalTax = isset($entry['total'])
                        ? Decimal::of($entry['total'])->toScale(2)
                        : Decimal::zero()->toScale(2);
                    $serviceTotal = $discountTotal->isZero() ? $totalTax : (
                        $totalTax
                            ->multipliedBy($serviceBase)
                            ->dividedBy($discountTotal, 2, RoundingMode::HALF_UP)
                    );
                    $goodsTotal = $totalTax->minus($serviceTotal);

                    // - Facture de solde :
                    // => La ventilation du devis, moins la part déjà facturée en acompte.
                    if ($prepaidTax !== null) {
                        $serviceBase = Decimal::of($estimateTax['breakdown']['service']['base'])
                            ->minus($prepaidTax['breakdown']['service']['base'])
                            ->toScale(2);
                        $goodsBase = $taxBase->minus($serviceBase);

                        $serviceTotal = Decimal::of($estimateTax['breakdown']['service']['total'])
                            ->minus($prepaidTax['breakdown']['service']['total'])
                            ->toScale(2);
                        $goodsTotal = $totalTax->minus($serviceTotal);
                    }

                    // - Facture d'acompte :
                    // => La ventilation du devis, au prorata de l'acompte.
                    $isPrepayment = (bool) ($document['is_prepayment'] ?? false);
                    if ($isPrepayment && $estimateTax !== null) {
                        $estimateBase = Decimal::of($estimateTax['base']);
                        $serviceBase = $estimateBase->isZero() ? $taxBase : (
                            $taxBase
                                ->multipliedBy($estimateTax['breakdown']['service']['base'])
                                ->dividedBy($estimateBase, 2, RoundingMode::HALF_UP)
                        );
                        $goodsBase = $taxBase->minus($serviceBase);

                        $serviceTotal = $taxBase->isZero() ? $totalTax : (
                            $totalTax
                                ->multipliedBy($serviceBase)
                                ->dividedBy($taxBase, 2, RoundingMode::HALF_UP)
                        );
                        $goodsTotal = $totalTax->minus($serviceTotal);
                    }

                    $entry['breakdown'] = [
                        'service' => [
                            'base' => (string) $serviceBase,
                            'total' => (string) $serviceTotal,
                        ],
                        'goods' => [
                            'base' => (string) $goodsBase,
                            'total' => (string) $goodsTotal,
                        ],
                    ];
                }
                unset($entry);

                $totalTaxes = json_encode($totalTaxes, \JSON_PRESERVE_ZERO_FRACTION);
                $this->getUpdateBuilder()
                    ->update($prefix . $tableName)
                    ->set(['total_taxes' => $totalTaxes])
                    ->where(['id' => $document['id']])
                    ->execute();
            }
        }
    }

    public function down(): void
    {
        $prefix = Config::get('db.prefix');

        foreach (['estimates', 'invoices'] as $tableName) {
            $documents = $this->getSelectBuilder()
                ->select(['id', 'total_taxes'])
                ->from($prefix . $tableName)
                ->where([
                    'format >=' => BillingFormat::V3->value,
                    'total_taxes IS NOT' => null,
                ])
                ->execute()->fetchAll('assoc');

            foreach ($documents as $document) {
                $totalTaxes = json_decode($document['total_taxes'], true);
                if (!is_array($totalTaxes) || empty($totalTaxes)) {
                    continue;
                }

                $changed = false;
                foreach ($totalTaxes as &$entry) {
                    if (array_key_exists('breakdown', $entry)) {
                        unset($entry['breakdown']);
                        $changed = true;
                    }
                }
                unset($entry);
                if (!$changed) {
                    continue;
                }

                $this->getUpdateBuilder()
                    ->update($prefix . $tableName)
                    ->set(['total_taxes' => json_encode($totalTaxes, \JSON_PRESERVE_ZERO_FRACTION)])
                    ->where(['id' => $document['id']])
                    ->execute();
            }

            // - On supprime la colonne `global_tax_breakdown`.
            $table = $this->table($tableName);
            $table
                ->removeColumn('global_tax_breakdown')
                ->update();
        }
    }
}
