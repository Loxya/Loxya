<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddAssociationAndUnregisteredFields extends AbstractMigration
{
    public function up(): void
    {
        //
        // - Sociétés
        //

        $companies = $this->table('companies');
        $companies
            ->addColumn('is_association', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'is_public_entity',
            ])
            ->addColumn('is_unregistered', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'is_association',
            ])
            ->addColumn('association_identifier', 'string', [
                'limit' => 50,
                'null' => true,
                'default' => null,
                'after' => 'registration_id',
            ])
            ->update();

        //
        // - Devis
        //

        $estimates = $this->table('estimates');
        $estimates
            ->addColumn('buyer_is_association', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'buyer_is_public_entity',
            ])
            ->addColumn('buyer_is_unregistered', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'buyer_is_association',
            ])
            ->addColumn('buyer_association_identifier', 'string', [
                'limit' => 50,
                'null' => true,
                'default' => null,
                'after' => 'buyer_registration_id',
            ])
            ->update();

        //
        // - Factures
        //

        $invoices = $this->table('invoices');
        $invoices
            ->addColumn('buyer_is_association', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'buyer_is_public_entity',
            ])
            ->addColumn('buyer_is_unregistered', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'buyer_is_association',
            ])
            ->addColumn('buyer_association_identifier', 'string', [
                'limit' => 50,
                'null' => true,
                'default' => null,
                'after' => 'buyer_registration_id',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('companies')
            ->removeColumn('is_association')
            ->removeColumn('is_unregistered')
            ->removeColumn('association_identifier')
            ->update();

        $this->table('estimates')
            ->removeColumn('buyer_is_association')
            ->removeColumn('buyer_is_unregistered')
            ->removeColumn('buyer_association_identifier')
            ->update();

        $this->table('invoices')
            ->removeColumn('buyer_is_association')
            ->removeColumn('buyer_is_unregistered')
            ->removeColumn('buyer_association_identifier')
            ->update();
    }
}
