import { z } from '@/utils/validation';
import VatExemptionCode from '@/utils/invoicing/vat-exemption-code';
import {
    WeightUnit,
    BillingMode,
    ReturnPolicy,
    InvoiceTransmissionMode,
} from './@enums';

export default z.strictObject({
    baseUrl: z.string(),
    version: z.string(),
    hasMonitoring: z.boolean(),
    hasSubscription: z.boolean(),
    isSslEnabled: z.boolean(),
    mainCountry: z.country(),
    returnPolicy: z.enum(ReturnPolicy),
    billingMode: z.enum(BillingMode),
    defaultLang: z.string(),
    auth: z.strictObject({
        cookie: z.string(),
        timeout: z.number().nullable(),
    }),
    features: z.strictObject({
        technicians: z.boolean(),
        eInvoicing: z.boolean(),
    }),
    estimates: z.strictObject({
        validityDays: z.number().positive(),
    }),
    invoices: z.strictObject({
        paymentTermDays: z.number().nonnegative(),
        transmissionMode: z.enum(InvoiceTransmissionMode),
    }),
    currency: z.currency(),
    organization: z.strictObject({
        name: z.string().nullable(),
        isAuthenticated: z.boolean(),
        isVatExempted: z.boolean(),
        vatExemptionCode: z.enum(VatExemptionCode).nullable(),
        vatExemptionReason: z.string().nullable(),
        country: z.country(),
    }),
    defaultPaginationLimit: z.number(),
    maxConcurrentFetches: z.number(),
    maxFileUploadSize: z.number(),
    maxFetchPeriod: z.number(),
    allowedFileTypes: z.string().array(),
    allowedImageTypes: z.string().array(),
    measurementUnits: z.strictObject({
        materials: z.strictObject({
            weight: z.enum(WeightUnit),
        }),
    }),
    colorSwatches: z.string().array().nullable(),
});
