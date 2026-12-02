<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Migration\AbstractMigration;

final class AddReservationRequestsSettings extends AbstractMigration
{
    private const array DATA = [
        [
            'key' => 'reservation.autoAssignUnits',
            'value' => '0',
        ],
        [
            'key' => 'reservation.considerRequestsAsUnavailable',
            'value' => '0',
        ],
    ];

    public function up(): void
    {
        $this
            ->table('settings')
            ->insert(self::DATA)
            ->saveData();
    }

    public function down(): void
    {
        $prefix = Config::get('db.prefix');

        foreach (array_column(self::DATA, 'key') as $key) {
            $qb = $this->getDeleteBuilder();
            $qb
                ->delete($prefix . 'settings')
                ->where(compact('key'))
                ->execute();
        }
    }
}
