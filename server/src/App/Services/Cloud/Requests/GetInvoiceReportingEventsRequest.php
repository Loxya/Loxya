<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Requests;

use Loxya\Services\Cloud\Data\InvoiceReportingEvents;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * Récupère les événements des transmissions et encaissements des factures.
 * (uniquement les événements non récupérés)
 */
final class GetInvoiceReportingEventsRequest extends Request
{
    protected Method $method = Method::GET;

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/reporting/events';
    }

    #[\Override]
    public function createDtoFromResponse(Response $response): ?InvoiceReportingEvents
    {
        if ($response->failed()) {
            return null;
        }

        try {
            return InvoiceReportingEvents::fromArray($response->array());
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                "Unusable invoice reporting events payload.",
                previous: $e,
            );
        }
    }
}
