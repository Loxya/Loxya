<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Migration\AbstractMigration;

final class AddSchedulingGroup extends AbstractMigration
{
    public function up(): void
    {
        $users = $this->table('users');
        $users
            ->changeColumn('group', 'enum', [
                'values' => [
                    'external',
                    'readonly-planning-self',
                    'readonly-planning-general',
                    'scheduling',
                    'operation',
                    'supervision',
                    'administration',
                ],
                'null' => false,
            ])
            ->save();
    }

    public function down(): void
    {
        $prefix = Config::get('db.prefix');

        $this->execute(vsprintf(
            "UPDATE `%susers` SET `group` = '%s' WHERE `group` = '%s'",
            [$prefix, 'operation', 'scheduling'],
        ));

        $users = $this->table('users');
        $users
            ->changeColumn('group', 'enum', [
                'values' => [
                    'external',
                    'readonly-planning-self',
                    'readonly-planning-general',
                    'operation',
                    'supervision',
                    'administration',
                ],
                'null' => false,
            ])
            ->save();
    }
}
