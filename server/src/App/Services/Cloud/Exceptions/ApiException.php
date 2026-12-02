<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Exceptions;

use Loxya\Services\Cloud\ErrorCode;
use Saloon\Http\Response;

/** Loxya Cloud a répondu à la requête, mais en erreur. */
final class ApiException extends CloudException
{
    /** Le code d'erreur métier retourné par Loxya Cloud. */
    private ErrorCode $errorCode;

    /** La réponse en erreur. */
    private Response $response;

    /**
     * Constructeur.
     *
     * @param ErrorCode       $errorCode Le code d'erreur retourné par Loxya Cloud.
     * @param Response        $response  La réponse en erreur de Loxya Cloud.
     * @param \Throwable|null $previous  L'erreur à l'origine de celle-ci, le cas échéant.
     */
    public function __construct(ErrorCode $errorCode, Response $response, \Throwable|null $previous = null)
    {
        $message = sprintf("Loxya Cloud request failed with error code: %s.", $errorCode->name);
        parent::__construct($message, previous: $previous);

        $this->errorCode = $errorCode;
        $this->response = $response;
    }

    /**
     * Retourne le code d'erreur métier retourné par Loxya Cloud.
     *
     * @return ErrorCode Le code d'erreur.
     */
    public function getErrorCode(): ErrorCode
    {
        return $this->errorCode;
    }

    /**
     * Retourne la réponse en erreur de Loxya Cloud.
     *
     * @return Response La réponse en erreur.
     */
    public function getResponse(): Response
    {
        return $this->response;
    }

    /**
     * Retourne le code HTTP de la réponse en erreur.
     *
     * @return int Le code HTTP.
     */
    public function getStatusCode(): int
    {
        return $this->response->status();
    }
}
