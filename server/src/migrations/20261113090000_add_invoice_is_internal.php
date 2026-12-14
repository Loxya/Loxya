<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddInvoiceIsInternal extends AbstractMigration
{
    public function up(): void
    {
        $invoices = $this->table('invoices');
        $invoices
            ->addColumn('is_internal', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'is_credit_note',
            ])
            ->update();
    }

    public function down(): void
    {
        $invoices = $this->table('invoices');
        $invoices
            ->removeColumn('is_internal')
            ->update();
    }
}
