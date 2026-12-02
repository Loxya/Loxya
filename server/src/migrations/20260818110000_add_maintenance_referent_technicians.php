<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddMaintenanceReferentTechnicians extends AbstractMigration
{
    public function up(): void
    {
        $parks = $this->table('parks');
        $parks
            ->addColumn('referent_technician_id', 'integer', [
                'signed' => true,
                'null' => true,
                'after' => 'opening_hours',
            ])
            ->addIndex(['referent_technician_id'])
            ->addForeignKey('referent_technician_id', 'technicians', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__park__referent_technician',
            ])
            ->update();

        $materials = $this->table('materials');
        $materials
            ->addColumn('referent_technician_id', 'integer', [
                'signed' => true,
                'null' => true,
                'after' => 'is_reservable',
            ])
            ->addIndex(['referent_technician_id'])
            ->addForeignKey('referent_technician_id', 'technicians', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__material__referent_technician',
            ])
            ->update();

        $materialUnits = $this->table('material_units');
        $materialUnits
            ->addColumn('referent_technician_id', 'integer', [
                'signed' => true,
                'null' => true,
                'after' => 'state',
            ])
            ->addIndex(['referent_technician_id'])
            ->addForeignKey('referent_technician_id', 'technicians', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__material_unit__referent_technician',
            ])
            ->update();

        $users = $this->table('users');
        $users
            ->addColumn('maintenances_notifications_enabled', 'boolean', [
                'default' => false,
                'null' => false,
                'after' => 'notifications_enabled',
            ])
            ->update();
    }

    public function down(): void
    {
        $users = $this->table('users');
        $users
            ->removeColumn('maintenances_notifications_enabled')
            ->update();

        $materialUnits = $this->table('material_units');
        $materialUnits
            ->dropForeignKey('referent_technician_id')
            ->removeIndex(['referent_technician_id'])
            ->update();
        $materialUnits
            ->removeColumn('referent_technician_id')
            ->update();

        $materials = $this->table('materials');
        $materials
            ->dropForeignKey('referent_technician_id')
            ->removeIndex(['referent_technician_id'])
            ->update();
        $materials
            ->removeColumn('referent_technician_id')
            ->update();

        $parks = $this->table('parks');
        $parks
            ->dropForeignKey('referent_technician_id')
            ->removeIndex(['referent_technician_id'])
            ->update();
        $parks
            ->removeColumn('referent_technician_id')
            ->update();
    }
}
