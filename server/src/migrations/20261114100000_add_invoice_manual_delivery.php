<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddInvoiceManualDelivery extends AbstractMigration
{
    public function up(): void
    {
        $invoices = $this->table('invoices');
        $invoices
            ->addColumn('is_manually_delivered', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'is_internal',
            ])
            ->update();
    }

    public function down(): void
    {
        $invoices = $this->table('invoices');
        $invoices
            ->removeColumn('is_manually_delivered')
            ->update();
    }
}
