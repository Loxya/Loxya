<?php
declare(strict_types=1);

namespace Loxya\Services\Monitoring\Exceptions;

use Carbon\CarbonInterface;

/** Il y a eu trop de remontées de monitoring dans un court laps de temps. */
final class RateLimitedException extends \RuntimeException
{
    /** Le moment à partir duquel les remontées sont de nouveau acceptées. */
    private CarbonInterface $retryAt;

    /**
     * Constructeur.
     *
     * @param CarbonInterface $retryAt Le moment à partir duquel les remontées sont de nouveau acceptées.
     */
    public function __construct(CarbonInterface $retryAt)
    {
        parent::__construct("Error monitoring is rate limited.");

        $this->retryAt = $retryAt;
    }

    /**
     * Retourne le moment à partir duquel les remontées sont de nouveau acceptées.
     *
     * @return CarbonInterface Le moment de reprise des remontées.
     */
    public function getRetryAt(): CarbonInterface
    {
        return $this->retryAt;
    }
}
