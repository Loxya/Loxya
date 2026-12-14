<?php
declare(strict_types=1);

namespace Loxya\Errors;

use Fig\Http\Message\StatusCodeInterface as StatusCode;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Loxya\Errors\Exception\ApiException;
use Loxya\Errors\Exception\ApiTooManyRequestsException;
use Loxya\Errors\Exception\HttpTooManyRequestsException;
use Loxya\Errors\Renderer\HtmlErrorRenderer;
use Loxya\Errors\Renderer\JsonErrorRenderer;
use Loxya\Services\Monitoring;
use Loxya\Support\Validation\ValidationsException;
use Psr\Http\Message\ResponseInterface;
use Slim\Exception\HttpException;
use Slim\Handlers\ErrorHandler as CoreErrorHandler;
use Slim\Interfaces\ErrorRendererInterface;

class ErrorHandler extends CoreErrorHandler
{
    protected string $defaultErrorRendererContentType = 'application/json';
    protected $defaultErrorRenderer = JsonErrorRenderer::class;

    /** @var array<string, class-string<ErrorRendererInterface>> */
    protected array $errorRenderers = [
        'application/json' => JsonErrorRenderer::class,
        'text/html' => HtmlErrorRenderer::class,
    ];

    #[\Override]
    protected function determineStatusCode(): int
    {
        if ($this->method === 'OPTIONS') {
            return StatusCode::STATUS_OK;
        }

        if ($this->exception instanceof ModelNotFoundException) {
            return StatusCode::STATUS_NOT_FOUND;
        }

        if ($this->exception instanceof HttpException) {
            return $this->exception->getCode();
        }

        if ($this->exception instanceof ValidationsException) {
            return StatusCode::STATUS_BAD_REQUEST;
        }

        if ($this->exception instanceof ApiException) {
            return $this->exception->getStatusCode();
        }

        return StatusCode::STATUS_INTERNAL_SERVER_ERROR;
    }

    #[\Override]
    protected function respond(): ResponseInterface
    {
        $response = parent::respond();

        if (
            (
                $this->exception instanceof HttpTooManyRequestsException ||
                $this->exception instanceof ApiTooManyRequestsException
            ) &&
            $this->exception->getRetryAt() !== null
        ) {
            $retryAfter = (int) $this->exception->getRetryAt()->diffInSeconds(absolute: true);
            if ($retryAfter > 0) {
                $response = $response->withHeader('Retry-After', $retryAfter);
            }
        }

        return $response;
    }

    #[\Override]
    protected function writeToErrorLog(): void
    {
        $isIgnoredException = (
            $this->exception instanceof ModelNotFoundException ||
            $this->exception instanceof ValidationsException ||
            (
                $this->exception instanceof ApiException &&
                $this->exception->getStatusCode() < 500
            ) ||
            (
                $this->exception instanceof HttpException &&
                $this->exception->getCode() < 500
            )
        );
        if ($isIgnoredException) {
            return;
        }

        // - Remontée monitoring (si activée).
        $monitoring = container(Monitoring::class);
        if ($monitoring->isEnabled()) {
            $monitoring->captureException($this->exception);
        }

        parent::writeToErrorLog();
    }
}
