<?php
declare(strict_types=1);

namespace Loxya\Support\Data;

/**
 * Identifiants légaux.
 *
 * @see https://docs.peppol.eu/poacc/billing/3.0/codelist/ICD/
 */
enum IdentifierScheme: string
{
    /** SIREN Français */
    case FR_SIREN = '0002';

    /** SIRET Français */
    case FR_SIRET = '0009';

    /** Code BCE Belge. */
    case BE_BCE = '0208';

    /** Code IDE Suisse. */
    case CH_IDE = '0183';

    /** Numéro RCCM (R.D. du Congo). */
    case CD_RCCM = 'CD:RCCM';

    /** Numéro RIDET (Nouvelle-Calédonie). */
    case NC_RIDET = '0228';

    /** Numéro TAHITI (Polynésie française). */
    case PF_TAHITI = '0229';

    /** Société établie hors de l'Union européenne. */
    case NON_EU = '0227';

    /** Société établie dans l'Union européenne, hors du pays courant. */
    case EU = '0223';
}
