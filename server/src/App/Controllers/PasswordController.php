<?php
declare(strict_types=1);

namespace Loxya\Controllers;

use Carbon\CarbonImmutable;
use DI\Container;
use Fig\Http\Message\StatusCodeInterface as StatusCode;
use Loxya\Errors\Enums\ApiErrorCode;
use Loxya\Errors\Exception\ApiBadRequestException;
use Loxya\Errors\Exception\ApiTooManyRequestsException;
use Loxya\Errors\Exception\HttpTooManyRequestsException;
use Loxya\Http\Request;
use Loxya\Mails;
use Loxya\Models\Enums\Group;
use Loxya\Models\User;
use Loxya\Services\Cache;
use Loxya\Services\Mailer;
use Loxya\Support\JWT\Token;
use Loxya\Support\JWT\TokenScope;
use Loxya\Support\Str;
use Loxya\Support\Validation\Validator as V;
use OpenApi\Spec as OpenApi;
use Psr\Http\Message\ResponseInterface;
use Respect\Validation\Rules as Rule;
use Respect\Validation\Rules\KeySet;
use Slim\Exception\HttpBadRequestException;
use Slim\Exception\HttpForbiddenException;
use Slim\Http\Response;
use Symfony\Component\Cache\CacheItem;

final class PasswordController extends BaseController
{
    /**
     * Délai minimum (en secondes) entre deux demandes de
     * réinitialisation pour une même adresse IP.
     */
    private const int RESET_COOLDOWN_IP_TTL = 60;

    /**
     * Durée (en minutes) pendant laquelle un code de
     * réinitialisation reste valide après son envoi.
     */
    private const int RESET_TIMEOUT = 10;

    /**
     * Nombre maximum de tentatives de vérification du code de
     * réinitialisation avant que celui-ci ne soit reset et qu'il
     * faille recommencer la procédure.
     */
    private const int RESET_MAX_CODE_ATTEMPTS = 5;

    /**
     * Durée (en minutes) pendant laquelle le jeton de réinitialisation
     * reste valide après la vérification du code, pour permettre
     * la modification du mot de passe.
     */
    private const int RESET_PASSWORD_CHANGE_TIMEOUT = 10;

    private Cache $cache;
    private Mailer $mailer;

    public function __construct(Container $container, Cache $cache, Mailer $mailer)
    {
        parent::__construct($container);

        $this->cache = $cache;
        $this->mailer = $mailer;
    }

    #[OpenApi\Operation\Post(
        summary: 'Request a password reset',
        description: "Initiates a password reset by sending a verification code to the user's email address.",
        tags: ["Auth"],
        path: '/password-reset',
        requestBody: new OpenApi\RequestBody(
            required: true,
            content: new OpenApi\MediaType\Json(
                required: ['email'],
                properties: [
                    new OpenApi\Property(
                        property: 'email',
                        schema: new OpenApi\Schema(
                            description: "User's email address",
                            type: 'string',
                            format: 'email',
                        ),
                    ),
                ],
            ),
        ),
        responses: [
            new OpenApi\Response(
                response: StatusCode::STATUS_OK,
                description: (
                    'Request accepted. If the email corresponds to an existing account, ' .
                    'a reset code is sent. If not, no email is sent, but the response ' .
                    'remains 200 to avoid revealing whether the account exists.'
                ),
                content: new OpenApi\MediaType\Json(
                    properties: [
                        new OpenApi\Property(
                            property: 'resend_at',
                            schema: new OpenApi\Schema(
                                type: 'string',
                                format: 'date-time',
                                example: '2025-06-22T20:17:27.000000Z',
                                description: 'Timestamp (ISO 8601) indicating when a new request can be made.',
                            ),
                        ),
                        new OpenApi\Property(
                            property: 'expires_at',
                            schema: new OpenApi\Schema(
                                type: 'string',
                                format: 'date-time',
                                example: '2025-06-22T20:17:27.000000Z',
                                description: 'Timestamp (ISO 8601) indicating when the current request will expire.',
                            ),
                        ),
                    ],
                ),
            ),
            new OpenApi\Response(
                response: StatusCode::STATUS_BAD_REQUEST,
                description: 'Invalid email.',
            ),
            new OpenApi\Response(
                response: StatusCode::STATUS_TOO_MANY_REQUESTS,
                description: 'Too many requests from this IP in a limited time window.',
                content: new OpenApi\MediaType\Json(
                    properties: [
                        new OpenApi\Property(
                            property: 'success',
                            schema: new OpenApi\Schema(type: 'boolean', enum: [false]),
                        ),
                        new OpenApi\Property(
                            property: 'error',
                            schema: new OpenApi\Schema(
                                type: 'object',
                                properties: [
                                    new OpenApi\Property(
                                        property: 'code',
                                        schema: new OpenApi\Schema(type: 'integer', enum: [0]),
                                    ),
                                    new OpenApi\Property(
                                        property: 'retryAt',
                                        schema: new OpenApi\Schema(
                                            type: 'string',
                                            format: 'date-time',
                                            example: '2025-06-22T20:17:27.000000Z',
                                            description: 'Timestamp (ISO 8601) indicating when the next request can be made.',
                                        ),
                                    ),
                                ],
                            ),
                        ),
                    ],
                ),
            ),
        ],
    )]
    public function requestReset(Request $request, Response $response): ResponseInterface
    {
        // - Si l'IP a déjà fait une demande récemment, on temporise.
        $ipCooldownCache = null;
        if ($request->getClientIp() !== null) {
            $ipCooldownCacheKey = sprintf('password-reset.cooldown.%s', md5($request->getClientIp()));
            $ipCooldownCache = $this->cache->getItem($ipCooldownCacheKey);

            if ($ipCooldownCache->isHit()) {
                $rawCooldownExpiresAt = $ipCooldownCache->getMetadata()[CacheItem::METADATA_EXPIRY] ?? null;
                $cooldownExpiresAt = is_int($rawCooldownExpiresAt)
                    ? CarbonImmutable::createFromTimestampUTC($rawCooldownExpiresAt)
                    : null;

                throw new HttpTooManyRequestsException($request, null, $cooldownExpiresAt);
            }
        }

        // - On récupère l'adresse e-mail envoyée.
        $email = $request->getParsedBodyParam('email');
        if (!V::notEmpty()->email(checkDns: false)->validate($email)) {
            throw new HttpBadRequestException($request, 'Invalid email.');
        }

        $now = CarbonImmutable::now();
        $resetCodeCacheKey = sprintf('password-reset.code.%s', md5($email));
        $resetCodeCache = $this->cache->getItem($resetCodeCacheKey);

        $user = User::fromEmail($email);
        $expiresAt = $now->addMinutes(self::RESET_TIMEOUT);
        $code = $user !== null && $user->group !== Group::ADMINISTRATION
            ? Str::numericCode()
            : null;

        // - Deux cas de figure:
        //   - L'email correspond bien à un utilisateur dont le mot de passe
        //     est réinitialisable, on sauve donc le code en cache et on envoi
        //     un mail avec ce code.
        //   - L'email ne correspond pas à un utilisateur dont le mot de passe
        //     est réinitialisable, on sauve un code vide dans le cache pour
        //     enregistrer la tentative et faire comme si c'était un vrai reset.
        $resetCodeCache->set([
            'email' => $email,
            'code' => $code,
            'attempts' => 0,
            'createdAt' => $now->getTimestamp(),
        ]);
        $resetCodeCache->expiresAt($expiresAt);
        $this->cache->save($resetCodeCache);

        // - On envoie le mail de réinitialisation.
        if ($code !== null) {
            $mail = new Mails\PasswordReset($code, self::RESET_TIMEOUT);
            $this->mailer->sendMailable($email, $mail);
        }

        // - Enregistre la demande dans le cache de cooldown.
        $cooldownExpiresAt = $now->addSeconds(self::RESET_COOLDOWN_IP_TTL);
        if ($ipCooldownCache !== null) {
            $ipCooldownCache->set(true);
            $ipCooldownCache->expiresAt($cooldownExpiresAt);
            $this->cache->save($ipCooldownCache);
        }

        $result = ['resend_at' => $cooldownExpiresAt, 'expires_at' => $expiresAt];
        return $response->withJson($result, StatusCode::STATUS_OK);
    }

    #[OpenApi\Operation\Put(
        summary: 'Verify password reset code',
        description: (
            'Verifies the code received by email. If valid, ' .
            'returns a JWT token allowing the user to set a new password.'
        ),
        tags: ["Auth"],
        path: '/password-reset',
        requestBody: new OpenApi\RequestBody(
            required: true,
            content: new OpenApi\MediaType\Json(
                required: ['email', 'code'],
                properties: [
                    new OpenApi\Property(
                        property: 'email',
                        schema: new OpenApi\Schema(
                            description: 'Email address used to request the password reset.',
                            type: 'string',
                            format: 'email',
                        ),
                    ),
                    new OpenApi\Property(
                        property: 'code',
                        schema: new OpenApi\Schema(
                            description: '6-digit numeric code received by email.',
                            type: 'string',
                            pattern: '^\d{6}$',
                            example: '123456',
                        ),
                    ),
                ],
            ),
        ),
        responses: [
            new OpenApi\Response(
                response: StatusCode::STATUS_OK,
                description: (
                    'Code verified successfully. A JWT token is returned for ' .
                    'finalizing the password reset with the `/set` endpoint.'
                ),
                content: new OpenApi\MediaType\Json(
                    properties: [
                        new OpenApi\Property(
                            property: 'token',
                            schema: new OpenApi\Schema(
                                type: 'string',
                                description: "JWT token allowing password reset (valid for a limited time).",
                            ),
                        ),
                        new OpenApi\Property(
                            property: 'expires_at',
                            schema: new OpenApi\Schema(
                                type: 'string',
                                format: 'date-time',
                                example: '2025-06-22T20:17:27.000000Z',
                                description: 'Timestamp (ISO 8601) indicating when the reset token will expire.',
                            ),
                        ),
                    ],
                ),
            ),
            new OpenApi\Response(
                response: StatusCode::STATUS_BAD_REQUEST,
                description: 'Invalid or expired code, or malformed input (e.g. missing email or code).',
                content: new OpenApi\MediaType\Json(
                    properties: [
                        new OpenApi\Property(
                            property: 'success',
                            schema: new OpenApi\Schema(type: 'boolean', enum: [false]),
                        ),
                        new OpenApi\Property(
                            property: 'error',
                            schema: new OpenApi\Schema(
                                type: 'object',
                                properties: [
                                    new OpenApi\Property(
                                        property: 'code',
                                        schema: new OpenApi\Schema(
                                            description: 'Error code indicating the reason for failure.',
                                            type: 'integer',
                                            enum: [
                                                ApiErrorCode::UNKNOWN,
                                                ApiErrorCode::PASSWORD_RESET_OBSOLETE_CODE,
                                                ApiErrorCode::PASSWORD_RESET_WRONG_CODE,
                                            ],
                                        ),
                                    ),
                                    new OpenApi\Property(
                                        property: 'message',
                                        schema: new OpenApi\Schema(
                                            type: 'string',
                                            example: "Bad request.",
                                        ),
                                    ),
                                ],
                            ),
                        ),
                    ],
                ),
            ),
            new OpenApi\Response(
                response: StatusCode::STATUS_TOO_MANY_REQUESTS,
                description: 'Too many invalid attempts for this code. User must restart the reset process.',
                content: new OpenApi\MediaType\Json(
                    properties: [
                        new OpenApi\Property(
                            property: 'success',
                            schema: new OpenApi\Schema(type: 'boolean', enum: [false]),
                        ),
                        new OpenApi\Property(
                            property: 'error',
                            schema: new OpenApi\Schema(
                                type: 'object',
                                properties: [
                                    new OpenApi\Property(
                                        property: 'code',
                                        schema: new OpenApi\Schema(
                                            type: 'integer',
                                            enum: [ApiErrorCode::PASSWORD_RESET_TOO_MANY_ATTEMPTS],
                                        ),
                                    ),
                                ],
                            ),
                        ),
                    ],
                ),
            ),
        ],
    )]
    public function verifyReset(Request $request, Response $response): ResponseInterface
    {
        // - On récupère l'adresse e-mail envoyée.
        $email = $request->getParsedBodyParam('email');
        $code = $request->getParsedBodyParam('code');
        if (!V::notEmpty()->email(checkDns: false)->validate($email) || empty($code)) {
            throw new HttpBadRequestException($request);
        }
        $user = User::fromEmail($email);

        $resetCodeCacheKey = sprintf('password-reset.code.%s', md5($email));
        $resetCodeCache = $this->cache->getItem($resetCodeCacheKey);

        /** @var array{ email: string, code: string | null, attempts: int, createdAt: int }|null $resetCodeData */
        $resetCodeData = $resetCodeCache->get();

        // - Si le code n'est plus dans le cache ou si le code est marqué à non `null` dans le cache
        //   (donc un utilisateur existait au moment de la génération) et qu'on ne trouve plus
        //   l'utilisateur ou que c'est un administrateur, le code est obsolète.
        $hasMatchingUser = $user !== null && $user->group !== Group::ADMINISTRATION;
        if (
            $resetCodeData === null ||
            $email !== $resetCodeData['email'] ||
            ($resetCodeData['code'] !== null && !$hasMatchingUser)
        ) {
            $this->cache->deleteItem($resetCodeCacheKey);
            throw new ApiBadRequestException(ApiErrorCode::PASSWORD_RESET_OBSOLETE_CODE);
        }

        // - S'il a dépassé le nombre de tentatives autorisées...
        if ($resetCodeData['attempts'] >= self::RESET_MAX_CODE_ATTEMPTS) {
            throw new ApiTooManyRequestsException(ApiErrorCode::PASSWORD_RESET_TOO_MANY_ATTEMPTS);
        }

        // - Si le code ne correspond pas ou qu'on a aucun utilisateur qui correspond à
        //   l'adresse e-mail* ou que ce n'était pas le cas au moment de la demande* ...
        //   *: Ces cas sont gérés pour simuler un flow identique quand un utilisateur
        //      existe ou non et ainsi éviter de dévoiler l'existence des comptes.
        $isValidCode = (
            $hasMatchingUser &&
            is_string($code) &&
            $resetCodeData['code'] !== null &&
            hash_equals($resetCodeData['code'], $code)
        );
        if (!$isValidCode) {
            // - On enregistre la tentative, pour éviter le brute-force.
            $resetCodeCache->set(array_replace($resetCodeData, [
                'attempts' => $resetCodeData['attempts'] + 1,
            ]));
            $resetCodeCache->expiresAt(
                CarbonImmutable::createFromTimestampUTC($resetCodeData['createdAt'])
                    ->addMinutes(self::RESET_TIMEOUT),
            );
            $this->cache->save($resetCodeCache);

            // - On lève une exception spécifique.
            throw new ApiBadRequestException(ApiErrorCode::PASSWORD_RESET_WRONG_CODE);
        }

        // - On supprime l'entrée de cache.
        $this->cache->deleteItem($resetCodeCacheKey);

        // - On génère un token permettant à l'utilisateur d'effectuer une réinitialisation.
        $expiresAt = CarbonImmutable::now()->addMinutes(self::RESET_PASSWORD_CHANGE_TIMEOUT);
        $token = Token::generate($request, TokenScope::PASSWORD_RESET, $expiresAt, [
            'uid' => Str::rawUuid(),
            'email' => $user->email,
            'sub' => $user->id,
        ]);

        $result = ['token' => $token, 'expires_at' => $expiresAt];
        return $response->withJson($result, StatusCode::STATUS_OK);
    }

    #[OpenApi\Operation\Post(
        summary: 'Finalize password reset',
        description: (
            'Final step of the password reset process. ' .
            'Requires a valid JWT token provided in the `X-Reset-Token` header.'
        ),
        tags: ["Auth"],
        path: '/password-reset/set',
        parameters: [
            new OpenApi\Parameter(
                description: 'JWT token obtained after verifying the reset code.',
                name: 'X-Reset-Token',
                in: 'header',
                required: true,
                schema: new OpenApi\Schema(type: 'string'),
            ),
        ],
        requestBody: new OpenApi\RequestBody(
            required: true,
            content: new OpenApi\MediaType\Json(
                required: ['password'],
                properties: [
                    new OpenApi\Property(
                        property: 'password',
                        schema: new OpenApi\Schema(
                            description: 'New password to set.',
                            type: 'string',
                        ),
                    ),
                ],
            ),
        ),
        responses: [
            new OpenApi\Response(
                response: StatusCode::STATUS_NO_CONTENT,
                description: 'Password successfully updated.',
            ),
            new OpenApi\Response(
                response: StatusCode::STATUS_FORBIDDEN,
                description: 'Missing or invalid reset token.',
            ),
            new OpenApi\Response(
                response: StatusCode::STATUS_BAD_REQUEST,
                description: 'Missing or invalid password.',
            ),
        ],
    )]
    public function finalizeReset(Request $request, Response $response): ResponseInterface
    {
        // - On vérifie qu'on a bien un token de réinitialisation.
        $token = trim($request->getNormalizedHeaderLine('X-Reset-Token'));
        if (empty($token)) {
            throw new HttpForbiddenException($request);
        }

        // - On décode le token.
        try {
            $schema = new KeySet(
                new Rule\Key('uid', V::uuid()),
                new Rule\Key('email', V::email(checkDns: false)),
                new Rule\Key('sub', V::intType()),
            );
            $payload = Token::decode($request, TokenScope::PASSWORD_RESET, $token, $schema);
        } catch (\RuntimeException | \DomainException) {
            throw new HttpForbiddenException($request);
        }

        // - On empêche le replay avec le même token.
        $usedTokenCacheKey = sprintf('password-reset.used-token.%s', $payload['uid']);
        $usedTokenCache = $this->cache->getItem($usedTokenCacheKey);
        if ($usedTokenCache->isHit()) {
            throw new HttpForbiddenException($request);
        }

        // - Nouveau mot de passe.
        $postData = (array) $request->getParsedBody();
        if (!array_key_exists('password', $postData)) {
            throw new HttpBadRequestException($request, "No data was provided.");
        }

        $user = User::find($payload['sub']);
        if ($user === null || $user->email !== $payload['email']) {
            throw new HttpForbiddenException($request);
        }

        // - Si l'utilisateur est passé admin entres temps, on
        //   empêche la réinitialisation de mot de passe via ce flux.
        if ($user->group === Group::ADMINISTRATION) {
            throw new HttpForbiddenException($request);
        }

        $user->password = $postData['password'];
        $user->save();

        // - Token anti-replay.
        $usedTokenCache->set(true);
        $usedTokenCache->expiresAfter(self::RESET_PASSWORD_CHANGE_TIMEOUT * 60);
        $this->cache->save($usedTokenCache);

        return $response->withStatus(StatusCode::STATUS_NO_CONTENT);
    }
}
