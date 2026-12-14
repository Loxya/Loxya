<?php
declare(strict_types=1);

namespace Loxya\Support\Invoicing;

use Loxya\Support\Arr;

/** Statut de reporting (e-invoicing) d'une facture. */
enum InvoiceReportingStatus: string
{
    /** Facture déposée (200). */
    case SUBMITTED = 'SUBMITTED';

    /** Facture émise par la plateforme d'envoi (201). */
    case ISSUED = 'ISSUED';

    /** Facture reçue par la plateforme de réception (202). */
    case RECEIVED = 'RECEIVED';

    /** Facture mise à disposition par la plateforme de réception (203). */
    case MADE_AVAILABLE = 'MADE_AVAILABLE';

    /** Le destinataire a accusé réception de la facture (204). */
    case IN_HAND = 'IN_HAND';

    /** Le destinataire a accepté la facture dans son intégralité. (205). */
    case APPROVED = 'APPROVED';

    /** Le destinataire n'a accepté que partiellement la facture (206). */
    case PARTIALLY_APPROVED = 'PARTIALLY_APPROVED';

    /** Le destinataire est en désaccord avec tout ou partie de la facture (207). */
    case DISPUTED = 'DISPUTED';

    /** Le traitement de la facture est suspendu en attente de justificatifs (208). */
    case SUSPENDED = 'SUSPENDED';

    /** Le fournisseur a fourni les justificatifs complémentaires attendus (209). */
    case COMPLETED = 'COMPLETED';

    /** Le destinataire refuse la facture dans son intégralité (210). */
    case REFUSED = 'REFUSED';

    /**
     * Le destinataire informe avoir réalisé le paiement de la facture, ou le
     * fournisseur informe avoir réalisé le remboursement de la facture (211).
     */
    case PAYMENT_SENT = 'PAYMENT_SENT';

    /**
     * Le fournisseur informe avoir reçu un paiement partiel ou total
     * de la facture (212).
     */
    case PAYMENT_RECEIVED = 'PAYMENT_RECEIVED';

    /**
     * L'un des contrôles fonctionnels réalisés par la plateforme
     * d'émission ou de réception a détecté une anomalie sur la facture (213).
     */
    case REJECTED = 'REJECTED';

    /**
     * L'un des contrôles fonctionnels réalisés par la plateforme
     * d'émission a détecté une anomalie sur la facture.
     */
    case UNACCEPTABLE = 'UNACCEPTABLE';

    /**
     * Le fournisseur a annulé la facture à la suite
     * d'un litige, son traitement s'arrête là.
     */
    case CANCELLED = 'CANCELLED';

    //
    // - Méthodes
    //

    /**
     * L'étape atteste-t-elle que le document est parvenu au client ?
     *
     * Note : Une étape de passage est aussi acceptée :
     * son acheminement ne dépend plus que des plateformes.
     *
     * @return bool `true` si le document est parti vers le client, `false` sinon.
     */
    public function isDelivered(): bool
    {
        // Note : Liste des statuts considérés comme NON transmis.
        return !Arr::in($this, [
            self::REJECTED,
            self::UNACCEPTABLE,
        ]);
    }

    /**
     * L'étape est-elle une étape de passage ?
     *
     * Une étape de passage est suivie d'une autre sans qu'aucune action humaine
     * ne soit attendue : son dépassement ne dépend que des plateformes.
     *
     * @return bool `true` si une autre étape doit suivre d'elle-même, `false` sinon.
     */
    public function isTransitional(): bool
    {
        // Note: La mise à disposition n'en fait pas partie : seule la réforme
        //       française l'impose à la plateforme du destinataire, là où un
        //       acheminement Peppol s'arrête normalement à la réception.
        return Arr::in($this, [
            self::SUBMITTED,
            self::ISSUED,
        ]);
    }

    /**
     * L'étape implique-t-elle un rejet par une des plateformes
     * (expéditeur, destinataire, administration) ?
     *
     * @return bool `true` si la pièce a été renvoyée, `false` sinon.
     */
    public function isRejected(): bool
    {
        return Arr::in($this, [
            self::REJECTED,
            self::UNACCEPTABLE,
        ]);
    }

    /**
     * L'étape clôt-elle la transmission sur un échec ?
     *
     * @return bool `true` si la transmission a définitivement échoué, `false` sinon.
     */
    public function isTerminalFailure(): bool
    {
        return Arr::in($this, [
            self::REFUSED,
            self::REJECTED,
            self::UNACCEPTABLE,
        ]);
    }

    /**
     * L'étape constitue-t-elle une anomalie ?
     *
     * @return bool `true` si l'étape demande une action, `false` sinon.
     */
    public function isIssue(): bool
    {
        return Arr::in($this, [
            self::REJECTED,
            self::UNACCEPTABLE,
            self::REFUSED,
            self::PARTIALLY_APPROVED,
            self::DISPUTED,
            self::SUSPENDED,
        ]);
    }

    /**
     * L'étape arrête-t-elle le cycle de vie de la facture ?
     *
     * @return bool `true` si plus aucune étape ne peut suivre, `false` sinon.
     */
    public function isTerminal(): bool
    {
        return Arr::in($this, [
            self::REFUSED,
            self::REJECTED,
            self::UNACCEPTABLE,
            self::CANCELLED,
        ]);
    }
}
