import Decimal from '@/utils/decimal';

import type Currency from '@/utils/currency';
import type { EstimateMaterial } from '@/stores/api/estimates';
import type { BillingMaterial, UnsyncedDataValue } from '../_types';

const getStaticMaterialsDataFactory = (currency: Currency) => (
    (materials: EstimateMaterial[]): BillingMaterial[] => {
        // - Un matériel figé n'est, par définition, jamais désynchronisé.
        const getSyncedValue = <T>(value: T): UnsyncedDataValue<T> => ({
            base: value,
            current: value,
            isUnsynced: false,
            isResyncable: false,
        });

        return materials.map(
            (material: EstimateMaterial, index: number): BillingMaterial => ({
                id: index,
                name: getSyncedValue(material.name),
                reference: getSyncedValue(material.reference),
                quantity: material.quantity,
                will_be_hidden: (
                    material.unit_price.isZero() &&
                    material.total_without_taxes.isZero() &&
                    material.is_hidden_on_bill
                ),
                is_discountable: true,
                is_unsynced: false,
                is_resyncable: false,
                is_static: true,
                unit_price: {
                    base: { amount: material.unit_price, currency },
                    current: material.unit_price,
                    isUnsynced: false,
                    isResyncable: false,
                },
                degressive_rate: getSyncedValue(material.degressive_rate ?? Decimal.one()),
                unit_price_period: material.unit_price_period ?? material.unit_price,
                unit_replacement_price: getSyncedValue(material.unit_replacement_price),
                total_without_discount: material.total_without_discount,
                discount_rate: material.discount_rate,
                total_discount: material.total_discount,
                total_without_taxes: material.total_without_taxes,
                tax_regime: getSyncedValue(material.tax_regime),
                tax_exemption_code: getSyncedValue(material.tax_exemption_code),
                tax_id: getSyncedValue(material.tax_id),
                taxes: getSyncedValue(material.taxes),
            }),
        );
    }
);

export default getStaticMaterialsDataFactory;
