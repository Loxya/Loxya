<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing\BusinessProcessType;

/** Cadre de facturation attendu par Chorus Pro. */
enum BusinessProcessTypeChorus: string implements BusinessProcessTypeInterface
{
    /** Dépôt d'une facture (ou d'un avoir) par un fournisseur. */
    case INVOICE = 'A1';

    /** Dépôt d'une facture déjà payée. */
    case INVOICE_PREPAID = 'A2';
}
