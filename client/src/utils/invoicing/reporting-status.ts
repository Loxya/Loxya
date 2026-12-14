/** Statut de reporting (e-invoicing) d'une facture. */
enum InvoiceReportingStatus {
    /** Facture déposée (200). */
    SUBMITTED = 'SUBMITTED',

    /** Facture émise par la plateforme d'envoi (201). */
    ISSUED = 'ISSUED',

    /** Facture reçue par la plateforme de réception (202). */
    RECEIVED = 'RECEIVED',

    /** Facture mise à disposition par la plateforme de réception (203). */
    MADE_AVAILABLE = 'MADE_AVAILABLE',

    /** Le destinataire a accusé réception de la facture (204). */
    IN_HAND = 'IN_HAND',

    /** Le destinataire a accepté la facture dans son intégralité. (205). */
    APPROVED = 'APPROVED',

    /** Le destinataire n'a accepté que partiellement la facture (206). */
    PARTIALLY_APPROVED = 'PARTIALLY_APPROVED',

    /** Le destinataire est en désaccord avec tout ou partie de la facture (207). */
    DISPUTED = 'DISPUTED',

    /** Le traitement de la facture est suspendu en attente de justificatifs. */
    SUSPENDED = 'SUSPENDED',

    /** Le fournisseur a fourni les justificatifs complémentaires attendus. */
    COMPLETED = 'COMPLETED',

    /** Le destinataire refuse la facture dans son intégralité (210). */
    REFUSED = 'REFUSED',

    /**
     * Le destinataire informe avoir réalisé le paiement de la facture, ou le
     * fournisseur informe avoir réalisé le remboursement de la facture (211).
     */
    PAYMENT_SENT = 'PAYMENT_SENT',

    /**
     * Le fournisseur informe avoir reçu un paiement partiel ou total
     * de la facture (212).
     */
    PAYMENT_RECEIVED = 'PAYMENT_RECEIVED',

    /**
     * L'un des contrôles fonctionnels réalisés par la plateforme
     * d'émission ou de réception a détecté une anomalie sur la facture (213).
     */
    REJECTED = 'REJECTED',

    /**
     * L'un des contrôles fonctionnels réalisés par la plateforme
     * d'émission a détecté une anomalie sur la facture.
     */
    UNACCEPTABLE = 'UNACCEPTABLE',

    /**
     * Le fournisseur a annulé la facture à la suite
     * d'un litige, son traitement s'arrête là.
     */
    CANCELLED = 'CANCELLED',
}

/** Les statuts des étapes que le destinataire motive lui-même. */
const MESSAGE_ALLOWED_STATUSES: InvoiceReportingStatus[] = [
    InvoiceReportingStatus.PARTIALLY_APPROVED,
    InvoiceReportingStatus.DISPUTED,
    InvoiceReportingStatus.SUSPENDED,
    InvoiceReportingStatus.REFUSED,
];

/**
 * Indique si une étape peut être précisée par un commentaire du destinataire.
 *
 * C'est le cas des étapes qu'il motive lui-même, à la différence des
 * rejets de la plateforme dont le message, technique, ne lui est pas destiné.
 *
 * @param status - Le statut de l'étape.
 *
 * @returns `true` si l'étape peut porter un commentaire du destinataire, `false` sinon.
 */
export const isMessageAllowed = (status: InvoiceReportingStatus): boolean => (
    MESSAGE_ALLOWED_STATUSES.includes(status)
);

export default InvoiceReportingStatus;
