<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing;

/** Nature de l'échec de la déclaration d'un paiement. */
enum PaymentFailureStatus: string
{
    /** La plateforme a refusé le fond de la déclaration. */
    case REJECTED = 'REJECTED';

    /** La déclaration n'a pas pu être remise à la plateforme destinataire. */
    case NOT_DELIVERED = 'NOT_DELIVERED';
}
