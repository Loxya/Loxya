import type { Beneficiary } from '@/stores/api/beneficiaries';
import type { ExtraBillingData } from '@/stores/api/bookings';
import type { EstimateCreate, EstimateResync } from '@/stores/api/estimates';

export type EditData = (
    & Omit<Required<EstimateCreate>, 'buyer_id' | 'lines'>
    & {
        /** L'acheteur sélectionné. */
        buyer: Beneficiary | null,

        /** Les lignes (modifiables) du devis. */
        lines: ExtraBillingData[],

        /** Le mode de resynchronisation du devis (voir {@link EstimateResync}). */
        resync: EstimateResync,
    }
);
