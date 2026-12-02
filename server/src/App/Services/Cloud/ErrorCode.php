<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud;

/**
 * Codes d'erreur retournés par Loxya Cloud.
 *
 * NOTE: Cette énumération doit rester le miroir de celle de l'API.
 */
enum ErrorCode: int
{
    /** Erreur inconnue ou sans prise en charge. */
    case UNKNOWN = 0;

    /** L'instance est inconnue de Loxya Cloud. */
    case UNRECOGNIZED = 101;

    /** L'horodatage de la requête est trop éloigné de l'heure du serveur. */
    case CLOCK_SKEW = 102;

    /** Les crédits sont épuisés et la requête ne peut pas être satisfaite. */
    case CREDITS_EXHAUSTED = 103;

    /** L'instance ne dispose pas (ou plus) d'un abonnement actif. */
    case NO_SUBSCRIPTION = 104;

    /** L'identité de l'organisation n'a pas (ou pas encore) été vérifiée. */
    case UNVERIFIED_IDENTITY = 105;

    /** Ce que vise la requête n'est pas pris en charge. */
    case UNSUPPORTED = 106;
}
