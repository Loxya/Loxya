<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Loxya\Support\Str;
use Phinx\Migration\AbstractMigration;

final class AddUuidToBillingDocumentsExtras extends AbstractMigration
{
    public function up(): void
    {
        $prefix = Config::get('db.prefix');

        foreach (['estimate_extras', 'invoice_extras'] as $tableName) {
            $table = $this->table($tableName);
            $table
                ->addColumn('uuid', 'char', [
                    'limit' => 36,
                    'null' => true,
                    'after' => 'id',
                ])
                ->update();

            // - Génération des UUID pour les lignes existantes.
            $rows = $this->getSelectBuilder()
                ->select(['id'])
                ->from($prefix . $tableName)
                ->execute()->fetchAll('assoc');

            $usedUuids = [];
            foreach ($rows as $row) {
                do {
                    $uuid = Str::rawUuid();
                } while (in_array($uuid, $usedUuids, true));
                $usedUuids[] = $uuid;

                $this->getUpdateBuilder()
                    ->update($prefix . $tableName)
                    ->set('uuid', $uuid)
                    ->where(['id' => $row['id']])
                    ->execute();
            }

            $table
                ->changeColumn('uuid', 'char', [
                    'limit' => 36,
                    'null' => false,
                ])
                ->addIndex(['uuid'], ['unique' => true])
                ->update();
        }
    }

    public function down(): void
    {
        foreach (['estimate_extras', 'invoice_extras'] as $tableName) {
            $table = $this->table($tableName);
            $table
                ->removeColumn('uuid')
                ->update();
        }
    }
}
