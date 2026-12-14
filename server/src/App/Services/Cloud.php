<?php
declare(strict_types=1);

namespace Loxya\Services;

use Carbon\CarbonImmutable;
use Fig\Http\Message\StatusCodeInterface as StatusCode;
use Illuminate\Support\Collection;
use Loxya\Config\Config;
use Loxya\Models\Invoice;
use Loxya\Models\InvoicePayment;
use Loxya\Services\Cloud\Connector;
use Loxya\Services\Cloud\Data\InvoiceReportingEvents;
use Loxya\Services\Cloud\Data\Quotas;
use Loxya\Services\Cloud\Data\Subscription;
use Loxya\Services\Cloud\ErrorCode;
use Loxya\Services\Cloud\Exceptions\ApiException;
use Loxya\Services\Cloud\Exceptions\RateLimitedException;
use Loxya\Services\Cloud\Exceptions\UnavailableException;
use Loxya\Services\Cloud\Exceptions\UnusableResponseException;
use Loxya\Services\Cloud\Requests\GetInvoiceReportingEventsRequest;
use Loxya\Services\Cloud\Requests\GetQuotasRequest;
use Loxya\Services\Cloud\Requests\GetSubscriptionRequest;
use Loxya\Services\Cloud\Requests\ReadInvoiceReportingEventsRequest;
use Loxya\Services\Cloud\Requests\ReplayInvoiceReportingEventsRequest;
use Loxya\Services\Cloud\Requests\ReportInvoicePaymentRequest;
use Loxya\Services\Cloud\Requests\ReportInvoiceRequest;
use Loxya\Services\Cloud\Requests\SendMailRequest;
use Loxya\Services\Cloud\Requests\SendMonitoringEnvelopeRequest;
use Loxya\Support\Arr;
use Loxya\Support\Data\ElectronicInvoiceFormat;
use Loxya\Support\File\File;
use Loxya\Support\Invoicing\ReportingMode;
use Loxya\Support\Invoicing\TaxRegime;
use Loxya\Support\Invoicing\VatExemptionCode\VatExemptionCodeFactory;
use Loxya\Support\Validation\Validator as V;
use Respect\Validation\Rules as Rule;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\RateLimitPlugin\Exceptions\RateLimitReachedException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

/**
 * Passerelle vers les services en ligne de Loxya Cloud.
 *
 * @phpstan-type CachedSubscription array{
 *     subscription: array|null,
 *     fingerprint: string,
 *     checkedAt: int,
 * }
 */
class Cloud
{
    /** Clé de l'entrée de cache conservant le dernier état d'abonnement connu. */
    private const string SUBSCRIPTION_CACHE_KEY = 'cloud.subscription';

    /** Clé de l'entrée de cache mémorisant une récupération qui a échoué. */
    private const string SUBSCRIPTION_FAILURE_CACHE_KEY = 'cloud.subscription.failed';

    /** Nom du verrou empêchant les rafraîchissements concurrents. */
    private const string SUBSCRIPTION_REFRESH_LOCK = 'cloud.subscription.refresh';

    /**
     * Durée, en minutes, pendant laquelle l'état
     * d'abonnement en cache reste valable.
     */
    private const int SUBSCRIPTION_CACHE_LIFETIME = 24 * 60; // - 24 heures.

    /**
     * Durée, en minutes, pendant laquelle une absence
     * d'abonnement mise en cache reste valable.
     *
     * Note: Uniquement dans le cas ou des identifiants ont été renseignés.
     */
    private const int NO_SUBSCRIPTION_CACHE_LIFETIME = 15; // - 15 minutes.

    /**
     * Délai maximum, en millisecondes, d'attente d'une
     * récupération d'état d'abonnement déjà en cours.
     */
    private const int SUBSCRIPTION_WAIT_TIMEOUT = 2000; // - 2 secondes.

    /**
     * Délai, en secondes, avant de retenter une
     * récupération d'état d'abonnement qui a échoué.
     */
    private const int SUBSCRIPTION_RETRY_DELAY = 60; // 60 secondes.

    /**
     * Délai, en secondes, avant de retenter une
     * récupération d'état d'abonnement qui a échoué
     * lorsqu'aucun état n'est connu.
     */
    private const int SUBSCRIPTION_BLIND_RETRY_DELAY = 5; // - 5 secondes.

    private Connector $connector;

    private LockFactory $locks;

    private Cache $cache;

    /** L'abonnement déjà résolu pour la requête en cours. */
    private Subscription|null $subscription = null;

    public function __construct(Cache $cache)
    {
        $this->cache = $cache;
        $this->connector = new Connector(null, $cache);
        $this->locks = new LockFactory(new FlockStore(CACHE_FOLDER));
    }

    /**
     * Indique si l'instance est rattachée à Loxya Cloud.
     *
     * @return bool `true` si l'instance dispose des identifiants lui
     *              permettant de dialoguer avec Loxya Cloud, `false` sinon.
     */
    public function isLinked(): bool
    {
        return $this->connector->hasCredentials();
    }

    /**
     * Récupère l'abonnement à Loxya Cloud.
     *
     * @param bool $fresh Si `true`, Loxya Cloud est ré-interrogé quoi qu'il arrive,
     *                    et son indisponibilité est signalée plutôt que suppléée.
     *
     * @return Subscription|null L'état de l'abonnement de l'instance ou `null`
     *                           s'il n'y a pas aucun abonnement.
     *
     * @throws UnavailableException Si l'état n'a pas pu être déterminé.
     */
    public function getSubscription(bool $fresh = false): ?Subscription
    {
        // - S'il n'y a pas d'identifiants configurés, on n'a pas d'abonnement.
        $credentials = $this->connector->getCredentials();
        if ($credentials === null) {
            $this->forgetSubscription();
            return null;
        }

        // - S'il y a déjà eu une récupération dans le cadre de cette instance, on
        //   retourne le précédent résultat, sauf demande de résultat "frais".
        if (!$fresh && $this->subscription !== null) {
            return $this->subscription;
        }

        $subscriptionCache = $this->cache->getItem(self::SUBSCRIPTION_CACHE_KEY);

        /** @var CachedSubscription|null $rawCached */
        $rawCached = $subscriptionCache->isHit() ? $subscriptionCache->get() : null;

        // - On récupère l'état mis en cache si sa signature
        //   correspond à celle des identifiants courants.
        $fingerprint = hash('sha256', implode("\0", [$credentials['key'], $credentials['secret']]));
        $hasSameCredentialsCache = (
            $rawCached !== null &&
            hash_equals((string) ($rawCached['fingerprint'] ?? ''), $fingerprint)
        );
        if ($rawCached !== null && !$hasSameCredentialsCache) {
            $this->forgetSubscription();
            $rawCached = null;
        }

        // - On parse les données en cache.
        try {
            $cached = $rawCached === null ? null : [
                'checkedAt' => CarbonImmutable::createFromTimestamp($rawCached['checkedAt']),
                'subscription' => $rawCached['subscription'] !== null
                    ? Subscription::fromArray($rawCached['subscription'])
                    : null,
            ];
        } catch (\Throwable) {
            $this->forgetSubscription();
            $rawCached = null;
            $cached = null;
        }

        // - On regarde si le cache est encore valida car passée la date
        //   de renouvellement, l'état doit être récupéré à nouveau.
        $isCacheStillValid = $cached !== null && (
            // - Si la dernière récupération a remonté un abonnement inexistant ...
            $cached['subscription'] === null ||

            // ... ou que la date de renouvellement est dans le futur ...
            $cached['subscription']->getRenewalDate()->isFuture() ||

            // ... ou que celle-ci est dans le passé mais que le cache actuel est
            //     postérieur à cette date (e.g. en cas de fin d'abonnement).
            $cached['subscription']->getRenewalDate()->isBefore($cached['checkedAt'])
        );
        $isCacheRecentEnough = $cached !== null && (
            $cached['checkedAt']
                ->addMinutes(
                    $cached['subscription'] !== null
                        ? self::SUBSCRIPTION_CACHE_LIFETIME
                        : self::NO_SUBSCRIPTION_CACHE_LIFETIME,
                )
                ->isFuture()
        );
        if (!$fresh && $isCacheStillValid && $isCacheRecentEnough) {
            return $this->subscription = $cached['subscription'];
        }

        // - Si une copie "fraîche" n'a pas été demandée et qu'une tentative récente
        //   a échoué, on retourne le dernier résultat en cache ou on lève directement
        //   une exception pour éviter de re-essayer plusieurs fois à la suite.
        $failedAttemptCache = $this->cache->getItem(self::SUBSCRIPTION_FAILURE_CACHE_KEY);
        if (!$fresh && $failedAttemptCache->isHit()) {
            if (!$isCacheStillValid) {
                throw new UnavailableException(
                    "Unable to determine the subscription state of this instance.",
                );
            }
            return $this->subscription = $cached['subscription'];
        }

        $refreshLock = $this->locks->createLock(self::SUBSCRIPTION_REFRESH_LOCK, ttl: null);

        // - Si un autre processus est déjà en pleine récupération, on
        //   attend après sa réponse plutôt que d'utiliser un état périmé.
        $hasAcquiredLock = $refreshLock->acquire();
        if (!$fresh && !$hasAcquiredLock) {
            $waitUntil = microtime(true) + (self::SUBSCRIPTION_WAIT_TIMEOUT / 1000);
            while (microtime(true) < $waitUntil) {
                usleep(50 * 1000); // - 50 ms.

                // - Si une entrée de cache plus récente apparaît, on l'utilise.
                $refreshedCache = $this->cache->getItem(self::SUBSCRIPTION_CACHE_KEY);
                if ($refreshedCache->isHit()) {
                    /** @var CachedSubscription $rawCachedRefreshed */
                    $rawCachedRefreshed = $refreshedCache->get();
                    $isUsable = (
                        hash_equals((string) ($rawCachedRefreshed['fingerprint'] ?? ''), $fingerprint) &&
                        ($rawCached === null || $rawCachedRefreshed['checkedAt'] > $rawCached['checkedAt'])
                    );
                    if ($isUsable) {
                        try {
                            return $this->subscription = $rawCachedRefreshed['subscription'] !== null
                                ? Subscription::fromArray($rawCachedRefreshed['subscription'])
                                : null;
                        } catch (\Throwable) {
                            // - L'entrée laissée par l'autre processus est inexploitable :
                            //   on l'oublie et on récupère l'état nous-même.
                            $this->forgetSubscription();
                            break;
                        }
                    }
                }

                // - Ou alors si une entrée d'échec apparaît, on arrête là.
                $refreshedFailedAttemptCache = $this->cache->getItem(self::SUBSCRIPTION_FAILURE_CACHE_KEY);
                if ($refreshedFailedAttemptCache->isHit()) {
                    break;
                }
            }

            if (!$isCacheStillValid) {
                throw new UnavailableException(
                    "Unable to determine the subscription state of this instance.",
                );
            }
            return $this->subscription = $cached['subscription'];
        }

        $subscription = null;
        $failure = null;
        try {
            /** @var Subscription|null $subscription */
            $subscription = $this->doRequest(new GetSubscriptionRequest())->dtoOrFail();
        } catch (ApiException $e) {
            // - Une instance non reconnue vaut "aucun abonnement": c'est une
            //   réponse, pas un échec.
            if ($e->getErrorCode() !== ErrorCode::UNRECOGNIZED) {
                $failure = $e;
            }
        } catch (UnavailableException $e) {
            $failure = $e;
        } catch (\Throwable $e) {
            $failure = new UnavailableException(
                "Loxya Cloud returned an unusable response.",
                previous: $e,
            );
        } finally {
            if ($hasAcquiredLock) {
                $refreshLock->release();
            }
        }

        // - On retient l'échec, sans quoi chaque requête suivante
        //   rejouerait la même attente pour le même résultat.
        if ($failure !== null) {
            $failedAttemptCache->set(true);
            $failedAttemptCache->expiresAfter(
                $isCacheStillValid
                    ? self::SUBSCRIPTION_RETRY_DELAY
                    : self::SUBSCRIPTION_BLIND_RETRY_DELAY,
            );
            $this->cache->save($failedAttemptCache);

            if ($fresh || !$isCacheStillValid) {
                throw $failure instanceof UnavailableException ? $failure : (
                    new UnavailableException(
                        "Unable to determine the subscription state of this instance.",
                        previous: $failure,
                    )
                );
            }
            return $this->subscription = $cached['subscription'];
        }
        $this->cache->deleteItem(self::SUBSCRIPTION_FAILURE_CACHE_KEY);

        $subscriptionCache->set([
            'subscription' => $subscription?->toArray(),
            'checkedAt' => CarbonImmutable::now()->timestamp,
            'fingerprint' => $fingerprint,
        ]);
        $this->cache->save($subscriptionCache);

        return $this->subscription = $subscription;
    }

    /**
     * Indique si l'identité de l'organisation a été authentifiée (KYC / KYB).
     *
     * @return bool `true` si l'identité a été authentifiée, `false` sinon.
     */
    public function hasVerifiedIdentity(): bool
    {
        $isLinked = $this->isLinked();

        // - En environnement de test, une instance non rattachée est tout
        //   de même considérée comme vérifiée, comme pour l'abonnement.
        if (Config::getEnv() === 'test' && !$isLinked) {
            return true;
        }

        try {
            return $this->getSubscription()?->isAuthenticated() ?? false;
        } catch (UnavailableException) {
            // - En cas d'erreur de récupération, on ne bride
            //   pas une instance qui a des identifiants.
            return $isLinked;
        }
    }

    /**
     * Indique si l'instance dispose d'un abonnement actif à Loxya Cloud.
     *
     * @return bool `true` si un abonnement est actif, `false` sinon.
     */
    public function hasSubscription(): bool
    {
        $isLinked = $this->isLinked();

        // - En environnement de test, une instance non rattachée est tout de
        //   même considérée comme abonnée : seuls les tests portant sur les
        //   échanges avec Loxya Cloud renseignent des identifiants d'instance.
        if (Config::getEnv() === 'test' && !$isLinked) {
            return true;
        }

        try {
            return $this->getSubscription()?->isActive() ?? false;
        } catch (UnavailableException) {
            // - En cas d'erreur de récupération, on ne bride
            //   pas une instance qui a des identifiants.
            return $isLinked;
        }
    }

    /**
     * Récupère les quotas d'utilisation de l'instance.
     *
     * @return Quotas Les quotas de l'instance.
     *
     * @throws \LogicException      Si l'instance n'a pas d'abonnement actif.
     * @throws ApiException         Si Loxya Cloud a répondu avec une erreur d'API.
     * @throws UnavailableException Si Loxya Cloud n'a pas pu être contacté, n'a pas été en mesure
     *                              de répondre, si le rythme d'appel autorisé est atteint, ou si
     *                              sa réponse est inexploitable.
     */
    public function getQuotas(): Quotas
    {
        if (!$this->hasSubscription()) {
            throw new \LogicException("This instance has no active Loxya Cloud subscription.");
        }

        $response = $this->doRequest(new GetQuotasRequest());
        try {
            /** @var Quotas $quotas */
            $quotas = $response->dtoOrFail();
        } catch (\Throwable $e) {
            throw new UnusableResponseException("Loxya Cloud returned an unusable response.", previous: $e);
        }
        return $quotas;
    }

    /**
     * Envoie un e-mail au nom de l'instance, par l'intermédiaire de Loxya Cloud.
     *
     * @param list<string>    $recipients  Les adresses des destinataires.
     * @param string          $subject     Le sujet du message.
     * @param string          $content     Le contenu du message, en HTML.
     * @param string|null     $replyTo     L'adresse à laquelle répondre, s'il y en a une.
     * @param list<File>|null $attachments Les pièces jointes, s'il y en a.
     *
     * @throws \LogicException      Si l'instance n'a pas d'abonnement actif.
     * @throws ApiException         Si Loxya Cloud a répondu avec une erreur d'API (quota
     *                              d'envois épuisé, abonnement inactif, etc).
     * @throws UnavailableException Si Loxya Cloud n'a pas pu être contacté, n'a pas été en
     *                              mesure de répondre, ou si le rythme d'appel est atteint.
     */
    public function sendMail(
        array $recipients,
        string $subject,
        string $content,
        string|null $replyTo = null,
        array|null $attachments = null,
    ): void {
        if (!$this->hasSubscription()) {
            throw new \LogicException("This instance has no active Loxya Cloud subscription.");
        }

        $this->doRequest(new SendMailRequest(
            $recipients,
            $subject,
            $content,
            $replyTo,
            $attachments,
        ));
    }

    /**
     * Transmet une remontée d'erreurs de l'instance à Loxya Cloud.
     *
     * @param string $envelope La remontée, au format "envelope".
     *
     * @return Response La réponse de Loxya Cloud.
     *
     * @throws \LogicException           Si l'instance n'a pas d'abonnement actif.
     * @throws \InvalidArgumentException Si la remontée est vide ou trop volumineuse.
     * @throws ApiException              Si Loxya Cloud a répondu avec une erreur d'API.
     * @throws RateLimitedException      Si le rythme d'appel autorisé est atteint.
     * @throws UnavailableException      Si Loxya Cloud n'a pas pu être contacté
     *                                   ou n'a pas été en mesure de répondre.
     */
    public function sendMonitoringEnvelope(string $envelope): Response
    {
        if (!$this->hasSubscription()) {
            throw new \LogicException("This instance has no active Loxya Cloud subscription.");
        }

        return $this->doRequest(new SendMonitoringEnvelopeRequest($envelope));
    }

    /**
     * Transmet une facture à Loxya Cloud, pour acheminement et / ou signalement.
     *
     * @param Invoice $invoice La facture à transmettre.
     *
     * @return array{ id: string, mode: value-of<ReportingMode> }
     *         Les données de la transmission tel que traitée par Loxya Cloud.
     *
     * @throws \LogicException      Si l'instance n'a pas d'abonnement actif, si l'identité de
     *                              l'organisation n'a pas été vérifiée, si la facture n'est pas
     *                              transmissible (brouillon, non électronique, non soumise au
     *                              reporting, déjà transmise), si elle ne produit aucun document
     *                              transmissible, ou si son traitement n'a pas pu être déterminé.
     * @throws ApiException         Si Loxya Cloud a répondu avec une erreur d'API.
     * @throws UnavailableException Si Loxya Cloud n'a pas pu être contacté, n'a pas été en mesure
     *                              de répondre, si le rythme d'appel autorisé est atteint, ou si
     *                              sa réponse est inexploitable.
     */
    public function reportInvoice(Invoice $invoice): array
    {
        if (!$this->hasSubscription()) {
            throw new \LogicException("This instance has no active Loxya Cloud subscription.");
        }

        // - Pas de transmission pour une organisation dont l'identité n'a pas été vérifiée.
        if (!$this->hasVerifiedIdentity()) {
            throw new \LogicException("The identity of this organization has not been verified yet.");
        }

        if ($invoice->is_draft || !$invoice->is_electronic || !$invoice->has_reporting || $invoice->is_reported) {
            throw new \LogicException("Cannot report this invoice (already reported or not reportable.)");
        }
        $i18n = new I18n($invoice->lang);

        $formats = $invoice->seller_country->getElectronicInvoiceFormats();
        if (empty($formats)) {
            throw new \LogicException("Unexpected reportable invoice without electronic format.");
        }

        // - On récupère le document électronique à transmettre.
        $document = null;
        foreach ($formats as $format) {
            if ($format === ElectronicInvoiceFormat::FACTURX && $invoice->supportsFacturx()) {
                $document = $invoice->toPdf()->asFile();
                break;
            }
            if ($format === ElectronicInvoiceFormat::UBL) {
                $ubl = $invoice->toUbl();
                if ($ubl !== null) {
                    $document = $ubl->asFile();
                    break;
                }
            }
        }
        if ($document === null) {
            throw new \LogicException(sprintf(
                "The #%d invoice does not produce any transmittable document.",
                $invoice->id,
            ));
        }

        // - Le traitement attendu pour cette facture au regard du reporting.
        $processType = $invoice->reporting_process_type;
        if ($processType === null) {
            throw new \LogicException(sprintf(
                "The #%d invoice is not subject to any reporting.",
                $invoice->id,
            ));
        }

        // - Ventilation par nature des postes de taxe.
        $rawTaxes = (
            $invoice->global_tax_regime === null
                ? ($invoice->total_taxes ?? [])
                : [[
                    'type' => $invoice->global_tax_regime,
                    'reason' => [
                        'code' => $invoice->global_tax_exemption_code,
                        'text' => $invoice->global_tax_exemption_reason,
                    ],
                    'base' => $invoice->total_without_taxes,
                    'breakdown' => $invoice->global_tax_breakdown,
                ]]
        );
        $taxes = collect($rawTaxes)
            ->map(static function (array $tax): array {
                $isStandard = $tax['type'] === TaxRegime::STANDARD->value;
                return [
                    'regime' => (
                        $isStandard && $tax['value']->isZero()
                            ? TaxRegime::ZERO_RATED->value
                            : $tax['type']
                    ),
                    'rate' => $isStandard ? $tax['value']->toScale(3) : null,
                    'base' => $tax['base'],
                    'amount' => $tax['total'] ?? null,
                    'reason' => $isStandard ? new Collection() : (
                        (new Collection())
                            ->concat((
                                !Arr::isList($tax['reason']) ? [$tax['reason']] : array_map(
                                    static fn (string $code): array => (
                                        ['code' => $code, 'text' => null]
                                    ),
                                    $tax['reason'],
                                )
                            ))
                            ->filter(static fn (array $reason): bool => (
                                $reason['code'] !== null || $reason['text'] !== null
                            ))
                            ->values()
                    ),
                    'breakdown' => $tax['breakdown'],
                ];
            })
            ->map(static function (array $taxEntry) use ($i18n): array {
                $isReportable = (
                    $taxEntry['regime'] !== TaxRegime::EXEMPTED->value ||
                    !$taxEntry['reason']->contains(static fn (array $reason): bool => (
                        $reason['code'] !== null &&
                        (VatExemptionCodeFactory::tryFrom($reason['code'])
                            ?->isOutOfReportingScope() ?? false)
                    ))
                );

                // - Motifs d'exonération.
                $reasons = $taxEntry['reason']
                    ->map(static function (array $reason) use ($i18n): array {
                        ['code' => $code, 'text' => $text] = $reason;
                        if ($code === null) {
                            return $reason;
                        }

                        $exemptionCode = VatExemptionCodeFactory::tryFrom($code);
                        $translationKey = sprintf('legals.vat-exemptions.%s.mention', $code);

                        return [
                            'code' => !($exemptionCode?->isCustom() ?? false) ? $code : null,
                            'text' => $text ?? ($i18n->translate($translationKey, null, '') ?: null),
                        ];
                    })
                    ->values()
                    ->all();

                $breakdown = $taxEntry['breakdown'];
                return [
                    'regime' => $taxEntry['regime'],
                    'rate' => (string) ($taxEntry['rate'] ?? '0'),
                    'reason' => $reasons,
                    'base' => [
                        'service' => (string) $breakdown['service']['base'],
                        'goods' => (string) $breakdown['goods']['base'],
                        'total' => (string) $taxEntry['base'],
                    ],
                    'amount' => [
                        'service' => (string) $breakdown['service']['total'],
                        'goods' => (string) $breakdown['goods']['total'],
                        'total' => (string) ($taxEntry['amount'] ?? '0'),
                    ],
                    'isReportable' => $isReportable,
                ];
            })
            ->values()
            ->all();

        $request = new ReportInvoiceRequest($document, $processType, $taxes);
        $response = $this->doRequest($request);

        try {
            $schema = V::schema(
                new Rule\Key('id', V::stringType()->notEmpty()),
                new Rule\Key('mode', V::enumValue(ReportingMode::class)),
            );

            $report = $response->json();
            if (!$schema->validate($report)) {
                throw new \UnexpectedValueException("Missing or unusable transmission details.");
            }
            /** @var array{ id: string, mode: value-of<ReportingMode> } $report */
        } catch (\Throwable $e) {
            throw new UnusableResponseException("Loxya Cloud returned an unusable response.", previous: $e);
        }
        return $report;
    }

    /**
     * Transmet un encaissement d'une facture électronique.
     *
     * Ce qui est signalé n'est pas le montant encaissé dans son intégralité, mais sa
     * seule part dont la taxe est exigible à l'encaissement, ventilée par taux : les
     * opérations auto-liquidées (le preneur est redevable) et celles hors du champ du
     * reporting en sont exclues, la règle étant propre au pays du vendeur.
     *
     * @param InvoicePayment $payment L'encaissement à transmettre.
     *
     * @return array{ id: string, mode: value-of<ReportingMode> }
     *         Les données de la transmission tel que traitée par Loxya Cloud.
     *
     * @throws \LogicException      Si l'instance n'a pas d'abonnement actif, si l'identité de
     *                              l'organisation n'a pas été vérifiée, si l'encaissement n'est
     *                              pas (ou plus) à transmettre, si sa facture n'a pas été
     *                              transmise par Loxya, ou si la part à signaler n'a pas pu
     *                              être déterminée (ou est vide).
     * @throws ApiException         Si Loxya Cloud a répondu avec une erreur d'API.
     * @throws UnavailableException Si Loxya Cloud n'a pas pu être contacté, n'a pas été en mesure
     *                              de répondre, si le rythme d'appel autorisé est atteint, ou si
     *                              sa réponse est inexploitable.
     */
    public function reportInvoicePayment(InvoicePayment $payment): array
    {
        if (!$this->hasSubscription()) {
            throw new \LogicException("This instance has no active Loxya Cloud subscription.");
        }

        // - Pas de transmission pour une organisation dont l'identité n'a pas été vérifiée.
        if (!$this->hasVerifiedIdentity()) {
            throw new \LogicException("The identity of this organization has not been verified yet.");
        }

        if (!$payment->has_reporting || $payment->is_reported) {
            throw new \LogicException("This payment has nothing pending to transmit.");
        }
        $invoice = $payment->invoice;
        $isRefundInvoice = $invoice->is_refund;

        // - Un encaissement se rattache à la transmission de sa facture : c'est elle
        //   qui porte le canal emprunté, et l'identité sous laquelle il est signalé.
        $xid = $invoice->reporting?->xid;
        if ($xid === null) {
            throw new \LogicException("The invoice of this payment has not been transmitted by Loxya.");
        }

        // - La ventilation par taux de la part exigible à l'encaissement.
        $taxes = collect($invoice->seller_country->getReportablePaymentTaxes($payment) ?? [])
            ->map(static fn (array $tax): array => [
                'rate' => $tax['rate'],
                'amount' => !$isRefundInvoice ? $tax['amount'] : $tax['amount']->negated(),
            ]);
        if ($taxes->isEmpty()) {
            throw new \LogicException("This payment has no reportable part.");
        }

        $request = new ReportInvoicePaymentRequest($xid, $payment->id, $payment->date, $taxes);
        $response = $this->doRequest($request);

        try {
            $schema = V::schema(
                new Rule\Key('id', V::stringType()->notEmpty()),
                new Rule\Key('mode', V::enumValue(ReportingMode::class)),
            );

            $report = $response->json();
            if (!$schema->validate($report)) {
                throw new \UnexpectedValueException("Missing or unusable transmission details.");
            }
            /** @var array{ id: string, mode: value-of<ReportingMode> } $report */
        } catch (\Throwable $e) {
            throw new UnusableResponseException("Loxya Cloud returned an unusable response.", previous: $e);
        }
        return $report;
    }

    /**
     * Récupère les événements des transmissions et encaissements des factures.
     * (uniquement les événements non récupérés)
     *
     * Un événement est rendu à nouveau tant qu'il n'a pas été marqué comme lu
     * (cf. {@see Cloud::markInvoiceReportingEventsRead()}).
     *
     * @return InvoiceReportingEvents Les événements non récupérés, du plus ancien au plus récent.
     *
     * @throws \LogicException      Si l'instance n'a pas d'abonnement actif.
     * @throws ApiException         Si Loxya Cloud a répondu avec une erreur d'API.
     * @throws UnavailableException Si Loxya Cloud n'a pas pu être contacté, n'a pas été en mesure
     *                              de répondre, si le rythme d'appel autorisé est atteint, ou si
     *                              sa réponse est inexploitable.
     */
    public function getInvoiceReportingEvents(): InvoiceReportingEvents
    {
        if (!$this->hasSubscription()) {
            throw new \LogicException("This instance has no active Loxya Cloud subscription.");
        }

        $response = $this->doRequest(new GetInvoiceReportingEventsRequest());
        try {
            /** @var InvoiceReportingEvents $events */
            $events = $response->dtoOrFail();
        } catch (\Throwable $e) {
            throw new UnusableResponseException(
                "Loxya Cloud returned an unusable response.",
                previous: $e,
            );
        }
        return $events;
    }

    /**
     * Marquage comme lus d'événements de transmission de facture ou d'encaissement.
     *
     * @param list<string> $reportingStatusXids Les identifiants des événements de transmission à marquer comme "lus".
     * @param list<string> $paymentStatusXids   Les identifiants des événements d'encaissement à marquer comme "lus".
     *
     * @throws \LogicException      Si l'instance n'a pas d'abonnement actif.
     * @throws ApiException         Si Loxya Cloud a répondu avec une erreur d'API.
     * @throws UnavailableException Si Loxya Cloud n'a pas pu être contacté, n'a pas été en mesure
     *                              de répondre, ou si le rythme d'appel autorisé est atteint.
     */
    public function markInvoiceReportingEventsRead(array $reportingStatusXids, array $paymentStatusXids): void
    {
        if (!$this->hasSubscription()) {
            throw new \LogicException("This instance has no active Loxya Cloud subscription.");
        }

        $this->doRequest(new ReadInvoiceReportingEventsRequest($reportingStatusXids, $paymentStatusXids));
    }

    /**
     * Remise en "non lus" de tous les événements de transmission de facture et d'encaissement
     * déjà lus, pour les récupérer à nouveau (ex. après la restauration d'une sauvegarde).
     *
     * @throws \LogicException      Si l'instance n'a pas d'abonnement actif.
     * @throws ApiException         Si Loxya Cloud a répondu avec une erreur d'API.
     * @throws UnavailableException Si Loxya Cloud n'a pas pu être contacté, n'a pas été en mesure
     *                              de répondre, ou si le rythme d'appel autorisé est atteint.
     */
    public function replayInvoiceReportingEvents(): void
    {
        if (!$this->hasSubscription()) {
            throw new \LogicException("This instance has no active Loxya Cloud subscription.");
        }

        $this->doRequest(new ReplayInvoiceReportingEventsRequest());
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes utilitaires
    // -
    // ------------------------------------------------------

    /**
     * Vérifie que des identifiants sont bien reconnus par Loxya Cloud.
     *
     * @param string $key La clé Loxya Cloud.
     * @param string $secret La clé secrète Loxya Cloud liée.
     *
     * @return bool `true` si les identifiants sont reconnus, `false` s'ils sont refusés.
     *
     * @throws UnavailableException Si Loxya Cloud n'a pas pu être contacté, n'a pas été en mesure
     *                              de répondre, si le rythme d'appel autorisé est atteint, ou si
     *                              sa réponse est inexploitable.
     */
    public static function checkCredentials(string $key, string $secret): bool
    {
        try {
            $connector = new Connector(compact('key', 'secret'));
            $response = $connector->send(new GetSubscriptionRequest());
        } catch (FatalRequestException | RateLimitReachedException $e) {
            throw new UnavailableException($e->getMessage(), previous: $e);
        }

        // - Si ce n'est pas un succès et que ce n'est pas une 401, on lève une
        //   exception : une redirection non suivie n'atteste rien non plus.
        $isUnauthorized = $response->status() === StatusCode::STATUS_UNAUTHORIZED;
        if (!$response->successful() && !$isUnauthorized) {
            throw new UnavailableException(sprintf(
                "Loxya Cloud answered with status %d.",
                $response->status(),
            ));
        }

        // - Sinon, si c'est une 401 c'est que les
        //   identifiants étaient invalides.
        return !$isUnauthorized;
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes
    // -
    // ------------------------------------------------------

    /**
     * Envoie une requête à Loxya Cloud.
     *
     * @param Request $request La requête à envoyer.
     *
     * @return Response La réponse de Loxya Cloud.
     *
     * @throws RateLimitedException Si le rythme d'appel autorisé est atteint.
     * @throws UnavailableException Si Loxya Cloud n'a pas pu être joint, ou n'a
     *                              pas été en mesure de traiter la requête.
     * @throws ApiException         Si Loxya Cloud a répondu avec une erreur d'API.
     */
    private function doRequest(Request $request): Response
    {
        try {
            $response = $this->connector->send($request);
        } catch (RateLimitReachedException $e) {
            throw new RateLimitedException($e->getLimit()->getRemainingSeconds(), previous: $e);
        } catch (FatalRequestException $e) {
            throw new UnavailableException($e->getMessage(), previous: $e);
        }

        // - Si c'est un succès, on retourne directement.
        if ($response->successful()) {
            return $response;
        }

        // - Le suivi des redirections est désactivé : une réponse qui n'est ni un
        //   succès ni une erreur ne vient donc pas de Loxya Cloud, mais de ce qui
        //   se trouve sur le chemin (mandataire, portail d'authentification).
        if (!$response->failed()) {
            throw new UnavailableException(sprintf(
                "Loxya Cloud could not be reached (HTTP code %d).",
                $response->status(),
            ));
        }

        // - On récupère le code d'erreur lié à l'API Loxya Cloud.
        try {
            $rawErrorCode = $response->isJson() ? $response->json('code') : null;
        } catch (\JsonException) {
            $rawErrorCode = null;
        }
        $errorCode = is_int($rawErrorCode)
            ? ErrorCode::tryFrom($rawErrorCode) ?? ErrorCode::UNKNOWN
            : ErrorCode::UNKNOWN;

        // - Si Loxya Cloud retourne une erreur liée à l'abonnement, on considère
        //   que l'état conservé est périmé, on supprime donc la copie en cache.
        $isSubscriptionOutdated = (
            $errorCode === ErrorCode::NO_SUBSCRIPTION ||
            $errorCode === ErrorCode::UNRECOGNIZED ||

            // - L'état de l'identité vient de l'abonnement, conservé en cache :
            //   s'il est démenti, c'est que cette copie n'est plus à jour.
            $errorCode === ErrorCode::UNVERIFIED_IDENTITY
        );
        if ($isSubscriptionOutdated) {
            $this->forgetSubscription();
        }

        // - En cas d'erreur serveur, on lève une exception d'indisponibilité.
        if ($response->serverError()) {
            throw new UnavailableException(sprintf(
                "Loxya Cloud was unable to handle the request (HTTP code %d).",
                $response->status(),
            ));
        }

        throw new ApiException($errorCode, $response);
    }

    /**
     * Oublie l'état d'abonnement mis en cache.
     *
     * Le prochain accès à celui-ci provoquera sa
     * récupération "live" auprès de Loxya Cloud.
     */
    private function forgetSubscription(): void
    {
        $this->subscription = null;

        $this->cache->deleteItem(self::SUBSCRIPTION_CACHE_KEY);
        $this->cache->deleteItem(self::SUBSCRIPTION_FAILURE_CACHE_KEY);
    }
}
