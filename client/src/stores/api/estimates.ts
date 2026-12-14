import { z } from '@/utils/validation';
import requester from '@/globals/requester';
import TaxRegime from '@/utils/invoicing/tax-regime';
import BillingFormat from './@enums/billing-format';
import VatExemptionCode from '@/utils/invoicing/vat-exemption-code';
import { withPaginationEnvelope } from './@schema';
import { BeneficiarySchema, BeneficiarySummarySchema } from './beneficiaries';
import { CompanySummarySchema } from './companies';
import { InvoiceDetailsSchema, InvoiceExcerptSchema } from './invoices';
import { BookingSchema } from './bookings';

import type { Raw } from 'vue';
import type Day from '@/utils/day';
import type { Tax } from './taxes';
import type { ZodRawShape } from 'zod';
import type Decimal from '@/utils/decimal';
import type { SetOptional } from 'type-fest';
import type { SchemaInfer } from '@/utils/validation';
import type { InvoiceDetails } from './invoices';
import type {
    PaginatedData,
    SortableParams,
    PaginationParams,
} from './@types';

// ------------------------------------------------------
// -
// -    Schema / Enums
// -
// ------------------------------------------------------

/** Statuts des devis. */
export enum EstimateStatus {
    /** Le devis est un brouillon, en attente de finalisation. */
    DRAFT = 'draft',

    /**
     * Le devis brouillon est obsolète.
     * (sa date d'échéance fixe est dépassée)
     */
    OBSOLETE = 'obsolete',

    /** Le devis n'a pas encore été envoyé. */
    PENDING = 'pending',

    /** Le devis a été envoyé. */
    SENT = 'sent',

    /** Le devis a été accepté. */
    ACCEPTED = 'accepted',

    /** Le devis a été partiellement facturé (au moins un acompte). */
    PARTIALLY_INVOICED = 'partially-invoiced',

    /** Le devis a été entièrement facturé. */
    INVOICED = 'invoiced',

    /** Le devis a été refusé. */
    REJECTED = 'rejected',

    /** Le devis est expiré. */
    EXPIRED = 'expired',
}

/** Modes de resynchronisation d'un devis lors de sa modification. */
export enum EstimateResync {
    /** Les informations figées dans le devis sont conservées. */
    NONE = 'none',

    /**
     * Les informations figées dans le devis (vendeur, acheteur et, pour un devis lié
     * à un booking, son matériel) sont reprises de leur état actuel.
     */
    SIMPLE = 'simple',

    /**
     * Comme `simple` et, en plus, les lignes additionnelles du devis sont reportées
     * dans son booking (uniquement possible pour un devis lié à un booking).
     */
    FULL = 'full',
}

//
// - Schemas secondaires
//

const EstimateLineTaxSchema = z.union([
    // - Format standard.
    z.strictObject({
        name: z.string().optional(),
        value: z.decimal(),
    }),
    // - Format "legacy".
    z.strictObject({
        name: z.string(),
        is_rate: z.boolean(),
        value: z.decimal(),
    }),
]);

const LegacyEstimateTaxSchema = z.strictObject({
    name: z.string(),
    is_rate: z.boolean(),
    value: z.decimal(),
    total: z.decimal(),
});

const TaxBreakdownSchema = z.strictObject({
    service: z.strictObject({
        base: z.decimal(),
        total: z.decimal(),
    }),
    goods: z.strictObject({
        base: z.decimal(),
        total: z.decimal(),
    }),
});

const EstimateTaxSchema = z.union([
    // - Régime standard.
    z.strictObject({
        type: z.literal(TaxRegime.STANDARD),
        name: z.string().optional(),
        value: z.decimal(),
        base: z.decimal(),
        total: z.decimal(),
        breakdown: TaxBreakdownSchema,
    }),
    // - Exemption / régime non-standard.
    z.strictObject({
        type: z.union([
            z.literal(TaxRegime.EXEMPTED),
            z.literal(TaxRegime.EXPORT),
            z.literal(TaxRegime.OUT_OF_SCOPE),
            z.literal(TaxRegime.REVERSE_CHARGE),
            z.literal(TaxRegime.REVERSE_CHARGE_SUPPLY),
        ]),
        reason: z.string().array(),
        base: z.decimal(),
        breakdown: TaxBreakdownSchema,
    }),
]);

const EstimateMaterialSchema = z.strictObject({
    name: z.string(),
    reference: z.string(),
    description: z.string().nullable(),
    quantity: z.number().positive(),
    unit_price: z.decimal(),
    degressive_rate: z.decimal().nullable(),
    unit_price_period: z.decimal().nullable(),
    total_without_discount: z.decimal(),
    discount_rate: z.decimal(),
    total_discount: z.decimal(),
    total_without_taxes: z.decimal(),
    tax_regime: z.enum(TaxRegime).nullable(),
    tax_exemption_code: z.enum(VatExemptionCode).nullable(),
    tax_id: z.number().nullable(),
    taxes: z.lazy(() => EstimateLineTaxSchema.array()).nullable(),
    unit_replacement_price: z.decimal().nullable(),
    total_replacement_price: z.decimal().nullable(),
    is_hidden_on_bill: z.boolean(),
});

const EstimateLineSchema = z.strictObject({
    uuid: z.uuid(),
    is_service: z.boolean(),
    description: z.string(),
    quantity: z.number().positive(),
    unit_price: z.decimal(),
    total_without_discount: z.decimal(),
    discount_rate: z.decimal(),
    total_discount: z.decimal(),
    total_without_taxes: z.decimal(),
    tax_regime: z.enum(TaxRegime).nullable(),
    tax_exemption_code: z.enum(VatExemptionCode).nullable(),
    tax_id: z.number().nullable(),
    taxes: z.lazy(() => EstimateLineTaxSchema.array()).nullable(),
});

const FrozenBuyerCompanySchema = z.lazy(() => (
    CompanySummarySchema.partial({ id: true })
));

const FrozenBuyerSchema = z.lazy(() => (
    BeneficiarySummarySchema.extend({
        company: FrozenBuyerCompanySchema.nullable(),
    })
));

//
// - Schemas principaux
//

// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const createEstimateSchemaFactory = <T extends ZodRawShape>(augmentation: T) => {
    const schema = z
        .strictObject({
            id: z.number(),
            status: z.enum(EstimateStatus),
            date: z.datetime().optional(),
            url: z.string(),
            has_final_invoice: z.boolean(),
            total_without_taxes: z.decimal(),
            global_tax_regime: z.enum(TaxRegime).nullable(),
            global_tax_exemption_code: z.enum(VatExemptionCode).nullable(),
            global_tax_exemption_reason: z.string().nullable(),
            global_tax_breakdown: TaxBreakdownSchema.nullable(),
            total_with_taxes: z.decimal(),
            currency: z.currency(),
            created_at: z.datetime(),
        })
        .extend<T>(augmentation);

    return z.union([
        schema.extend({
            format: z.union([
                z.literal(BillingFormat.V1),
                z.literal(BillingFormat.V2),
            ]),
            total_taxes: z.lazy(() => LegacyEstimateTaxSchema.array()),
        }),
        schema.extend({
            format: z.union([
                z.literal(BillingFormat.V3),
                z.literal(BillingFormat.V4),
            ]),
            number: z.string().optional(),
            total_taxes: z.lazy(() => EstimateTaxSchema.array()).nullable(),
        }),
    ]);
};

export const EstimateExcerptSchema = createEstimateSchemaFactory({});

export const EstimateSchema = createEstimateSchemaFactory({
    due_date: z.day().nullable(),
    due_delay: z.int().nullable(),
    buyer: z.lazy(() => BeneficiarySummarySchema),
    lang: z.string(),
    related_invoices: z.lazy(() => InvoiceExcerptSchema.array()),
});

export const EstimateDetailsSchema = createEstimateSchemaFactory({
    due_date: z.day().nullable(),
    due_delay: z.int().nullable(),
    lang: z.string(),
    buyer: z.lazy(() => (
        BeneficiarySchema.extend({
            // - L'acheteur, tel qu'il a été figé dans le devis.
            '@frozen': FrozenBuyerSchema,
        })
    )),
    booking: z.lazy(() => BookingSchema).nullable(),
    materials: EstimateMaterialSchema.array(),
    lines: EstimateLineSchema.array(),
    will_report_invoice: z.boolean(),
    is_standalone: z.boolean(),
    is_editable: z.boolean(),
    is_resyncable: z.boolean(),
    is_outdated: z.boolean(),
    global_discount_rate: z.decimal(),
    special_mentions: z.string().nullable(),
    related_invoices: z.lazy(() => InvoiceExcerptSchema.array()),
});

// ------------------------------------------------------
// -
// -    Types
// -
// ------------------------------------------------------

//
// - Main Types
//

export type EstimateExcerpt = SchemaInfer<typeof EstimateExcerptSchema>;

export type Estimate = SchemaInfer<typeof EstimateSchema>;

export type EstimateDetails = SchemaInfer<typeof EstimateDetailsSchema>;

//
// - Secondary Types
//

export type EstimateTax = SchemaInfer<typeof EstimateTaxSchema>;

export type EstimateMaterial = SchemaInfer<typeof EstimateMaterialSchema>;

export type EstimateLine = SchemaInfer<typeof EstimateLineSchema>;

//
// - Création de facture
//

export type EstimateInvoiceCreate = {
    amount?: Raw<Decimal>,
    lang?: string,
    due_date?: Raw<Day> | null,
    order_number?: string | null,
    special_mentions?: string | null,
};

//
// - Récupération
//

export type Filters = Nullable<{
    search?: string | string[],
    date?: Day | { operator: string, value: Day },
    dueDate?: Day | { operator: string, value: Day },
    status?: EstimateStatus | EstimateStatus[],
    amount?: number | { operator: string, value: number },
}>;

type GetAllParams = (
    & Filters
    & SortableParams
    & PaginationParams
);

//
// - Édition
//

type BillingLineTaxData = {
    name?: string,
    value: Raw<Decimal>,
};

export type EstimateEditLine = {
    uuid: string,
    is_service: boolean,
    description: string | null,
    quantity: number,
    unit_price: Raw<Decimal> | null,
    discount_rate: Raw<Decimal>,
    tax_regime: TaxRegime | null,
    tax_exemption_code: VatExemptionCode | null,
    tax_id: Tax['id'] | null,
    taxes?: BillingLineTaxData[] | null,
};

export type EstimateCreateLine = EstimateEditLine;

export type EstimateCreate = {
    buyer_id: number,
    lang?: string,
    due_date?: Raw<Day> | null,
    lines: EstimateCreateLine[],
    global_discount_rate: Raw<Decimal>,
    special_mentions?: string | null,
};

export type EstimateEdit = (
    SetOptional<EstimateCreate, 'buyer_id'>
);

// ------------------------------------------------------
// -
// -    Fonctions
// -
// ------------------------------------------------------

const all = async (params: GetAllParams = {}): Promise<PaginatedData<Estimate[]>> => {
    const response = await requester.get('/estimates', { params });
    return withPaginationEnvelope(EstimateSchema).parse(response);
};

const one = async (id: Estimate['id']): Promise<EstimateDetails> => {
    const response = await requester.get(`/estimates/${id}`);
    return EstimateDetailsSchema.parse(response);
};

const create = async (data: EstimateCreate): Promise<EstimateDetails> => {
    const response = await requester.post('/estimates', data);
    return EstimateDetailsSchema.parse(response);
};

const update = async (id: Estimate['id'], data: EstimateEdit, resync?: EstimateResync): Promise<EstimateDetails> => {
    const params = resync !== undefined ? { resync } : undefined;
    const response = await requester.put(`/estimates/${id}`, data, { params });
    return EstimateDetailsSchema.parse(response);
};

const finalize = async (id: Estimate['id']): Promise<EstimateDetails> => {
    const response = await requester.put(`/estimates/${id}/finalize`);
    return EstimateDetailsSchema.parse(response);
};

const updateStatus = async (id: Estimate['id'], status: EstimateStatus): Promise<EstimateDetails> => {
    const response = await requester.put(`/estimates/${id}/status`, { status });
    return EstimateDetailsSchema.parse(response);
};

const createInvoice = async (id: Estimate['id'], data: EstimateInvoiceCreate = {}): Promise<InvoiceDetails> => {
    const response = await requester.post(`/estimates/${id}/invoices`, data);
    return InvoiceDetailsSchema.parse(response);
};

const remove = async (id: Estimate['id']): Promise<void> => {
    await requester.delete(`/estimates/${id}`);
};

export default {
    all,
    one,
    updateStatus,
    finalize,
    create,
    update,
    createInvoice,
    remove,
};
