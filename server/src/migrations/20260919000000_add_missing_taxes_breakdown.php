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
                ])
                ->from($prefix . $tableName)
                ->where(['format >=' => BillingFormat::V3->value])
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

                    // - La base reconstruite doit retomber sur la base stockée sinon il y a corruption.
                    $taxBase = Decimal::of($entry['base'])->toScale(2, RoundingMode::UNNECESSARY);
                    if (!$discountTotal->isEqualTo($taxBase)) {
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
                    $serviceTotal = $taxBase->isZero() ? $totalTax : (
                        $totalTax
                            ->multipliedBy($serviceBase)
                            ->dividedBy($discountTotal, 2, RoundingMode::HALF_UP)
                    );
                    $goodsTotal = $totalTax->minus($serviceTotal);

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
