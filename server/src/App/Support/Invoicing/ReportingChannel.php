<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing;

/**
 * Circuit par lequel une facture est transmise.
 *
 * Tout circuit autre que celui par défaut échappe à Loxya : sa transmission
 * reste alors à la charge de l'utilisateur, et le circuit dit lequel afin de
 * pouvoir l'en informer.
 */
enum ReportingChannel: string
{
    /**
     * Le circuit ordinaire.
     *
     * La facture n'appelle aucun portail particulier : elle se transmet par
     * une plateforme de facturation électronique, celle de Loxya ou une
     * autre, selon ce dont l'utilisateur dispose.
     */
    case DEFAULT = 'default';

    /**
     * Chorus Pro (France).
     *
     * Portail de l'État par lequel transitent les
     * factures adressées aux entités publiques.
     */
    case FR_CHORUS_PRO = 'fr-chorus-pro';

    /**
     * Un autre circuit.
     *
     * La transmission échappe à Loxya sans qu'il sache
     * dire davantage à sur la plateforme distante.
     */
    case OTHER = 'other';
}
