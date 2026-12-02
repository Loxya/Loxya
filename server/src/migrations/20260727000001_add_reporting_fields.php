<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Migration\AbstractMigration;

final class AddReportingFields extends AbstractMigration
{
    public function up(): void
    {
        $invoices = $this->table('invoices');
        $invoices
            ->addColumn('has_reporting', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'is_electronic',
            ])
            ->update();

        $invoice_payments = $this->table('invoice_payments');
        $invoice_payments
            ->addColumn('has_reporting', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'reference',
            ])
            ->update();

        //
        // - Reporting d'une facture
        //

        $invoiceReporting = $this->table('invoice_reporting', ['signed' => true]);
        $invoiceReporting
            ->addColumn('xid', 'string', [
                'length' => 50,
                'null' => true,
                'default' => null,
                'comment' => "External platform id",
            ])
            ->addColumn('invoice_id', 'integer', [
                'signed' => true,
                'null' => false,
            ])
            ->addColumn('mode', 'enum', [
                'values' => ['e-invoicing', 'e-reporting', 'manual'],
                'null' => false,
            ])
            ->addTimestamps(null, false)
            ->addIndex(['xid'], ['unique' => true])
            ->addIndex(['invoice_id'], ['unique' => true])
            ->addForeignKey('invoice_id', 'invoices', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice_reporting__invoice',
            ])
            ->create();

        //
        // - Historique des statuts de reporting d'une facture
        //

        $invoiceReportingStatuses = $this->table('invoice_reporting_statuses', ['signed' => true]);
        $invoiceReportingStatuses
            ->addColumn('xid', 'string', [
                'length' => 50,
                'null' => true,
                'default' => null,
                'comment' => "External platform id",
            ])
            ->addColumn('reporting_id', 'integer', [
                'signed' => true,
                'null' => false,
            ])
            ->addColumn('date', 'datetime', ['null' => false])
            ->addColumn('status', 'enum', [
                'values' => [
                    'submitted',
                    'issued',
                    'received',
                    'made-available',
                    'in-hand',
                    'approved',
                    'partially-approved',
                    'disputed',
                    'suspended',
                    'completed',
                    'refused',
                    'payment-sent',
                    'payment-received',
                    'rejected',
                    'unacceptable',
                    'cancelled',
                ],
                'null' => false,
            ])
            ->addColumn('reason', 'text', [
                'null' => true,
            ])
            ->addColumn('message', 'text', [
                'null' => true,
            ])
            ->addColumn('payload', 'json', [
                'null' => true,
                'default' => null,
            ])
            ->addTimestamps(null, false)
            ->addIndex(['xid'], ['unique' => true])
            ->addIndex(['reporting_id'])
            ->addForeignKey('reporting_id', 'invoice_reporting', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice_reporting_statuses__reporting',
            ])
            ->create();

        //
        // - Reporting d'un paiement
        //

        $invoicePaymentReporting = $this->table('invoice_payment_reporting', ['signed' => true]);
        $invoicePaymentReporting
            ->addColumn('xid', 'string', [
                'length' => 50,
                'null' => true,
                'default' => null,
                'comment' => "External platform id",
            ])
            ->addColumn('invoice_payment_id', 'integer', [
                'signed' => true,
                'null' => false,
            ])
            ->addColumn('mode', 'enum', [
                'values' => ['e-invoicing', 'e-reporting', 'manual'],
                'null' => false,
            ])
            ->addTimestamps(null, false)
            ->addIndex(['xid'], ['unique' => true])
            ->addIndex(['invoice_payment_id'], ['unique' => true])
            ->addForeignKey('invoice_payment_id', 'invoice_payments', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice_payment_reporting__payment',
            ])
            ->create();
    }

    public function down(): void
    {
        $prefix = Config::get('db.prefix');

        $hasReporting = $this->fetchAll(sprintf(
            'SELECT `id` FROM `%sinvoice_reporting` LIMIT 1',
            $prefix,
        ));
        $hasPaymentReporting = $this->fetchAll(sprintf(
            'SELECT `id` FROM `%sinvoice_payment_reporting` LIMIT 1',
            $prefix,
        ));
        if (count($hasReporting) > 0 || count($hasPaymentReporting) > 0) {
            throw new \RuntimeException(
                "Unable to rollback the migration: Reported invoices or payments exist. " .
                "This would cause unrecoverable data loss.",
            );
        }

        $this->table('invoice_payment_reporting')->drop()->save();
        $this->table('invoice_reporting_statuses')->drop()->save();
        $this->table('invoice_reporting')->drop()->save();

        $invoice_payments = $this->table('invoice_payments');
        $invoice_payments
            ->removeColumn('has_reporting')
            ->update();

        $invoices = $this->table('invoices');
        $invoices
            ->removeColumn('has_reporting')
            ->update();
    }
}
