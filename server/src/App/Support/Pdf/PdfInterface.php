<?php
declare(strict_types=1);

namespace Loxya\Support\Pdf;

use Loxya\Support\File\File;
use Psr\Http\Message\ResponseInterface;
use Slim\Http\Response;

interface PdfInterface
{
    public function getName(): string;

    //
    // - Output methods.
    //

    public function asBinaryString(): string;

    public function asResponse(Response $response): ResponseInterface;

    public function asFile(): File;
}
