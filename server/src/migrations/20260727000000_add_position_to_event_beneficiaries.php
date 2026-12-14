<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Migration\AbstractMigration;

final class AddPositionToEventBeneficiaries extends AbstractMigration
{
    public function up(): void
    {
        $prefix = Config::get('db.prefix');

        $event_beneficiaries = $this->table('event_beneficiaries');
        $event_beneficiaries
            ->addColumn('position', 'smallinteger', [
                'signed' => false,
                'null' => true,
                'default' => null,
                'after' => 'beneficiary_id',
            ])
            ->save();

        $eventBeneficiariesData = $this->getSelectBuilder()
            ->select(['id', 'event_id'])
            ->from($prefix . 'event_beneficiaries')
            ->orderBy(['event_id' => 'ASC', 'id' => 'ASC'])
            ->execute()->fetchAll('assoc');

        $positionByEvent = [];
        foreach ($eventBeneficiariesData as $data) {
            $eventId = (int) $data['event_id'];
            $position = $positionByEvent[$eventId] ?? 0;
            $positionByEvent[$eventId] = $position + 1;

            $this->getUpdateBuilder()
                ->update($prefix . 'event_beneficiaries')
                ->set(['position' => $position])
                ->where(['id' => (int) $data['id']])
                ->execute();
        }

        $event_beneficiaries
            ->changeColumn('position', 'smallinteger', [
                'signed' => false,
                'null' => false,
                'default' => 0,
            ])
            ->update();
    }

    public function down(): void
    {
        $event_beneficiaries = $this->table('event_beneficiaries');
        $event_beneficiaries
            ->removeColumn('position')
            ->save();
    }
}
