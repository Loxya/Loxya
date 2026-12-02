<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Exceptions;

/** Le rythme d'appel autorisé vers Loxya Cloud est atteint. */
final class RateLimitedException extends UnavailableException
{
    /** Le délai, en secondes, avant de pouvoir appeler à nouveau Loxya Cloud. */
    private int $retryAfter;

    /**
     * Constructeur.
     *
     * @param int             $retryAfter Le délai, en secondes, avant de pouvoir appeler à nouveau Loxya Cloud.
     * @param \Throwable|null $previous   L'erreur à l'origine de celle-ci, le cas échéant.
     */
    public function __construct(int $retryAfter, \Throwable|null $previous = null)
    {
        $message = sprintf("Loxya Cloud request rate limit reached (retry in %d seconds).", $retryAfter);
        parent::__construct($message, previous: $previous);

        $this->retryAfter = $retryAfter;
    }

    /**
     * Retourne le délai avant de pouvoir appeler à nouveau Loxya Cloud.
     *
     * @return int Le délai, en secondes.
     */
    public function getRetryAfter(): int
    {
        return $this->retryAfter;
    }
}
