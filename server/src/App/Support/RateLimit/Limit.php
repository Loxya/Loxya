<?php
declare(strict_types=1);

namespace Loxya\Support\RateLimit;

use Saloon\RateLimitPlugin\Contracts\RateLimitStore as RateLimitStoreInterface;
use Saloon\RateLimitPlugin\Limit as CoreLimit;

/** Une limite d'appel (e.g. un nombre maximum de requêtes par minute). */
final class Limit extends CoreLimit
{
    /**
     * Tente de consommer un appel sur cette limite.
     *
     * @param RateLimitStoreInterface $store Le stockage des limites.
     *
     * @return bool `true` si l'appel est autorisé, `false` si la limite est atteinte
     *              (cf. {@see static::getRemainingSeconds()} pour le délai avant reprise).
     */
    public function attempt(RateLimitStoreInterface $store): bool
    {
        $this->update($store);
        if ($this->hasReachedLimit()) {
            return false;
        }

        $this->hit()->save($store);
        return true;
    }

    // - Surchargée pour pouvoir chaîner les méthodes de cette classe.
    #[\Override]
    public function setPrefix(string $prefix): static
    {
        parent::setPrefix($prefix);
        return $this;
    }
}
