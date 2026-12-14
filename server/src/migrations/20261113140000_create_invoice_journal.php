<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateInvoiceJournal extends AbstractMigration
{
    public function up(): void
    {
        $invoiceJournal = $this->table('invoice_journal', ['signed' => true]);
        $invoiceJournal
            ->addColumn('date', 'datetime', ['null' => false])
            ->addColumn('type', 'enum', [
                'values' => [
                    'invoice',
                    'payment',
                    'closure',
                    'breakpoint',
                ],
                'null' => false,
            ])
            ->addColumn('periodicity', 'enum', [
                'values' => ['day', 'month', 'year'],
                'null' => true,
            ])
            ->addColumn('invoice_id', 'integer', ['null' => true])
            ->addColumn('invoice_payment_id', 'integer', ['null' => true])
            ->addColumn('data', 'json', ['null' => false])
            ->addColumn('previous_signature', 'string', ['length' => 70, 'null' => false])
            ->addColumn('signature', 'string', ['length' => 70, 'null' => false])
            ->addColumn('author_id', 'integer', ['null' => true])
            ->addColumn('author_name', 'string', ['length' => 191, 'null' => true])
            ->addIndex(['type'])
            ->addIndex(['periodicity'])
            ->addIndex(['date'])
            ->addIndex(['signature'], ['unique' => true])
            ->addIndex(['previous_signature'], ['unique' => true])
            ->addIndex(['author_id'])
            ->addForeignKey('invoice_id', 'invoices', 'id', [
                'delete' => 'RESTRICT',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice_journal__invoice',
            ])
            ->addForeignKey('invoice_payment_id', 'invoice_payments', 'id', [
                'delete' => 'RESTRICT',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice_journal__payment',
            ])
            ->addForeignKey('author_id', 'users', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice_journal__author',
            ])
            ->create();

        //
        // - On empêche la suppression des lignes de facture / paiement.
        //

        $invoices = $this->table('invoices');
        $invoices
            ->dropForeignKey('buyer_id')
            ->addForeignKey('buyer_id', 'beneficiaries', 'id', [
                'delete' => 'RESTRICT',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice__beneficiary',
            ])
            ->update();

        $payments = $this->table('invoice_payments');
        $payments
            ->dropForeignKey('invoice_id')
            ->addForeignKey('invoice_id', 'invoices', 'id', [
                'delete' => 'RESTRICT',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice_payment__invoice',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('invoice_journal')->drop()->save();

        $payments = $this->table('invoice_payments');
        $payments
            ->dropForeignKey('invoice_id')
            ->addForeignKey('invoice_id', 'invoices', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice_payment__invoice',
            ])
            ->update();

        $invoices = $this->table('invoices');
        $invoices
            ->dropForeignKey('buyer_id')
            ->addForeignKey('buyer_id', 'beneficiaries', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__invoice__beneficiary',
            ])
            ->update();
    }
}
