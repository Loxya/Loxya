<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Db\Adapter\MysqlAdapter;
use Phinx\Migration\AbstractMigration;

final class AddMaintenances extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('maintenances', ['signed' => true]);
        $table
            ->addColumn('material_id', 'integer', [
                'signed' => true,
                'null' => false,
            ])
            ->addColumn('technician_id', 'integer', [
                'signed' => true,
                'null' => true,
            ])
            ->addColumn('description', 'string', [
                'null' => false,
                'length' => 64,
            ])
            ->addColumn('start_date', 'datetime', [
                'null' => false,
            ])
            ->addColumn('estimated_end_date', 'datetime', [
                'null' => false,
            ])
            ->addColumn('effective_end_date', 'datetime', [
                'null' => true,
            ])
            ->addColumn('quantity', 'integer', [
                'limit' => MysqlAdapter::INT_SMALL,
                'signed' => false,
                'null' => true,
            ])
            ->addColumn('is_material_unavailable', 'boolean', [
                'default' => true,
                'null' => false,
            ])
            ->addColumn('is_technician_unavailable', 'boolean', [
                'default' => true,
                'null' => false,
            ])
            ->addColumn('notes', 'text', [
                'null' => true,
            ])
            ->addColumn('report', 'text', [
                'null' => true,
            ])
            ->addColumn('author_id', 'integer', [
                'signed' => true,
                'null' => true, // - `null` correspond à "Système" ou "Utilisateur supprimé".
            ])
            ->addTimestamps()
            ->addIndex(['material_id'])
            ->addForeignKey('material_id', 'materials', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__maintenance__material',
            ])
            ->addIndex(['technician_id'])
            ->addForeignKey('technician_id', 'technicians', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__maintenance__technician',
            ])
            ->addIndex(['author_id'])
            ->addForeignKey('author_id', 'users', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__maintenance__author',
            ])
            ->create();

        $table = $this->table('maintenance_units', ['signed' => true]);
        $table
            ->addColumn('maintenance_id', 'integer', [
                'signed' => true,
                'null' => false,
            ])
            ->addColumn('material_unit_id', 'integer', [
                'signed' => true,
                'null' => false,
            ])
            ->addIndex(['maintenance_id', 'material_unit_id'], ['unique' => true])
            ->addForeignKey('maintenance_id', 'maintenances', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__maintenance_unit__maintenance',
            ])
            ->addForeignKey('material_unit_id', 'material_units', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__maintenance_unit__unit',
            ])
            ->create();

        //
        // - Documents
        //

        $documents = $this->table('documents');
        $documents
            ->changeColumn('entity_type', 'enum', [
                'values' => ['material', 'event', 'reservation', 'technician', 'maintenance'],
                'null' => false,
            ])
            ->update();
    }

    public function down(): void
    {
        //
        // - Documents
        //

        $prefix = Config::get('db.prefix');
        $existingDocuments = $this->fetchAll(
            sprintf("SELECT * FROM `%sdocuments` WHERE `entity_type` = 'maintenance'", $prefix),
        );
        if (count($existingDocuments) > 0) {
            throw new \RuntimeException(
                "Unable to rollback the migration, this would cause the " .
                "loss of all maintenance documents.",
            );
        }

        $documents = $this->table('documents');
        $documents
            ->changeColumn('entity_type', 'enum', [
                'values' => ['material', 'event', 'reservation', 'technician'],
                'null' => false,
            ])
            ->update();

        //
        // - Tables principales
        //

        $this->table('maintenance_units')->drop()->save();
        $this->table('maintenances')->drop()->save();
    }
}
