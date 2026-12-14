<?php
declare(strict_types=1);

namespace Loxya\Services\Monitoring;

use Fig\Http\Message\StatusCodeInterface as StatusCode;
use Loxya\Services\Cloud;
use Loxya\Services\Cloud\Exceptions\RateLimitedException;
use Sentry\HttpClient\HttpClientInterface;
use Sentry\HttpClient\Request;
use Sentry\HttpClient\Response;
use Sentry\Options;

/**
 * Client HTTP de monitoring acheminant les
 * remontées d'erreurs par Loxya Cloud.
 */
final class HttpClient implements HttpClientInterface
{
    /** DSN factice à utiliser avec ce client. */
    public const string DSN = 'https://loxya@loxya.cloud/0';

    #[\Override]
    public function sendRequest(Request $request, Options $options): Response
    {
        try {
            $body = $request->getStringBody() ?? '';

            $cloud = container(Cloud::class);
            $response = $cloud->sendMonitoringEnvelope($body);
        } catch (RateLimitedException $e) {
            $headers = ['Retry-After' => [(string) $e->getRetryAfter()]];
            return new Response(StatusCode::STATUS_TOO_MANY_REQUESTS, $headers, '');
        } catch (\Throwable $e) {
            // - Si la remontée est en erreur, on retourne normalement
            //   car elle ne doit jamais faire planter l'application.
            return new Response(0, [], $e->getMessage());
        }

        $headers = $response->getPsrResponse()->getHeaders();
        return new Response($response->status(), $headers, '');
    }
}
