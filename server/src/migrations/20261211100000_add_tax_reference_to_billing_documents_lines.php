<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Loxya\Support\Arr;
use Loxya\Support\Math\Decimal;
use Phinx\Migration\AbstractMigration;

final class AddTaxReferenceToBillingDocumentsLines extends AbstractMigration
{
    private const array TABLES = [
        'estimates' => [
            'foreignKey' => 'estimate_id',
            'materials' => [
                'table' => 'estimate_materials',
                'constraint' => 'fk__estimate_material__tax',
            ],
            'extras' => [
                'table' => 'estimate_extras',
                'constraint' => 'fk__estimate_extra__tax',
            ],
        ],
        'invoices' => [
            'foreignKey' => 'invoice_id',
            'materials' => [
                'table' => 'invoice_materials',
                'constraint' => 'fk__invoice_material__tax',
            ],
            'extras' => [
                'table' => 'invoice_extras',
                'constraint' => 'fk__invoice_extra__tax',
            ],
        ],
    ];

    public function up(): void
    {
        $prefix = Config::get('db.prefix');

        $taxComponents = [];
        $componentsData = $this->getSelectBuilder()
            ->select(['tax_id', 'name', 'value'])
            ->from($prefix . 'tax_components')
            ->execute()->fetchAll('assoc');

        foreach ($componentsData as $componentData) {
            $taxComponents[(int) $componentData['tax_id']][] = [
                'name' => $componentData['name'],
                'value' => $componentData['value'],
            ];
        }

        $taxes = [];
        $taxesData = $this->getSelectBuilder()
            ->select(['id', 'name', 'is_group', 'value'])
            ->from($prefix . 'taxes')
            ->execute()->fetchAll('assoc');

        foreach ($taxesData as $taxData) {
            $taxes[(int) $taxData['id']] = (bool) $taxData['is_group']
                ? ($taxComponents[(int) $taxData['id']] ?? [])
                : [['name' => $taxData['name'], 'value' => $taxData['value']]];
        }

        //
        // - Association des lignes des documents avec la taxe live, si possible.
        //

        $matchingTaxesIds = [];
        $findMatchingTaxesIds = static function (string $rawLineTaxes) use ($taxes, &$matchingTaxesIds): array {
            if (array_key_exists($rawLineTaxes, $matchingTaxesIds)) {
                return $matchingTaxesIds[$rawLineTaxes];
            }
            $matchingTaxesIds[$rawLineTaxes] = [];

            $lineTaxes = json_decode($rawLineTaxes, true);
            if (!is_array($lineTaxes) || empty($lineTaxes)) {
                return [];
            }

            foreach ($taxes as $taxId => $components) {
                if (count($components) !== count($lineTaxes)) {
                    continue;
                }

                $isMatching = Arr::every($lineTaxes, static fn ($lineTax) => (
                    Arr::some($components, static fn ($component) => (
                        (($lineTax['name'] ?? null) === ($component['name'] ?? null)) &&
                        Decimal::of($lineTax['value'])->isEqualTo($component['value'])
                    ))
                ));
                if (!$isMatching) {
                    continue;
                }

                $matchingTaxesIds[$rawLineTaxes][] = $taxId;
            }

            return $matchingTaxesIds[$rawLineTaxes];
        };

        foreach (self::TABLES as $documentTable => $infos) {
            foreach (['materials', 'extras'] as $type) {
                ['table' => $tableName, 'constraint' => $constraint] = $infos[$type];

                $this->table($tableName)
                    ->addColumn('tax_id', 'integer', [
                        'signed' => true,
                        'null' => true,
                        'default' => null,
                        'after' => 'tax_exemption_code',
                    ])
                    ->addIndex(['tax_id'])
                    ->addForeignKey('tax_id', 'taxes', 'id', [
                        'delete' => 'SET_NULL',
                        'update' => 'NO_ACTION',
                        'constraint' => $constraint,
                    ])
                    ->update();

                $linesData = (function () use ($prefix, $tableName, $infos, $documentTable, $type) {
                    $query = $this->getSelectBuilder()
                        ->select(['lines.id', 'lines.taxes'])
                        ->from(['lines' => $prefix . $tableName])
                        ->innerJoin(
                            ['document' => $prefix . $documentTable],
                            sprintf('lines.%s = document.id', $infos['foreignKey']),
                        )
                        ->where([
                            'document.format >=' => 3,
                            'document.global_tax_regime IS' => null,
                            'lines.tax_regime' => 'S',
                            'lines.taxes IS NOT' => null,
                        ]);

                    if ($type === 'materials') {
                        $query
                            ->select(['material_tax_id' => 'materials.tax_id'])
                            ->leftJoin(
                                ['materials' => $prefix . 'materials'],
                                'lines.material_id = materials.id',
                            );
                    }

                    return $query->execute()->fetchAll('assoc');
                })();
                $linesIdsByTax = [];
                foreach ($linesData as $line) {
                    $candidatesIds = $findMatchingTaxesIds($line['taxes']);

                    $materialTaxId = ($line['material_tax_id'] ?? null) !== null
                        ? (int) $line['material_tax_id']
                        : null;

                    $taxId = match (true) {
                        count($candidatesIds) === 1 => $candidatesIds[0],
                        in_array($materialTaxId, $candidatesIds, true) => $materialTaxId,
                        default => null,
                    };
                    if ($taxId !== null) {
                        $linesIdsByTax[$taxId][] = (int) $line['id'];
                    }
                }
                foreach ($linesIdsByTax as $taxId => $linesIds) {
                    foreach (array_chunk($linesIds, 500) as $linesIdsChunk) {
                        $this->getUpdateBuilder()
                            ->update($prefix . $tableName)
                            ->set('tax_id', $taxId)
                            ->where(['id IN' => $linesIdsChunk])
                            ->execute();
                    }
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $infos) {
            foreach (['materials', 'extras'] as $type) {
                $table = $this->table($infos[$type]['table']);
                $table
                    ->dropForeignKey('tax_id')
                    ->removeIndex(['tax_id'])
                    ->update();

                $table
                    ->removeColumn('tax_id')
                    ->update();
            }
        }
    }
}
