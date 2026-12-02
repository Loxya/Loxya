/** Mode de transmission électronique des factures. */
enum InvoiceTransmissionMode {
    /**
     * Transmission automatisée.
     *
     * Le e-invoicing ou e-reporting des factures est transmis
     * automatiquement (une facture non transmise est en erreur).
     */
    AUTO = 'auto',

    /**
     * Transmission manuelle.
     *
     * La transmission e-invoicing ou e-reporting est
     * déclenchée à la main, depuis l'interface.
     */
    MANUAL = 'manual',
}

export default InvoiceTransmissionMode;
