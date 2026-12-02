<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Data;

use Carbon\CarbonImmutable;
use Loxya\Support\Invoicing\PaymentFailureStatus;

/**
 * Un événement d'encaissement.
 * (l'échec de la déclaration de celui-ci)
 */
final readonly class InvoiceReportingPaymentEvent
{
    /** L'identifiant sous lequel Loxya Cloud connaît la déclaration en échec. */
    private string $xid;

    /** L'identifiant de la transmission, tel que Loxya Cloud l'a retourné lors du dépôt. */
    private string $reportingXid;

    /** La nature de l'échec. */
    private PaymentFailureStatus $status;

    /** La date à laquelle la déclaration a échoué. */
    private CarbonImmutable $date;

    /** Le motif de l'échec, lorsque la plateforme en a donné un. */
    private string|null $reason;

    /** Le compte-rendu de la plateforme, lorsqu'elle en a rendu un. */
    private array|null $payload;

    /**
     * Permet de créer la représentation d'un événement d'encaissement.
     *
     * @param string               $xid          L'identifiant sous lequel Loxya Cloud connaît la déclaration.
     * @param string               $reportingXid L'identifiant de la transmission de la facture.
     * @param PaymentFailureStatus $status       La nature de l'échec.
     * @param CarbonImmutable      $date         La date de l'échec.
     * @param string|null          $reason       Le motif de l'échec, lorsqu'il y en a un.
     * @param array|null           $payload      Le compte-rendu de la plateforme, lorsqu'elle en a rendu un.
     */
    public function __construct(
        string $xid,
        string $reportingXid,
        PaymentFailureStatus $status,
        CarbonImmutable $date,
        string|null $reason,
        array|null $payload,
    ) {
        $this->xid = $xid;
        $this->reportingXid = $reportingXid;
        $this->status = $status;
        $this->date = $date;
        $this->reason = $reason;
        $this->payload = $payload;
    }

    /**
     * Retourne l'identifiant sous lequel Loxya Cloud connaît la déclaration en échec.
     *
     * @return string L'identifiant de la déclaration.
     */
    public function getXid(): string
    {
        return $this->xid;
    }

    /**
     * Retourne l'identifiant de la transmission de la facture dont l'encaissement a échoué.
     *
     * @return string L'identifiant de la transmission.
     */
    public function getReportingXid(): string
    {
        return $this->reportingXid;
    }

    /**
     * Retourne la nature de l'échec.
     *
     * @return PaymentFailureStatus La nature de l'échec.
     */
    public function getStatus(): PaymentFailureStatus
    {
        return $this->status;
    }

    /**
     * Retourne la date à laquelle la déclaration a échoué.
     *
     * @return CarbonImmutable La date de l'échec.
     */
    public function getDate(): CarbonImmutable
    {
        return $this->date;
    }

    /**
     * Retourne le motif de l'échec.
     *
     * @return string|null Le motif, ou `null` si la plateforme n'en a pas donné.
     */
    public function getReason(): string|null
    {
        return $this->reason;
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
