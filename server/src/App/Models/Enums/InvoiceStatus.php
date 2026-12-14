<?php
declare(strict_types=1);

namespace Loxya\Models\Enums;

use Loxya\Support\Assert;
use Loxya\Support\Invoicing\InvoiceReportingStatus;

/** Statuts des factures. */
enum InvoiceStatus: string
{
    /** La facture est un brouillon, en attente de finalisation. */
    case DRAFT = 'draft';

    /**
     * La facture brouillon est obsolète.
     * (sa date d'échéance fixe est dépassée)
     */
    case OBSOLETE = 'obsolete';

    /** La facture n'a pas encore été envoyée. */
    case PENDING = 'pending';

    /** La facture a été envoyée. */
    case SENT = 'sent';

    /** La facture a été mise à disposition du destinataire. */
    case MADE_AVAILABLE = 'made-available';

    /** La facture a été acceptée par le destinataire. */
    case ACCEPTED = 'accepted';

    /**
     * Un paiement (pour une facture) ou un remboursement
     * (pour un avoir) a été signalé comme ayant été effectué.
     */
    case PAYMENT_REPORTED = 'payment-reported';

    /** Le paiement de la facture est en retard. */
    case OVERDUE = 'overdue';

    /** La facture a été partiellement payée. */
    case PARTIALLY_PAID = 'partially-paid';

    /** La facture a été payée. */
    case PAID = 'paid';

    /**
     * La transmission de la facture est contestée.
     * (partiellement acceptée, en litige, ou suspendue
     * dans l'attente de justificatifs)
     */
    case DISPUTED = 'disputed';

    /** La facture a été refusée par le destinataire. */
    case REFUSED = 'refused';

    /** Une erreur a été rencontrée lors de la transmission électronique. */
    case REPORTING_ERROR = 'reporting-error';

    /**
     * La transmission électronique est restée sans réponse de la
     * plateforme, bien au-delà du temps d'acheminement attendu.
     */
    case REPORTING_STALLED = 'reporting-stalled';

    /**
     * La facture a bien été déclarée à l'administration, mais n'a pas pu être
     * acheminée jusqu'au destinataire : c'est au vendeur de la lui transmettre.
     */
    case REPORTING_UNDELIVERED = 'reporting-undelivered';

    /** La facture a été annulée par un avoir (ou l'avoir, par une facture interne). */
    case CANCELLED = 'cancelled';

    /**
     * La facture est interne.
     *
     * Elle annule un document que le réseau n'a jamais reçu ou accepté : avoir
     * d'une facture non transmise, rejetée ou refusée, ou facture annulant un
     * avoir rejeté ou refusé. Elle n'a donc ni à être envoyée, ni à être payée.
     */
    case INTERNAL = 'internal';

    /**
     * Déduit le statut de facture correspondant à un statut de transmission
     * électronique, ou `null` si le statut ne doit rien dériver.
     *
     * @return self Le statut de facture correspondant, ou `null` si le
     *              statut ne doit rien dériver.
     */
    public static function fromReportingStatus(InvoiceReportingStatus $status): ?self
    {
        return match ($status) {
            InvoiceReportingStatus::REJECTED,
            InvoiceReportingStatus::UNACCEPTABLE => (
                self::REPORTING_ERROR
            ),
            InvoiceReportingStatus::PARTIALLY_APPROVED,
            InvoiceReportingStatus::DISPUTED,
            InvoiceReportingStatus::SUSPENDED => (
                self::DISPUTED
            ),
            InvoiceReportingStatus::REFUSED => (
                self::REFUSED
            ),
            InvoiceReportingStatus::SUBMITTED,
            InvoiceReportingStatus::ISSUED,
            InvoiceReportingStatus::RECEIVED => (
                self::SENT
            ),
            InvoiceReportingStatus::MADE_AVAILABLE,
            InvoiceReportingStatus::IN_HAND => (
                self::MADE_AVAILABLE
            ),
            InvoiceReportingStatus::APPROVED,
            InvoiceReportingStatus::COMPLETED => (
                self::ACCEPTED
            ),
            InvoiceReportingStatus::PAYMENT_SENT => (
                self::PAYMENT_REPORTED
            ),
            default => null,
        };
    }

    /**
     * Retourne les statuts de transmission correspondant aux statuts de facture donnés.
     *
     * @param self|self[] $statuses Le ou les statuts de facture concernés.
     *
     * @return list<InvoiceReportingStatus> Les statuts de transmission.
     */
    public static function toReportingStatuses(self|array $statuses): array
    {
        $statuses = !is_array($statuses) ? [$statuses] : $statuses;
        Assert::allIsInstanceOf($statuses, self::class);

        return array_values(array_filter(
            InvoiceReportingStatus::cases(),
            static fn (InvoiceReportingStatus $status) => (
                in_array(self::fromReportingStatus($status), $statuses, true)
            ),
        ));
    }
}
