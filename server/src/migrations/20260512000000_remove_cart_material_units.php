<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class RemoveCartMaterialUnits extends AbstractMigration
{
    public function up(): void
    {
        $this->table('cart_material_units')->drop()->save();
    }

    public function down(): void
    {
        $cart_material_units = $this->table('cart_material_units', [
            'id' => false,
            'primary_key' => ['cart_material_id', 'material_unit_id'],
        ]);
        $cart_material_units
            ->addColumn('cart_material_id', 'integer', ['signed' => true, 'null' => false])
            ->addColumn('material_unit_id', 'integer', ['signed' => true, 'null' => false])
            ->addIndex(['cart_material_id'])
            ->addForeignKey('cart_material_id', 'cart_materials', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__cart_material_unit__cart_material',
            ])
            ->addIndex(['material_unit_id'])
            ->addForeignKey('material_unit_id', 'material_units', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk__cart_material_unit__material_unit',
            ])
            ->addIndex(['cart_material_id', 'material_unit_id'], ['unique' => true])
            ->create();
    }
}
