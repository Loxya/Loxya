<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddPaymentFailure extends AbstractMigration
{
    public function up(): void
    {
        $invoicePaymentReporting = $this->table('invoice_payment_reporting');
        $invoicePaymentReporting
            ->addColumn('is_failed', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'mode',
            ])
            ->addColumn('failure_status', 'enum', [
                'values' => ['REJECTED', 'NOT_DELIVERED'],
                'null' => true,
                'default' => null,
                'after' => 'is_failed',
            ])
            ->addColumn('failure_reason', 'text', [
                'null' => true,
                'default' => null,
                'after' => 'failure_status',
            ])
            ->addColumn('failure_date', 'datetime', [
                'null' => true,
                'default' => null,
                'after' => 'failure_reason',
            ])
            ->addColumn('failure_payload', 'json', [
                'null' => true,
                'default' => null,
                'after' => 'failure_date',
            ])
            ->removeIndex(['invoice_payment_id'])
            ->addIndex(['invoice_payment_id'])
            ->update();
    }

    public function down(): void
    {
        $invoicePaymentReporting = $this->table('invoice_payment_reporting');
        $invoicePaymentReporting
            ->removeColumn('is_failed')
            ->removeColumn('failure_status')
            ->removeColumn('failure_reason')
            ->removeColumn('failure_date')
            ->removeColumn('failure_payload')
            ->removeIndex(['invoice_payment_id'])
            ->addIndex(['invoice_payment_id'], ['unique' => true])
            ->update();
    }
}
