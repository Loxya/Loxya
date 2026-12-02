<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Migration\AbstractMigration;

final class AddKeepColorWhenPastSetting extends AbstractMigration
{
    public function up(): void
    {
        $data = [
            'key' => 'calendar.keepColorWhenPast',
            'value' => '0',
        ];
        $this->table('settings')->insert($data)->save();
    }

    public function down(): void
    {
        $prefix = Config::get('db.prefix');

        $qb = $this->getDeleteBuilder();
        $qb
            ->delete($prefix . 'settings')
            ->where(['key' => 'calendar.keepColorWhenPast'])
            ->execute();
    }
}
