import './index.scss';
import { defineComponent } from 'vue';
import config from '@/globals/config';
import formatAmount from '@/utils/formatAmount';
import TaxRegime from '@/utils/invoicing/tax-regime';
import ReportingMode from '@/utils/invoicing/reporting-mode';
import { isKnownReason } from '@/utils/invoicing/reporting-reason';
import Badge, { Type as BadgeType } from '@/themes/default/components/Badge';
import Button from '@/themes/default/components/Button';

import type { PropType } from 'vue';
import type Decimal from '@/utils/decimal';
import type Currency from '@/utils/currency';
import type {
    InvoiceDetails,
    InvoicePayment,
    InvoicePaymentTax,
    InvoicePaymentReportableAmount,
} from '@/stores/api/invoices';

type Props = {
    /** Le paiement dont on souhaite consulter le détail. */
    payment: InvoicePayment,

    /** La facture à laquelle le paiement est rattaché. */
    invoice: InvoiceDetails,

    /** Fonction appelée à la fermeture de la modale. */
    onClose?(): void,
};

/** Modale de détail d'un paiement / remboursement. */
const PaymentDetailsModal = defineComponent({
    name: 'PaymentDetailsModal',
    modal: {
        width: 560,
        dismissible: true,
    },
    props: {
        payment: {
            type: Object as PropType<Props['payment']>,
            required: true,
        },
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
    computed: {
        isRefundContext(): boolean {
            const { invoice } = this;
            return (
                invoice.is_credit_note ||
                invoice.total_with_taxes.isNegative()
            );
        },

        currency(): Currency {
            return this.invoice.currency;
        },

        isSimpleVatSystem(): boolean {
            return !!config.organization.country.hasSimpleVatSystem;
        },

        hasGlobalExemption(): boolean {
            return this.invoice.global_tax_regime !== null;
        },

        hasReporting(): boolean {
            const { payment } = this;
            return payment.has_reporting;
        },

        reportingMethod(): 'pending' | 'manual' | 'auto' {
            const { reporting } = this.payment;
            if (reporting === null) {
                return 'pending';
            }
            return reporting.mode === ReportingMode.MANUAL ? 'manual' : 'auto';
        },

        reportableAmount(): InvoicePaymentReportableAmount {
            return this.payment.amount_reportable;
        },

        hasBothDirections(): boolean {
            const { credit, debit } = this.reportableAmount;
            return !credit.isZero() && !debit.isZero();
        },

        unreportableAmount(): Decimal {
            const { reportableAmount, isRefundContext, payment: { amount } } = this;

            // - Les parts transmises portent le sens de la déclaration, le montant
            //   celui de l'encaissement : sur un remboursement, les deux s'opposent.
            return amount
                .minus(reportableAmount[!isRefundContext ? 'credit' : 'debit'])
                .plus(reportableAmount[!isRefundContext ? 'debit' : 'credit']);
        },

        breakdown(): InvoicePaymentTax[] | null {
            const { payment, isRefundContext } = this;
            const { taxes_breakdown: breakdown } = payment;
            if (breakdown === null || !isRefundContext) {
                return breakdown;
            }

            // - Sur un remboursement, la ventilation enregistrée est l'image de la
            //   facture : c'est son inverse qui est déclaré, et donc montré.
            return breakdown.map((tax: InvoicePaymentTax): InvoicePaymentTax => ({
                ...tax,
                amount: tax.amount.negated(),
                breakdown: {
                    service: {
                        base: tax.breakdown.service.base.negated(),
                        total: tax.breakdown.service.total.negated(),
                    },
                    goods: {
                        base: tax.breakdown.goods.base.negated(),
                        total: tax.breakdown.goods.total.negated(),
                    },
                },
            }));
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleClose() {
            this.$emit('close');
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        __(key: string, params?: Record<string, number | string>): string {
            key = !key.startsWith('global.')
                ? `modal.invoice-details.modals.payment-details.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params);
        },

        __k(key: string, params?: Record<string, number | string>): string {
            const kind = this.isRefundContext ? 'refund' : 'payment';
            return this.__(`${key}.${kind}`, params);
        },

        __s(key: string, params?: Record<string, number | string>): string {
            const systemSuffix = this.isSimpleVatSystem ? 'simple' : 'default';
            return this.__(`${key}.${systemSuffix}`, params);
        },

        __ks(key: string, params?: Record<string, number | string>): string {
            const systemSuffix = this.isSimpleVatSystem ? 'simple' : 'default';
            return this.__k(`${key}.${systemSuffix}`, params);
        },
    },
    render() {
        const { date, method, amount, reference, reporting } = this.payment;
        const {
            __,
            __k,
            __s,
            __ks,
            currency,
            breakdown,
            hasReporting,
            reportingMethod,
            hasGlobalExemption,
            reportableAmount,
            unreportableAmount,
            hasBothDirections,
            handleClose,
        } = this;

        const renderReportingBadge = (): JSX.Element | null => {
            if (!hasReporting) {
                return null;
            }

            return (
                <Badge
                    type={(() => {
                        if (reporting === null || reporting.failure !== null) {
                            return BadgeType.DANGER;
                        }
                        return reporting.mode === ReportingMode.MANUAL
                            ? BadgeType.INFO
                            : BadgeType.SUCCESS;
                    })()}
                    label={(() => {
                        if (reporting !== null && reporting.failure !== null) {
                            return __('reporting.statuses.failed');
                        }
                        if (reporting === null) {
                            return __('reporting.statuses.not-reported');
                        }
                        return reporting.mode === ReportingMode.MANUAL
                            ? __('reporting.statuses.reported-manually')
                            : __('reporting.statuses.reported');
                    })()}
                />
            );
        };

        const renderFailure = (): JSX.Element | null => {
            const failure = reporting?.failure ?? null;
            if (failure === null) {
                return null;
            }

            const reason = ((): string | null => {
                if (failure.reason === null) {
                    return null;
                }

                return isKnownReason(failure.reason)
                    ? __(`global.reporting-reasons.${failure.reason}`)
                    : __('global.reporting-reasons.@UNHANDLED_REASON', { code: failure.reason });
            })();

            return (
                <div class="PaymentDetailsModal__failure">
                    <h3 class="PaymentDetailsModal__failure__title">
                        {__(`reporting.failure.title.${failure.status}`, { date: failure.date.toReadable() })}
                    </h3>
                    <p class="PaymentDetailsModal__failure__outcome">
                        {__(`reporting.failure.outcomes.${failure.status}`)}
                    </p>
                    {reason !== null && (
                        <dl class="PaymentDetailsModal__failure__details">
                            <div class="PaymentDetailsModal__failure__details__item">
                                <dt class="PaymentDetailsModal__failure__details__item__label">
                                    {__('reporting.failure.reason')}
                                </dt>
                                <dd class="PaymentDetailsModal__failure__details__item__value">
                                    {reason}
                                </dd>
                            </div>
                        </dl>
                    )}
                </div>
            );
        };

        const renderTransmission = (): JSX.Element | null => {
            if (!hasReporting) {
                return null;
            }

            return (
                <div
                    class={[
                        'PaymentDetailsModal__transmission',
                        `PaymentDetailsModal__transmission--${reporting?.mode ?? 'pending'}`,
                    ]}
                >
                    <dl class="PaymentDetailsModal__transmission__shares">
                        <div
                            class={[
                                'PaymentDetailsModal__transmission__shares__item',
                                'PaymentDetailsModal__transmission__shares__item--reportable',
                            ]}
                        >
                            <dt class="PaymentDetailsModal__transmission__shares__item__label">
                                {__(`transmission.${reportingMethod}.share.included`)}
                            </dt>
                            <dd class="PaymentDetailsModal__transmission__shares__item__value">
                                {(() => {
                                    if (!hasBothDirections) {
                                        return formatAmount(
                                            (
                                                !reportableAmount.debit.isZero()
                                                    ? reportableAmount.debit.negated()
                                                    : reportableAmount.credit
                                            ),
                                            currency,
                                        );
                                    }

                                    return (
                                        <span class="PaymentDetailsModal__transmission__shares__item__value__directions">
                                            {(['credit', 'debit'] as const).map((direction) => (
                                                <span key={direction} class="PaymentDetailsModal__transmission__shares__item__value__directions__item">
                                                    <span class="PaymentDetailsModal__transmission__shares__item__value__directions__item__label">
                                                        {__('global.label-colon', { label: __(`transmission.share.${direction}`) })}
                                                    </span>
                                                    <span class="PaymentDetailsModal__transmission__shares__item__value__directions__item__amount">
                                                        {formatAmount(reportableAmount[direction], currency)}
                                                    </span>
                                                </span>
                                            ))}
                                        </span>
                                    );
                                })()}
                            </dd>
                        </div>
                        <div
                            class={[
                                'PaymentDetailsModal__transmission__shares__item',
                                'PaymentDetailsModal__transmission__shares__item--unreportable',
                            ]}
                        >
                            <dt class="PaymentDetailsModal__transmission__shares__item__label">
                                {__(`transmission.${reportingMethod}.share.excluded`)}
                            </dt>
                            <dd class="PaymentDetailsModal__transmission__shares__item__value">
                                {formatAmount(unreportableAmount, currency)}
                            </dd>
                        </div>
                    </dl>
                    <p class="PaymentDetailsModal__transmission__help">
                        {(
                            !hasGlobalExemption
                                ? __ks(`transmission.${reportingMethod}.help`)
                                : __k(`transmission.${reportingMethod}.help.exempted`)
                        )}
                    </p>
                </div>
            );
        };

        const renderBreakdown = (): JSX.Element | null => {
            if (breakdown === null || breakdown.length === 0) {
                return null;
            }

            return (
                <div class="PaymentDetailsModal__breakdown">
                    <table class="PaymentDetailsModal__breakdown__table">
                        <thead>
                            <tr class="PaymentDetailsModal__breakdown__header">
                                <th
                                    class={[
                                        'PaymentDetailsModal__breakdown__header__col',
                                        'PaymentDetailsModal__breakdown__header__col--designation',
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
                                        'PaymentDetailsModal__breakdown__header__col',
                                        'PaymentDetailsModal__breakdown__header__col--base',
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
                                            'PaymentDetailsModal__breakdown__header__col',
                                            'PaymentDetailsModal__breakdown__header__col--tax',
                                        ]}
                                    >
                                        {__s('breakdown.tax')}
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {breakdown.flatMap((line: InvoicePaymentTax): JSX.Element[] => {
                                const key = line.type !== TaxRegime.STANDARD
                                    ? `${line.type}:${line.reason.join(',')}`
                                    : line.rate.toString();

                                const baseAmount = line.breakdown.service.base
                                    .plus(line.breakdown.goods.base);

                                const taxAmount = line.breakdown.service.total
                                    .plus(line.breakdown.goods.total);

                                const rows: JSX.Element[] = [
                                    <tr key={key} class="PaymentDetailsModal__breakdown__row">
                                        <td
                                            class={[
                                                'PaymentDetailsModal__breakdown__row__col',
                                                'PaymentDetailsModal__breakdown__row__col--designation',
                                            ]}
                                        >
                                            {(() => {
                                                if (line.type === TaxRegime.STANDARD) {
                                                    return (
                                                        <span class="PaymentDetailsModal__breakdown__row__designation">
                                                            <span class="PaymentDetailsModal__breakdown__row__designation__label">
                                                                {__('breakdown.line', { rate: line.rate.toString() })}
                                                            </span>
                                                        </span>
                                                    );
                                                }

                                                return (
                                                    <span class="PaymentDetailsModal__breakdown__row__designation">
                                                        <span class="PaymentDetailsModal__breakdown__row__designation__label">
                                                            {__(`global.tax-regimes.${line.type}`)}
                                                        </span>
                                                        {line.reason.length > 0 && (
                                                            <span class="PaymentDetailsModal__breakdown__row__designation__details">
                                                                <span class="PaymentDetailsModal__breakdown__row__designation__details__text">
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
                                                'PaymentDetailsModal__breakdown__row__col',
                                                'PaymentDetailsModal__breakdown__row__col--base',
                                            ]}
                                        >
                                            {formatAmount(baseAmount, currency)}
                                        </td>
                                        {!hasGlobalExemption && (
                                            <td
                                                class={[
                                                    'PaymentDetailsModal__breakdown__row__col',
                                                    'PaymentDetailsModal__breakdown__row__col--tax',
                                                ]}
                                            >
                                                {formatAmount(taxAmount, currency)}
                                            </td>
                                        )}
                                    </tr>,
                                ];

                                (['service', 'goods'] as const).forEach((nature) => {
                                    rows.push(
                                        <tr
                                            key={`${key}-${nature}`}
                                            class={[
                                                'PaymentDetailsModal__breakdown__row',
                                                'PaymentDetailsModal__breakdown__row--detail',
                                            ]}
                                        >
                                            <td
                                                class={[
                                                    'PaymentDetailsModal__breakdown__row__col',
                                                    'PaymentDetailsModal__breakdown__row__col--designation',
                                                ]}
                                            >
                                                {__(`breakdown.detail.${nature}`)}
                                            </td>
                                            <td
                                                class={[
                                                    'PaymentDetailsModal__breakdown__row__col',
                                                    'PaymentDetailsModal__breakdown__row__col--base',
                                                ]}
                                            >
                                                {formatAmount(line.breakdown[nature].base, currency)}
                                            </td>
                                            {!hasGlobalExemption && (
                                                <td
                                                    class={[
                                                        'PaymentDetailsModal__breakdown__row__col',
                                                        'PaymentDetailsModal__breakdown__row__col--tax',
                                                    ]}
                                                >
                                                    {formatAmount(line.breakdown[nature].total, currency)}
                                                </td>
                                            )}
                                        </tr>,
                                    );
                                });

                                return rows;
                            })}
                        </tbody>
                    </table>
                </div>
            );
        };

        return (
            <div class="PaymentDetailsModal">
                <header class="PaymentDetailsModal__header">
                    <div class="PaymentDetailsModal__header__heading">
                        <h2 class="PaymentDetailsModal__header__heading__title">
                            {__k('title')}
                        </h2>
                        {renderReportingBadge()}
                    </div>
                    <Button
                        type="close"
                        class="PaymentDetailsModal__header__close-button"
                        onClick={handleClose}
                    />
                </header>
                <div class="PaymentDetailsModal__body">
                    <div class="PaymentDetailsModal__amount">
                        <span class="PaymentDetailsModal__amount__label">
                            {__k('amount')}
                        </span>
                        <span class="PaymentDetailsModal__amount__value">
                            {formatAmount(amount, currency)}
                        </span>
                    </div>
                    <dl class="PaymentDetailsModal__infos">
                        <div class="PaymentDetailsModal__infos__item">
                            <dt class="PaymentDetailsModal__infos__item__label">
                                {__('fields.date')}
                            </dt>
                            <dd class="PaymentDetailsModal__infos__item__value">
                                {date.toReadable()}
                            </dd>
                        </div>
                        {method !== null && (
                            <div class="PaymentDetailsModal__infos__item">
                                <dt class="PaymentDetailsModal__infos__item__label">
                                    {__('fields.method')}
                                </dt>
                                <dd class="PaymentDetailsModal__infos__item__value">
                                    {__(`global.payment-methods.${method}`)}
                                </dd>
                            </div>
                        )}
                        {reference !== null && (
                            <div class="PaymentDetailsModal__infos__item">
                                <dt class="PaymentDetailsModal__infos__item__label">
                                    {__('fields.reference')}
                                </dt>
                                <dd class="PaymentDetailsModal__infos__item__value">
                                    {reference}
                                </dd>
                            </div>
                        )}
                        {hasReporting && (
                            <div class="PaymentDetailsModal__infos__item">
                                <dt class="PaymentDetailsModal__infos__item__label">
                                    {__('fields.reporting-mode')}
                                </dt>
                                <dd
                                    class={[
                                        'PaymentDetailsModal__infos__item__value',
                                        { 'PaymentDetailsModal__infos__item__value--danger': reporting === null },
                                    ]}
                                >
                                    {(
                                        reporting !== null
                                            ? __(`reporting.modes.${reporting.mode}`)
                                            : __('reporting.modes.pending')
                                    )}
                                </dd>
                            </div>
                        )}
                    </dl>
                    {renderFailure()}
                    {renderTransmission()}
                </div>
                {renderBreakdown()}
            </div>
        );
    },
});

export default PaymentDetailsModal;
