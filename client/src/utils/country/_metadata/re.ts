import frMetadata from './fr';

import type Country from '..';
import type { CountryMetadata } from '../_types';

/**
 * Métadonnées pour La Réunion.
 */
const metadata: CountryMetadata = Object.freeze({
    ...frMetadata,

    isSameVatArea(otherCountry: Country): boolean {
        return otherCountry.code === 'RE';
    },
});

export default metadata;
