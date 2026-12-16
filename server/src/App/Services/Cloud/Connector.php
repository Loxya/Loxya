<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud;

use Carbon\CarbonImmutable;
use Fig\Http\Message\StatusCodeInterface as StatusCode;
use GuzzleHttp\Psr7\CachingStream;
use GuzzleHttp\RequestOptions;
use Loxya\Config\Config;
use Loxya\Services\Cache;
use Loxya\Support\RateLimit\Limit;
use Loxya\Support\RateLimit\RateLimitStore;
use Loxya\Support\Str;
use Psr\Http\Message\RequestInterface;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Connector as CoreConnector;
use Saloon\Http\PendingRequest;
use Saloon\Http\Request;
use Saloon\RateLimitPlugin\Contracts\RateLimitStore as RateLimitStoreInterface;
use Saloon\RateLimitPlugin\Traits\HasRateLimits;

/**
 * Connecteur pour Loxya Cloud.
 *
 * @phpstan-type Credentials array{ key: string, secret: string }
 */
final class Connector extends CoreConnector
{
    use HasRateLimits {
        bootHasRateLimits as private bootConnectorRateLimits;
    }

    /** Délai maximum, en secondes, pour l'établissement de la connexion. */
    private const int CONNECT_TIMEOUT = 10;

    /** Délai maximum, en secondes, pour l'obtention d'une réponse. */
    private const int REQUEST_TIMEOUT = 15;

    /** Nombre maximum de requêtes par minute. */
    private const int REQUESTS_PER_MINUTE = 100;

    /** Clé de l'entrée de cache retenant l'écart d'horloge avec Loxya Cloud. */
    private const string CLOCK_OFFSET_CACHE_KEY = 'cloud.clock-offset';

    /**
     * Écart d'horloge, en secondes, au-delà duquel
     * la correction n'est plus appliquée.
     *
     * Passé ce point ce n'est plus une dérive d'horloge mais autre
     * chose, et s'y aligner ne ferait que masquer la vraie cause.
     */
    private const int CLOCK_OFFSET_LIMIT = 6 * 60 * 60; // - 6 heures.

    /**
     * Nombre de rejeux lors d'un échec de requête.
     *
     * Une requête refusée pour horloge décalée est rejouée une fois, l'écart
     * ayant entre-temps été appris de la réponse (voir {@link handleRetry}).
     */
    public ?int $tries = 2;
    public ?bool $throwOnMaxTries = false;

    /** @var Credentials|null */
    private readonly array|null $credentials;

    private readonly Cache $cache;

    /**
     * Constructeur.
     *
     * @param Credentials|null $credentials Les identifiants Loxya Cloud à utiliser,
     *                                      ou `null` pour ceux de l'instance.
     * @param Cache|null       $cache       Le cache à utiliser, ou `null` pour celui
     *                                      de l'application.
     */
    public function __construct(array|null $credentials = null, Cache|null $cache = null)
    {
        $this->credentials = $credentials;
        $this->cache = $cache ?? container(Cache::class);

        // - Pas de limiteur en environnement de test.
        $this->rateLimitingEnabled = Config::getEnv() !== 'test';
    }

    /**
     * Récupère les identifiants permettant à l'instance de
     * s'authentifier auprès de Loxya Cloud.
     *
     * @return Credentials|null Les identifiants de l'instance, ou `null`
     *                          si l'instance n'a pas d'identifiants configurés.
     */
    public function getCredentials(): array|null
    {
        return $this->credentials ?? Config::getCloudCredentials();
    }

    /**
     * Indique si le connecteur dispose d'identifiants.
     *
     * @return bool `true` si des identifiants sont disponibles, `false` sinon.
     */
    public function hasCredentials(): bool
    {
        return $this->getCredentials() !== null;
    }

    #[\Override]
    public function resolveBaseUrl(): string
    {
        return Config::getEnv() === 'production'
            ? 'https://loxya.cloud/api/v1'
            : 'http://cloud.loxya.test/api/v1';
    }

    #[\Override]
    public function handleRetry(FatalRequestException|RequestException $exception, Request $request): bool
    {
        // - Pas de nouvelle tentative si on est pas dans le cas d'une "401: Unauthorized" ...
        $response = $exception instanceof RequestException ? $exception->getResponse() : null;
        if ($response === null || $response->status() !== StatusCode::STATUS_UNAUTHORIZED) {
            return false;
        }

        // - ... et que ce n'est pas une erreur de décalage d'horloge.
        try {
            $errorCode = $response->isJson() ? $response->json('code') : null;
        } catch (\JsonException) {
            $errorCode = null;
        }
        if ($errorCode !== ErrorCode::CLOCK_SKEW->value) {
            return false;
        }

        $serverTimeRaw = $response->header('Date');
        if (!is_string($serverTimeRaw) || $serverTimeRaw === '') {
            return false;
        }

        try {
            $serverTime = CarbonImmutable::parse($serverTimeRaw);
        } catch (\Throwable) {
            return false;
        }

        // - Si l'écart d'horloge est trop grand cache une autre cause, on ne s'aligne pas dans ce cas.
        $offset = $serverTime->getTimestampMs() - CarbonImmutable::now()->getTimestampMs();
        if (abs($offset) > (static::CLOCK_OFFSET_LIMIT * 1000)) {
            return false;
        }

        $cacheItem = $this->cache->getItem(static::CLOCK_OFFSET_CACHE_KEY);
        $cacheItem->set($offset);
        $this->cache->save($cacheItem);

        return true;
    }

    #[\Override]
    public function handlePsrRequest(RequestInterface $request, PendingRequest $pendingRequest): RequestInterface
    {
        $credentials = $this->getCredentials();
        if ($credentials === null) {
            throw new \LogicException("This instance has no Loxya Cloud credentials.");
        }
        ['key' => $key, 'secret' => $secret] = $credentials;

        // - Générer l'empreinte du corps le consomme, alors que l'envoi n'intervient
        //   qu'ensuite. Un flux qui ne se rembobine pas est donc enveloppé dans un
        //   tampon débordant sur disque, faute de quoi l'envoi partirait à vide.
        $body = $request->getBody();
        if (!$body->isSeekable()) {
            $body = new CachingStream($body);
            $request = $request->withBody($body);
        }

        // - Hash du body.
        $bodyHash = hash_init('sha256');
        while (!$body->eof()) {
            // - L'empreinte est calculée par tranches de 8 Ko.
            hash_update($bodyHash, $body->read(8192));
        }
        $body->rewind();
        $bodyHash = hash_final($bodyHash);

        $nonce = Str::rawUuid();
        $timestamp = (string) (CarbonImmutable::now()->getTimestampMs() + $this->getClockOffset());
        $signatureParts = [
            strtoupper($request->getMethod()),
            $request->getRequestTarget(),
            $key,
            $bodyHash,
            $timestamp,
            $nonce,
        ];
        $signature = hash_hmac('sha256', implode("\n", $signatureParts), $secret);

        return $request
            ->withHeader('X-Instance-Key', $key)
            ->withHeader('X-Timestamp', $timestamp)
            ->withHeader('X-Nonce', $nonce)
            ->withHeader('X-Signature', $signature);
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes
    // -
    // ------------------------------------------------------

    #[\Override]
    protected function defaultHeaders(): array
    {
        return [
            'Accept' => 'application/json',
            'User-Agent' => sprintf('Loxya/%s', Config::getVersion()),
        ];
    }

    #[\Override]
    protected function defaultConfig(): array
    {
        $config = [
            RequestOptions::CONNECT_TIMEOUT => static::CONNECT_TIMEOUT,
            RequestOptions::TIMEOUT => static::REQUEST_TIMEOUT,

            // - Ne suit pas les redirections car la signature
            //   couvre la cible exacte de la requête.
            RequestOptions::ALLOW_REDIRECTS => false,
        ];

        $proxy = Config::get('proxy');
        if ($proxy !== null && $proxy['enabled']) {
            $config[RequestOptions::PROXY] = sprintf('http://%s:%d', $proxy['host'], $proxy['port']);
        }

        return $config;
    }

    public function bootHasRateLimits(PendingRequest $pendingRequest): void
    {
        // - Une requête dotée de ses propres limites n'entame pas celles du connecteur.
        if (in_array(HasRateLimits::class, class_uses($pendingRequest->getRequest()), true)) {
            return;
        }
        $this->bootConnectorRateLimits($pendingRequest);
    }

    protected function getLimiterPrefix(): string
    {
        return 'cloud';
    }

    /** @return list<Limit> */
    protected function resolveLimits(): array
    {
        return [Limit::allow(static::REQUESTS_PER_MINUTE)->everyMinute()];
    }

    protected function resolveRateLimitStore(): RateLimitStoreInterface
    {
        return new RateLimitStore($this->cache);
    }

    /**
     * Récupère l'écart d'horloge appris de Loxya Cloud.
     *
     * @return int L'écart, en millisecondes, à ajouter à l'heure locale.
     */
    private function getClockOffset(): int
    {
        $cacheItem = $this->cache->getItem(static::CLOCK_OFFSET_CACHE_KEY);
        return $cacheItem->isHit() ? (int) $cacheItem->get() : 0;
    }
}
