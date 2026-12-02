<?php
declare(strict_types=1);

use Loxya\Config\Config;
use Phinx\Migration\AbstractMigration;

final class AlignReportingEnumValues extends AbstractMigration
{
    private const array MODES = [
        'e-invoicing' => 'EINVOICING',
        'e-reporting' => 'EREPORTING',
        'manual' => 'MANUAL',
    ];

    private const array STATUSES = [
        'submitted' => 'SUBMITTED',
        'issued' => 'ISSUED',
        'received' => 'RECEIVED',
        'made-available' => 'MADE_AVAILABLE',
        'in-hand' => 'IN_HAND',
        'approved' => 'APPROVED',
        'partially-approved' => 'PARTIALLY_APPROVED',
        'disputed' => 'DISPUTED',
        'suspended' => 'SUSPENDED',
        'completed' => 'COMPLETED',
        'refused' => 'REFUSED',
        'payment-sent' => 'PAYMENT_SENT',
        'payment-received' => 'PAYMENT_RECEIVED',
        'rejected' => 'REJECTED',
        'unacceptable' => 'UNACCEPTABLE',
        'cancelled' => 'CANCELLED',
    ];

    public function up(): void
    {
        $this->realign('invoice_reporting', 'mode', self::MODES);
        $this->realign('invoice_payment_reporting', 'mode', self::MODES);
        $this->realign('invoice_reporting_statuses', 'status', self::STATUSES);
    }

    public function down(): void
    {
        $this->realign('invoice_reporting', 'mode', array_flip(self::MODES));
        $this->realign('invoice_payment_reporting', 'mode', array_flip(self::MODES));
        $this->realign('invoice_reporting_statuses', 'status', array_flip(self::STATUSES));
    }

    private function realign(string $table, string $column, array $map): void
    {
        $prefix = Config::get('db.prefix');

        // - Le temps de la reprise, la colonne doit accepter les deux jeux de valeurs,
        //   ce qu'une énumération ne permet pas (deux valeurs qui ne diffèrent que par
        //   la casse y sont des doublons).
        $this->table($table)
            ->changeColumn($column, 'string', ['limit' => 50, 'null' => false])
            ->update();

        foreach ($map as $old => $new) {
            $this->execute(vsprintf(
                "UPDATE `%s%s` SET `%s` = '%s' WHERE `%s` = '%s'",
                [$prefix, $table, $column, $new, $column, $old],
            ));
        }

        $this->table($table)
            ->changeColumn($column, 'enum', [
                'values' => array_values($map),
                'null' => false,
            ])
            ->update();
    }
}
