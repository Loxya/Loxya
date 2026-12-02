<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Requests;

use Loxya\Services\Cloud\Data\Quotas;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/** Récupère les quotas d'utilisation de l'instance. */
final class GetQuotasRequest extends Request
{
    protected Method $method = Method::GET;

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/quotas';
    }

    #[\Override]
    public function createDtoFromResponse(Response $response): ?Quotas
    {
        if ($response->failed()) {
            return null;
        }

        try {
            return Quotas::fromArray($response->array());
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                "Unusable quotas payload.",
                previous: $e,
            );
        }
    }
}
