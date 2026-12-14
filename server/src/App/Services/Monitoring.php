<?php
declare(strict_types=1);

namespace Loxya\Services;

use Carbon\CarbonImmutable;
use Loxya\Config\Config;
use Loxya\Services\Monitoring\Exceptions\RateLimitedException;
use Loxya\Services\Monitoring\HttpClient;
use Sentry\Client;
use Sentry\ClientBuilder;
use Sentry\ClientInterface;
use Sentry\EventType;
use Sentry\HttpClient\HttpClient as SentryHttpClient;
use Sentry\HttpClient\Request;
use Sentry\SentrySdk;
use Sentry\Transport\RateLimiter;

/** Suivi des erreurs de l'application. */
final class Monitoring
{
    private Logger $logger;

    /** Le suivi des erreurs a-t-il été démarré (qu'il soit actif ou non) ? */
    private bool $started = false;

    /** Le client du suivi des erreurs, une fois celui-ci démarré. */
    private ClientInterface|null $client = null;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    /**
     * Démarre le suivi des erreurs, s'il est activé dans la configuration.
     *
     * @throws \LogicException Si le suivi des erreurs a déjà été démarré.
     */
    public function start(): void
    {
        if ($this->started) {
            throw new \LogicException("Error monitoring has already been started.");
        }
        $this->started = true;

        $settings = Config::get('monitoring');
        if (Config::getEnv() === 'test' || !$settings['enabled']) {
            return;
        }

        $options = [
            'dsn' => $settings['dsn'],
            'release' => Config::getVersion(),
            'environment' => Config::getEnv(),
            'prefixes' => [ROOT_FOLDER],
            'in_app_exclude' => [ROOT_FOLDER . DS . 'vendors'],

            // - Le contenu des requêtes peut renfermer des données personnelles.
            'max_request_body_size' => 'never',
        ];

        // - Si le driver est Loxya, on utilise le client HTTP dédié.
        if ($settings['driver'] === 'loxya') {
            $options['dsn'] = HttpClient::DSN;
            $options['http_client'] = new HttpClient();
        }

        try {
            $client = ClientBuilder::create($options)->getClient();
        } catch (\Throwable $e) {
            $this->logger->warning(sprintf(
                "Unable to initialize error monitoring: %s",
                $e->getMessage(),
            ));
            return;
        }

        // - On rattache le client au hub global (= gestion des erreurs
        //   fatales, erreurs PHP et exceptions non interceptées).
        SentrySdk::init()->bindClient($client);

        $this->client = $client;
    }

    /**
     * Indique si le suivi des erreurs est actif.
     *
     * @return bool `true` si les erreurs sont remontées, `false` sinon.
     *
     * @throws \LogicException Si le suivi des erreurs n'a pas encore été démarré.
     */
    public function isEnabled(): bool
    {
        if (!$this->started) {
            throw new \LogicException("Error monitoring has not been started yet.");
        }
        return $this->client?->getOptions()->getDsn() !== null;
    }

    /**
     * Signale une erreur au suivi des erreurs.
     *
     * @param \Throwable $exception L'erreur à signaler.
     *
     * @throws \LogicException Si le suivi des erreurs n'est pas actif (@see {@link static::isEnabled()}).
     */
    public function captureException(\Throwable $exception): void
    {
        if (!$this->isEnabled()) {
            throw new \LogicException("Error monitoring is disabled.");
        }

        // - Via le hub global auquel le client a été rattaché dans `start`.
        SentrySdk::getCurrentHub()->captureException($exception);
    }

    /**
     * Relaie une remontée d'erreurs de l'interface (au format
     * "enveloppe") vers la destination du suivi des erreurs.
     *
     * @param string $rawEnvelope L'enveloppe à transmettre.
     *
     * @throws \LogicException           Si le suivi des erreurs n'a pas encore été démarré ou n'est pas actif.
     * @throws \InvalidArgumentException Si la remontée est illisible.
     * @throws RateLimitedException      S'il y a eu trop de remontées dans un court laps de temps.
     */
    public function relay(string $rawEnvelope): void
    {
        if (!$this->started) {
            throw new \LogicException("Error monitoring has not been started yet.");
        }

        $options = $this->client?->getOptions();
        if ($options?->getDsn() === null) {
            throw new \LogicException("Error monitoring is disabled.");
        }

        // - On parse l'enveloppe.
        [$rawHeader, $items] = array_pad(explode("\n", $rawEnvelope, 2), 2, '');
        $header = json_decode($rawHeader, true);
        if (!is_array($header)) {
            throw new \InvalidArgumentException("Unreadable monitoring envelope.");
        }

        // - On remplace le DSN factice par le DSN définitif.
        $header['dsn'] = (string) $options->getDsn();

        $envelope = json_encode($header, JSON_UNESCAPED_SLASHES) . "\n" . $items;

        $httpClient = $options->getHttpClient() ?? (
            new SentryHttpClient(Client::SDK_IDENTIFIER, Client::SDK_VERSION)
        );

        // - Transmission de l'envelope.
        $request = new Request();
        $request->setStringBody($envelope);
        try {
            $response = $httpClient->sendRequest($request, $options);
        } catch (\RuntimeException) {
            return;
        }

        // - Si la destination demande de ralentir les envois, on le signale.
        $rateLimiter = new RateLimiter();
        $rateLimiter->handleResponse($response);
        if ($rateLimiter->isRateLimited(EventType::event())) {
            $retryAt = CarbonImmutable::createFromTimestamp((
                $rateLimiter->getDisabledUntil(EventType::event())
            ));
            throw new RateLimitedException($retryAt);
        }
    }
}
