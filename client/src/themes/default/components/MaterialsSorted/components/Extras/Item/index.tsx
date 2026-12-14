import './index.scss';
import Decimal from '@/utils/decimal';
import { defineComponent } from 'vue';
import formatAmount from '@/utils/formatAmount';
import Icon from '@/themes/default/components/Icon';

import type Currency from '@/utils/currency';
import type { PropType } from 'vue';
import type { EmbeddedExtra } from '../../../_types';

type Props = {
    /** L'extra à afficher. */
    extra: EmbeddedExtra,

    /** Doit-on afficher les informations liées à la facturation ? */
    withBilling: boolean,

    /** Doit-on afficher la colonne des remises ? */
    withDiscount: boolean,

    /**
     * La devise à utiliser pour les prix.
     *
     * - Uniquement si `withBilling` est utilisé.
     * - Si non fournie, la devise par défaut sera utilisée.
     */
    currency?: Currency,
};

/** Un élément dans la liste des extras liés à une liste de matériel. */
const MaterialsSortedExtrasItem = defineComponent({
    name: 'MaterialsSortedExtrasItem',
    props: {
        extra: {
            type: Object as PropType<Required<Props>['extra']>,
            required: true,
        },
        withBilling: {
            type: Boolean as PropType<Required<Props>['withBilling']>,
            default: false,
        },
        withDiscount: {
            type: Boolean as PropType<Required<Props>['withDiscount']>,
            default: false,
        },
        currency: {
            type: Object as PropType<Props['currency']>,
            default: undefined,
        },
    },
    computed: {
        unitPrice(): Decimal {
            if (!this.withBilling) {
                return Decimal.zero();
            }

            return 'unit_price' in this.extra
                ? this.extra.unit_price
                : Decimal.zero();
        },

        quantity(): number {
            return this.extra.quantity;
        },

        discountRate(): Decimal {
            return 'discount_rate' in this.extra
                ? this.extra.discount_rate
                : Decimal.zero();
        },

        hasDiscount(): boolean {
            return !this.discountRate.isZero();
        },

        totalWithoutTaxes(): Decimal {
            return 'total_without_taxes' in this.extra
                ? this.extra.total_without_taxes
                : Decimal.zero();
        },
    },
    render() {
        const {
            extra,
            unitPrice,
            quantity,
            discountRate,
            totalWithoutTaxes,
            withBilling,
            withDiscount,
            hasDiscount,
            currency,
        } = this;

        return (
            <tr class="MaterialsSortedExtrasItem">
                <td
                    class={[
                        'MaterialsSortedExtrasItem__col',
                        'MaterialsSortedExtrasItem__col--label',
                        'MaterialsSortedExtrasItem__label',
                    ]}
                >
                    {extra.description}
                </td>
                {withBilling && (
                    <td
                        class={[
                            'MaterialsSortedExtrasItem__col',
                            'MaterialsSortedExtrasItem__col--price',
                        ]}
                    >
                        {formatAmount(unitPrice, currency)}
                    </td>
                )}
                <td
                    class={[
                        'MaterialsSortedExtrasItem__col',
                        'MaterialsSortedExtrasItem__col--quantity',
                        'MaterialsSortedExtrasItem__quantity',
                    ]}
                >
                    <Icon
                        name="times"
                        class="MaterialsSortedExtrasItem__quantity__icon"
                    />
                    {quantity}
                </td>
                {(withBilling && withDiscount) && (
                    <td
                        class={[
                            'MaterialsSortedExtrasItem__col',
                            'MaterialsSortedExtrasItem__col--discount',
                        ]}
                    >
                        {hasDiscount ? `-${discountRate.toString()}%` : null}
                    </td>
                )}
                {withBilling && (
                    <td
                        class={[
                            'MaterialsSortedExtrasItem__col',
                            'MaterialsSortedExtrasItem__col--total',
                        ]}
                    >
                        {formatAmount(totalWithoutTaxes, currency)}
                    </td>
                )}
            </tr>
        );
    },
});

export default MaterialsSortedExtrasItem;
