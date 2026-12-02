<?php
declare(strict_types=1);

namespace Loxya\Errors\Exception;

use Fig\Http\Message\StatusCodeInterface as StatusCode;

class ApiServiceUnavailableException extends ApiException
{
    protected int $statusCode = StatusCode::STATUS_SERVICE_UNAVAILABLE;
    protected $message = 'Service Unavailable.';
}
