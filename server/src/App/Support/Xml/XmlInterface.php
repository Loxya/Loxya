<?php
declare(strict_types=1);

namespace Loxya\Support\Xml;

use Loxya\Support\File\File;
use Psr\Http\Message\ResponseInterface;
use Slim\Http\Response;

interface XmlInterface
{
    public function getName(): string;

    public function getContent(): string;

    //
    // - Output methods.
    //

    public function asResponse(Response $response): ResponseInterface;

    public function asFile(): File;
}
