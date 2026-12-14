<?php
declare(strict_types=1);

namespace Loxya\Middlewares;

use Loxya\Errors\Exception\HttpServiceUnavailableException;
use Loxya\Http\Request;
use Loxya\Services\View;
use Loxya\Support\Install;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;

final class InstallCheck implements MiddlewareInterface
{
    private ResponseFactoryInterface $responseFactory;
    private View $view;

    public function __construct(ResponseFactoryInterface $responseFactory, View $view)
    {
        $this->responseFactory = $responseFactory;
        $this->view = $view;
    }

    public function process(ServerRequestInterface $request, RequestHandler $handler): ResponseInterface
    {
        if (!($request instanceof Request)) {
            throw new \InvalidArgumentException('Not a Loxya request.');
        }

        // - Application pas encore configurée.
        if (!Install::isConfigured()) {
            if ($request->isApi()) {
                throw new HttpServiceUnavailableException($request, "Application not installed.");
            }

            $response = $this->responseFactory->createResponse(503);
            return $this->view->render($response, 'errors/not-installed.twig');
        }

        // - L'application nécessite une mise à jour.
        if (Install::isOutdated()) {
            if ($request->isApi()) {
                throw new HttpServiceUnavailableException($request, "Application needs to be updated.");
            }

            $response = $this->responseFactory->createResponse(503);
            return $this->view->render($response, 'errors/needs-update.twig');
        }

        return $handler->handle($request);
    }
}
