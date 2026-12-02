import Decimal from '@/utils/decimal';
import TaxRegime from '@/utils/invoicing/tax-regime';
import BillingFormat from '@/stores/api/@enums/billing-format';

import type {
    InvoiceDetails,
    InvoicePayment,
    InvoicePaymentTax,
} from '@/stores/api/invoices';

type PaymentTaxBreakdown = {
    service: { base: Decimal, total: Decimal },
    goods: { base: Decimal, total: Decimal },
};

export type PaymentTaxesBreakdownLine = (
    // - Régime standard.
    | {
        type: TaxRegime.STANDARD,
        rate: Decimal,
        amount: Decimal,
        breakdown: PaymentTaxBreakdown,
    }
    // - Exemption / régime non-standard.
    | {
        type: Exclude<TaxRegime, TaxRegime.STANDARD | TaxRegime.ZERO_RATED>,
        reason: string[],
        amount: Decimal,
        breakdown: PaymentTaxBreakdown,
    }
);
export type PaymentTaxesBreakdown = PaymentTaxesBreakdownLine[];

type TaxDescriptor = (
    | {
        type: TaxRegime.STANDARD,
        rate: Decimal,
        reason: null,
    }
    | {
        type: Exclude<TaxRegime, TaxRegime.STANDARD | TaxRegime.ZERO_RATED>,
        rate: null,
        reason: string[],
    }
);

type RawBreakdownEntry = {
    descriptor: TaxDescriptor,
    nature: 'service' | 'goods',
    component: 'base' | 'total',
    capacity: Decimal,
    paid: Decimal,
};

type RawBreakdownGroupEntry = {
    descriptor: TaxDescriptor,
    service: { base: Decimal, total: Decimal },
    goods: { base: Decimal, total: Decimal },
};

export const computeTaxesBreakdown = (invoice: InvoiceDetails, amount: Decimal): PaymentTaxesBreakdown | null => {
    // - Les factures "legacy" ne supportent pas la ventilation.
    if (invoice.format === BillingFormat.V1 || invoice.format === BillingFormat.V2) {
        return null;
    }

    // - Si le montant est nul, pas de ventilation.
    if (amount.isZero()) {
        return null;
    }

    const currentInvoice = (
        invoice as Exclude<InvoiceDetails, { format: BillingFormat.V1 | BillingFormat.V2 }>
    );
    const {
        total_taxes: totalTaxes,
        global_tax_regime: globalTaxRegime,
        global_tax_exemption_code: globalTaxExemptionCode,
        global_tax_breakdown: globalTaxBreakdown,
    } = currentInvoice;

    const isReversal = amount.isNegative();
    const totalPayable = invoice.total_with_taxes.abs();
    if (totalPayable.isZero()) {
        return null;
    }

    const previousPaidTotal = invoice.payments.reduce(
        (total: Decimal, payment: InvoicePayment) => (
            total.plus(payment.amount)
        ),
        Decimal.zero(),
    );
    const nextPaidTotal = previousPaidTotal.plus(amount);
    if (nextPaidTotal.isNegative() || nextPaidTotal.isGreaterThan(totalPayable)) {
        return null;
    }

    // - Ventilation du paiement, par taux de T.V.A. et par nature.
    const taxEntries: Array<{ descriptor: TaxDescriptor, breakdown: PaymentTaxBreakdown }> = [];
    if (globalTaxRegime !== null) {
        if (
            globalTaxRegime === TaxRegime.STANDARD ||
            globalTaxRegime === TaxRegime.ZERO_RATED ||
            globalTaxBreakdown === null
        ) {
            return null;
        }

        taxEntries.push({
            descriptor: {
                type: globalTaxRegime,
                rate: null,
                reason: globalTaxExemptionCode !== null
                    ? [globalTaxExemptionCode]
                    : [],
            },
            breakdown: globalTaxBreakdown,
        });
    } else {
        if (totalTaxes === null || totalTaxes.length === 0) {
            return null;
        }

        totalTaxes.forEach((tax) => {
            const descriptor: TaxDescriptor = tax.type === TaxRegime.STANDARD
                ? { type: tax.type, rate: tax.value.toScale(3), reason: null }
                : { type: tax.type, rate: null, reason: tax.reason };

            taxEntries.push({ descriptor, breakdown: tax.breakdown });
        });
    }

    // - Clé d'identité d'une entrée de taxe.
    const getTaxKey = (tax: TaxDescriptor | InvoicePaymentTax): string => (
        [
            tax.type,
            tax.type === TaxRegime.STANDARD
                ? tax.rate.toFixed(3)
                : '',
            tax.type !== TaxRegime.STANDARD
                ? tax.reason.join(',')
                : '',
        ].join(':')
    );

    // - Ventilation du paiement, par entrée de taxe et par nature.
    const rawBreakdown = new Map<string, RawBreakdownEntry>();
    taxEntries.forEach(({ descriptor, breakdown }) => {
        const key = getTaxKey(descriptor);
        (['service', 'goods'] as const).forEach((nature) => {
            const values = breakdown[nature];
            (['base', 'total'] as const).forEach((component) => {
                const entryKey = `${key}:${nature}:${component}`;
                if (!rawBreakdown.has(entryKey)) {
                    rawBreakdown.set(entryKey, {
                        descriptor,
                        nature,
                        component,
                        capacity: Decimal.zero(),
                        paid: Decimal.zero(),
                    });
                }
                const entry = rawBreakdown.get(entryKey)!;
                entry.capacity = entry.capacity.plus(values[component]);
            });
        });
    });

    // - Prise en compte des paiements passés.
    invoice.payments.forEach((payment: InvoicePayment) => {
        (payment.taxes_breakdown ?? []).forEach((entry) => {
            const key = getTaxKey(entry);
            (['service', 'goods'] as const).forEach((nature) => {
                const values = entry.breakdown[nature];
                (['base', 'total'] as const).forEach((component) => {
                    const entryKey = `${key}:${nature}:${component}`;
                    if (!rawBreakdown.has(entryKey)) {
                        throw new Error('Unexpected missing entry for a payment tax.');
                    }
                    const cell = rawBreakdown.get(entryKey)!;
                    cell.paid = cell.paid.plus(values[component]);
                });
            });
        });
    });

    //
    // - Répartition du montant sur les entrées au plus fort reste.
    //

    // - Poids d'allocation par entrées.
    const weights = new Map([...rawBreakdown].map(
        ([entryKey, cell]): [string, Decimal] => [
            entryKey,
            !isReversal
                ? cell.capacity.minus(cell.paid)
                : cell.paid,
        ],
    ));

    // - Répartition au plus fort reste.
    const shares = Decimal.allocate(amount.abs(), weights);

    // - Cumul par entrée de taxe.
    const rawBreakdownByTax = [...shares].reduce<Map<string, RawBreakdownGroupEntry>>(
        (byTax, [entryKey, share]) => {
            const { descriptor, nature, component } = rawBreakdown.get(entryKey)!;

            const key = getTaxKey(descriptor);
            if (!byTax.has(key)) {
                byTax.set(key, {
                    descriptor,
                    service: {
                        base: Decimal.zero(),
                        total: Decimal.zero(),
                    },
                    goods: {
                        base: Decimal.zero(),
                        total: Decimal.zero(),
                    },
                });
            }
            const entry = byTax.get(key)!;

            entry[nature][component] = entry[nature][component]
                .plus(share.multipliedBy(isReversal ? -1 : 1));

            return byTax;
        },
        new Map(),
    );

    //
    // - Reconstruction de la ventilation par entrée de taxe (et par nature).
    //

    const breakdown: PaymentTaxesBreakdown = [];
    rawBreakdownByTax.forEach((entry) => {
        const isEmpty = (
            entry.service.base.isZero() &&
            entry.service.total.isZero() &&
            entry.goods.base.isZero() &&
            entry.goods.total.isZero()
        );
        if (isEmpty) {
            return;
        }

        const { descriptor } = entry;
        const rateAmount = Decimal.zero()
            .plus(entry.service.base)
            .plus(entry.service.total)
            .plus(entry.goods.base)
            .plus(entry.goods.total);

        if (descriptor.type !== TaxRegime.STANDARD) {
            breakdown.push({
                type: descriptor.type,
                reason: descriptor.reason,
                amount: rateAmount,
                breakdown: {
                    service: entry.service,
                    goods: entry.goods,
                },
            });
            return;
        }

        breakdown.push({
            type: descriptor.type,
            rate: descriptor.rate,
            amount: rateAmount,
            breakdown: {
                service: entry.service,
                goods: entry.goods,
            },
        });
    });

    return breakdown.length > 0 ? breakdown : null;
};
