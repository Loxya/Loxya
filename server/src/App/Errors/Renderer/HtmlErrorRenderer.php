<?php
declare(strict_types=1);

namespace Loxya\Errors\Renderer;

use Loxya\Services\View;
use Slim\Error\Renderers\HtmlErrorRenderer as CoreHtmlErrorRenderer;

final class HtmlErrorRenderer extends CoreHtmlErrorRenderer
{
    #[\Override]
    public function __invoke(\Throwable $exception, bool $displayErrorDetails): string
    {
        try {
            $view = container(View::class);
            return $view->fetch('errors/critical.twig');
        } catch (\Throwable) {
            return parent::__invoke($exception, displayErrorDetails: false);
        }
    }
}
