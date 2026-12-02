<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Migration\AbstractMigration;

final class AddNewReservationSettings extends AbstractMigration
{
    private const array DATA = [
        [
            'key' => 'reservation.signupRestrictedParks',
            'value' => null,
        ],
        [
            'key' => 'reservation.checkAvailability',
            'value' => '1',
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
