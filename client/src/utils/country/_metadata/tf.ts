import frMetadata from './fr';
import TaxRegime from '@/utils/invoicing/tax-regime';

import type Country from '..';
import type { CountryMetadata } from '../_types';
import type { StrictTaxRegime } from '@/utils/invoicing/tax-regime';

/**
 * Métadonnées pour les Terres australes et antarctiques françaises (TAAF).
 */
const metadata: CountryMetadata = Object.freeze({
    ...frMetadata,

    useElectronicInvoices: false,
    useElectronicReporting: false,

    isSameVatArea(otherCountry: Country): boolean {
        return otherCountry.code === 'TF';
    },

    getLineAvailableTaxRegimes(): StrictTaxRegime[] {
        // - Hors du champ d'application de la T.V.A. française.
        return [TaxRegime.EXEMPTED];
    },
});

export default metadata;
