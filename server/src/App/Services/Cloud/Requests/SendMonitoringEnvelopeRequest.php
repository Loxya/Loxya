<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Requests;

use GuzzleHttp\RequestOptions;
use Loxya\Config\Config;
use Loxya\Services\Cache;
use Loxya\Support\RateLimit\Limit;
use Loxya\Support\RateLimit\RateLimitStore;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\RateLimitPlugin\Contracts\RateLimitStore as RateLimitStoreInterface;
use Saloon\RateLimitPlugin\Traits\HasRateLimits;
use Saloon\Traits\Body\HasStringBody;

/** Transmet une remontée d'erreurs de l'instance (au format "enveloppe"). */
final class SendMonitoringEnvelopeRequest extends Request implements HasBody
{
    use HasRateLimits;
    use HasStringBody;

    /** Délai maximum, en secondes, pour l'établissement de la connexion. */
    private const int CONNECT_TIMEOUT = 2;

    /** Délai maximum, en secondes, pour l'obtention d'une réponse. */
    private const int REQUEST_TIMEOUT = 3;

    /** Taille maximale, en octets, d'une remontée. */
    private const int MAX_ENVELOPE_SIZE = 1024 * 1024; // - 1 Mo.

    /** Nombre maximum de remontées par minute. */
    private const int REQUESTS_PER_MINUTE = 60;

    protected Method $method = Method::POST;

    /** La remontée, au format "envelope". */
    private readonly string $envelope;

    /**
     * @param string $envelope La remontée, au format "envelope".
     *
     * @throws \InvalidArgumentException Si la remontée est vide ou trop volumineuse.
     */
    public function __construct(string $envelope)
    {
        if ($envelope === '' || strlen($envelope) > static::MAX_ENVELOPE_SIZE) {
            throw new \InvalidArgumentException("Invalid monitoring envelope.");
        }

        $this->envelope = $envelope;

        // - Pas de limiteur en environnement de test.
        $this->rateLimitingEnabled = Config::getEnv() !== 'test';
    }

    #[\Override]
    public function resolveEndpoint(): string
    {
        return '/monitoring';
    }

    #[\Override]
    protected function defaultHeaders(): array
    {
        return [
            'Content-Type' => 'application/x-sentry-envelope',
        ];
    }

    protected function defaultBody(): string
    {
        return $this->envelope;
    }

    #[\Override]
    protected function defaultConfig(): array
    {
        return [
            RequestOptions::CONNECT_TIMEOUT => static::CONNECT_TIMEOUT,
            RequestOptions::TIMEOUT => static::REQUEST_TIMEOUT,
        ];
    }

    /** @return list<Limit> */
    protected function resolveLimits(): array
    {
        return [Limit::allow(static::REQUESTS_PER_MINUTE)->everyMinute()];
    }

    protected function resolveRateLimitStore(): RateLimitStoreInterface
    {
        $cache = container(Cache::class);
        return new RateLimitStore($cache);
    }
}
