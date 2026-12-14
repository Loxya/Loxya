<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Remise en "non lus" de tous les événements de
 * transmission de facture et d'encaissement déjà lus.
 */
final class ReplayInvoiceReportingEventsRequest extends Request
{
    protected Method $method = Method::POST;

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/reporting/events/replay';
    }
}
