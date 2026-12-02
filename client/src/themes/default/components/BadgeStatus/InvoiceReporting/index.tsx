import { defineComponent } from 'vue';
import ReportingMode from '@/utils/invoicing/reporting-mode';
import InvoiceReportingStatus from '@/utils/invoicing/reporting-status';
import Badge, { Type as BadgeType, Size } from '@/themes/default/components/Badge';

import type { PropType } from 'vue';
import type { InvoiceDetails } from '@/stores/api/invoices';

type Props = {
    /** La facture dont on représente le statut de transmission. */
    invoice: InvoiceDetails,

    /**
     * Le statut de transmission à représenter.
     *
     * Si non fourni, le statut courant de la facture sera utilisé.
     */
    reporting?: InvoiceReportingStatus,

    /** La taille du badge. */
    size?: Size | `${Size}`,
};

/** Un badge représentant le statut de transmission d'une facture. */
const BadgeStatusInvoiceReporting = defineComponent({
    name: 'BadgeStatusInvoiceReporting',
    props: {
        invoice: {
            type: Object as PropType<Props['invoice']>,
            required: true,
        },
        reporting: {
            type: String as PropType<Required<Props>['reporting']>,
            default: undefined,
        },
        size: {
            type: String as PropType<Required<Props>['size']>,
            default: Size.NORMAL,
        },
    },
    computed: {
        isManual(): boolean {
            if (this.reporting !== undefined) {
                return false;
            }

            // - Reporting déclaré transmis manuellement => Pas de suivi de statut.
            return this.invoice.reporting?.mode === ReportingMode.MANUAL;
        },

        status(): InvoiceReportingStatus | null {
            if (this.reporting !== undefined) {
                return this.reporting;
            }

            const { reporting } = this.invoice;
            if (reporting === null) {
                return null;
            }

            // - Seule la facturation électronique (e-invoicing) possède un suivi
            //   de statut précis, l'e-reporting ne fait que transmettre les données.
            if (reporting.mode !== ReportingMode.EINVOICING) {
                return InvoiceReportingStatus.SUBMITTED;
            }

            // - Facture transmise dont le statut n'est pas encore connu.
            return reporting.status;
        },
    },
    render() {
        const { $t: __, size, status, invoice, isManual } = this;

        return (
            <Badge
                size={size}
                label={(() => {
                    const scope = invoice.is_credit_note
                        ? 'credit-note-reporting-status'
                        : 'invoice-reporting-status';

                    // - Une facture transmise dont la plateforme
                    //   n'a encore rien renvoyé.
                    if (status === null) {
                        return invoice.reporting !== null
                            ? __(`${scope}.SENT`)
                            : __('unknown');
                    }

                    // - Transmission déclarée manuellement.
                    if (status === InvoiceReportingStatus.SUBMITTED && isManual) {
                        return __(`${scope}.SUBMITTED_MANUALLY`);
                    }

                    return __(`${scope}.${status}`);
                })()}
                type={(() => {
                    if (status === null) {
                        return invoice.reporting !== null
                            ? BadgeType.INFO
                            : BadgeType.DEFAULT;
                    }

                    const statusBadgeType = {
                        [InvoiceReportingStatus.SUBMITTED]: BadgeType.INFO,
                        [InvoiceReportingStatus.ISSUED]: BadgeType.INFO,
                        [InvoiceReportingStatus.RECEIVED]: BadgeType.INFO,
                        [InvoiceReportingStatus.MADE_AVAILABLE]: BadgeType.INFO,
                        [InvoiceReportingStatus.IN_HAND]: BadgeType.INFO,
                        [InvoiceReportingStatus.APPROVED]: BadgeType.SUCCESS,
                        [InvoiceReportingStatus.PARTIALLY_APPROVED]: BadgeType.WARNING,
                        [InvoiceReportingStatus.DISPUTED]: BadgeType.WARNING,
                        [InvoiceReportingStatus.SUSPENDED]: BadgeType.WARNING,
                        [InvoiceReportingStatus.COMPLETED]: BadgeType.INFO,
                        [InvoiceReportingStatus.REFUSED]: BadgeType.DANGER,
                        [InvoiceReportingStatus.PAYMENT_SENT]: BadgeType.SUCCESS,
                        [InvoiceReportingStatus.PAYMENT_RECEIVED]: BadgeType.SUCCESS,
                        [InvoiceReportingStatus.REJECTED]: BadgeType.DANGER,
                        [InvoiceReportingStatus.UNACCEPTABLE]: BadgeType.DANGER,
                        [InvoiceReportingStatus.CANCELLED]: BadgeType.DANGER,
                    } as const;
                    return statusBadgeType[status];
                })()}
            />
        );
    },
});

export { Size };
export default BadgeStatusInvoiceReporting;
