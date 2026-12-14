<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Requests;

use GuzzleHttp\RequestOptions;
use Loxya\Support\Math\Decimal;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Transmet un encaissement d'une facture électronique.
 *
 * @phpstan-type Tax array{ rate: Decimal, amount: Decimal }
 */
final class ReportInvoicePaymentRequest extends Request implements HasBody
{
    use HasJsonBody;

    /** Délai maximum, en secondes, pour l'obtention d'une réponse. */
    private const int REQUEST_TIMEOUT = 45;

    protected Method $method = Method::POST;

    /**
     * @param string             $xid       L'identifiant de la facture encaissée, tel que
     *                                      Loxya Cloud l'a retourné lors du dépôt.
     * @param int|string         $reference La référence de l'encaissement, qui permet à Loxya Cloud
     *                                      de reconnaître un envoi rejoué et de ne pas le signaler
     *                                      une seconde fois.
     * @param \DateTimeInterface $date      La date de l'encaissement, au format `Y-m-d`.
     * @param iterable<Tax>      $taxes     La ventilation par taux de la part encaissée.
     */
    public function __construct(
        private readonly string $xid,
        private readonly int|string $reference,
        private readonly \DateTimeInterface $date,
        private readonly iterable $taxes,
    ) {}

    #[\Override]
    public function resolveEndpoint(): string
    {
        return sprintf('/reporting/invoices/%s/payments', urlencode($this->xid));
    }

    #[\Override]
    protected function defaultConfig(): array
    {
        return [RequestOptions::TIMEOUT => static::REQUEST_TIMEOUT];
    }

    protected function defaultBody(): array
    {
        return [
            'reference' => (string) $this->reference,
            'date' => $this->date->format('Y-m-d'),
            'taxes' => array_map(
                static fn (array $tax): array => [
                    'rate' => (string) $tax['rate'],
                    'amount' => (string) $tax['amount'],
                ],
                iterator_to_array($this->taxes),
            ),
        ];
    }
}
