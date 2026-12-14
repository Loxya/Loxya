<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Migration\AbstractMigration;

final class AddCompanyVatExempted extends AbstractMigration
{
    public function up(): void
    {
        $prefix = Config::get('db.prefix');

        $companies = $this->table('companies');
        $companies
            ->addColumn('is_vat_exempted', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'is_unregistered',
            ])
            ->update();

        // - Les sociétés sans immatriculation n'ont pas de
        //  numéro de T.V.A., elle ne sont donc pas assujetties.
        $qb = $this->getUpdateBuilder();
        $qb
            ->update($prefix . 'companies')
            ->set('is_vat_exempted', true)
            ->where(['is_unregistered' => true])
            ->execute();
    }

    public function down(): void
    {
        $this->table('companies')
            ->removeColumn('is_vat_exempted')
            ->update();
    }
}
