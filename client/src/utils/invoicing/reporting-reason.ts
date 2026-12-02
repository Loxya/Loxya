/** Motifs des étapes de transmission électronique. */
enum ReportingReason {
    //
    // - Motifs choisis par le client (refus, litige, suspension, acceptation partielle).
    //   Ceux signalés comme tels peuvent aussi motiver un rejet de la plateforme.
    //

    /** Taux de TVA erroné. */
    VAT_RATE_INCORRECT = 'VAT_RATE_INCORRECT',

    /** Montant total erroné (peut aussi motiver un rejet de la plateforme). */
    TOTAL_AMOUNT_INCORRECT = 'TOTAL_AMOUNT_INCORRECT',

    /** Erreur de calcul (peut aussi motiver un rejet de la plateforme). */
    CALCULATION_ERROR = 'CALCULATION_ERROR',

    /** Mention légale manquante. */
    LEGAL_INFORMATION_MISSING = 'LEGAL_INFORMATION_MISSING',

    /** Erreur de destinataire. */
    INCORRECT_RECIPIENT = 'INCORRECT_RECIPIENT',

    /** Adresse de facturation électronique erronée (peut aussi motiver un rejet de la plateforme). */
    EINVOICING_ADDRESS_INCORRECT = 'EINVOICING_ADDRESS_INCORRECT',

    /** Transaction inconnue. */
    UNKNOWN_TRANSACTION = 'UNKNOWN_TRANSACTION',

    /** N° de commande incorrect ou manquant. */
    PO_REFERENCE_INCORRECT_OR_MISSING = 'PO_REFERENCE_INCORRECT_OR_MISSING',

    /** Référence contractuelle nécessaire au traitement manquante. */
    CONTRACT_REFERENCE_MISSING = 'CONTRACT_REFERENCE_MISSING',

    /**
     * Facture en doublon, déjà émise / reçue (peut aussi motiver un rejet de la plateforme).
     *
     * À ne pas confondre avec {@link ReportingReason.DUPLICATED_INVOICE}.
     */
    DUPLICATE_INVOICE = 'DUPLICATE_INVOICE',

    /** Double facturation. */
    DOUBLE_INVOICING = 'DOUBLE_INVOICING',

    /** Contrat terminé. */
    CONTRACT_TERMINATED = 'CONTRACT_TERMINATED',

    /** Émetteur inconnu. */
    UNKNOWN_ISSUER = 'UNKNOWN_ISSUER',

    /** Conditions financières incorrectes (Peppol uniquement). */
    FINANCE_TERMS_INCORRECT = 'FINANCE_TERMS_INCORRECT',

    /** Prix incorrects (Peppol uniquement). */
    PRICES_INCORRECT = 'PRICES_INCORRECT',

    /** SIRET erroné ou absent. */
    SIRET_INCORRECT_OR_MISSING = 'SIRET_INCORRECT_OR_MISSING',

    /** Code de routage absent ou erroné. */
    ROUTING_CODE_INCORRECT = 'ROUTING_CODE_INCORRECT',

    /** Référence incorrecte. */
    REFERENCE_INCORRECT = 'REFERENCE_INCORRECT',

    /** Prix unitaires incorrects. */
    UNIT_PRICE_INCORRECT = 'UNIT_PRICE_INCORRECT',

    /** Remise erronée. */
    DISCOUNT_INCORRECT = 'DISCOUNT_INCORRECT',

    /** Quantité facturée incorrecte. */
    QUANTITY_INCORRECT = 'QUANTITY_INCORRECT',

    /** Article facturé incorrect. */
    ITEM_INCORRECT = 'ITEM_INCORRECT',

    /** Qualité d'article livré insuffisante. */
    ITEM_QUALITY_INSUFFICIENT = 'ITEM_QUALITY_INSUFFICIENT',

    /** Problème de livraison. */
    DELIVERY_ISSUE = 'DELIVERY_ISSUE',

    /** Modalités de paiement incorrectes. */
    PAYMENT_TERMS_INCORRECT = 'PAYMENT_TERMS_INCORRECT',

    /** Coordonnées bancaires erronées. */
    BANK_DETAILS_INCORRECT = 'BANK_DETAILS_INCORRECT',

    /** Autre (le motif est alors précisé par un commentaire). */
    OTHER = 'OTHER',

    /** Justificatifs absents ou insuffisants. */
    MISSING_DOCUMENTS = 'MISSING_DOCUMENTS',

    //
    // - Rejets de la plateforme (en plus des motifs signalés plus haut).
    //

    /** Le document n'a pas passé les contrôles de validation. */
    VALIDATION_FAILURE = 'VALIDATION_FAILURE',

    /** La signature du document n'est pas valide. */
    INVALID_SIGNATURE = 'INVALID_SIGNATURE',

    /** Le document n'a pas pu être acheminé. */
    ROUTING_FAILURE = 'ROUTING_FAILURE',

    /**
     * Un document portant le même identifiant a déjà été transmis.
     *
     * À ne pas confondre avec {@link ReportingReason.DUPLICATE_INVOICE}.
     */
    DUPLICATED_INVOICE = 'DUPLICATED_INVOICE',

    /** L'envoi du document a échoué. */
    SENDING_FAILURE = 'SENDING_FAILURE',

    /** Les contrôles métier propres au secteur public (B2G) ont échoué. */
    B2G_CHECKS_FAILURE = 'B2G_CHECKS_FAILURE',

    /** Erreur de référence d'une pièce jointe. */
    ATTACHMENT_REFERENCE_ERROR = 'ATTACHMENT_REFERENCE_ERROR',

    /** Erreur d'association d'une pièce jointe. */
    ATTACHMENT_ASSOCIATION_ERROR = 'ATTACHMENT_ASSOCIATION_ERROR',

    //
    // - Fichier irrecevable.
    //

    /** Fichier vide. */
    EMPTY_FILE = 'EMPTY_FILE',

    /** Type de fichier non accepté. */
    INVALID_FILE_TYPE = 'INVALID_FILE_TYPE',

    /** Erreur de syntaxe du fichier. */
    SYNTAX_ERROR = 'SYNTAX_ERROR',

    /** Pièce jointe trop volumineuse. */
    ATTACHMENT_SIZE_EXCEEDED = 'ATTACHMENT_SIZE_EXCEEDED',

    /** Nom de pièce jointe invalide. */
    INVALID_ATTACHMENT_NAME = 'INVALID_ATTACHMENT_NAME',

    /** Pièce jointe vide. */
    EMPTY_ATTACHMENT = 'EMPTY_ATTACHMENT',

    /** Extension de pièce jointe non acceptée. */
    INVALID_ATTACHMENT_EXTENSION = 'INVALID_ATTACHMENT_EXTENSION',

    /** Fichier trop volumineux. */
    FILE_SIZE_EXCEEDED = 'FILE_SIZE_EXCEEDED',

    /** Fichier bloqué par le contrôle anti-virus. */
    ANTIVIRUS_FAILURE = 'ANTIVIRUS_FAILURE',

    //
    // - Issues d'un dépôt.
    //

    /** Le document n'a pas été remis au client, faute d'adresse de réception active. */
    NON_TRANSMISE = 'NON_TRANSMISE',

    //
    // - Rejets d'une déclaration d'encaissement.
    //

    /** La correction d'une déclaration n'a pas pu être appliquée. */
    CORRECTION_REJECTED = 'CORRECTION_REJECTED',
}

const REASON_LIST = new Set<string>(Object.values(ReportingReason));

/**
 * Indique si un motif est pris en charge (et donc traduit).
 *
 * @param reason - Le motif, tel que transmis par Loxya Cloud.
 *
 * @returns `true` si le motif est pris en charge, `false` sinon.
 */
export const isKnownReason = (reason: string): reason is ReportingReason => (
    REASON_LIST.has(reason)
);

/**
 * Indique si un motif doit être précisé par un commentaire.
 *
 * @param reason - Le motif, tel que transmis par Loxya Cloud.
 *
 * @returns `true` si un commentaire est attendu avec ce motif, `false` sinon.
 */
export const isMessageExpected = (reason: string): boolean => (
    reason === ReportingReason.OTHER
);

export default ReportingReason;
