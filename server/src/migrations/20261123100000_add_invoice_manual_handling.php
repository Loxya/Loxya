<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddInvoiceManualHandling extends AbstractMigration
{
    public function up(): void
    {
        $invoices = $this->table('invoices');
        $invoices
            ->addColumn('is_manually_handled', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'is_manually_delivered',
            ])
            ->update();
    }

    public function down(): void
    {
        $invoices = $this->table('invoices');
        $invoices
            ->removeColumn('is_manually_handled')
            ->update();
    }
}
