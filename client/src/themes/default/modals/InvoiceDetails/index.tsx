import './index.scss';
import Decimal from '@/utils/decimal';
import config from '@/globals/config';
import DateTime from '@/utils/datetime';
import { confirm } from '@/utils/alert';
import isTruthy from '@/utils/isTruthy';
import { Group } from '@/stores/api/groups';
import { defineComponent, markRaw } from 'vue';
import formatAmount from '@/utils/formatAmount';
import TaxRegime from '@/utils/invoicing/tax-regime';
import { RequestError } from '@/globals/requester';
import { ApiErrorCode } from '@/stores/api/@codes';
import ReportingMode from '@/utils/invoicing/reporting-mode';
import BillingFormat from '@/stores/api/@enums/billing-format';
import ReportingChannel from '@/utils/invoicing/reporting-channel';
import apiInvoices, { InvoiceStatus } from '@/stores/api/invoices';
import CriticalError from '@/themes/default/components/CriticalError';
import InvoiceReportingStatus from '@/utils/invoicing/reporting-status';
import StatusBadge from '@/themes/default/components/BadgeStatus/Invoice';
import EstimateStatusBadge from '@/themes/default/components/BadgeStatus/Estimate';
import PaymentFailureStatus from '@/utils/invoicing/payment-failure-status';
import InvoiceTransmissionMode from '@/globals/config/@enums/invoice-transmission-mode';
import BadgeSelect, { Type as BadgeType } from '@/themes/default/components/BadgeSelect';
import Alert, { Type as AlertType } from '@/themes/default/components/Alert';
import ButtonDropdown from '@/themes/default/components/ButtonDropdown';
import ReportingPreview from './components/ReportingPreview';
import Dropdown from '@/themes/default/components/Dropdown';
import Loading from '@/themes/default/components/Loading';
import Button from '@/themes/default/components/Button';
import Badge from '@/themes/default/components/Badge';
import Pdf from '@/themes/default/components/Pdf';
import Ad from '@/themes/default/components/Ad';

// - Modales
import AddPaymentModal from './modals/AddPayment';
import PaymentDetailsModal from './modals/PaymentDetails';
import InvoiceReportingModal from './modals/InvoiceReporting';

import type { ComponentRef, PropType, Raw } from 'vue';
import type { EstimateExcerpt } from '@/stores/api/estimates';
import type { Options } from '@/themes/default/components/BadgeSelect';
import type {
    InvoiceTax,
    InvoiceExcerpt,
    InvoiceDetails,
    InvoicePayment,
    InvoiceReporting,
} from '@/stores/api/invoices';

type Props = {
    /** Identifiant de la facture dont on veut afficher les détails. */
    id: InvoiceDetails['id'],

    /**
     * Fonction appelée lorsque la facture liée
     * à l'id passé a été mis à jour.
     *
     * @param invoice - La facture, mis à jour.
     */
    onUpdated?(invoice: InvoiceDetails): void,

    /**
     * Fonction appelée lorsqu'un document d'annulation a été créé depuis ce
     * document (un avoir pour une facture, une facture interne pour un avoir).
     *
     * @param cancellation - Le document d'annulation créé.
     */
    onCancellationCreated?(cancellation: InvoiceDetails): void,

    /**
     * Fonction appelée lorsqu'il y a eu des changements.
     *
     * Cet événement est levé pour toute mise à jour,
     * suppression ou création de facture liées.
     */
    onChange?(): void,

    /**
     * Fonction appelée lorsqu'on souhaite ouvrir une autre entité.
     *
     * @param kind - L'entité à ouvrir.
     * @param id - L'identifiant de l'entité à ouvrir.
     */
    onRequestOpen?(kind: 'estimate' | 'invoice', id: number): void,

    /**
     * Fonction appelée lorsque la facture a été supprimée.
     */
    onDeleted?(): void,

    /** Fonction appelée lorsque la modale est fermée. */
    onClose?(): void,
};

type InstanceProperties = {
    nowTimer: ReturnType<typeof setInterval> | undefined,
    refreshTimer: ReturnType<typeof setInterval> | undefined,
};

type Data = {
    now: Raw<DateTime>,
    invoice: InvoiceDetails | null,
    newStatus: InvoiceStatus | null,
    hasCriticalError: boolean,
    isFetched: boolean,
    isDeleting: boolean,
    isReporting: boolean,
    isCancelling: boolean,
    isPreviewReady: boolean,
    isFinalizing: boolean,
    isRefreshing: boolean,
};

/** Modale de détails d'une facture. */
const InvoiceDetailsModal = defineComponent({
    name: 'InvoiceDetailsModal',
    modal: {
        width: '100%',
        height: '100%',
    },
    props: {
        id: {
            type: Number as PropType<Required<Props>['id']>,
            required: true,
        },
        onUpdated: {
            type: Function as PropType<Props['onUpdated']>,
            default: undefined,
        },
        onCancellationCreated: {
            type: Function as PropType<Props['onCancellationCreated']>,
            default: undefined,
        },
        onChange: {
            type: Function as PropType<Props['onChange']>,
            default: undefined,
        },
        onRequestOpen: {
            type: Function as PropType<Props['onRequestOpen']>,
            default: undefined,
        },
        onDeleted: {
            type: Function as PropType<Props['onDeleted']>,
            default: undefined,
        },
        onClose: {
            type: Function as PropType<Props['onClose']>,
            default: undefined,
        },
    },
    emits: ['close'],
    setup: (): InstanceProperties => ({
        nowTimer: undefined,
        refreshTimer: undefined,
    }),
    data: (): Data => ({
        invoice: null,
        newStatus: null,
        isFetched: false,
        isDeleting: false,
        isReporting: false,
        isCancelling: false,
        isPreviewReady: false,
        isFinalizing: false,
        isRefreshing: false,
        hasCriticalError: false,
        now: markRaw(DateTime.now()),
    }),
    computed: {
        isElectronicInvoicingEnabled(): boolean {
            return config.features.eInvoicing;
        },

        isTeamMember(): boolean {
            return this.$store.getters['auth/is']([
                Group.ADMINISTRATION,
                Group.SUPERVISION,
                Group.OPERATION,
            ]);
        },

        isSaving(): boolean {
            return this.newStatus !== null;
        },

        isCreditNote(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }
            return this.invoice.is_credit_note;
        },

        isDraft(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }
            return this.invoice.status === InvoiceStatus.DRAFT;
        },

        isObsolete(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }
            return this.invoice.status === InvoiceStatus.OBSOLETE;
        },

        isOutdated(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }

            const statuses = [
                InvoiceStatus.OBSOLETE,
                InvoiceStatus.CANCELLED,
            ];
            return statuses.includes(this.invoice.status);
        },

        isDeletable(): boolean {
            if (this.invoice === null || !this.isTeamMember) {
                return false;
            }
            return this.isDraft || this.isObsolete;
        },

        canFinalize(): boolean {
            // - Un brouillon devenu obsolète (date d'échéance fixe dépassée)
            //   ne peut plus être finalisé.
            return this.isTeamMember && this.isDraft && !this.isObsolete;
        },

        isOverdue(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }
            const { due_date: dueDate, due_delay: dueDelay, date } = this.invoice;

            const today = this.now.toDay();
            if (dueDate !== null) {
                return dueDate.isBefore(today);
            }

            if (dueDelay !== null && date !== undefined) {
                const expiryDate = date.toDay().addDay(dueDelay);
                return expiryDate.isBefore(today);
            }

            return false;
        },

        awaitsIdentityVerification(): boolean {
            const { invoice } = this;
            if (invoice === null || !this.hasReporting || invoice.is_reported) {
                return false;
            }

            // - Loxya ne transmet rien au nom d'une organisation dont l'identité
            //   n'est pas vérifiée : avec un abonnement actif, la transmission de
            //   cette facture attend donc cette vérification.
            return config.hasSubscription && !config.organization.isAuthenticated;
        },

        isStatusEditable(): boolean {
            if (!this.isFetched || this.invoice === null || !this.isTeamMember) {
                return false;
            }

            // - Sur un brouillon, le statut n'est pas modifiable manuellement :
            //   Le passage à "en attente" se fait uniquement via la finalisation.
            if (this.isDraft || this.isObsolete) {
                return false;
            }

            // - Le statut d'une facture annulée, payée, en anomalie
            //   ou interne n'est pas/plus modifiable manuellement.
            const fixedStatuses = [
                InvoiceStatus.CANCELLED,
                InvoiceStatus.INTERNAL,
                InvoiceStatus.PAID,
                InvoiceStatus.REPORTING_ERROR,
                InvoiceStatus.REPORTING_STALLED,
                InvoiceStatus.REPORTING_UNDELIVERED,
                InvoiceStatus.DISPUTED,
                InvoiceStatus.REFUSED,
            ];
            if (fixedStatuses.includes(this.invoice.status)) {
                return false;
            }

            // - Une facture qui attend la vérification d'identité ne peut pas être
            //   transmise, et c'est la seule transition qu'elle aurait : son statut
            //   n'est donc pas modifiable, sauf si un règlement reste possible.
            if (this.awaitsIdentityVerification && !this.canRecordPayments) {
                return false;
            }

            // - Une facture transmise en e-invoicing voit son statut piloté par la plateforme.
            //   (l'e-reporting, lui, ne transmet que les données donc reste modifiable)
            const { reporting } = this;
            if (reporting !== null && reporting.mode !== ReportingMode.EREPORTING) {
                return this.canRecordPayments;
            }

            return true;
        },

        isRefundContext(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }
            const { invoice } = this;

            return (
                invoice.is_credit_note ||
                invoice.total_with_taxes.isNegative()
            );
        },

        status(): InvoiceStatus | null {
            if (!this.isStatusEditable) {
                return this.invoice?.status ?? null;
            }

            if (this.newStatus !== null) {
                if (this.newStatus === InvoiceStatus.SENT && this.isOverdue) {
                    return InvoiceStatus.OVERDUE;
                }
                return this.newStatus;
            }
            return this.invoice?.status ?? null;
        },

        totalTaxes(): Decimal | null {
            if (!this.isFetched || this.invoice === null) {
                return null;
            }

            const { invoice } = this;
            if (invoice.format === BillingFormat.V1 || invoice.format === BillingFormat.V2) {
                return invoice.total_taxes.reduce(
                    (carry, tax) => carry.plus(tax.total),
                    Decimal.zero(),
                );
            }

            const { global_tax_regime: globalTaxRegime, total_taxes: totalTaxes } = (
                invoice as Exclude<InvoiceDetails, { format: BillingFormat.V1 | BillingFormat.V2 }>
            );

            if (globalTaxRegime !== null) {
                return Decimal.zero();
            }

            return totalTaxes!.reduce(
                (total: Decimal, tax: InvoiceTax) => {
                    if (tax.type !== TaxRegime.STANDARD) {
                        return total;
                    }
                    return total.plus(tax.total);
                },
                Decimal.zero(),
            );
        },

        showDetailedTotals(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }

            return (
                this.invoice.global_tax_regime === null &&
                (this.invoice.total_taxes ?? []).length > 0
            );
        },

        parentEstimate(): EstimateExcerpt | null {
            if (!this.isFetched || this.invoice === null) {
                return null;
            }
            return this.invoice.parent_estimate;
        },

        parentInvoice(): InvoiceExcerpt | null {
            if (!this.isFetched || this.invoice === null) {
                return null;
            }
            return this.invoice.parent_invoice;
        },

        childInvoices(): InvoiceExcerpt[] {
            if (!this.isFetched || this.invoice === null) {
                return [];
            }
            return this.invoice.child_invoices;
        },

        hasReporting(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }
            return this.invoice.has_reporting;
        },

        hasPayments(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }
            return this.invoice.payments.length > 0;
        },

        reporting(): InvoiceReporting | null {
            if (!this.isFetched || this.invoice === null) {
                return null;
            }
            return this.invoice.reporting;
        },

        isInvoiceUnreported(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }

            // - Une facture soumise au reporting mais non encore transmise n'est
            //   signalée qu'une fois finalisée (un brouillon n'a pas à l'être).
            if (!this.hasReporting || this.isDraft || this.isObsolete) {
                return false;
            }

            // - Une facture annulée ne part plus : c'est son avoir qui porte
            //   l'annulation, et la transmettre après coup laisserait le réseau avec
            //   une facture dont l'annulation n'aurait pas été transmise.
            if (this.invoice.is_cancelled) {
                return false;
            }

            return !this.invoice.is_reported;
        },

        unreportedPaymentsCount(): number {
            if (!this.hasReporting || this.invoice === null) {
                return 0;
            }

            return this.invoice.payments.reduce(
                (total: number, payment: InvoicePayment) => (
                    total + (this.isPaymentUnreported(payment) ? 1 : 0)
                ),
                0,
            );
        },

        hasUnreportedPayments(): boolean {
            return this.unreportedPaymentsCount > 0;
        },

        hasFailedPayments(): boolean {
            if (!this.hasReporting || this.invoice === null) {
                return false;
            }

            return this.invoice.payments.some(
                (payment: InvoicePayment) => payment.is_failed,
            );
        },

        isTransmissionRejected(): boolean {
            const { reporting } = this;
            if (reporting === null || reporting.mode !== ReportingMode.EINVOICING) {
                return false;
            }

            const statuses = [
                InvoiceReportingStatus.REJECTED,
                InvoiceReportingStatus.UNACCEPTABLE,
            ];
            return (
                reporting.status !== null &&
                statuses.includes(reporting.status)
            );
        },

        isTransmissionUndelivered(): boolean {
            return this.invoice?.status === InvoiceStatus.REPORTING_UNDELIVERED;
        },

        isTransmissionStalled(): boolean {
            return this.invoice?.status === InvoiceStatus.REPORTING_STALLED;
        },

        isTransmissionRefused(): boolean {
            const { reporting } = this;
            if (reporting === null || reporting.mode !== ReportingMode.EINVOICING) {
                return false;
            }
            return reporting.status === InvoiceReportingStatus.REFUSED;
        },

        isTransmissionDisputed(): boolean {
            const { reporting } = this;
            if (reporting === null || reporting.mode !== ReportingMode.EINVOICING) {
                return false;
            }

            const statuses = [
                InvoiceReportingStatus.PARTIALLY_APPROVED,
                InvoiceReportingStatus.DISPUTED,
                InvoiceReportingStatus.SUSPENDED,
            ];
            return (
                reporting.status !== null &&
                statuses.includes(reporting.status)
            );
        },

        canReport(): boolean {
            if (!this.isFetched || this.invoice === null || !this.isTeamMember) {
                return false;
            }

            // - Loxya ne transmet qu'avec un abonnement actif ET une identité
            //   vérifiée. Dès que l'un manque, on ne propose pas de (re)transmission :
            //   la facture et les paiements sont marqués transmis manuellement.
            const canTransmit = config.hasSubscription && config.organization.isAuthenticated;
            if (!canTransmit || !this.hasReporting) {
                return false;
            }

            // - La transmission peut être déclenchée pour une facture pas encore
            //   transmise, ou pour un paiement devant être reporté et qui ne l'a
            //   pas été (un refus métier, lui, se résout par un avoir).
            return this.isInvoiceUnreported || this.hasUnreportedPayments;
        },

        canMarkReported(): boolean {
            if (!this.isFetched || this.invoice === null || !this.isTeamMember) {
                return false;
            }

            // - Si la facture n'est pas soumise à reporting, on ne peut pas la marquer.
            if (!this.hasReporting) {
                return false;
            }

            // - Le marquage manuel peut être spécifié pour une facture pas encore
            //   transmise, ou pour un paiement devant être reporté et qui ne l'a
            //   pas été (un refus métier, lui, se résout par un avoir).
            return this.isInvoiceUnreported || this.hasUnreportedPayments;
        },

        canMarkDelivered(): boolean {
            if (!this.isFetched || this.invoice === null || !this.isTeamMember) {
                return false;
            }

            // - Une facture annulée a été remplacée par son avoir : il n'y a plus de
            //   document à remettre. Et déjà remise, il n'y a plus rien à déclarer.
            const { invoice } = this;
            if (invoice.is_cancelled || invoice.is_delivered) {
                return false;
            }

            return this.isTransmissionUndelivered;
        },

        suggestsCloudSubscription(): boolean {
            if (!this.isElectronicInvoicingEnabled || !this.isFetched || this.invoice === null) {
                return false;
            }

            // - Un brouillon obsolète ne pourra jamais être finalisé.
            if (this.isObsolete) {
                return false;
            }

            // - Facture (ou brouillon) assujettie au reporting mais sans abonnement
            //   actif : On informe qu'un abonnement Loxya Cloud permettrait la
            //   transmission automatique des factures et paiements.
            return (
                this.invoice.is_reportable &&
                !this.invoice.has_reporting &&
                !config.hasSubscription
            );
        },

        isTransmissionAwaitingIdentity(): boolean {
            if (!this.isElectronicInvoicingEnabled || !this.isFetched || this.invoice === null) {
                return false;
            }

            // - Un brouillon obsolète ne pourra jamais être finalisé.
            if (this.isObsolete) {
                return false;
            }

            // - Facture soumise à la transmission, dont il reste quelque chose à
            //   transmettre, mais dont l'organisation n'a pas fait vérifier son
            //   identité : le réseau n'accepte rien en son nom tant que c'est le cas.
            return (
                this.invoice.has_reporting &&
                config.hasSubscription &&
                !config.organization.isAuthenticated &&
                (this.isInvoiceUnreported || this.hasUnreportedPayments)
            );
        },

        isManuallyReportable(): boolean {
            if (!this.isElectronicInvoicingEnabled || !this.isFetched || this.invoice === null) {
                return false;
            }

            // - Ne concerne que les factures finalisées.
            if (this.isDraft || this.isObsolete) {
                return false;
            }

            // - Un avoir interne n'a rien à transmettre, par construction :
            //   sa facture d'origine n'est elle-même jamais partie.
            if (this.invoice.is_internal) {
                return false;
            }

            // - Facture dont une transmission est due, mais que Loxya n'assure pas :
            //   elle reste à la charge de l'organisation.
            return this.invoice.is_reportable && !this.invoice.has_reporting;
        },

        isUnreportable(): boolean {
            if (!this.isElectronicInvoicingEnabled || !this.isFetched || this.invoice === null) {
                return false;
            }

            // - Un brouillon obsolète ne pourra jamais être finalisé.
            if (this.isObsolete) {
                return false;
            }

            // - Facture relevant de la réforme sans entrer dans le champ du
            //   reporting : Aucune transmission n'est attendue pour elle.
            return this.invoice.is_unreportable;
        },

        prepaymentInvoices(): InvoiceExcerpt[] {
            if (!this.isFetched || this.invoice === null) {
                return [];
            }

            return this.invoice.is_prepayment_final
                ? this.invoice.prepayment_invoices
                : [];
        },

        statusOptions(): Options<InvoiceStatus> {
            const {
                __,
                status,
                invoice,
                reporting,
                hasPayments,
                hasReporting,
                isCreditNote,
                isRefundContext,
                canRecordPayments,
                awaitsIdentityVerification,
                isElectronicInvoicingEnabled,
            } = this;
            const ___ = (_status: string): string => (
                isCreditNote
                    ? __(`global.credit-note-status.${_status}`)
                    : __(`global.invoice-status.${_status}`)
            );

            // - Les statuts propres à la facturation électronique ne sont listés que
            //   si celle-ci est active, ou que la facture y est déjà soumise.
            const showReportingStatuses = isElectronicInvoicingEnabled || hasReporting;

            // - Statut piloté par la plateforme (e-invoicing) ou déduit d'une
            //   déclaration hors Loxya : Non modifiable manuellement.
            const isReportingPiloted = (
                reporting !== null && reporting.mode !== ReportingMode.EREPORTING
            );

            return [
                {
                    label: ___('pending'),
                    value: InvoiceStatus.PENDING,
                    type: BadgeType.WARNING,
                    selectable: !hasPayments && !isReportingPiloted,
                },
                {
                    label: ___('sent'),
                    value: InvoiceStatus.SENT,
                    type: BadgeType.INFO,
                    selectable: (
                        !hasPayments &&
                        !isReportingPiloted &&
                        !awaitsIdentityVerification &&
                        status !== InvoiceStatus.OVERDUE
                    ),
                },
                showReportingStatuses && {
                    label: ___('made-available'),
                    value: InvoiceStatus.MADE_AVAILABLE,
                    type: BadgeType.INFO,
                    selectable: false,
                },
                showReportingStatuses && {
                    label: ___('accepted'),
                    value: InvoiceStatus.ACCEPTED,
                    type: BadgeType.INFO,
                    selectable: false,
                },
                showReportingStatuses && {
                    label: ___('payment-reported'),
                    value: InvoiceStatus.PAYMENT_REPORTED,
                    type: BadgeType.INFO,
                    selectable: false,
                },
                {
                    label: ___('overdue'),
                    value: InvoiceStatus.OVERDUE,
                    type: BadgeType.DANGER,
                    selectable: false,
                },
                {
                    label: ___('partially-paid'),
                    value: InvoiceStatus.PARTIALLY_PAID,
                    type: (
                        invoice?.is_overdue
                            ? BadgeType.DANGER
                            : BadgeType.WARNING
                    ),
                    selectable: false,
                },
                {
                    label: (
                        isRefundContext && !isCreditNote
                            ? ___('refunded')
                            : ___('paid')
                    ),
                    value: InvoiceStatus.PAID,
                    type: BadgeType.SUCCESS,
                    selectable: canRecordPayments,
                },
                showReportingStatuses && {
                    label: ___('reporting-error'),
                    value: InvoiceStatus.REPORTING_ERROR,
                    type: BadgeType.DANGER,
                    selectable: false,
                },
                showReportingStatuses && {
                    label: ___('reporting-stalled'),
                    value: InvoiceStatus.REPORTING_STALLED,
                    type: BadgeType.WARNING,
                    selectable: false,
                },
                showReportingStatuses && {
                    label: ___('reporting-undelivered'),
                    value: InvoiceStatus.REPORTING_UNDELIVERED,
                    type: BadgeType.WARNING,
                    selectable: false,
                },
                showReportingStatuses && {
                    label: ___('disputed'),
                    value: InvoiceStatus.DISPUTED,
                    type: BadgeType.WARNING,
                    selectable: false,
                },
                showReportingStatuses && {
                    label: ___('refused'),
                    value: InvoiceStatus.REFUSED,
                    type: BadgeType.DANGER,
                    selectable: false,
                },
                {
                    label: ___('cancelled'),
                    value: InvoiceStatus.CANCELLED,
                    type: BadgeType.DANGER,
                    selectable: false,
                },
            ].filter(isTruthy);
        },

        isBuyerInvoiceable(): boolean {
            // - Un avoir est une facture : il exige les identifiants de l'acheteur.
            return this.invoice?.buyer.is_invoiceable ?? false;
        },

        isBuyerTrashed(): boolean {
            return this.invoice?.buyer.is_trashed ?? false;
        },

        isCancellationCreatable(): boolean {
            if (!this.isFetched || this.invoice === null || !this.isTeamMember) {
                return false;
            }
            return this.invoice.is_cancellable;
        },

        hasPaymentsAwaitingInvoiceTransmission(): boolean {
            if (!this.isFetched || this.invoice === null) {
                return false;
            }

            const { invoice } = this;
            if (!invoice.has_reporting) {
                return false;
            }

            // - Un encaissement se déclare contre la transmission de sa facture, et une
            //   facture annulée ne part plus : l'annuler avant de l'avoir transmise
            //   rendrait la déclaration de ses encaissements impossible.
            return invoice.payments.length > 0 && !invoice.is_reported;
        },

        canCreateCancellation(): boolean {
            if (this.hasPaymentsAwaitingInvoiceTransmission) {
                return false;
            }

            // - Pas d'annulation pour un bénéficiaire supprimé ou non facturable.
            if (this.isBuyerTrashed || !this.isBuyerInvoiceable) {
                return false;
            }

            return this.isCancellationCreatable;
        },

        canRegularizeWithCancellation(): boolean {
            if (!this.isTransmissionRejected && !this.isTransmissionRefused) {
                return false;
            }

            // - Un rejet ou un refus ne se rattrape pas par une nouvelle transmission :
            //   il se régularise en annulant le document (via un avoir, ou une facture
            //   interne pour un avoir), ce qui devient donc l'action principale (et sort
            //   du menu des actions secondaires).
            return this.isCancellationCreatable;
        },

        canMarkManuallyHandled(): boolean {
            const { invoice } = this;
            if (!this.isFetched || invoice === null || !this.isTeamMember) {
                return false;
            }

            // - Si la facture n'est pas soumise à reporting, il n'y a rien à prendre en charge.
            if (!this.hasReporting) {
                return false;
            }

            // - Un document annulé n'a plus rien à signaler.
            if (invoice.is_cancelled) {
                return false;
            }

            // - Si le document peut être annulé, il n'y a pas à passer
            //   par le marquage manuel qui n'est là qu'en dernier recours.
            if (invoice.is_cancellable) {
                return false;
            }

            // - Seul un document refusé ou rejeté, dont la transmission
            //   n'aboutira plus, peut être géré manuellement.
            if (!this.isTransmissionRejected && !this.isTransmissionRefused) {
                return false;
            }

            // - Déjà géré manuellement : il n'y a rien à redéclarer.
            return !invoice.is_manually_handled;
        },

        canOpenModal(): boolean {
            const { onRequestOpen } = this.$props;
            return this.isTeamMember && onRequestOpen !== undefined;
        },

        totalPaid(): Decimal {
            if (!this.isFetched || this.invoice === null) {
                return Decimal.zero();
            }

            const { payments } = this.invoice;
            if (payments.length <= 0) {
                return Decimal.zero();
            }

            return payments.reduce(
                (total: Decimal, payment: InvoicePayment) => (
                    total.plus(payment.amount)
                ),
                Decimal.zero(),
            );
        },

        remainingAmount(): Decimal {
            if (!this.isFetched || this.invoice === null) {
                return Decimal.zero();
            }
            const { invoice, totalPaid } = this;

            const remaining = invoice.total_with_taxes.abs().minus(totalPaid);
            return Decimal.max(0, remaining);
        },

        cancelledPaymentIds(): Set<InvoicePayment['id']> {
            const cancelled = new Set<InvoicePayment['id']>();
            if (!this.isFetched || this.invoice === null) {
                return cancelled;
            }

            // - Chaque paiement négatif est associé au premier paiement positif
            //   de même montant qui le précède et qui n'a pas déjà été lié,
            //   marquant ce dernier comme annulé.
            const sorted = this.invoice.payments.toSorted(
                (a: InvoicePayment, b: InvoicePayment) => {
                    if (a.date.isBefore(b.date)) {
                        return -1;
                    }
                    if (a.date.isAfter(b.date)) {
                        return 1;
                    }
                    return a.id - b.id;
                },
            );

            const activePayments: InvoicePayment[] = [];
            sorted.forEach((payment: InvoicePayment) => {
                if (!payment.amount.isNegative()) {
                    if (!payment.amount.isZero()) {
                        activePayments.push(payment);
                    }
                    return;
                }

                const targetAmount = payment.amount.negated();
                const targetIndex = activePayments.findIndex(
                    (activePayment: InvoicePayment) => (
                        activePayment.amount.isEqualTo(targetAmount)
                    ),
                );
                if (targetIndex !== -1) {
                    cancelled.add(activePayments[targetIndex].id);
                    activePayments.splice(targetIndex, 1);
                }
            });

            return cancelled;
        },

        arePaymentsApplicable(): boolean {
            if (!this.isFetched || this.invoice === null || !this.isTeamMember) {
                return false;
            }
            const { invoice } = this;

            // - Pas de paiement sur un brouillon.
            if (this.isDraft || this.isObsolete) {
                return false;
            }

            // - Pas de paiement sur les factures "legacy".
            if (invoice.format === BillingFormat.V1 || invoice.format === BillingFormat.V2) {
                return false;
            }

            // - Pas de paiement sur une facture annulée.
            if (invoice.is_cancelled) {
                return false;
            }

            // - Statuts pour lesquels des paiements sont pertinents.
            const applicableStatuses: InvoiceStatus[] = [
                InvoiceStatus.SENT,
                InvoiceStatus.OVERDUE,
                InvoiceStatus.PARTIALLY_PAID,
                InvoiceStatus.MADE_AVAILABLE,
                InvoiceStatus.ACCEPTED,
                InvoiceStatus.PAYMENT_REPORTED,
                InvoiceStatus.REPORTING_ERROR,
                InvoiceStatus.REPORTING_STALLED,
                InvoiceStatus.REPORTING_UNDELIVERED,
            ];
            return applicableStatuses.includes(invoice.status);
        },

        canRecordPayments(): boolean {
            const { invoice } = this;
            if (invoice === null || !this.arePaymentsApplicable) {
                return false;
            }

            // - Pas de paiement tant que l'échec de
            //   transmission n'est pas résolu.
            return !invoice.has_failures;
        },

        canCancelPayments(): boolean {
            if (!this.isFetched || this.invoice === null || !this.isTeamMember) {
                return false;
            }
            const { invoice } = this;

            // - Pas d'annulation sur les factures "legacy".
            if (invoice.format === BillingFormat.V1 || invoice.format === BillingFormat.V2) {
                return false;
            }

            // - Pas d'annulation sur une facture annulée.
            if (invoice.is_cancelled) {
                return false;
            }

            // - Pas d'annulation tant qu'une anomalie de transmission n'est pas résolue.
            if (invoice.has_failures) {
                return false;
            }

            // - Contrairement à l'enregistrement, on autorise l'annulation
            //   d'un paiement même lorsque la facture est entièrement payée.
            const allowedStatuses: InvoiceStatus[] = [
                InvoiceStatus.SENT,
                InvoiceStatus.OVERDUE,
                InvoiceStatus.PARTIALLY_PAID,
                InvoiceStatus.PAID,
            ];
            return allowedStatuses.includes(invoice.status);
        },
    },
    watch: {
        isStatusEditable(isStatusEditable: boolean) {
            if (!isStatusEditable) {
                this.newStatus = null;
            }
        },
    },
    mounted() {
        // - Actualise le timestamp courant toutes les minutes.
        this.nowTimer = setInterval(() => { this.now = markRaw(DateTime.now()); }, 60_000);

        // - Actualisation des données si besoin, toutes les 30 secondes.
        this.refreshTimer = setInterval(() => { this.refresh(); }, 30_000);

        this.fetchData();
    },
    beforeDestroy() {
        if (this.nowTimer) {
            clearInterval(this.nowTimer);
        }
        if (this.refreshTimer) {
            clearInterval(this.refreshTimer);
        }
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        async handleStatusChange(newStatus: InvoiceStatus) {
            const {
                __,
                __t,
                invoice,
                isSaving,
                hasReporting,
                statusOptions,
                isStatusEditable,
            } = this;

            if (invoice === null || !isStatusEditable || isSaving) {
                return;
            }

            // - Un statut qui n'est pas proposé ne peut pas être demandé.
            const isSelectable = statusOptions.some((option) => (
                option.value === newStatus && (option.selectable ?? true)
            ));
            if (!isSelectable) {
                return;
            }

            // - Le statut "payée" / "remboursée" étant dérivé automatiquement
            //   des paiements, sélectionner cette option enregistre directement
            //   un paiement (ou remboursement) couvrant le reliquat.
            if (newStatus === InvoiceStatus.PAID) {
                await this.handleSettlePayment();
                return;
            }

            // - Passage en "envoyée" d'une facture soumise au reporting et pas encore transmise :
            //   - Avec un abonnement Loxya Cloud, cela déclenche sa transmission électronique
            //   - Sans abonnement, cela revient à la déclarer transmise manuellement.
            //   => On demande confirmation avant de faire quoique ce soit.
            if (newStatus === InvoiceStatus.SENT && hasReporting && !invoice.is_reported) {
                const isConfirmed = await confirm({
                    type: 'warning',
                    text: ((): string => {
                        if (!config.hasSubscription) {
                            return __t('confirm-transmit-on-sent.without-subscription');
                        }
                        const _variant = invoice.has_data_reporting_only ? 'data-only' : 'default';
                        return __t(`confirm-transmit-on-sent.with-subscription.${_variant}`);
                    })(),
                });
                if (!isConfirmed) {
                    return;
                }
            }

            this.newStatus = newStatus;

            try {
                this.invoice = await apiInvoices.updateStatus(invoice.id, newStatus);

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch (error) {
                // - Échec spécifique de la transmission électronique : le statut n'a pas
                //   été modifié côté serveur, on se contente d'informer l'utilisateur.
                if (error instanceof RequestError && error.code === ApiErrorCode.INVOICE_TRANSMISSION_FAILED) {
                    this.$toasted.error(__t('reporting.errors.transmission-failed'));
                } else {
                    // eslint-disable-next-line no-console
                    console.error(`Error occurred while updating an invoice status`, error);
                    this.$toasted.error(__('global.errors.unexpected-while-saving'));
                }
            } finally {
                this.newStatus = null;
            }
        },

        async handleFinalize() {
            const { __, invoice, hasReporting, canFinalize, isFinalizing } = this;
            if (invoice === null || !canFinalize || isFinalizing) {
                return;
            }

            // - La finalisation ne déclenche une transmission immédiate qu'en mode
            //   automatique (en manuel, la facture est enrôlée mais transmise à la main),
            //   et à condition que Loxya puisse transmettre au nom de l'organisation.
            const willTransmit = (
                hasReporting &&
                config.organization.isAuthenticated &&
                config.invoices.transmissionMode === InvoiceTransmissionMode.AUTO
            );

            const isConfirmed = await confirm({
                type: 'warning',
                text: ((): string => {
                    if (!willTransmit) {
                        return __('confirm-finalize.without-transmission');
                    }
                    const _variant = invoice.has_data_reporting_only ? 'data-only' : 'default';
                    return __(`confirm-finalize.with-transmission.${_variant}`);
                })(),
                action: __('actions.finalize'),
            });
            if (!isConfirmed) {
                return;
            }

            this.isFinalizing = true;
            try {
                this.invoice = await apiInvoices.finalize(invoice.id);

                // - On actualise la preview.
                const $preview = this.$refs.preview as ComponentRef<typeof Pdf>;
                $preview?.refresh();

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch {
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            } finally {
                this.isFinalizing = false;
            }
        },

        async handleReport() {
            const { __, __t, invoice, canReport, isReporting } = this;
            if (invoice === null || !canReport || isReporting) {
                return;
            }

            const isConfirmed = await confirm({
                type: 'warning',
                text: (() => {
                    const _variant = invoice.has_data_reporting_only ? 'data-only' : 'default';
                    return __t(`confirm-report.${_variant}`);
                })(),
                action: (() => {
                    const _variant = invoice.has_data_reporting_only ? 'data-only' : 'default';
                    return __(`actions.report.${_variant}`);
                })(),
            });
            if (!isConfirmed) {
                return;
            }

            this.isReporting = true;
            try {
                this.invoice = await apiInvoices.report(invoice.id);

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch (error) {
                // - Échec spécifique de la transmission électronique : on informe
                //   l'utilisateur (l'anomalie éventuelle sera reflétée par le suivi).
                if (error instanceof RequestError && error.code === ApiErrorCode.INVOICE_TRANSMISSION_FAILED) {
                    this.$toasted.error(__t('reporting.errors.transmission-failed'));
                } else {
                    // eslint-disable-next-line no-console
                    console.error(`Error occurred while reporting an invoice`, error);
                    this.$toasted.error(__('global.errors.unexpected-while-saving'));
                }
            } finally {
                this.isReporting = false;
            }
        },

        async handleMarkReported() {
            const { __, __t, invoice, canMarkReported, isReporting } = this;
            if (invoice === null || !canMarkReported || isReporting) {
                return;
            }

            const isConfirmed = await confirm({
                type: 'warning',
                text: __t('confirm-mark-reported'),
                action: __t('actions.mark-as-reported'),
            });
            if (!isConfirmed) {
                return;
            }

            this.isReporting = true;
            try {
                this.invoice = await apiInvoices.report(invoice.id, true);

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch {
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            } finally {
                this.isReporting = false;
            }
        },

        async handleMarkDelivered() {
            const { __, __t, invoice, canMarkDelivered, isReporting } = this;
            if (invoice === null || !canMarkDelivered || isReporting) {
                return;
            }

            const isConfirmed = await confirm({
                type: 'warning',
                text: __t('confirm-mark-delivered'),
                action: __t('actions.mark-as-delivered'),
            });
            if (!isConfirmed) {
                return;
            }

            this.isReporting = true;
            try {
                this.invoice = await apiInvoices.markDelivered(invoice.id);

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch {
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            } finally {
                this.isReporting = false;
            }
        },

        async handleMarkManuallyHandled() {
            const { __, __t, invoice, canMarkManuallyHandled, isReporting } = this;
            if (invoice === null || !canMarkManuallyHandled || isReporting) {
                return;
            }

            const isConfirmed = await confirm({
                type: 'warning',
                text: __t('confirm-mark-manually-handled'),
                action: __t('actions.mark-as-manually-handled'),
            });
            if (!isConfirmed) {
                return;
            }

            this.isReporting = true;
            try {
                this.invoice = await apiInvoices.markManuallyHandled(invoice.id);

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch {
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            } finally {
                this.isReporting = false;
            }
        },

        async handleSettlePayment() {
            if (this.invoice === null || !this.canRecordPayments) {
                return;
            }

            const { __, invoice, reporting, remainingAmount, isRefundContext } = this;
            const ___ = (key: string, params?: Record<string, number | string>): string => (
                isRefundContext ? __(`refunds.${key}`, params) : __(`payments.${key}`, params)
            );

            const isConfirmed = await confirm({
                type: 'warning',
                text: ___(
                    ((): string => {
                        // - Encaissement non soumis au reporting.
                        if (!invoice.has_payment_reporting) {
                            return 'settle.confirm.default';
                        }

                        // - Facture déjà gérée hors Loxya : Le paiement suit et n'est pas
                        //   transmis par Loxya, quel que soit l'abonnement. Prime donc
                        //   sur l'absence d'abonnement.
                        if (reporting?.mode === ReportingMode.MANUAL) {
                            return 'settle.confirm.without-transmission';
                        }

                        // - Sans abonnement actif, Loxya ne peut pas transmettre :
                        //   Le paiement sera enregistré comme transmis manuellement,
                        //   sa transmission restant à la charge de l'utilisateur.
                        if (!config.hasSubscription) {
                            return 'settle.confirm.without-subscription';
                        }

                        // - Tant que l'identité de l'organisation n'est pas vérifiée,
                        //   Loxya ne peut rien transmettre en son nom : le paiement
                        //   restera en attente de cette vérification.
                        if (!config.organization.isAuthenticated) {
                            return 'settle.confirm.without-verified-identity';
                        }

                        // - Transmission automatique par Loxya.
                        return 'settle.confirm.with-transmission';
                    })(),
                    { amount: formatAmount(remainingAmount, invoice.currency) },
                ),
                action: ___('settle.label'),
            });
            if (!isConfirmed) {
                return;
            }

            this.newStatus = InvoiceStatus.PAID;

            try {
                await apiInvoices.addPayment(invoice.id, {
                    amount: remainingAmount,
                });

                // - Actualise la facture courante.
                await this.fetchData();

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error(`Error occurred while saving a payment`, error);
                this.$toasted.error(___('settle.error'));
            } finally {
                this.newStatus = null;
            }
        },

        async handleCreateCancellation() {
            const { __, __t, invoice, canCreateCancellation, isCancelling } = this;
            if (invoice === null || !canCreateCancellation || isCancelling) {
                return;
            }

            const isConfirmed = await confirm({
                type: 'warning',
                text: __t('confirm-create-cancellation'),
            });
            if (!isConfirmed) {
                return;
            }

            this.isCancelling = true;
            try {
                const cancellation = await apiInvoices.cancel(invoice.id);

                const { onChange, onRequestOpen, onCancellationCreated } = this.$props;
                onCancellationCreated?.(cancellation);
                onChange?.();

                // - Délègue l'ouverture du document d'annulation créé au parent.
                if (this.canOpenModal && onRequestOpen !== undefined) {
                    onRequestOpen('invoice', cancellation.id);
                    this.$emit('close');
                    return;
                }

                // - Actualise le document courant.
                await this.fetchData();
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error(`Error occurred while saving the cancellation document`, error);
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            } finally {
                this.isCancelling = false;
            }
        },

        handleShowParentEstimate() {
            const { parentEstimate } = this;
            if (parentEstimate === null || !this.canOpenModal) {
                return;
            }

            const { onRequestOpen } = this.$props;
            if (onRequestOpen === undefined) {
                return;
            }

            onRequestOpen('estimate', parentEstimate.id);
            this.$emit('close');
        },

        handleShowParentInvoice() {
            const { parentInvoice } = this;
            if (parentInvoice === null || !this.canOpenModal) {
                return;
            }

            const { onRequestOpen } = this.$props;
            if (onRequestOpen === undefined) {
                return;
            }

            onRequestOpen('invoice', parentInvoice.id);
            this.$emit('close');
        },

        handleShowChildInvoice(id: InvoiceExcerpt['id']) {
            const childInvoice = this.childInvoices.find(
                (_childInvoice: InvoiceExcerpt) => _childInvoice.id === id,
            );
            if (childInvoice === undefined || !this.canOpenModal) {
                return;
            }

            const { onRequestOpen } = this.$props;
            if (onRequestOpen === undefined) {
                return;
            }

            onRequestOpen('invoice', childInvoice.id);
            this.$emit('close');
        },

        handleShowPrepaymentInvoice(id: InvoiceExcerpt['id']) {
            if (!this.canOpenModal) {
                return;
            }

            const { onRequestOpen } = this.$props;
            if (onRequestOpen === undefined) {
                return;
            }

            onRequestOpen('invoice', id);
            this.$emit('close');
        },

        async handleDelete() {
            const { __, invoice, isDeletable, isDeleting } = this;
            if (invoice === null || !isDeletable || isDeleting) {
                return;
            }

            const isConfirmed = await confirm({
                type: 'danger',
                text: __('confirm-delete'),
                action: __('global.yes-delete'),
            });
            if (!isConfirmed) {
                return;
            }

            this.isDeleting = true;
            try {
                await apiInvoices.remove(invoice.id);

                this.$toasted.success(__('deleted'));

                const { onDeleted, onChange } = this.$props;
                onDeleted?.();
                onChange?.();

                this.$emit('close');
            } catch {
                this.$toasted.error(__('global.errors.unexpected-while-deleting'));
            } finally {
                this.isDeleting = false;
            }
        },

        handlePreviewReady() {
            this.isPreviewReady = true;
        },

        handleClose() {
            this.$emit('close');
        },

        async handleAddPayment() {
            if (this.invoice === null || !this.canRecordPayments) {
                return;
            }

            const payment = await this.$modal.show(AddPaymentModal, {
                invoice: this.invoice,
            });
            if (payment === undefined) {
                return;
            }

            // - Actualise la facture courante.
            await this.fetchData();

            const { onUpdated, onChange } = this.$props;
            onUpdated?.(this.invoice);
            onChange?.();
        },

        async handleReportPayment(payment: InvoicePayment) {
            const { __, __t, invoice, isReporting } = this;
            const canReport = this.canReportPayment(payment);
            if (invoice === null || !canReport || isReporting) {
                return;
            }

            // - Un rejet sur le fond se reproduira à l'identique tant que sa cause
            //   n'a pas été corrigée : on le dit avant de laisser réessayer.
            const isHopeless = (
                payment.reporting?.failure?.status === PaymentFailureStatus.REJECTED
            );
            const isConfirmed = await confirm({
                type: 'warning',
                text: (
                    !isHopeless
                        ? __('payments.confirm-report')
                        : __('payments.confirm-report-rejected')
                ),
                action: __('payments.reporting.actions.report'),
            });
            if (!isConfirmed) {
                return;
            }

            this.isReporting = true;
            try {
                this.invoice = await apiInvoices.reportPayment(invoice.id, payment.id);

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch (error) {
                // - Échec spécifique de la transmission électronique : le motif de
                //   l'échec précédent reste consultable sur le paiement.
                if (error instanceof RequestError && error.code === ApiErrorCode.INVOICE_TRANSMISSION_FAILED) {
                    this.$toasted.error(__t('reporting.errors.transmission-failed'));
                } else {
                    // eslint-disable-next-line no-console
                    console.error(`Error occurred while reporting an invoice payment`, error);
                    this.$toasted.error(__('global.errors.unexpected-while-saving'));
                }
            } finally {
                this.isReporting = false;
            }
        },

        async handleMarkPaymentReported(payment: InvoicePayment) {
            const { __, invoice, isReporting } = this;
            const canMarkReported = this.canMarkPaymentReported(payment);
            if (invoice === null || !canMarkReported || isReporting) {
                return;
            }

            const isConfirmed = await confirm({
                type: 'warning',
                text: __('payments.confirm-mark-reported'),
                action: __('payments.reporting.actions.mark-as-reported'),
            });
            if (!isConfirmed) {
                return;
            }

            this.isReporting = true;
            try {
                this.invoice = await apiInvoices.reportPayment(invoice.id, payment.id, true);

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch {
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            } finally {
                this.isReporting = false;
            }
        },

        async handleCancelPayment(id: InvoicePayment['id']) {
            if (this.invoice === null || !this.canCancelPayments) {
                return;
            }

            const payment = this.invoice.payments.find(
                (_payment: InvoicePayment) => _payment.id === id,
            );
            if (payment === undefined || !this.canCancelPayment(payment)) {
                return;
            }

            const { __, isRefundContext } = this;
            const ___ = (key: string, params?: Record<string, number | string>): string => (
                isRefundContext ? __(`refunds.${key}`, params) : __(`payments.${key}`, params)
            );

            const isConfirmed = await confirm({
                type: 'warning',
                text: ___('cancel.confirm'),
                action: ___('cancel.label'),
            });
            if (!isConfirmed) {
                return;
            }

            try {
                await apiInvoices.addPayment(this.invoice.id, {
                    amount: payment.amount.negated(),
                });

                // - Actualise la facture courante.
                await this.fetchData();

                const { onUpdated, onChange } = this.$props;
                onUpdated?.(this.invoice);
                onChange?.();
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error(`Error occurred while cancelling a payment`, error);
                this.$toasted.error(___('cancel.error'));
            }
        },

        async handleShowReportingHistory() {
            const { invoice, reporting } = this;
            if (invoice === null || !this.hasReporting) {
                return;
            }

            // - Seule la facturation électronique (e-invoicing) possède un suivi
            //   de statuts, l'e-reporting ne fait que transmettre les données.
            if (reporting === null || reporting.mode !== ReportingMode.EINVOICING) {
                return;
            }

            await this.$modal.show(InvoiceReportingModal, { invoice });
        },

        async handleShowPaymentDetails(payment: InvoicePayment) {
            const { invoice } = this;
            if (invoice === null) {
                return;
            }

            await this.$modal.show(PaymentDetailsModal, { payment, invoice });
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        isPaymentUnreported(payment: InvoicePayment): boolean {
            if (!this.hasReporting) {
                return false;
            }

            // - Un encaissement ne se déclare qu'une fois sa facture elle-même
            //   transmise : avant, il partira avec elle. Et si elle a été annulée
            //   sans jamais partir, son annulation n'a rien effacé sur le réseau,
            //   où rien n'était parti : il n'y a donc rien à y déclarer.
            const { invoice } = this;
            if (invoice === null || !invoice.is_reported || this.isTransmissionRejected) {
                return false;
            }

            return payment.has_reporting && !payment.is_reported;
        },

        canReportPayment(payment: InvoicePayment): boolean {
            if (!this.isFetched || this.invoice === null || !this.isTeamMember) {
                return false;
            }

            // - Loxya ne transmet qu'avec un abonnement actif ET une identité
            //   vérifiée. Dès que l'un manque, on ne propose pas de (re)transmission :
            //   la facture et les paiements sont marqués transmis manuellement.
            const canTransmit = config.hasSubscription && config.organization.isAuthenticated;
            if (!canTransmit || !this.hasReporting) {
                return false;
            }

            // - La retransmission ne peut-être déclenchée que pour
            //   un paiement non reporté ou dont la transmission a échoué.
            return this.isPaymentUnreported(payment);
        },

        canMarkPaymentReported(payment: InvoicePayment): boolean {
            if (!this.isFetched || this.invoice === null || !this.isTeamMember) {
                return false;
            }

            // - Si la facture n'est pas soumise à reporting,
            //   on ne peut pas marquer le paiement.
            if (!this.hasReporting) {
                return false;
            }

            // - Le marquage manuel ne peut-être spécifié que pour
            //   un paiement non reporté ou dont la transmission a échoué.
            return this.isPaymentUnreported(payment);
        },

        canCancelPayment(payment: InvoicePayment): boolean {
            if (!this.canCancelPayments) {
                return false;
            }

            // - Une annulation de paiement (= montant négatif) ne peut
            //   pas elle-même être annulée.
            if (payment.amount.isNegative() || payment.amount.isZero()) {
                return false;
            }

            // - Un paiement déjà liés à une annulation existante ne
            //   peut pas être annulé une seconde fois.
            if (this.cancelledPaymentIds.has(payment.id)) {
                return false;
            }

            // - On ne peut pas annuler un paiement dont le montant excède
            //   ce qui reste à annuler (cas où le paiement a été partiellement
            //   annulé par une annulation manuelle d'un autre montant).
            return this.totalPaid.isGreaterThanOrEqualTo(payment.amount);
        },

        async fetchData() {
            try {
                this.invoice = await apiInvoices.one(this.id);
                this.isFetched = true;
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error(`Error occurred while retrieving invoice details:`, error);
                this.hasCriticalError = true;
            }
        },

        async refresh() {
            const { invoice, isRefreshing } = this;
            if (invoice === null || isRefreshing) {
                return;
            }

            // - Seule une transmission confiée à Loxya Cloud évolue d'elle-même.
            const { reporting } = invoice;
            if (reporting === null || reporting.mode === ReportingMode.MANUAL) {
                return;
            }

            this.isRefreshing = true;
            try {
                const updatedInvoice = await apiInvoices.one(invoice.id);

                // - Si la facture a été remplacée entre-temps, on ne va pas plus loin.
                if (this.invoice !== invoice) {
                    return;
                }
                this.invoice = updatedInvoice;

                const hasChanged = (
                    updatedInvoice.status !== invoice.status ||
                    updatedInvoice.has_issues !== invoice.has_issues ||
                    updatedInvoice.has_failures !== invoice.has_failures
                );
                if (hasChanged) {
                    const { onUpdated, onChange } = this.$props;
                    onUpdated?.(updatedInvoice);
                    onChange?.();
                }
            } catch {
                // - Un échec ici n'est pas "critique".
            } finally {
                this.isRefreshing = false;
            }
        },

        __(key: string, params?: Record<string, number | string> | string, count?: number): string {
            key = !key.startsWith('global.')
                ? `modal.invoice-details.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count)!;
        },

        __t(key: string, params?: Record<string, number | string> | string, count?: number): string {
            const documentType = this.isCreditNote ? 'credit-note' : 'invoice';
            return this.__(`${key}.${documentType}`, params, count);
        },
    },
    render() {
        const {
            __,
            __t,
            status,
            invoice,
            reporting,
            parentEstimate,
            parentInvoice,
            childInvoices,
            prepaymentInvoices,
            totalTaxes,
            totalPaid,
            isSaving,
            isDraft,
            isFetched,
            isDeleting,
            isCancelling,
            isObsolete,
            isOutdated,
            isDeletable,
            isFinalizing,
            isReporting,
            isUnreportable,
            isCreditNote,
            isTeamMember,
            canOpenModal,
            canFinalize,
            isCancellationCreatable,
            canCreateCancellation,
            isBuyerInvoiceable,
            isBuyerTrashed,
            canRegularizeWithCancellation,
            canRecordPayments,
            arePaymentsApplicable,
            canCancelPayment,
            canReportPayment,
            canMarkPaymentReported,
            isRefundContext,
            showDetailedTotals,
            remainingAmount,
            statusOptions,
            isStatusEditable,
            isPreviewReady,
            hasReporting,
            hasCriticalError,
            isInvoiceUnreported,
            isTransmissionRejected,
            isTransmissionStalled,
            isTransmissionUndelivered,
            isTransmissionRefused,
            isTransmissionDisputed,
            isElectronicInvoicingEnabled,
            isTransmissionAwaitingIdentity,
            hasPaymentsAwaitingInvoiceTransmission,
            unreportedPaymentsCount,
            hasFailedPayments,
            canReport,
            canMarkReported,
            canMarkDelivered,
            canMarkManuallyHandled,
            suggestsCloudSubscription,
            isManuallyReportable,
            handleClose,
            handleDelete,
            handleReport,
            handleFinalize,
            handleAddPayment,
            handleMarkReported,
            handlePreviewReady,
            handleStatusChange,
            handleCancelPayment,
            handleReportPayment,
            handleMarkDelivered,
            handleMarkManuallyHandled,
            handleMarkPaymentReported,
            handleShowPaymentDetails,
            handleShowReportingHistory,
            handleCreateCancellation,
            handleShowChildInvoice,
            handleShowParentInvoice,
            handleShowParentEstimate,
            handleShowPrepaymentInvoice,
        } = this;

        if (hasCriticalError || !isFetched || !invoice) {
            return (
                <div class="InvoiceDetails InvoiceDetails--not-ready">
                    <div class="InvoiceDetails__body">
                        {(
                            !hasCriticalError
                                ? <Loading class="InvoiceDetails__loading" />
                                : <CriticalError />
                        )}
                    </div>
                    <aside class="InvoiceDetails__sidebar">
                        <header class="InvoiceDetails__header">
                            <Button
                                icon="times"
                                onClick={handleClose}
                                class="InvoiceDetails__header__close-button"
                            />
                        </header>
                    </aside>
                </div>
            );
        }

        const { buyer } = invoice;
        const buyerName = buyer.company
            ? buyer.company.legal_name
            : buyer.full_name;

        const renderMoreActions = (): JSX.Element | null => {
            const actions = [];

            if (isCancellationCreatable && !canRegularizeWithCancellation) {
                actions.push(
                    <Button
                        type="danger"
                        disabled={!canCreateCancellation}
                        loading={isCancelling}
                        tooltip={(() => {
                            if (isBuyerTrashed) {
                                return __t('tooltips.buyer-trashed');
                            }
                            if (!isBuyerInvoiceable) {
                                return __t('tooltips.buyer-not-invoiceable');
                            }
                            return hasPaymentsAwaitingInvoiceTransmission
                                ? __('tooltips.transmission-required-before-cancelling')
                                : undefined;
                        })()}
                        onClick={handleCreateCancellation}
                    >
                        {__t('actions.create-cancellation')}
                    </Button>,
                );
            }

            if (isDeletable) {
                actions.push(
                    <Button
                        type="delete"
                        icon="trash-alt"
                        loading={isDeleting}
                        onClick={handleDelete}
                    >
                        {__('actions.delete')}
                    </Button>,
                );
            }

            return actions.length > 0
                ? <Dropdown>{actions}</Dropdown>
                : null;
        };

        const renderAlerts = (): JSX.Element | null => {
            const alerts: JSX.Element[] = [];

            if (hasReporting) {
                // - Facture ou encaissements non transmis.
                if (isInvoiceUnreported || unreportedPaymentsCount > 0) {
                    const awaitsIdentity = isTransmissionAwaitingIdentity && isTeamMember;
                    if (awaitsIdentity && !invoice.has_failures) {
                        alerts.push(
                            <Alert type={AlertType.WARNING}>
                                {(() => {
                                    // - Sur une facture déjà transmise, ce sont ses seuls
                                    //   encaissements qui attendent la vérification.
                                    const _scope = isInvoiceUnreported ? 'default' : 'payments';
                                    return __t(`reporting.alerts.unverified-identity.${_scope}`);
                                })()}
                            </Alert>,
                        );
                    } else {
                        alerts.push(
                            <Alert type={invoice.has_failures ? AlertType.ERROR : AlertType.WARNING}>
                                {(() => {
                                    let _variant = 'default';
                                    if (awaitsIdentity) {
                                        _variant = 'without-verified-identity';
                                    } else if (canReport) {
                                        _variant = 'with-subscription';
                                    } else if (canMarkReported) {
                                        _variant = 'without-subscription';
                                    }

                                    if (isInvoiceUnreported) {
                                        if (invoice.has_failures) {
                                            return __t(`reporting.alerts.transmission-failed.${_variant}`);
                                        }

                                        const _scope = invoice.has_data_reporting_only ? 'data-only' : 'default';
                                        return __t(`reporting.alerts.not-reported.${_scope}.${_variant}`);
                                    }

                                    return hasFailedPayments
                                        ? __t(`reporting.alerts.payments-transmission-failed.${_variant}`)
                                        : __t(`reporting.alerts.payments-not-reported.${_variant}`);
                                })()}
                            </Alert>,
                        );
                    }
                }

                // - Facture avec rejet de transmission (anomalie technique).
                if (isTransmissionRejected && !invoice.is_cancelled && !invoice.is_manually_handled) {
                    alerts.push(
                        <Alert type={AlertType.ERROR}>
                            {(() => {
                                let _variant = 'default';
                                if (isCancellationCreatable) {
                                    _variant = config.hasSubscription ? 'resolvable-with-support' : 'resolvable';
                                } else if (canMarkManuallyHandled) {
                                    _variant = config.hasSubscription ? 'manual-with-support' : 'manual';
                                }
                                return __t(`reporting.alerts.rejected.${_variant}`);
                            })()}
                        </Alert>,
                    );
                }

                // - Facture déclarée à l'administration mais non acheminée.
                if (isTransmissionUndelivered && !invoice.is_cancelled) {
                    alerts.push(
                        <Alert type={AlertType.WARNING}>
                            {(() => {
                                const _variant = isTeamMember ? 'member' : 'default';
                                return __t(`reporting.alerts.undelivered.${_variant}`);
                            })()}
                        </Alert>,
                    );
                }

                // - Transmission restée sans réponse de la plateforme.
                if (isTransmissionStalled) {
                    alerts.push(
                        <Alert type={AlertType.WARNING}>
                            {(() => {
                                const _variant = isTeamMember ? 'member' : 'default';
                                return __t(`reporting.alerts.stalled.${_variant}`);
                            })()}
                        </Alert>,
                    );
                }

                // - Un litige / refus, lui, est masqué sur une facture annulée :
                //   La facture corrective créée en résolution prime alors.
                if (!invoice.is_cancelled && !invoice.is_manually_handled && (isTransmissionRefused || isTransmissionDisputed)) {
                    alerts.push(
                        <Alert type={isTransmissionDisputed ? AlertType.WARNING : AlertType.ERROR}>
                            {(() => {
                                let _variant = 'default';
                                if (isCancellationCreatable) {
                                    _variant = 'resolvable';
                                } else if (canMarkManuallyHandled) {
                                    _variant = 'manual';
                                } else if (isTeamMember && !isTransmissionRefused) {
                                    _variant = 'member';
                                }

                                return isTransmissionRefused
                                    ? __t(`reporting.alerts.refused.${_variant}`)
                                    : __t(`reporting.alerts.disputed.${_variant}`);
                            })()}
                        </Alert>,
                    );
                }

                // - En e-reporting, seules les données sont transmises à l'administration.
                if (reporting !== null && reporting.mode === ReportingMode.EREPORTING) {
                    alerts.push(
                        <Alert type={AlertType.INFO}>
                            {(() => {
                                const _variant = isTeamMember ? 'member' : 'default';
                                return __t(`reporting.alerts.data-only.${_variant}`);
                            })()}
                        </Alert>,
                    );
                }

                // - Transmise manuellement (hors Loxya).
                if (reporting !== null && reporting.mode === ReportingMode.MANUAL) {
                    alerts.push(
                        <Alert type={AlertType.INFO}>
                            {(() => {
                                const _variant = isTeamMember ? 'member' : 'default';
                                return __t(`reporting.alerts.manual.${_variant}`);
                            })()}
                        </Alert>,
                    );
                }
            }

            // - Document interne : son absence de transmission est voulue, et
            //   pourrait sinon passer pour un oubli.
            if (invoice.is_internal && isTeamMember && isElectronicInvoicingEnabled) {
                alerts.push(
                    <Alert type={AlertType.INFO}>
                        {__t('reporting.alerts.internal')}
                    </Alert>,
                );
            }

            // - Facture dont Loxya n'assure pas la transmission.
            if (isManuallyReportable && isTeamMember) {
                alerts.push(
                    <Alert type={AlertType.INFO}>
                        {(() => {
                            // - Rien ne détourne cette facture du circuit ordinaire :
                            //   si elle n'a pas été transmise, c'est faute d'enrôlement.
                            const { reporting_channel: channel } = invoice;
                            if (channel === null || channel === ReportingChannel.DEFAULT) {
                                return __t('reporting.alerts.manual-transmission.not-enrolled');
                            }

                            // - Faute de message propre à ce circuit, celui
                            //   du cas général fait l'affaire.
                            return (
                                __t(`reporting.alerts.manual-transmission.${channel}`, '') ||
                                __t(`reporting.alerts.manual-transmission.${ReportingChannel.OTHER}`)
                            );
                        })()}
                    </Alert>,
                );
            }

            // - Facture hors du champ du reporting : On explique l'absence
            //   de transmission, qui pourrait sinon passer pour un oubli.
            if (isUnreportable && isTeamMember) {
                alerts.push(
                    <Alert type={AlertType.INFO}>
                        {__t('reporting.alerts.unreportable')}
                    </Alert>,
                );
            }

            return alerts.length <= 0 ? null : (
                <div class="InvoiceDetails__alerts">
                    {alerts}
                </div>
            );
        };

        const renderReporting = (): JSX.Element | null => {
            if (!hasReporting || isDraft || isObsolete) {
                return null;
            }

            return (
                <section class="InvoiceDetails__reporting">
                    <div class="InvoiceDetails__reporting__header">
                        <h3 class="InvoiceDetails__reporting__title">
                            {__('reporting.title')}
                        </h3>
                    </div>
                    <div class="InvoiceDetails__reporting__content">
                        <ReportingPreview
                            invoice={invoice}
                            onShowHistory={handleShowReportingHistory}
                        />
                    </div>
                </section>
            );
        };

        const renderPayments = (): JSX.Element | null => {
            const { payments } = invoice;
            if (!arePaymentsApplicable && payments.length <= 0) {
                return null;
            }

            const ___ = (key: string, params?: Record<string, number | string>): string => (
                isRefundContext ? __(`refunds.${key}`, params) : __(`payments.${key}`, params)
            );

            return (
                <section class="InvoiceDetails__payments">
                    <div class="InvoiceDetails__payments__header">
                        <h3 class="InvoiceDetails__payments__header__title">
                            {___('title')}
                        </h3>
                        {arePaymentsApplicable && (
                            <Button
                                type="primary"
                                icon="plus"
                                size="small"
                                disabled={!canRecordPayments}
                                tooltip={(() => {
                                    if (canRecordPayments) {
                                        return undefined;
                                    }

                                    let reason: string | undefined;
                                    if (invoice.status === InvoiceStatus.REPORTING_ERROR) {
                                        reason = ___('readonly-reason.transmission-error');
                                    }

                                    return reason === undefined ? undefined : {
                                        content: reason,
                                        placement: 'top-end',
                                        theme: 'warning',
                                    };
                                })()}
                                onClick={handleAddPayment}
                            >
                                {___('add')}
                            </Button>
                        )}
                    </div>
                    {(() => {
                        if (payments.length <= 0) {
                            return (
                                <p class="InvoiceDetails__payments__empty">
                                    {___('empty')}
                                </p>
                            );
                        }

                        return (
                            <ul class="InvoiceDetails__payments__list">
                                {payments.map((payment: InvoicePayment) => {
                                    const _canCancelPayment = canCancelPayment(payment);
                                    const _canReportPayment = canReportPayment(payment);
                                    const _canMarkPaymentReported = canMarkPaymentReported(payment);
                                    const _hasPaymentReporting = hasReporting && payment.has_reporting;

                                    return (
                                        <li class="InvoiceDetails__payments__item" key={payment.id}>
                                            <div class="InvoiceDetails__payments__item__primary">
                                                <span class="InvoiceDetails__payments__item__amount">
                                                    {formatAmount(payment.amount, invoice.currency)}
                                                </span>
                                                <span class="InvoiceDetails__payments__item__details">
                                                    <span class="InvoiceDetails__payments__item__date">
                                                        {payment.date.toReadable()}
                                                    </span>
                                                    {_hasPaymentReporting && (
                                                        <Badge
                                                            size="small"
                                                            type={(() => {
                                                                if (payment.reporting === null || payment.is_failed) {
                                                                    return BadgeType.DANGER;
                                                                }
                                                                return payment.reporting.mode === ReportingMode.MANUAL
                                                                    ? BadgeType.INFO
                                                                    : BadgeType.SUCCESS;
                                                            })()}
                                                            label={(() => {
                                                                if (payment.is_failed) {
                                                                    return __('payments.reporting.statuses.failed');
                                                                }
                                                                if (payment.reporting === null) {
                                                                    return __('payments.reporting.statuses.not-reported');
                                                                }
                                                                return payment.reporting.mode === ReportingMode.MANUAL
                                                                    ? __('payments.reporting.statuses.reported-manually')
                                                                    : __('payments.reporting.statuses.reported');
                                                            })()}
                                                        />
                                                    )}
                                                    {(payment.method !== null || payment.reference !== null) && (
                                                        <ul class="InvoiceDetails__payments__item__meta">
                                                            {payment.method !== null && (
                                                                <li class="InvoiceDetails__payments__item__meta__part">
                                                                    {__(`global.payment-methods.${payment.method}`)}
                                                                </li>
                                                            )}
                                                            {payment.reference !== null && (
                                                                <li class="InvoiceDetails__payments__item__meta__part">
                                                                    {payment.reference}
                                                                </li>
                                                            )}
                                                        </ul>
                                                    )}
                                                </span>
                                            </div>
                                            <Dropdown icon="ellipsis-v" type="transparent">
                                                <Button
                                                    icon="eye"
                                                    onClick={() => { handleShowPaymentDetails(payment); }}
                                                >
                                                    {___('details')}
                                                </Button>
                                                {_canReportPayment && (
                                                    <Button
                                                        icon="paper-plane"
                                                        onClick={() => { handleReportPayment(payment); }}
                                                    >
                                                        {__('payments.reporting.actions.report')}
                                                    </Button>
                                                )}
                                                {_canMarkPaymentReported && (
                                                    <Button
                                                        icon="clipboard-check"
                                                        onClick={() => { handleMarkPaymentReported(payment); }}
                                                    >
                                                        {__('payments.reporting.actions.mark-as-reported')}
                                                    </Button>
                                                )}
                                                {_canCancelPayment && (
                                                    <Button
                                                        icon="ban"
                                                        type="danger"
                                                        onClick={() => { handleCancelPayment(payment.id); }}
                                                    >
                                                        {___('cancel.label')}
                                                    </Button>
                                                )}
                                            </Dropdown>
                                        </li>
                                    );
                                })}
                            </ul>
                        );
                    })()}
                    <div class="InvoiceDetails__payments__summary">
                        <div class="InvoiceDetails__payments__summary__line">
                            <span class="InvoiceDetails__payments__summary__line__label">
                                {___('total')}
                            </span>
                            <span class="InvoiceDetails__payments__summary__line__value">
                                {formatAmount(totalPaid, invoice.currency)}
                            </span>
                        </div>
                        <div class="InvoiceDetails__payments__summary__line">
                            <span class="InvoiceDetails__payments__summary__line__label">
                                {___('remaining')}
                            </span>
                            <span class="InvoiceDetails__payments__summary__line__value">
                                {formatAmount(remainingAmount, invoice.currency)}
                            </span>
                        </div>
                    </div>
                </section>
            );
        };

        return (
            <div class="InvoiceDetails">
                <div class="InvoiceDetails__body">
                    <div class="InvoiceDetails__body__preview">
                        <div class="InvoiceDetails__body__preview__content">
                            {((): JSX.Element | null => {
                                if (!isPreviewReady) {
                                    return null;
                                }

                                const ___ = (_status: string): string => (
                                    isCreditNote
                                        ? __(`global.credit-note-status.${_status}`)
                                        : __(`global.invoice-status.${_status}`)
                                );

                                const label: string | null = (() => {
                                    if (invoice.status === InvoiceStatus.DRAFT) {
                                        return ___('draft');
                                    }
                                    if (invoice.status === InvoiceStatus.OBSOLETE) {
                                        return ___('obsolete');
                                    }
                                    if (invoice.status === InvoiceStatus.CANCELLED) {
                                        return ___('cancelled');
                                    }
                                    if (invoice.status === InvoiceStatus.PAID) {
                                        return isRefundContext && !isCreditNote
                                            ? ___('refunded')
                                            : ___('paid');
                                    }
                                    return null;
                                })();
                                if (label === null) {
                                    return null;
                                }

                                const _classNames = [
                                    'InvoiceDetails__body__preview__ribbon',
                                    `InvoiceDetails__body__preview__ribbon--${invoice.status}`,
                                ];

                                return (
                                    <div class={_classNames}>
                                        <span class="InvoiceDetails__body__preview__ribbon__label">
                                            <span class="InvoiceDetails__body__preview__ribbon__label__text">
                                                {label}
                                            </span>
                                        </span>
                                    </div>
                                );
                            })()}
                            <Pdf
                                ref="preview"
                                src={invoice.url.pdf}
                                onReady={handlePreviewReady}
                            />
                        </div>
                    </div>
                </div>
                <aside class="InvoiceDetails__sidebar">
                    <header class="InvoiceDetails__header">
                        <h2 class="InvoiceDetails__header__title">
                            {((): string => {
                                const _type = isCreditNote ? 'credit-note' : 'invoice';
                                if (invoice.number === undefined) {
                                    return __(`title.draft.${_type}`, {
                                        date: invoice.created_at.format('L'),
                                        hour: invoice.created_at.format('HH:mm'),
                                    });
                                }
                                return __(`title.${_type}`, { number: invoice.number });
                            })()}
                        </h2>
                        <Button
                            icon="times"
                            onClick={handleClose}
                            class="InvoiceDetails__header__close-button"
                        />
                    </header>
                    <div class="InvoiceDetails__sub-header">
                        <div class="InvoiceDetails__amount">
                            <span class="InvoiceDetails__amount__total">
                                {(
                                    isCreditNote
                                        ? formatAmount(invoice.total_with_taxes.negated(), invoice.currency)
                                        : formatAmount(invoice.total_with_taxes, invoice.currency)
                                )}
                            </span>
                            {showDetailedTotals && (
                                <span class="InvoiceDetails__amount__taxes">
                                    {__('global.including-taxes', {
                                        amount: (
                                            isCreditNote
                                                ? formatAmount(totalTaxes!.negated(), invoice.currency)
                                                : formatAmount(totalTaxes!, invoice.currency)
                                        ),
                                    })}
                                </span>
                            )}
                        </div>
                        <div class="InvoiceDetails__status">
                            {(() => {
                                if (!isStatusEditable) {
                                    return (
                                        <StatusBadge
                                            size="large"
                                            invoice={invoice}
                                        />
                                    );
                                }

                                return (
                                    <BadgeSelect
                                        options={statusOptions}
                                        value={status!}
                                        disabled={isSaving}
                                        readonly={!isTeamMember}
                                        onChange={handleStatusChange}
                                    />
                                );
                            })()}
                        </div>
                    </div>
                    {renderAlerts()}
                    <div class="InvoiceDetails__sidebar__body">
                        <div class="InvoiceDetails__infos">
                            <div class="InvoiceDetails__info">
                                <span class="InvoiceDetails__info__label">
                                    {__('global.client')}
                                </span>
                                <div class="InvoiceDetails__info__value InvoiceDetails__client">
                                    <span class="InvoiceDetails__client__name">
                                        {buyerName}
                                    </span>
                                </div>
                            </div>
                            {(!isDraft || !isCreditNote) && (
                                <div class="InvoiceDetails__info-row">
                                    {(!isDraft && !isObsolete) && (
                                        <div class="InvoiceDetails__info">
                                            <span class="InvoiceDetails__info__label">
                                                {__('issue-date')}
                                            </span>
                                            <span class="InvoiceDetails__info__value">
                                                {invoice.date!.format('LL')}
                                            </span>
                                        </div>
                                    )}
                                    {(!isCreditNote && !invoice.is_internal) && (
                                        <div class="InvoiceDetails__info">
                                            <span class="InvoiceDetails__info__label">
                                                {(
                                                    invoice.due_date !== null || invoice.due_delay === null
                                                        ? __('expiry-date.fixed')
                                                        : __('expiry-date.delay')
                                                )}
                                            </span>
                                            <span class="InvoiceDetails__info__value">
                                                {invoice.due_date?.format('LL') ?? (
                                                    invoice.due_delay !== null
                                                        ? (
                                                            invoice.due_delay > 0
                                                                ? __('payment-terms.with-delay', { days: invoice.due_delay }, invoice.due_delay)
                                                                : __('payment-terms.immediately')
                                                        )
                                                        : (
                                                            <span class="InvoiceDetails__info__value__empty">
                                                                {__('global.not-specified')}
                                                            </span>
                                                        )
                                                )}
                                            </span>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                        {renderReporting()}
                        {parentEstimate !== null && (
                            <section class="InvoiceDetails__parent-estimate">
                                <h3 class="InvoiceDetails__parent-estimate__title">
                                    {__('parent-estimate.title')}
                                </h3>
                                <div
                                    role={canOpenModal ? 'button' : undefined}
                                    class={[
                                        'InvoiceDetails__parent-estimate__content',
                                        { 'InvoiceDetails__parent-estimate__content--clickable': canOpenModal },
                                    ]}
                                    onClick={canOpenModal ? handleShowParentEstimate : () => {}}
                                >
                                    <div class="InvoiceDetails__parent-estimate__content__info">
                                        <span class="InvoiceDetails__parent-estimate__content__number">
                                            {((): string => {
                                                if (!('number' in parentEstimate) || parentEstimate.number === undefined) {
                                                    const displayDate = parentEstimate.date ?? parentEstimate.created_at;
                                                    return __('parent-estimate.label.without-number', {
                                                        date: displayDate.format('L'),
                                                        hour: displayDate.format('HH:mm'),
                                                    });
                                                }
                                                return __('parent-estimate.label.with-number', {
                                                    number: parentEstimate.number,
                                                });
                                            })()}
                                        </span>
                                        <span class="InvoiceDetails__parent-estimate__content__amount">
                                            {formatAmount(parentEstimate.total_with_taxes, parentEstimate.currency)}
                                        </span>
                                    </div>
                                    <EstimateStatusBadge estimate={parentEstimate} />
                                </div>
                            </section>
                        )}
                        {parentInvoice !== null && (
                            <section class="InvoiceDetails__parent-invoice">
                                <h3 class="InvoiceDetails__parent-invoice__title">
                                    {(() => {
                                        const _type = parentInvoice.is_credit_note ? 'credit-note' : 'invoice';
                                        return __(`parent-invoice.title.${_type}`);
                                    })()}
                                </h3>
                                <div
                                    role={canOpenModal ? 'button' : undefined}
                                    class={[
                                        'InvoiceDetails__parent-invoice__content',
                                        { 'InvoiceDetails__parent-invoice__content--clickable': canOpenModal },
                                    ]}
                                    onClick={canOpenModal ? handleShowParentInvoice : () => {}}
                                >
                                    <div class="InvoiceDetails__parent-invoice__content__info">
                                        <span class="InvoiceDetails__parent-invoice__content__number">
                                            {((): string => {
                                                const _type = parentInvoice.is_credit_note ? 'credit-note' : 'invoice';
                                                if (parentInvoice.number === undefined) {
                                                    return __(`parent-invoice.label.without-number.${_type}`, {
                                                        date: parentInvoice.created_at.format('L'),
                                                        hour: parentInvoice.created_at.format('HH:mm'),
                                                    });
                                                }
                                                return __(`parent-invoice.label.with-number.${_type}`, {
                                                    number: parentInvoice.number,
                                                });
                                            })()}
                                        </span>
                                        <span class="InvoiceDetails__parent-invoice__content__amount">
                                            {(
                                                parentInvoice.is_credit_note
                                                    ? formatAmount(parentInvoice.total_with_taxes.negated(), parentInvoice.currency)
                                                    : formatAmount(parentInvoice.total_with_taxes, parentInvoice.currency)
                                            )}
                                        </span>
                                    </div>
                                    <StatusBadge invoice={parentInvoice} />
                                </div>
                            </section>
                        )}
                        {childInvoices.length > 0 && (
                            <section class="InvoiceDetails__child-invoices">
                                <h3 class="InvoiceDetails__child-invoices__title">
                                    {(() => {
                                        const _type = childInvoices[0].is_credit_note ? 'credit-note' : 'invoice';
                                        return __(`child-invoice.title.${_type}`, {}, childInvoices.length);
                                    })()}
                                </h3>
                                <ul class="InvoiceDetails__child-invoices__list">
                                    {childInvoices.map((childInvoice: InvoiceExcerpt) => (
                                        <li
                                            key={childInvoice.id}
                                            role={canOpenModal ? 'button' : undefined}
                                            class={[
                                                'InvoiceDetails__child-invoices__item',
                                                {
                                                    'InvoiceDetails__child-invoices__item--clickable': canOpenModal,
                                                    'InvoiceDetails__child-invoices__item--inactive': childInvoice.is_cancelled,
                                                },
                                            ]}
                                            onClick={(
                                                canOpenModal
                                                    ? () => { handleShowChildInvoice(childInvoice.id); }
                                                    : () => {}
                                            )}
                                        >
                                            <div class="InvoiceDetails__child-invoices__item__info">
                                                <span class="InvoiceDetails__child-invoices__item__number">
                                                    {((): string => {
                                                        const _type = childInvoice.is_credit_note ? 'credit-note' : 'invoice';
                                                        if (childInvoice.number === undefined) {
                                                            return __(`child-invoice.label.draft.${_type}`, {
                                                                date: childInvoice.created_at.format('L'),
                                                                hour: childInvoice.created_at.format('HH:mm'),
                                                            });
                                                        }
                                                        return __(`child-invoice.label.${_type}`, {
                                                            number: childInvoice.number,
                                                        });
                                                    })()}
                                                </span>
                                                <span class="InvoiceDetails__child-invoices__item__amount">
                                                    {(
                                                        childInvoice.is_credit_note
                                                            ? formatAmount(childInvoice.total_with_taxes.negated(), childInvoice.currency)
                                                            : formatAmount(childInvoice.total_with_taxes, childInvoice.currency)
                                                    )}
                                                </span>
                                            </div>
                                            <StatusBadge invoice={childInvoice} />
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                        {prepaymentInvoices.length > 0 && (
                            <section class="InvoiceDetails__prepayment-invoices">
                                <h3 class="InvoiceDetails__prepayment-invoices__title">
                                    {__('prepayment-invoices.title')}
                                </h3>
                                <ul class="InvoiceDetails__prepayment-invoices__list">
                                    {prepaymentInvoices.map((prepaymentInvoice: InvoiceExcerpt) => (
                                        <li
                                            key={prepaymentInvoice.id}
                                            role={canOpenModal ? 'button' : undefined}
                                            class={[
                                                'InvoiceDetails__prepayment-invoices__item',
                                                { 'InvoiceDetails__prepayment-invoices__item--clickable': canOpenModal },
                                            ]}
                                            onClick={(
                                                canOpenModal
                                                    ? () => { handleShowPrepaymentInvoice(prepaymentInvoice.id); }
                                                    : () => {}
                                            )}
                                        >
                                            <div class="InvoiceDetails__prepayment-invoices__item__info">
                                                <span class="InvoiceDetails__prepayment-invoices__item__number">
                                                    {((): string => {
                                                        const _type = prepaymentInvoice.is_credit_note ? 'credit-note' : 'invoice';
                                                        if (prepaymentInvoice.number === undefined) {
                                                            return __(`prepayment-invoices.label.draft.${_type}`, {
                                                                date: prepaymentInvoice.created_at.format('L'),
                                                                hour: prepaymentInvoice.created_at.format('HH:mm'),
                                                            });
                                                        }
                                                        return __(`prepayment-invoices.label.${_type}`, {
                                                            number: prepaymentInvoice.number,
                                                        });
                                                    })()}
                                                </span>
                                                <span class="InvoiceDetails__prepayment-invoices__item__amount">
                                                    {(
                                                        prepaymentInvoice.is_credit_note
                                                            ? formatAmount(prepaymentInvoice.total_with_taxes.negated(), prepaymentInvoice.currency)
                                                            : formatAmount(prepaymentInvoice.total_with_taxes, prepaymentInvoice.currency)
                                                    )}
                                                </span>
                                            </div>
                                            <StatusBadge invoice={prepaymentInvoice} />
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                        {renderPayments()}
                        <div class="InvoiceDetails__footer">
                            {suggestsCloudSubscription && (
                                <Ad icon="cloud" url="https://loxya.cloud">
                                    {(() => {
                                        const _variant = isDraft ? 'draft' : 'published';
                                        return __t(`reporting.cloud-ad.${_variant}`);
                                    })()}
                                </Ad>
                            )}
                            <div class="InvoiceDetails__actions">
                                {((): JSX.Element[] => {
                                    // - Brouillon finalisable.
                                    if (isDraft && canFinalize) {
                                        return [
                                            <div class="InvoiceDetails__actions__row">
                                                <Button
                                                    type="primary"
                                                    icon="check"
                                                    loading={isFinalizing}
                                                    onClick={handleFinalize}
                                                    class="InvoiceDetails__actions__row__button"
                                                >
                                                    {__('actions.finalize')}
                                                </Button>
                                                {renderMoreActions()}
                                            </div>,
                                        ];
                                    }

                                    const rows: JSX.Element[] = [];

                                    // - Bouton de régularisation par annulation (avoir,
                                    //   ou facture interne pour un avoir).
                                    if (canRegularizeWithCancellation) {
                                        rows.push(
                                            <div class="InvoiceDetails__actions__row">
                                                <Button
                                                    type="danger"
                                                    icon="file-alt:regular"
                                                    class="InvoiceDetails__actions__row__button"
                                                    disabled={!canCreateCancellation}
                                                    loading={isCancelling}
                                                    tooltip={(() => {
                                                        if (isBuyerTrashed) {
                                                            return __t('tooltips.buyer-trashed');
                                                        }
                                                        if (!isBuyerInvoiceable) {
                                                            return __t('tooltips.buyer-not-invoiceable');
                                                        }
                                                        return hasPaymentsAwaitingInvoiceTransmission
                                                            ? __('tooltips.transmission-required-before-cancelling')
                                                            : undefined;
                                                    })()}
                                                    onClick={handleCreateCancellation}
                                                >
                                                    {__t('actions.create-cancellation')}
                                                </Button>
                                            </div>,
                                        );
                                    }

                                    // - Bouton de reporting.
                                    const reportButton = (() => {
                                        if (!canReport && !canMarkReported) {
                                            return null;
                                        }

                                        if (canReport) {
                                            const isRetry = !isInvoiceUnreported || invoice.has_failures;
                                            return (
                                                <ButtonDropdown
                                                    icon="file-import"
                                                    type={!isRetry ? 'primary' : 'warning'}
                                                    label={((): string => {
                                                        if (isInvoiceUnreported) {
                                                            const _variant = invoice.has_data_reporting_only ? 'data-only' : 'default';
                                                            return invoice.has_failures
                                                                ? __(`actions.retry-report.${_variant}`)
                                                                : __(`actions.report.${_variant}`);
                                                        }
                                                        return __('actions.retry-report-payments', {}, unreportedPaymentsCount);
                                                    })()}
                                                    loading={isReporting}
                                                    onClick={handleReport}
                                                    class="InvoiceDetails__actions__row__button"
                                                    actions={[
                                                        {
                                                            type: !isRetry ? 'primary' : 'default',
                                                            label: __t('actions.mark-as-reported'),
                                                            icon: 'clipboard-check',
                                                            onClick: handleMarkReported,
                                                        },
                                                    ]}
                                                />
                                            );
                                        }

                                        return (
                                            <Button
                                                type="primary"
                                                icon="clipboard-check"
                                                loading={isReporting}
                                                onClick={handleMarkReported}
                                                class="InvoiceDetails__actions__row__button"
                                            >
                                                {__t('actions.mark-as-reported')}
                                            </Button>
                                        );
                                    })();
                                    if (reportButton !== null) {
                                        rows.push(
                                            <div class="InvoiceDetails__actions__row">
                                                {reportButton}
                                            </div>,
                                        );
                                    }

                                    // - Bouton de prise en charge manuelle, la transmission
                                    //   n'ayant plus de suite et le document n'étant pas annulable.
                                    if (canMarkManuallyHandled) {
                                        rows.push(
                                            <div class="InvoiceDetails__actions__row">
                                                <Button
                                                    type="primary"
                                                    icon="check"
                                                    onClick={handleMarkManuallyHandled}
                                                    class="InvoiceDetails__actions__row__button"
                                                >
                                                    {__t('actions.mark-as-manually-handled')}
                                                </Button>
                                            </div>,
                                        );
                                    }

                                    // - Bouton de remise du document, le réseau
                                    //   n'étant pas parvenu à le porter au client.
                                    if (canMarkDelivered) {
                                        rows.push(
                                            <div class="InvoiceDetails__actions__row">
                                                <Button
                                                    type="primary"
                                                    icon="paper-plane"
                                                    onClick={handleMarkDelivered}
                                                    class="InvoiceDetails__actions__row__button"
                                                >
                                                    {__t('actions.mark-as-delivered')}
                                                </Button>
                                            </div>,
                                        );
                                    }

                                    return rows.concat([
                                        <div class="InvoiceDetails__actions__row">
                                            {(() => {
                                                const _type = rows.length === 0 && !isOutdated ? 'primary' : 'secondary';

                                                if (invoice.url.ubl !== null) {
                                                    return (
                                                        <ButtonDropdown
                                                            icon="download"
                                                            type={_type}
                                                            class="InvoiceDetails__actions__row__button"
                                                            label={__('global.download')}
                                                            to={invoice.url.pdf}
                                                            download
                                                            actions={[
                                                                {
                                                                    label: __('actions.download-ubl'),
                                                                    type: _type,
                                                                    icon: 'file-code',
                                                                    target: invoice.url.ubl,
                                                                    download: true,
                                                                },
                                                            ]}
                                                        />
                                                    );
                                                }

                                                return (
                                                    <Button
                                                        type={_type}
                                                        icon="download"
                                                        class="InvoiceDetails__actions__row__button"
                                                        to={invoice.url.pdf}
                                                        download
                                                    >
                                                        {__('global.download')}
                                                    </Button>
                                                );
                                            })()}
                                            {renderMoreActions()}
                                        </div>,
                                    ]);
                                })()}
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        );
    },
});

export default InvoiceDetailsModal;
