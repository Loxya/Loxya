import { z } from '@/utils/validation';
import requester from '@/globals/requester';
import { withPaginationEnvelope } from './@schema';
import { BeneficiarySchema, BeneficiarySummarySchema } from './beneficiaries';
import { EstimateExcerptSchema } from './estimates';
import BillingFormat from './@enums/billing-format';
import TaxRegime from '@/utils/invoicing/tax-regime';
import PaymentMethod from '@/utils/invoicing/payment-method';
import ReportingChannel from '@/utils/invoicing/reporting-channel';
import ReportingMode from '@/utils/invoicing/reporting-mode';
import PaymentFailureStatus from '@/utils/invoicing/payment-failure-status';
import VatExemptionCode from '@/utils/invoicing/vat-exemption-code';
import InvoiceReportingStatus from '@/utils/invoicing/reporting-status';

import type { Raw } from 'vue';
import type { Tax } from './taxes';
import type Day from '@/utils/day';
import type Decimal from '@/utils/decimal';
import type { ZodRawShape } from 'zod';
import type { SchemaInfer } from '@/utils/validation';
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

/** Statuts des factures. */
export enum InvoiceStatus {
    /** La facture est un brouillon, en attente de finalisation. */
    DRAFT = 'draft',

    /**
     * La facture brouillon est obsolète.
     * (sa date d'échéance fixe est dépassée)
     */
    OBSOLETE = 'obsolete',

    /** La facture n'a pas encore été envoyée. */
    PENDING = 'pending',

    /** La facture a été envoyée. */
    SENT = 'sent',

    /** La facture a été mise à disposition du destinataire. */
    MADE_AVAILABLE = 'made-available',

    /** La facture a été acceptée par le destinataire. */
    ACCEPTED = 'accepted',

    /**
     * Un paiement (pour une facture) ou un remboursement
     * (pour un avoir) a été signalé comme ayant été effectué.
     */
    PAYMENT_REPORTED = 'payment-reported',

    /** Le paiement de la facture est en retard. */
    OVERDUE = 'overdue',

    /** La facture a été partiellement payée. */
    PARTIALLY_PAID = 'partially-paid',

    /** La facture a été payée. */
    PAID = 'paid',

    /**
     * La transmission de la facture est contestée.
     * (partiellement acceptée, en litige, ou suspendue
     * dans l'attente de justificatifs)
     */
    DISPUTED = 'disputed',

    /** La facture a été refusée par le destinataire. */
    REFUSED = 'refused',

    /** Une erreur a été rencontrée lors de la transmission électronique. */
    REPORTING_ERROR = 'reporting-error',

    /**
     * La transmission électronique est restée sans réponse de la
     * plateforme, bien au-delà du temps d'acheminement attendu.
     */
    REPORTING_STALLED = 'reporting-stalled',

    /**
     * La facture a bien été déclarée à l'administration, mais n'a pas pu être
     * acheminée jusqu'au destinataire : c'est au vendeur de la lui transmettre.
     */
    REPORTING_UNDELIVERED = 'reporting-undelivered',

    /** La facture a été annulée par un avoir (ou l'avoir, par une facture interne). */
    CANCELLED = 'cancelled',

    /**
     * La facture est interne.
     *
     * Elle annule un document que le réseau n'a jamais reçu ou accepté : avoir
     * d'une facture non transmise, rejetée ou refusée, ou facture annulant un
     * avoir rejeté ou refusé. Elle n'a donc ni à être envoyée, ni à être payée.
     */
    INTERNAL = 'internal',
}

//
// - Schemas secondaires
//

const LegacyInvoiceTaxSchema = z.strictObject({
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

const InvoiceTaxSchema = z.union([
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

const InvoicePaymentTaxSchema = z.union([
    // - Régime standard.
    z.strictObject({
        type: z.literal(TaxRegime.STANDARD),
        rate: z.decimal(),
        amount: z.decimal(),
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
        amount: z.decimal(),
        breakdown: TaxBreakdownSchema,
    }),
]);

const InvoicePaymentReportingFailureSchema = z.strictObject({
    status: z.enum(PaymentFailureStatus),
    reason: z.string().nullable(),
    date: z.datetime(),
});

const InvoicePaymentReportingSchema = z.strictObject({
    mode: z.enum(ReportingMode),
    failure: z.lazy(() => InvoicePaymentReportingFailureSchema).nullable(),
    created_at: z.datetime(),
});

const InvoicePaymentReportableAmountSchema = z.strictObject({
    credit: z.decimal(),
    debit: z.decimal(),
});

const InvoicePaymentSchema = z.strictObject({
    id: z.number(),
    date: z.datetime(),
    method: z.enum(PaymentMethod).nullable(),
    amount: z.decimal(),
    amount_reportable: z.lazy(() => InvoicePaymentReportableAmountSchema),
    taxes_breakdown: z.lazy(() => InvoicePaymentTaxSchema.array()).nullable(),
    reference: z.string().nullable(),
    has_reporting: z.boolean(),
    is_reported: z.boolean(),
    is_failed: z.boolean(),
    reporting: z.lazy(() => InvoicePaymentReportingSchema).nullable(),
});

const InvoiceReportingHistorySchema = z.strictObject({
    date: z.datetime(),
    status: z.enum(InvoiceReportingStatus),
    reason: z.string().nullable(),
    message: z.string().nullable(),
});

const InvoiceReportingSchema = z.discriminatedUnion('mode', [
    // - E-invoicing.
    z.strictObject({
        mode: z.literal(ReportingMode.EINVOICING),
        status: z.enum(InvoiceReportingStatus).nullable(),
        reason: z.string().nullable(),
        message: z.string().nullable(),
        is_delivered: z.boolean(),
        history: z.array(InvoiceReportingHistorySchema),
        created_at: z.datetime(),
        updated_at: z.datetime().nullable(),
    }),
    // - E-reporting.
    z.strictObject({
        mode: z.literal(ReportingMode.EREPORTING),
        created_at: z.datetime(),
    }),
    // - Report déclaré manuellement (hors Loxya).
    z.strictObject({
        mode: z.literal(ReportingMode.MANUAL),
        created_at: z.datetime(),
    }),
]);

//
// - Schemas principaux
//

// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const createInvoiceSchemaFactory = <T extends ZodRawShape>(augmentation: T) => {
    const schema = z
        .strictObject({
            id: z.number(),
            number: z.string().optional(),
            status: z.enum(InvoiceStatus),
            date: z.datetime().optional(),
            url: z.strictObject({
                pdf: z.string(),
                ubl: z.string().nullable(),
            }),
            total_without_taxes: z.decimal(),
            global_tax_regime: z.enum(TaxRegime).nullable(),
            global_tax_exemption_code: z.enum(VatExemptionCode).nullable(),
            global_tax_exemption_reason: z.string().nullable(),
            global_tax_breakdown: TaxBreakdownSchema.nullable(),
            total_with_taxes: z.decimal(),
            currency: z.currency(),
            is_prepayment: z.boolean(),
            is_credit_note: z.boolean(),
            is_cancellation: z.boolean(),
            is_internal: z.boolean(),
            is_cancelled: z.boolean(),
            is_overdue: z.boolean(),
            created_at: z.datetime(),
        })
        .extend<T>(augmentation);

    return z.union([
        schema.extend({
            format: z.union([
                z.literal(BillingFormat.V1),
                z.literal(BillingFormat.V2),
            ]),
            total_taxes: z.lazy(() => LegacyInvoiceTaxSchema.array()),
        }),
        schema.extend({
            format: z.union([
                z.literal(BillingFormat.V3),
                z.literal(BillingFormat.V4),
            ]),
            total_taxes: z.lazy(() => InvoiceTaxSchema.array()).nullable(),
        }),
    ]);
};

export const InvoiceExcerptSchema = createInvoiceSchemaFactory({});

export const InvoiceSchema = createInvoiceSchemaFactory({
    order_number: z.string().nullable(),
    due_date: z.day().nullable(),
    due_delay: z.int().nullable(),
    buyer: z.lazy(() => BeneficiarySummarySchema),
    is_electronic: z.boolean(),
    has_failures: z.boolean(),
    has_issues: z.boolean(),
    has_reporting: z.boolean(),
    is_reported: z.boolean(),
    lang: z.string(),
    parent_estimate: z.lazy(() => EstimateExcerptSchema).nullable(),
    parent_invoice: z.lazy(() => InvoiceExcerptSchema).nullable(),
    child_invoice: z.lazy(() => InvoiceExcerptSchema).nullable(),
});

// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const createInvoiceDetailsSchemaFactory = () => {
    const baseDetailsSchema = {
        order_number: z.string().nullable(),
        due_date: z.day().nullable(),
        due_delay: z.number().int().nullable(),
        buyer: z.lazy(() => BeneficiarySchema),
        lang: z.string(),
        is_electronic: z.boolean(),
        has_failures: z.boolean(),
        has_issues: z.boolean(),
        has_reporting: z.boolean(),
        has_data_reporting_only: z.boolean(),
        has_external_reporting: z.boolean(),
        has_payment_reporting: z.boolean(),
        is_reportable: z.boolean(),
        is_unreportable: z.boolean(),
        is_reported: z.boolean(),
        is_delivered: z.boolean(),
        is_manually_handled: z.boolean(),
        is_cancellable: z.boolean(),
        reporting_channel: z.enum(ReportingChannel).nullable(),
        reporting: z.lazy(() => InvoiceReportingSchema).nullable(),
        payments: z.lazy(() => InvoicePaymentSchema.array()),
        parent_estimate: z.lazy(() => EstimateExcerptSchema).nullable(),
        parent_invoice: z.lazy(() => InvoiceExcerptSchema).nullable(),
        child_invoice: z.lazy(() => InvoiceExcerptSchema).nullable(),
        child_invoices: z.lazy(() => InvoiceExcerptSchema.array()),
    };

    return z.union([
        createInvoiceSchemaFactory({
            ...baseDetailsSchema,
            is_prepayment_final: z.literal(true),
            prepayment_invoices: z.lazy(() => InvoiceExcerptSchema.array()),
        }),
        createInvoiceSchemaFactory({
            ...baseDetailsSchema,
            is_prepayment_final: z.literal(false),
        }),
    ]);
};

export const InvoiceDetailsSchema = createInvoiceDetailsSchemaFactory();

const InvoiceStatsSchema = z.strictObject({
    /** Nombre de factures présentant une anomalie avérée. */
    failures_count: z.number().nonnegative(),

    /**
     * Nombre de factures à traiter.
     * (présentant une anomalie avérée ou nécessitant une action)
     */
    issues_count: z.number().nonnegative(),
});

// ------------------------------------------------------
// -
// -    Types
// -
// ------------------------------------------------------

export type InvoiceExcerpt = SchemaInfer<typeof InvoiceExcerptSchema>;
export type Invoice = SchemaInfer<typeof InvoiceSchema>;
export type InvoiceDetails = SchemaInfer<typeof InvoiceDetailsSchema>;

export type InvoiceTax = SchemaInfer<typeof InvoiceTaxSchema>;
export type InvoicePayment = SchemaInfer<typeof InvoicePaymentSchema>;
export type InvoicePaymentTax = SchemaInfer<typeof InvoicePaymentTaxSchema>;
export type InvoicePaymentReportableAmount = SchemaInfer<typeof InvoicePaymentReportableAmountSchema>;

export type InvoiceReporting = SchemaInfer<typeof InvoiceReportingSchema>;
export type InvoiceReportingHistory = SchemaInfer<typeof InvoiceReportingHistorySchema>;

export type InvoiceStats = SchemaInfer<typeof InvoiceStatsSchema>;

//
// - Récupération
//

export type Filters = Nullable<{
    search?: string | string[],
    date?: Day | { operator: string, value: Day },
    dueDate?: Day | { operator: string, value: Day },
    status?: InvoiceStatus | InvoiceStatus[],
    amount?: number | { operator: string, value: number },
    withIssues?: boolean,
}>;

type GetAllParams = (
    & Filters
    & SortableParams
    & PaginationParams
);

//
// - Création
//

type BillingLineTaxData = {
    name?: string,
    value: Raw<Decimal>,
};

export type InvoiceCreateLine = {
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

export type InvoiceCreate = {
    buyer_id: number,
    lang?: string,
    due_date?: Raw<Day> | null,
    order_number?: string | null,
    lines: InvoiceCreateLine[],
    global_discount_rate: Raw<Decimal>,
    special_mentions?: string | null,
};

export type InvoicePaymentCreate = Nullable<{
    amount: string | Raw<Decimal>,
    method?: PaymentMethod | null,
    reference?: string | null,
}>;

// ------------------------------------------------------
// -
// -    Fonctions
// -
// ------------------------------------------------------

const all = async (params: GetAllParams = {}): Promise<PaginatedData<Invoice[]>> => {
    const response = await requester.get('/invoices', { params });
    return withPaginationEnvelope(InvoiceSchema).parse(response);
};

const stats = async (): Promise<InvoiceStats> => {
    const response = await requester.get('/invoices/stats');
    return InvoiceStatsSchema.parse(response);
};

const one = async (id: Invoice['id']): Promise<InvoiceDetails> => {
    const response = await requester.get(`/invoices/${id}`);
    return InvoiceDetailsSchema.parse(response);
};

const create = async (data: InvoiceCreate): Promise<InvoiceDetails> => {
    const response = await requester.post('/invoices', data);
    return InvoiceDetailsSchema.parse(response);
};

const finalize = async (id: Invoice['id']): Promise<InvoiceDetails> => {
    const response = await requester.put(`/invoices/${id}/finalize`);
    return InvoiceDetailsSchema.parse(response);
};

const cancel = async (id: Invoice['id']): Promise<InvoiceDetails> => {
    const response = await requester.post(`/invoices/${id}/cancel`);
    return InvoiceDetailsSchema.parse(response);
};

const updateStatus = async (id: Invoice['id'], status: InvoiceStatus): Promise<InvoiceDetails> => {
    const response = await requester.put(`/invoices/${id}/status`, { status });
    return InvoiceDetailsSchema.parse(response);
};

const addPayment = async (id: Invoice['id'], data: InvoicePaymentCreate): Promise<InvoicePayment> => {
    const response = await requester.post(`/invoices/${id}/payments`, data);
    return InvoicePaymentSchema.parse(response);
};

const report = async (id: Invoice['id'], manual: boolean = false): Promise<InvoiceDetails> => {
    const response = await requester.post(`/invoices/${id}/report`, undefined, {
        params: { ...(manual && { manual }) },
    });
    return InvoiceDetailsSchema.parse(response);
};

const reportPayment = async (
    id: Invoice['id'],
    paymentId: InvoicePayment['id'],
    manual: boolean = false,
): Promise<InvoiceDetails> => {
    const response = await requester.post(`/invoices/${id}/payments/${paymentId}/report`, undefined, {
        params: { ...(manual && { manual }) },
    });
    return InvoiceDetailsSchema.parse(response);
};

const markDelivered = async (id: Invoice['id']): Promise<InvoiceDetails> => {
    const response = await requester.put(`/invoices/${id}/mark-delivered`);
    return InvoiceDetailsSchema.parse(response);
};

const markManuallyHandled = async (id: Invoice['id']): Promise<InvoiceDetails> => {
    const response = await requester.put(`/invoices/${id}/mark-manually-handled`);
    return InvoiceDetailsSchema.parse(response);
};

const remove = async (id: Invoice['id']): Promise<void> => {
    await requester.delete(`/invoices/${id}`);
};

export default {
    all,
    stats,
    one,
    create,
    finalize,
    cancel,
    updateStatus,
    addPayment,
    report,
    reportPayment,
    markDelivered,
    markManuallyHandled,
    remove,
};
