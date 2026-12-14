<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/** Marquage comme lus d'événements de transmission de facture ou d'encaissement. */
final class ReadInvoiceReportingEventsRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param list<string> $reportingStatusXids Les identifiants des événements de transmission à marquer comme "lus".
     * @param list<string> $paymentStatusXids   Les identifiants des événements d'encaissement à marquer comme "lus".
     */
    public function __construct(
        private readonly array $reportingStatusXids,
        private readonly array $paymentStatusXids,
    ) {}

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/reporting/events/read';
    }

    protected function defaultBody(): array
    {
        return [
            'reporting' => $this->reportingStatusXids,
            'payments' => $this->paymentStatusXids,
        ];
    }
}
