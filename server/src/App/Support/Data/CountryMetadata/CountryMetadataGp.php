<?php
declare(strict_types=1);

namespace Loxya\Support\Data\CountryMetadata;

use Loxya\Support\Arr;
use Loxya\Support\Country;

/**
 * Métadonnées pour la Guadeloupe.
 *
 * @see https://www.impots.gouv.fr/professionnel/questions/quels-sont-les-differents-taux-de-tva-applicables-dans-les-dom
 */
final class CountryMetadataGp extends CountryMetadataFr
{
    #[\Override]
    public static function isSameVatArea(Country $otherCountry): bool
    {
        // - La Guadeloupe et la Martinique forment un territoire unique au regard
        //   de la T.V.A. ; La métropole, elle, est un territoire d'exportation.
        return Arr::in($otherCountry->getCode(), ['GP', 'MQ']);
    }

    #[\Override]
    public static function getVatRates(?bool $extended = true): array
    {
        $baseRates = [
            '8.5', // Taux normal
            '2.1', // Taux réduit
            '1.05', // Taux super réduit
        ];

        return !$extended ? $baseRates : [
            ...$baseRates,

            // - France métropolitaine
            '20',
            '10',
            '5.5',

            // - Corse
            '13',
            '0.9',
            '1.75',

            // - Autres taux (cf. BR-FR-16)
            '19.6', '7', '20.6', '1.05', '1.75', '9.2', '9.6',

            // - Taux zéro.
            '0',
        ];
    }
}
