import './index.scss';
import Decimal, { RoundingMode } from '@/utils/decimal';
import config from '@/globals/config';
import { defineComponent } from 'vue';
import { RequestError } from '@/globals/requester';
import { ApiErrorCode } from '@/stores/api/@codes';
import apiInvoices from '@/stores/api/invoices';
import formatAmount from '@/utils/formatAmount';
import TaxRegime from '@/utils/invoicing/tax-regime';
import PaymentMethod from '@/utils/invoicing/payment-method';
import ReportingMode from '@/utils/invoicing/reporting-mode';
import Button from '@/themes/default/components/Button';
import FormField from '@/themes/default/components/FormField';
import Alert, { Type as AlertType } from '@/themes/default/components/Alert';
import { VerticalFormKey } from '@/themes/default/components/@constants';
import { computeTaxesBreakdown } from './_utils';

import type { PropType } from 'vue';
import type Currency from '@/utils/currency';
import type { Options } from '@/themes/default/components/Select';
import type {
    PaymentTaxesBreakdown,
    PaymentTaxesBreakdownLine,
} from './_utils';
import type {
    InvoiceDetails,
    InvoicePayment,
    InvoicePaymentCreate,
} from '@/stores/api/invoices';

type Props = {
    /** La facture pour laquelle on souhaite ajouter un paiement. */
    invoice: InvoiceDetails,

    /**
     * Fonction appelée à la fermeture de la modale.
     *
     * @param payment - Le paiement créé si l'utilisateur a
     *                  été au bout de la création.
     */
    onClose?(payment?: InvoicePayment): void,
};

type EditData = (
    & Omit<Required<InvoicePaymentCreate>, 'amount'>
    & { amount: string | null }
);

type Data = {
    data: EditData,
    isSaving: boolean,
    validationErrors: Record<string, string> | null,
};

/** Modale d'ajout de paiement / remboursement pour une facture. */
const AddPaymentModal = defineComponent({
    name: 'AddPaymentModal',
    modal: {
        width: 520,
        dismissible: false,
    },
    provide: {
        [VerticalFormKey as symbol]: true,
    },
    props: {
        invoice: {
            type: Object as PropType<Props['invoice']>,
            required: true,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onClose: {
            type: Function as PropType<Props['onClose']>,
            default: undefined,
        },
    },
    emits: ['close'],
    data(): Data {
        const { invoice } = this;
        const remaining = (() => {
            const totalPaid = invoice.payments.reduce(
                (total: Decimal, payment: InvoicePayment) => (
                    total.plus(payment.amount)
                ),
                Decimal.zero(),
            );
            return Decimal.max(0, invoice.total_with_taxes.abs().minus(totalPaid));
        })();

        return {
            data: {
                amount: (
                    remaining.isGreaterThan(0)
                        ? remaining.toString()
                        : null
                ),
                method: null,
                reference: null,
            },
            isSaving: false,
            validationErrors: null,
        };
    },
    computed: {
        isRefundContext(): boolean {
            const { invoice } = this;
            return (
                invoice.is_credit_note ||
                invoice.total_with_taxes.isNegative()
            );
        },

        willNeedReporting(): boolean {
            return this.invoice.has_payment_reporting;
        },

        isInvoiceManuallyReported(): boolean {
            const { invoice } = this;
            return (
                invoice.has_reporting &&
                invoice.reporting?.mode === ReportingMode.MANUAL
            );
        },

        willMissReportingEnrollment(): boolean {
            const { invoice } = this;
            if (this.isInvoiceManuallyReported) {
                return false;
            }
            return invoice.has_reporting && !config.hasSubscription;
        },

        willAwaitIdentityVerification(): boolean {
            const { invoice } = this;
            if (this.isInvoiceManuallyReported || !config.hasSubscription) {
                return false;
            }

            // - Tant que l'identité de l'organisation n'est pas vérifiée, Loxya ne
            //   peut rien transmettre en son nom : le paiement restera en attente.
            return invoice.has_reporting && !config.organization.isAuthenticated;
        },

        isSimpleVatSystem(): boolean {
            return !!config.organization.country.hasSimpleVatSystem;
        },

        hasGlobalExemption(): boolean {
            return this.invoice.global_tax_regime !== null;
        },

        showNatureBreakdown(): boolean {
            const {
                total_taxes: totalTaxes,
                global_tax_breakdown: globalTaxBreakdown,
            } = this.invoice;

            // - Si il y a un régime global, on affiche la ventilation
            //   par nature que si on n'a pas que des services.
            if (globalTaxBreakdown !== null) {
                const goodsTotal = (
                    globalTaxBreakdown.goods.base
                        .plus(globalTaxBreakdown.goods.total)
                );
                return !goodsTotal.isZero();
            }

            // - Sinon, même chose mais si on a au moins une
            //   ligne qui n'a pas que des services.
            return (totalTaxes ?? []).some((tax) => {
                if (!('breakdown' in tax)) {
                    return false;
                }

                const lineGoodsTotal = (
                    tax.breakdown.goods.base
                        .plus(tax.breakdown.goods.total)
                );
                return !lineGoodsTotal.isZero();
            });
        },

        currency(): Currency {
            return this.invoice.currency;
        },

        methodOptions(): Options<PaymentMethod> {
            const { __ } = this;

            return Object
                .values(PaymentMethod)
                .map((value: PaymentMethod) => {
                    const label = __(`global.payment-methods.${value}`);
                    return { label, value };
                });
        },

        totalPaid(): Decimal {
            return this.invoice.payments.reduce(
                (total: Decimal, payment: InvoicePayment) => (
                    total.plus(payment.amount)
                ),
                Decimal.zero(),
            );
        },

        remainingAmount(): Decimal {
            const { invoice, totalPaid } = this;
            const remaining = invoice.total_with_taxes.abs().minus(totalPaid);
            return Decimal.max(0, remaining);
        },

        currentAmount(): Decimal | null {
            let rawValue = (this.data.amount ?? '');
            rawValue = rawValue.trim().replaceAll(',', '.');
            rawValue = rawValue.endsWith('.') ? `${rawValue}0` : rawValue;

            if (rawValue === '' || rawValue === '-' || !/^-?\d+(?:\.\d+)?$/.test(rawValue)) {
                return null;
            }

            const value = Decimal.of(rawValue);
            return value.isZero() ? null : value;
        },

        breakdown(): PaymentTaxesBreakdown | null {
            if (this.currentAmount === null) {
                return null;
            }
            return computeTaxesBreakdown(this.invoice, this.currentAmount);
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleSubmit(e: SubmitEvent) {
            e?.preventDefault();

            this.save();
        },

        handleSave() {
            this.save();
        },

        handleClose() {
            this.$emit('close', undefined);
        },

        handleInputAmount(rawValue: string) {
            let value: string;
            value = rawValue.trim().replaceAll(',', '.');
            value = value.endsWith('.') ? `${value}0` : value;

            const isValidNumber = /^-?\d+(?:\.\d+)?$/.test(value);
            if (value !== '' && value !== '-' && !isValidNumber) {
                this.data.amount = null;
                return;
            }

            // - Si l'entrée n'est pas (encore) un nombre valide, on ne fait rien.
            //   (l'événement `onChange` se chargera de remettre le champ en ordre
            //    si jamais le blur est atteint sans correction de l'entrée)
            if (!isValidNumber) {
                this.data.amount = rawValue;
                return;
            }

            const min = this.totalPaid.negated();
            const max = this.remainingAmount;

            const normalizedValue = Decimal.of(value);
            const boundedValue = Decimal.min(Decimal.max(normalizedValue, min), max)
                .toScale(2, RoundingMode.HALF_UP)
                .toString();

            this.data.amount = !normalizedValue.isEqualTo(boundedValue)
                ? boundedValue
                : rawValue;
        },

        handleChangeAmount(rawValue: string) {
            rawValue = rawValue.trim().replaceAll(',', '.');
            rawValue = rawValue.endsWith('.') ? `${rawValue}0` : rawValue;

            if (rawValue === '' || rawValue === '-' || !/^-?\d+(?:\.\d+)?$/.test(rawValue)) {
                this.data.amount = null;
                return;
            }

            const min = this.totalPaid.negated();
            const max = this.remainingAmount;

            this.data.amount = Decimal.min(Decimal.max(rawValue, min), max)
                .toScale(2, RoundingMode.HALF_UP)
                .toString();
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        async save() {
            if (this.isSaving) {
                return;
            }
            this.isSaving = true;
            const { __, __k, invoice, data } = this;

            try {
                const payment = await apiInvoices.addPayment(invoice.id, data);

                this.validationErrors = null;
                this.$toasted.success(__k('created'));
                this.$emit('close', payment);
            } catch (error) {
                this.isSaving = false;

                if (error instanceof RequestError && error.code === ApiErrorCode.VALIDATION_FAILED) {
                    this.validationErrors = { ...error.details };
                    return;
                }

                // eslint-disable-next-line no-console
                console.error(`Error occurred while saving the payment`, error);
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            }
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `modal.invoice-details.modals.add-payment.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },

        __k(key: string, params?: Record<string, number | string>, count?: number): string {
            const kind = this.isRefundContext ? 'refund' : 'payment';
            return this.__(`${key}.${kind}`, params, count);
        },

        __s(key: string, params?: Record<string, number | string>, count?: number): string {
            const systemSuffix = this.isSimpleVatSystem ? 'simple' : 'default';
            return this.__(`${key}.${systemSuffix}`, params, count);
        },
    },
    render() {
        const {
            __,
            __k,
            __s,
            data,
            invoice,
            currency,
            isSaving,
            breakdown,
            methodOptions,
            willNeedReporting,
            hasGlobalExemption,
            showNatureBreakdown,
            isInvoiceManuallyReported,
            willMissReportingEnrollment,
            willAwaitIdentityVerification,
            validationErrors,
            handleSave,
            handleClose,
            handleSubmit,
            handleInputAmount,
            handleChangeAmount,
        } = this;

        const renderNotices = (): JSX.Element | null => {
            // - Si la facture est reportée manuellement, le paiement le
            //   sera aussi, même si un abonnement est actif.
            if (willNeedReporting && isInvoiceManuallyReported) {
                return (
                    <Alert type={AlertType.INFO} class="AddPaymentModal__notice">
                        {(() => {
                            const _variant = invoice.is_credit_note ? 'credit-note' : 'invoice';
                            return __k(`manual-transmission-notice.${_variant}`);
                        })()}
                    </Alert>
                );
            }

            // - S'il devrait y avoir un reporting mais qu'on n'a pas d'abonnement
            //   actif, le paiement sera marqué comme reporté manuellement.
            if (willNeedReporting && willMissReportingEnrollment) {
                return (
                    <Alert type={AlertType.WARNING} class="AddPaymentModal__notice">
                        {__k('no-subscription-notice')}
                    </Alert>
                );
            }

            // - Et si l'identité de l'organisation n'est pas encore vérifiée, le
            //   paiement attendra qu'elle le soit pour être transmis.
            if (willNeedReporting && willAwaitIdentityVerification) {
                return (
                    <Alert type={AlertType.WARNING} class="AddPaymentModal__notice">
                        {__k('unverified-identity-notice')}
                    </Alert>
                );
            }

            return null;
        };

        const renderBreakdown = (): JSX.Element | null => {
            if (breakdown === null || breakdown.length === 0) {
                return null;
            }

            return (
                <section class="AddPaymentModal__amount__breakdown">
                    <table class="AddPaymentModal__amount__breakdown__table">
                        <thead>
                            <tr class="AddPaymentModal__amount__breakdown__header">
                                <th
                                    class={[
                                        'AddPaymentModal__amount__breakdown__header__col',
                                        'AddPaymentModal__amount__breakdown__header__col--designation',
                                    ]}
                                >
                                    {(
                                        !hasGlobalExemption
                                            ? __s('breakdown.title')
                                            : __('breakdown.title.exempted')
                                    )}
                                </th>
                                <th
                                    class={[
                                        'AddPaymentModal__amount__breakdown__header__col',
                                        'AddPaymentModal__amount__breakdown__header__col--base',
                                    ]}
                                >
                                    {(
                                        !hasGlobalExemption
                                            ? __s('breakdown.base')
                                            : __('breakdown.base.exempted')
                                    )}
                                </th>
                                {!hasGlobalExemption && (
                                    <th
                                        class={[
                                            'AddPaymentModal__amount__breakdown__header__col',
                                            'AddPaymentModal__amount__breakdown__header__col--tax',
                                        ]}
                                    >
                                        {__s('breakdown.tax')}
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {breakdown.flatMap((line: PaymentTaxesBreakdownLine): JSX.Element[] => {
                                const key = line.type !== TaxRegime.STANDARD
                                    ? `${line.type}:${line.reason.join(',')}`
                                    : line.rate.toString();

                                const baseAmount = line.breakdown.service.base
                                    .plus(line.breakdown.goods.base);

                                const taxAmount = line.breakdown.service.total
                                    .plus(line.breakdown.goods.total);

                                const rows: JSX.Element[] = [
                                    <tr key={key} class="AddPaymentModal__amount__breakdown__row">
                                        <td
                                            class={[
                                                'AddPaymentModal__amount__breakdown__row__col',
                                                'AddPaymentModal__amount__breakdown__row__col--designation',
                                            ]}
                                        >
                                            {(() => {
                                                if (line.type === TaxRegime.STANDARD) {
                                                    return (
                                                        <span class="AddPaymentModal__amount__breakdown__row__designation">
                                                            <span class="AddPaymentModal__amount__breakdown__row__designation__label">
                                                                {__('breakdown.line', { rate: line.rate.toString() })}
                                                            </span>
                                                        </span>
                                                    );
                                                }

                                                return (
                                                    <span class="AddPaymentModal__amount__breakdown__row__designation">
                                                        <span class="AddPaymentModal__amount__breakdown__row__designation__label">
                                                            {__(`global.tax-regimes.${line.type}`)}
                                                        </span>
                                                        {line.reason.length > 0 && (
                                                            <span class="AddPaymentModal__amount__breakdown__row__designation__details">
                                                                <span class="AddPaymentModal__amount__breakdown__row__designation__details__text">
                                                                    {line.reason.map((code) => __(`global.vat-exemptions.${code}.excerpt`)).join(', ')}
                                                                </span>
                                                            </span>
                                                        )}
                                                    </span>
                                                );
                                            })()}
                                        </td>
                                        <td
                                            class={[
                                                'AddPaymentModal__amount__breakdown__row__col',
                                                'AddPaymentModal__amount__breakdown__row__col--base',
                                            ]}
                                        >
                                            {formatAmount(baseAmount, currency)}
                                        </td>
                                        {!hasGlobalExemption && (
                                            <td
                                                class={[
                                                    'AddPaymentModal__amount__breakdown__row__col',
                                                    'AddPaymentModal__amount__breakdown__row__col--tax',
                                                ]}
                                            >
                                                {formatAmount(taxAmount, currency)}
                                            </td>
                                        )}
                                    </tr>,
                                ];

                                if (showNatureBreakdown) {
                                    (['service', 'goods'] as const).forEach((nature) => {
                                        rows.push(
                                            <tr
                                                key={`${key}-${nature}`}
                                                class={[
                                                    'AddPaymentModal__amount__breakdown__row',
                                                    'AddPaymentModal__amount__breakdown__row--detail',
                                                ]}
                                            >
                                                <td
                                                    class={[
                                                        'AddPaymentModal__amount__breakdown__row__col',
                                                        'AddPaymentModal__amount__breakdown__row__col--designation',
                                                    ]}
                                                >
                                                    {__(`breakdown.detail.${nature}`)}
                                                </td>
                                                <td
                                                    class={[
                                                        'AddPaymentModal__amount__breakdown__row__col',
                                                        'AddPaymentModal__amount__breakdown__row__col--base',
                                                    ]}
                                                >
                                                    {formatAmount(line.breakdown[nature].base, currency)}
                                                </td>
                                                {!hasGlobalExemption && (
                                                    <td
                                                        class={[
                                                            'AddPaymentModal__amount__breakdown__row__col',
                                                            'AddPaymentModal__amount__breakdown__row__col--tax',
                                                        ]}
                                                    >
                                                        {formatAmount(line.breakdown[nature].total, currency)}
                                                    </td>
                                                )}
                                            </tr>,
                                        );
                                    });
                                }

                                return rows;
                            })}
                        </tbody>
                    </table>
                </section>
            );
        };

        return (
            <div class="AddPaymentModal">
                <header class="AddPaymentModal__header">
                    <h2 class="AddPaymentModal__header__title">
                        {__k('title', { number: invoice.number! })}
                    </h2>
                    <Button
                        type="close"
                        class="AddPaymentModal__header__close-button"
                        onClick={handleClose}
                    />
                </header>
                <div class="AddPaymentModal__body">
                    {renderNotices()}
                    <form class="AddPaymentModal__form" onSubmit={handleSubmit}>
                        <div class="AddPaymentModal__amount">
                            <FormField
                                type="text"
                                label={__(`fields.amount.${hasGlobalExemption ? 'exempted' : 'default'}`)}
                                class="AddPaymentModal__amount__value"
                                value={data.amount}
                                addon={currency.symbol}
                                error={validationErrors?.amount}
                                onInput={handleInputAmount}
                                onChange={handleChangeAmount}
                                required
                            />
                            {renderBreakdown()}
                        </div>
                        <FormField
                            type="select"
                            label={__('fields.method')}
                            value={data.method}
                            options={methodOptions}
                            error={validationErrors?.method}
                            onChange={(value: PaymentMethod | null) => {
                                data.method = value;
                            }}
                        />
                        <FormField
                            label={__('fields.reference.label')}
                            placeholder={__('fields.reference.placeholder')}
                            value={data.reference}
                            error={validationErrors?.reference}
                            onInput={(value: string) => {
                                data.reference = value;
                            }}
                        />
                    </form>
                </div>
                <div class="AddPaymentModal__footer">
                    <Button type="primary" onClick={handleSave} loading={isSaving}>
                        {isSaving ? __('global.saving') : __k(`action`)}
                    </Button>
                    <Button onClick={handleClose}>
                        {__('global.cancel')}
                    </Button>
                </div>
            </div>
        );
    },
});

export default AddPaymentModal;
