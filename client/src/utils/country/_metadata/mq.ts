import frMetadata from './fr';

import type Country from '..';
import type { CountryMetadata } from '../_types';

/**
 * Métadonnées pour la Martinique.
 */
const metadata: CountryMetadata = Object.freeze({
    ...frMetadata,

    isSameVatArea(otherCountry: Country): boolean {
        // - La Martinique et la Guadeloupe forment un territoire unique au regard
        //   de la T.V.A. ; La métropole, elle, est un territoire d'exportation.
        return ['GP', 'MQ'].includes(otherCountry.code);
    },
});

export default metadata;
