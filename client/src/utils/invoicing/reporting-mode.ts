/** Mode de reporting d'une facture ou d'un paiement. */
enum ReportingMode {
    /**
     * Facturation électronique (E-invoicing).
     *
     * La facture complète transite par le canal e-invoicing
     * (y compris le paiement via statut donc).
     */
    EINVOICING = 'EINVOICING',

    /**
     * Reporting de données (E-reporting).
     *
     * Seules les données de la facture ou du paiement sont transmis.
     */
    EREPORTING = 'EREPORTING',

    /**
     * Transmis manuellement (hors Loxya).
     *
     * L'utilisateur a effectué le reporting par un autre moyen
     * (plateforme tierce). Loxya n'en assure pas le suivi.
     */
    MANUAL = 'MANUAL',
}

export default ReportingMode;
