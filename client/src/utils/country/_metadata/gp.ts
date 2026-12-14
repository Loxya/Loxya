import frMetadata from './fr';

import type Country from '..';
import type { CountryMetadata } from '../_types';

/**
 * Métadonnées pour la Guadeloupe.
 */
const metadata: CountryMetadata = Object.freeze({
    ...frMetadata,

    isSameVatArea(otherCountry: Country): boolean {
        // - La Guadeloupe et la Martinique forment un territoire unique au regard
        //   de la T.V.A. ; La métropole, elle, est un territoire d'exportation.
        return ['GP', 'MQ'].includes(otherCountry.code);
    },
});

export default metadata;
