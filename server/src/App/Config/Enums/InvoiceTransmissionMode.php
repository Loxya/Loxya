<?php
declare(strict_types=1);

namespace Loxya\Config\Enums;

/** Mode de transmission électronique des factures. */
enum InvoiceTransmissionMode: string
{
    /**
     * Transmission automatisée.
     *
     * Le e-invoicing ou e-reporting des factures est transmis
     * automatiquement (une facture non transmise est en erreur).
     */
    case AUTO = 'auto';

    /**
     * Transmission manuelle.
     *
     * La transmission e-invoicing ou e-reporting est
     * déclenchée à la main, depuis l'interface.
     */
    case MANUAL = 'manual';
}
