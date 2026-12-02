import './index.scss';
import { defineComponent } from 'vue';
import Level, { fromReportingStatus } from './@enums/level';
import ReportingMode from '@/utils/invoicing/reporting-mode';
import { isMessageAllowed } from '@/utils/invoicing/reporting-status';
import { isKnownReason, isMessageExpected } from '@/utils/invoicing/reporting-reason';
import RelativeTime from '@/themes/default/components/RelativeTime';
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
    date: DateTime | null,
    label: string,
    level: Level,
    reason: string | null,
    comment: string | null,
};

type Props = {
    /** La facture dont on présente l'avancement de la transmission électronique. */
    invoice: InvoiceDetails,

    /** Fonction appelée lorsque l'utilisateur demande à voir tout le suivi. */
    onShowHistory?(): void,
};

/** Aperçu des dernières étapes de la transmission électronique d'une facture. */
const InvoiceDetailsReportingPreview = defineComponent({
    name: 'InvoiceDetailsReportingPreview',
    props: {
        invoice: {
            type: Object as PropType<Props['invoice']>,
            required: true,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onShowHistory: {
            type: Function as PropType<Props['onShowHistory']>,
            default: undefined,
        },
    },
    emits: ['showHistory'],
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

        hasHistory(): boolean {
            return this.history.length > 0;
        },

        steps(): Step[] {
            const { __, __t, invoice, reporting, history } = this;
            const ___ = (_status: string): string => (
                invoice.is_credit_note
                    ? __(`global.credit-note-reporting-status.${_status}`)
                    : __(`global.invoice-reporting-status.${_status}`)
            );

            // - Facture pas (encore) transmise.
            if (reporting === null) {
                return [{
                    date: null,
                    label: __t('states.not-transmitted'),
                    level: invoice.is_cancelled ? Level.DEFAULT : Level.DANGER,
                    reason: null,
                    comment: null,
                }];
            }

            // - Si on a un historique, on affiche les deux dernières étapes, la plus récente en tête.
            if (history.length > 0) {
                return history.slice(0, 2).map((entry: InvoiceReportingHistory): Step => {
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
                        level: fromReportingStatus(entry.status),
                        reason,
                        comment,
                    };
                });
            }

            // - Sinon on affiche le statut de la transmission elle-même.
            return [{
                date: reporting.created_at,
                label: ((): string => {
                    switch (reporting.mode) {
                        case ReportingMode.EREPORTING: {
                            return __t('states.declared');
                        }
                        case ReportingMode.MANUAL: {
                            return ___('SUBMITTED_MANUALLY');
                        }
                        default: {
                            return ___('SENT');
                        }
                    }
                })(),
                level: Level.INFO,
                reason: null,
                comment: null,
            }];
        },

        previousCount(): number {
            return Math.max(this.history.length - this.steps.length, 0);
        },

        level(): Level | null {
            if (this.steps.length === 0) {
                return null;
            }
            return this.steps[0].level;
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleShowHistory() {
            if (!this.hasHistory) {
                return;
            }
            this.$emit('showHistory');
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `modal.invoice-details.reporting.preview.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },

        __t(key: string, params?: Record<string, number | string>): string {
            const documentType = this.invoice.is_credit_note ? 'credit-note' : 'invoice';
            return this.__(`${key}.${documentType}`, params);
        },
    },
    render() {
        const {
            __,
            level,
            steps,
            hasHistory,
            previousCount,
            handleShowHistory,
        } = this;

        if (steps.length === 0) {
            return null;
        }

        const className = [
            'InvoiceDetailsReportingPreview',
            `InvoiceDetailsReportingPreview--${level!}`,
        ];

        return (
            <div class={className}>
                <ol class="InvoiceDetailsReportingPreview__steps">
                    {steps.map((step: Step, index: number) => {
                        const isCurrent = index === 0;
                        const isIssue = [Level.WARNING, Level.DANGER].includes(step.level);

                        return (
                            <li
                                key={index}
                                class={[
                                    'InvoiceDetailsReportingPreview__steps__item',
                                    {
                                        'InvoiceDetailsReportingPreview__steps__item--current': isCurrent,
                                        'InvoiceDetailsReportingPreview__steps__item--issue': isIssue,
                                    },
                                ]}
                            >
                                <span class="InvoiceDetailsReportingPreview__steps__item__marker">
                                    {isCurrent && isIssue && (
                                        <Icon
                                            name="exclamation"
                                            class="InvoiceDetailsReportingPreview__steps__item__marker__icon"
                                        />
                                    )}
                                </span>
                                <div class="InvoiceDetailsReportingPreview__steps__item__content">
                                    <div class="InvoiceDetailsReportingPreview__steps__item__heading">
                                        <span class="InvoiceDetailsReportingPreview__steps__item__label">
                                            {step.label}
                                        </span>
                                        {step.date !== null && (
                                            <span class="InvoiceDetailsReportingPreview__steps__item__date">
                                                <RelativeTime date={step.date} />
                                            </span>
                                        )}
                                    </div>
                                    {isCurrent && step.reason !== null && (
                                        <p class="InvoiceDetailsReportingPreview__steps__item__reason">
                                            {step.reason}
                                        </p>
                                    )}
                                    {isCurrent && step.comment !== null && (
                                        <p class="InvoiceDetailsReportingPreview__steps__item__comment">
                                            {step.comment}
                                        </p>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ol>
                {hasHistory && (
                    <div class="InvoiceDetailsReportingPreview__footer">
                        {previousCount > 0 && (
                            <span class="InvoiceDetailsReportingPreview__footer__count">
                                {__('previous-steps', { count: previousCount }, previousCount)}
                            </span>
                        )}
                        <Button
                            type="transparent"
                            class="InvoiceDetailsReportingPreview__footer__link"
                            icon={{ name: 'chevron-right', position: 'after' }}
                            onClick={handleShowHistory}
                        >
                            {__('show-history')}
                        </Button>
                    </div>
                )}
            </div>
        );
    },
});

export default InvoiceDetailsReportingPreview;
