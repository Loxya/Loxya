import InvoiceReportingStatus from '@/utils/invoicing/reporting-status';

/** Niveaux d'une étape de la transmission, selon son statut. */
export enum Level {
    /** Étape neutre (e.g. facture annulée sans avoir été transmise). */
    DEFAULT = 'default',

    /** Étape en cours de traitement. */
    INFO = 'info',

    /** Étape aboutie (e.g. facture acceptée, payée). */
    SUCCESS = 'success',

    /** Étape qui demande une action (e.g. litige, suspension). */
    WARNING = 'warning',

    /** Étape en échec (e.g. refus, rejet). */
    DANGER = 'danger',
}

/**
 * Récupère le niveau d'une étape de la transmission à partir de son statut.
 *
 * @param status - Le statut de l'étape.
 *
 * @returns Le niveau correspondant au statut.
 */
export const fromReportingStatus = (status: InvoiceReportingStatus): Level => {
    const statusLevel = {
        [InvoiceReportingStatus.SUBMITTED]: Level.INFO,
        [InvoiceReportingStatus.ISSUED]: Level.INFO,
        [InvoiceReportingStatus.RECEIVED]: Level.INFO,
        [InvoiceReportingStatus.MADE_AVAILABLE]: Level.INFO,
        [InvoiceReportingStatus.IN_HAND]: Level.INFO,
        [InvoiceReportingStatus.APPROVED]: Level.SUCCESS,
        [InvoiceReportingStatus.PARTIALLY_APPROVED]: Level.WARNING,
        [InvoiceReportingStatus.DISPUTED]: Level.WARNING,
        [InvoiceReportingStatus.SUSPENDED]: Level.WARNING,
        [InvoiceReportingStatus.COMPLETED]: Level.INFO,
        [InvoiceReportingStatus.REFUSED]: Level.DANGER,
        [InvoiceReportingStatus.PAYMENT_SENT]: Level.SUCCESS,
        [InvoiceReportingStatus.PAYMENT_RECEIVED]: Level.SUCCESS,
        [InvoiceReportingStatus.REJECTED]: Level.DANGER,
        [InvoiceReportingStatus.UNACCEPTABLE]: Level.DANGER,
        [InvoiceReportingStatus.CANCELLED]: Level.DANGER,
    } as const;
    return statusLevel[status] ?? Level.DEFAULT;
};

export default Level;
