<?php
declare(strict_types=1);

namespace Loxya\Errors\Exception;

use Fig\Http\Message\StatusCodeInterface as StatusCode;

class HttpPaymentRequiredException extends HttpSpecializedException
{
    protected $code = StatusCode::STATUS_PAYMENT_REQUIRED;
    protected $message = 'Payment required.';
}
