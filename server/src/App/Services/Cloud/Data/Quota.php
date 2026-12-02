<?php
declare(strict_types=1);

namespace Loxya\Services\Cloud\Data;

/** Un quota d'utilisation. */
final readonly class Quota
{
    /** Le nombre total d'unités accordées. */
    private int $limit;

    /** Le nombre d'unités restantes. */
    private int $left;

    /**
     * Permet de créer la représentation d'un quota.
     *
     * @param int $limit Le nombre total d'unités accordées.
     * @param int $left  Le nombre d'unités restantes.
     */
    public function __construct(int $limit, int $left)
    {
        $this->limit = $limit;
        $this->left = min($limit, max(0, $left));
    }

    /**
     * Retourne le nombre total d'unités utilisées.
     *
     * @return int Le nombre total d'unités utilisées.
     */
    public function getUsed(): int
    {
        return $this->limit - $this->left;
    }

    /**
     * Retourne le nombre d'unités restantes.
     *
     * @return int Le nombre d'unités restantes.
     */
    public function getLeft(): int
    {
        return $this->left;
    }

    /**
     * Retourne le nombre total d'unités accordées.
     *
     * @return int Le nombre total d'unités accordées.
     */
    public function getLimit(): int
    {
        return $this->limit;
    }

    /**
     * Le quota est-il épuisé ?
     *
     * @return bool `true` si le quota est épuisé, `false` sinon.
     */
    public function isExhausted(): bool
    {
        return $this->left <= 0;
    }
}
