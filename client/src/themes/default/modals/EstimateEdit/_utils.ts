/* eslint-disable import/prefer-default-export */

import pick from 'lodash/pick';

import type { EstimateDetails, EstimateLine } from '@/stores/api/estimates';
import type { BillingData, ExtraBillingData } from '@/stores/api/bookings';

/**
 * Retourne les données de facturation telles qu'elles sont enregistrées dans un devis.
 *
 * @param estimate - Le devis dont on veut récupérer les données de facturation.
 *
 * @returns Les données de facturation enregistrées dans le devis.
 */
export const getSavedBilling = (estimate: EstimateDetails): Omit<BillingData, 'materials'> => ({
    global_discount_rate: estimate.global_discount_rate,
    extras: estimate.lines.map(
        (line: EstimateLine): ExtraBillingData => ({
            uuid: line.uuid,
            is_service: line.is_service,
            description: line.description,
            quantity: line.quantity,
            unit_price: line.unit_price,
            discount_rate: line.discount_rate,
            tax_regime: line.tax_regime,
            tax_exemption_code: line.tax_exemption_code,
            tax_id: line.tax_id,
            taxes: line.taxes !== null
                ? line.taxes.map((tax) => pick(tax, ['name', 'value']))
                : null,
        }),
    ),
});
