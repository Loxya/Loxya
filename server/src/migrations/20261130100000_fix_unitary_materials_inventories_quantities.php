<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Migration\AbstractMigration;

final class FixUnitaryMaterialsInventoriesQuantities extends AbstractMigration
{
    public function up(): void
    {
        $prefix = Config::get('db.prefix');

        //
        // -- Événements ...
        //

        $this->execute(vsprintf(
            'UPDATE `%1$sevent_materials` AS `event_materials`
                INNER JOIN `%1$smaterials` AS `materials`
                    ON `materials`.`id` = `event_materials`.`material_id`
                INNER JOIN `%1$sevents` AS `events`
                    ON `events`.`id` = `event_materials`.`event_id`
            SET `event_materials`.`quantity_departed` = (
                SELECT COUNT(*) FROM `%1$sevent_material_units` AS `units`
                WHERE `units`.`event_material_id` = `event_materials`.`id`
                AND `units`.`is_departed` = 1
            )
            WHERE `materials`.`is_unitary` = 1
            AND `events`.`is_departure_inventory_done` = 0
            AND `events`.`is_return_inventory_done` = 0
            AND `event_materials`.`quantity_departed` IS NOT NULL',
            [$prefix],
        ));

        $this->execute(vsprintf(
            'UPDATE `%1$sevent_materials` AS `event_materials`
                INNER JOIN `%1$smaterials` AS `materials`
                    ON `materials`.`id` = `event_materials`.`material_id`
                INNER JOIN `%1$sevents` AS `events`
                    ON `events`.`id` = `event_materials`.`event_id`
            SET `event_materials`.`quantity_returned` = (
                    SELECT COUNT(*) FROM `%1$sevent_material_units` AS `units`
                    WHERE `units`.`event_material_id` = `event_materials`.`id`
                    AND `units`.`is_returned` = 1
                ),
                `event_materials`.`quantity_returned_broken` = (
                    SELECT COUNT(*) FROM `%1$sevent_material_units` AS `units`
                    WHERE `units`.`event_material_id` = `event_materials`.`id`
                    AND `units`.`is_returned_broken` = 1
                )
            WHERE `materials`.`is_unitary` = 1
            AND `events`.`is_return_inventory_done` = 0
            AND `event_materials`.`quantity_returned` IS NOT NULL',
            [$prefix],
        ));

        //
        // -- Réservations
        //

        $this->execute(vsprintf(
            'UPDATE `%1$sreservation_materials` AS `reservation_materials`
                INNER JOIN `%1$smaterials` AS `materials`
                    ON `materials`.`id` = `reservation_materials`.`material_id`
                INNER JOIN `%1$sreservations` AS `reservations`
                    ON `reservations`.`id` = `reservation_materials`.`reservation_id`
            SET `reservation_materials`.`quantity_departed` = (
                SELECT COUNT(*) FROM `%1$sreservation_material_units` AS `units`
                WHERE `units`.`reservation_material_id` = `reservation_materials`.`id`
                AND `units`.`is_departed` = 1
            )
            WHERE `materials`.`is_unitary` = 1
            AND `reservations`.`is_departure_inventory_done` = 0
            AND `reservations`.`is_return_inventory_done` = 0
            AND `reservation_materials`.`quantity_departed` IS NOT NULL',
            [$prefix],
        ));

        $this->execute(vsprintf(
            'UPDATE `%1$sreservation_materials` AS `reservation_materials`
                INNER JOIN `%1$smaterials` AS `materials`
                    ON `materials`.`id` = `reservation_materials`.`material_id`
                INNER JOIN `%1$sreservations` AS `reservations`
                    ON `reservations`.`id` = `reservation_materials`.`reservation_id`
            SET `reservation_materials`.`quantity_returned` = (
                    SELECT COUNT(*) FROM `%1$sreservation_material_units` AS `units`
                    WHERE `units`.`reservation_material_id` = `reservation_materials`.`id`
                    AND `units`.`is_returned` = 1
                ),
                `reservation_materials`.`quantity_returned_broken` = (
                    SELECT COUNT(*) FROM `%1$sreservation_material_units` AS `units`
                    WHERE `units`.`reservation_material_id` = `reservation_materials`.`id`
                    AND `units`.`is_returned_broken` = 1
                )
            WHERE `materials`.`is_unitary` = 1
            AND `reservations`.`is_return_inventory_done` = 0
            AND `reservation_materials`.`quantity_returned` IS NOT NULL',
            [$prefix],
        ));
    }

    public function down(): void
    {
        // - Pas de rollback pour ce fix.
    }
}
