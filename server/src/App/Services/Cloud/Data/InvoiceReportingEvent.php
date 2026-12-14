<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Data;

use Carbon\CarbonImmutable;
use Loxya\Support\Invoicing\InvoiceReportingStatus;

/**
 * Un événement de transmission de facture.
 * (une étape atteinte par celle-ci)
 */
final readonly class InvoiceReportingEvent
{
    /** L'identifiant sous lequel Loxya Cloud connaît l'événement. */
    private string $xid;

    /** L'identifiant de la transmission, tel que Loxya Cloud l'a retourné lors du dépôt. */
    private string $reportingXid;

    /** La date à laquelle l'étape a été atteinte. */
    private CarbonImmutable $date;

    /** L'étape atteinte. */
    private InvoiceReportingStatus $status;

    /** Le motif de l'étape, lorsqu'elle en a un. */
    private string|null $reason;

    /** Le commentaire qui précise le motif, lorsqu'il y en a un. */
    private string|null $message;

    /** Le compte-rendu de la plateforme, lorsqu'elle en a rendu un. */
    private array|null $payload;

    /**
     * Permet de créer la représentation d'un événement de transmission de facture.
     *
     * @param string                 $xid          L'identifiant sous lequel Loxya Cloud connaît l'événement.
     * @param string                 $reportingXid L'identifiant de la transmission.
     * @param CarbonImmutable        $date         La date à laquelle l'étape a été atteinte.
     * @param InvoiceReportingStatus $status       L'étape atteinte.
     * @param string|null            $reason       Le motif de l'étape, lorsqu'elle en a un.
     * @param string|null            $message      Le commentaire qui précise le motif, lorsqu'il y en a un.
     * @param array|null             $payload      Le compte-rendu de la plateforme, lorsqu'elle en a rendu un.
     */
    public function __construct(
        string $xid,
        string $reportingXid,
        CarbonImmutable $date,
        InvoiceReportingStatus $status,
        string|null $reason,
        string|null $message,
        array|null $payload,
    ) {
        $this->xid = $xid;
        $this->reportingXid = $reportingXid;
        $this->date = $date;
        $this->status = $status;
        $this->reason = $reason;
        $this->message = $message;
        $this->payload = $payload;
    }

    /**
     * Retourne l'identifiant sous lequel Loxya Cloud connaît l'événement.
     *
     * @return string L'identifiant de l'événement.
     */
    public function getXid(): string
    {
        return $this->xid;
    }

    /**
     * Retourne l'identifiant de la transmission à laquelle se rapporte l'événement.
     *
     * @return string L'identifiant de la transmission.
     */
    public function getReportingXid(): string
    {
        return $this->reportingXid;
    }

    /**
     * Retourne la date à laquelle l'étape a été atteinte.
     *
     * @return CarbonImmutable La date de l'étape.
     */
    public function getDate(): CarbonImmutable
    {
        return $this->date;
    }

    /**
     * Retourne l'étape atteinte.
     *
     * @return InvoiceReportingStatus L'étape atteinte.
     */
    public function getStatus(): InvoiceReportingStatus
    {
        return $this->status;
    }

    /**
     * Retourne le motif de l'étape.
     *
     * @return string|null Le motif, ou `null` si l'étape n'en a pas.
     */
    public function getReason(): string|null
    {
        return $this->reason;
    }

    /**
     * Retourne le commentaire qui précise le motif de l'étape.
     *
     * @return string|null Le commentaire, ou `null` s'il n'y en a pas.
     */
    public function getMessage(): string|null
    {
        return $this->message;
    }

    /**
     * Retourne le compte-rendu de la plateforme.
     *
     * @return array|null Le compte-rendu, ou `null` si la plateforme n'en a pas rendu.
     */
    public function getPayload(): array|null
    {
        return $this->payload;
    }
}
