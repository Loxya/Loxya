<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Requests;

use Loxya\Services\Cloud\Data\Subscription;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/** Récupère l'état de l'abonnement. */
final class GetSubscriptionRequest extends Request
{
    protected Method $method = Method::GET;

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/subscription';
    }

    #[\Override]
    public function createDtoFromResponse(Response $response): ?Subscription
    {
        if ($response->failed()) {
            return null;
        }

        try {
            return Subscription::fromArray($response->array());
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                "Unusable subscription payload.",
                previous: $e,
            );
        }
    }
}
