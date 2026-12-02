import './index.scss';
import { defineComponent } from 'vue';
import { DateTimeReadableFormat } from '@/utils/datetime';
import Level, { fromReportingStatus } from './@enums/level';
import ReportingMode from '@/utils/invoicing/reporting-mode';
import { isMessageAllowed } from '@/utils/invoicing/reporting-status';
import { isKnownReason, isMessageExpected } from '@/utils/invoicing/reporting-reason';
import ReportingStatusBadge from '@/themes/default/components/BadgeStatus/InvoiceReporting';
import Button from '@/themes/default/components/Button';
import Icon from '@/themes/default/components/Icon';

import type { PropType } from 'vue';
import type DateTime from '@/utils/datetime';
import type {
    InvoiceDetails,
    InvoiceReporting,
    InvoiceReportingHistory,
} from '@/stores/api/invoices';

type Step = {
    date: DateTime,
    label: string,
    description: string,
    level: Level,
    reason: string | null,
    comment: string | null,
};

type Props = {
    /** La facture dont on suit la transmission électronique (e-invoicing). */
    invoice: InvoiceDetails,

    /** Fonction appelée à la fermeture de la modale. */
    onClose?(): void,
};

/** Modale de suivi de la transmission électronique (e-invoicing) d'une facture. */
const InvoiceReportingModal = defineComponent({
    name: 'InvoiceReportingModal',
    modal: {
        width: 560,
        dismissible: true,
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
    computed: {
        reporting(): InvoiceReporting | null {
            return this.invoice.reporting;
        },

        history(): InvoiceReportingHistory[] {
            const { reporting } = this;

            // - Seul l'e-invoicing suit un cycle de statuts.
            if (reporting?.mode !== ReportingMode.EINVOICING) {
                return [];
            }

            return reporting.history;
        },

        steps(): Step[] {
            const { __, __t, invoice, history } = this;
            const ___ = (_status: string): string => (
                invoice.is_credit_note
                    ? __(`global.credit-note-reporting-status.${_status}`)
                    : __(`global.invoice-reporting-status.${_status}`)
            );

            return history.map((entry: InvoiceReportingHistory): Step => {
                // - Le commentaire du client, sur une étape qu'il motive lui-même.
                const comment = isMessageAllowed(entry.status) ? entry.message : null;

                // - La raison (si elle apporte quelque chose).
                const reason = ((): string | null => {
                    if (entry.reason === null) {
                        return null;
                    }

                    // - Dans le cas ou un commentaire client est attendu et
                    //   qu'il est spécifié, on affiche pas la raison (e.g. "Autre").
                    if (isMessageExpected(entry.reason) && comment !== null) {
                        return null;
                    }

                    return !isKnownReason(entry.reason)
                        ? __('global.reporting-reasons.@UNHANDLED_REASON', { code: entry.reason })
                        : __(`global.reporting-reasons.${entry.reason}`);
                })();

                return {
                    date: entry.date,
                    label: ___(entry.status),
                    description: __t(`steps.${entry.status}`),
                    level: fromReportingStatus(entry.status),
                    reason,
                    comment,
                };
            });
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
                ? `modal.invoice-details.modals.invoice-reporting.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params);
        },

        __t(key: string, params?: Record<string, number | string>): string {
            const documentType = this.invoice.is_credit_note ? 'credit-note' : 'invoice';
            return this.__(`${key}.${documentType}`, params);
        },
    },
    render() {
        const {
            __,
            __t,
            steps,
            invoice,
            handleClose,
        } = this;

        return (
            <div class="InvoiceReportingModal">
                <header class="InvoiceReportingModal__header">
                    <div class="InvoiceReportingModal__header__heading">
                        <div class="InvoiceReportingModal__header__heading__main">
                            <h2 class="InvoiceReportingModal__header__heading__title">
                                {__('title')}
                            </h2>
                            <ReportingStatusBadge invoice={invoice} />
                        </div>
                        {invoice.number !== undefined && (
                            <p class="InvoiceReportingModal__header__heading__subtitle">
                                {__t('subtitle', { number: invoice.number })}
                            </p>
                        )}
                    </div>
                    <Button
                        type="close"
                        class="InvoiceReportingModal__header__close-button"
                        onClick={handleClose}
                    />
                </header>
                <div class="InvoiceReportingModal__body">
                    {(() => {
                        if (steps.length <= 0) {
                            return (
                                <p class="InvoiceReportingModal__empty">
                                    {__('empty')}
                                </p>
                            );
                        }

                        return (
                            <ol class="InvoiceReportingModal__timeline">
                                {steps.map((step: Step, index: number) => {
                                    const isCurrent = index === 0;
                                    const isIssue = [Level.WARNING, Level.DANGER].includes(step.level);

                                    return (
                                        <li
                                            key={index}
                                            class={[
                                                'InvoiceReportingModal__timeline__step',
                                                `InvoiceReportingModal__timeline__step--${step.level}`,
                                                {
                                                    'InvoiceReportingModal__timeline__step--current': isCurrent,
                                                    'InvoiceReportingModal__timeline__step--issue': isIssue,
                                                },
                                            ]}
                                        >
                                            <span class="InvoiceReportingModal__timeline__step__marker">
                                                {isCurrent && isIssue && (
                                                    <Icon
                                                        name="exclamation"
                                                        class="InvoiceReportingModal__timeline__step__marker__icon"
                                                    />
                                                )}
                                            </span>
                                            <div class="InvoiceReportingModal__timeline__step__content">
                                                <div class="InvoiceReportingModal__timeline__step__heading">
                                                    <span class="InvoiceReportingModal__timeline__step__label">
                                                        {step.label}
                                                    </span>
                                                    <span class="InvoiceReportingModal__timeline__step__date">
                                                        {step.date.toReadable(DateTimeReadableFormat.SHORT)}
                                                    </span>
                                                </div>
                                                <p class="InvoiceReportingModal__timeline__step__description">
                                                    {step.description}
                                                </p>
                                                {(step.reason !== null || step.comment !== null) && (
                                                    <dl class="InvoiceReportingModal__timeline__step__reason">
                                                        {step.reason !== null && (
                                                            <div class="InvoiceReportingModal__timeline__step__reason__item">
                                                                <dt class="InvoiceReportingModal__timeline__step__reason__item__label">
                                                                    {__('reason')}
                                                                </dt>
                                                                <dd class="InvoiceReportingModal__timeline__step__reason__item__value">
                                                                    {step.reason}
                                                                </dd>
                                                            </div>
                                                        )}
                                                        {step.comment !== null && (
                                                            <div class="InvoiceReportingModal__timeline__step__reason__item">
                                                                <dt class="InvoiceReportingModal__timeline__step__reason__item__label">
                                                                    {__('comment')}
                                                                </dt>
                                                                <dd class="InvoiceReportingModal__timeline__step__reason__item__value">
                                                                    {step.comment}
                                                                </dd>
                                                            </div>
                                                        )}
                                                    </dl>
                                                )}
                                            </div>
                                        </li>
                                    );
                                })}
                            </ol>
                        );
                    })()}
                </div>
            </div>
        );
    },
});

export default InvoiceReportingModal;
