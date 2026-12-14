<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing;

/** Traitement attendu d'une facture au regard du reporting. */
enum ReportingProcessType: string
{
    /** Opération domestique avec un acheteur assujetti. */
    case B2B = 'B2B';

    /** Opération avec un acheteur assujetti établi à l'étranger. */
    case B2B_INTERNATIONAL = 'B2BINT';

    /**
     * Opération avec un acheteur non assujetti
     * (un particulier, une association sans but lucratif).
     */
    case B2C = 'B2C';

    /** Opération domestique avec une entité publique. */
    case B2G = 'B2G';
}
