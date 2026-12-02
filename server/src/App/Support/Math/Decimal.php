<?php
declare(strict_types=1);

namespace Loxya\Support\Math;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;

/** Un nombre décimal. */
final readonly class Decimal implements \JsonSerializable, \Stringable
{
    private function __construct(
        private BigDecimal $value,
    ) {}

    /**
     * Retourne le nombre de décimales.
     *
     * @return int Le nombre de décimales.
     */
    public function getScale(): int
    {
        return $this->value->getScale();
    }

    /**
     * Retourne le nombre de chiffres significatifs.
     *
     * @return int Le nombre de chiffres significatifs.
     */
    public function getPrecision(): int
    {
        return $this->value->getPrecision();
    }

    /**
     * Additionne une valeur.
     *
     * @param BigNumber|self|int|float|string $that La valeur à additionner.
     *
     * @return self Le résultat de l'addition.
     */
    public function plus(BigNumber|self|int|float|string $that): self
    {
        return new self($this->value->plus(self::unwrap($that)));
    }

    /**
     * Soustrait une valeur.
     *
     * @param BigNumber|self|int|float|string $that La valeur à soustraire.
     *
     * @return self Le résultat de la soustraction.
     */
    public function minus(BigNumber|self|int|float|string $that): self
    {
        return new self($this->value->minus(self::unwrap($that)));
    }

    /**
     * Multiplie par une valeur.
     *
     * @param BigNumber|self|int|float|string $that La valeur par laquelle multiplier.
     *
     * @return self Le résultat de la multiplication.
     */
    public function multipliedBy(BigNumber|self|int|float|string $that): self
    {
        return new self($this->value->multipliedBy(self::unwrap($that)));
    }

    /**
     * Divise par une valeur, à l'échelle donnée.
     *
     * @param BigNumber|self|int|float|string $that La valeur par laquelle diviser.
     * @param int $scale Le nombre de décimales du résultat.
     * @param RoundingMode $roundingMode Le mode d'arrondi à appliquer.
     *
     * @return self Le résultat de la division.
     */
    public function dividedBy(
        BigNumber|self|int|float|string $that,
        int $scale,
        RoundingMode $roundingMode = RoundingMode::UNNECESSARY,
    ): self {
        return new self($this->value->dividedBy(self::unwrap($that), $scale, $roundingMode->toBrick()));
    }

    /**
     * Ajuste le nombre de décimales.
     *
     * @param int $scale Le nombre de décimales voulu.
     * @param RoundingMode $roundingMode Le mode d'arrondi à appliquer.
     *
     * @return self Le décimal à l'échelle voulue.
     */
    public function toScale(int $scale, RoundingMode $roundingMode = RoundingMode::UNNECESSARY): self
    {
        return new self($this->value->toScale($scale, $roundingMode->toBrick()));
    }

    /**
     * Retourne la valeur absolue.
     *
     * @return self La valeur absolue.
     */
    public function abs(): self
    {
        return new self($this->value->abs());
    }

    /**
     * Retourne l'opposé.
     *
     * @return self L'opposé de la valeur.
     */
    public function negated(): self
    {
        return new self($this->value->negated());
    }

    /**
     * Compare à une valeur.
     *
     * @param BigNumber|self|int|float|string $that La valeur à comparer.
     *
     * @return int `-1`, `0` ou `1` selon que la valeur est inférieure, égale ou supérieure.
     */
    public function compareTo(BigNumber|self|int|float|string $that): int
    {
        return $this->value->compareTo(self::unwrap($that));
    }

    /**
     * Permet de vérifier qu'une valeur est égale à une autre.
     *
     * @param BigNumber|self|int|float|string $that La valeur à comparer.
     *
     * @return bool `true` si les valeurs sont égales, `false` sinon.
     */
    public function isEqualTo(BigNumber|self|int|float|string $that): bool
    {
        return $this->value->isEqualTo(self::unwrap($that));
    }

    /**
     * Permet de vérifier qu'une valeur est inférieure à une autre.
     *
     * @param BigNumber|self|int|float|string $that La valeur à comparer.
     *
     * @return bool `true` si la valeur est inférieure, `false` sinon.
     */
    public function isLessThan(BigNumber|self|int|float|string $that): bool
    {
        return $this->value->isLessThan(self::unwrap($that));
    }

    /**
     * Permet de vérifier qu'une valeur est inférieure ou égale à une autre.
     *
     * @param BigNumber|self|int|float|string $that La valeur à comparer.
     *
     * @return bool `true` si la valeur est inférieure ou égale, `false` sinon.
     */
    public function isLessThanOrEqualTo(BigNumber|self|int|float|string $that): bool
    {
        return $this->value->isLessThanOrEqualTo(self::unwrap($that));
    }

    /**
     * Permet de vérifier qu'une valeur est supérieure à une autre.
     *
     * @param BigNumber|self|int|float|string $that La valeur à comparer.
     *
     * @return bool `true` si la valeur est supérieure, `false` sinon.
     */
    public function isGreaterThan(BigNumber|self|int|float|string $that): bool
    {
        return $this->value->isGreaterThan(self::unwrap($that));
    }

    /**
     * Permet de vérifier qu'une valeur est supérieure ou égale à une autre.
     *
     * @param BigNumber|self|int|float|string $that La valeur à comparer.
     *
     * @return bool `true` si la valeur est supérieure ou égale, `false` sinon.
     */
    public function isGreaterThanOrEqualTo(BigNumber|self|int|float|string $that): bool
    {
        return $this->value->isGreaterThanOrEqualTo(self::unwrap($that));
    }

    /**
     * Permet de vérifier qu'une valeur est nulle.
     *
     * @return bool `true` si la valeur est nulle, `false` sinon.
     */
    public function isZero(): bool
    {
        return $this->value->isZero();
    }

    /**
     * Permet de vérifier qu'une valeur est strictement positive.
     *
     * @return bool `true` si la valeur est strictement positive, `false` sinon.
     */
    public function isPositive(): bool
    {
        return $this->value->isPositive();
    }

    /**
     * Permet de vérifier qu'une valeur est strictement négative.
     *
     * @return bool `true` si la valeur est strictement négative, `false` sinon.
     */
    public function isNegative(): bool
    {
        return $this->value->isNegative();
    }

    /**
     * Permet de vérifier qu'une valeur est négative ou nulle.
     *
     * @return bool `true` si la valeur est négative ou nulle, `false` sinon.
     */
    public function isNegativeOrZero(): bool
    {
        return $this->value->isNegativeOrZero();
    }

    /**
     * Retourne la valeur sous forme entière.
     *
     * @return int La valeur sous forme entière.
     */
    public function toUnscaledValue(): int
    {
        return $this->value->getUnscaledValue()->toInt();
    }

    /**
     * Retourne la valeur sous forme de nombre flottant.
     *
     * @return float La valeur sous forme de nombre flottant.
     */
    public function toFloat(): float
    {
        return $this->value->toFloat();
    }

    /**
     * Retourne la représentation utilisée pour la sérialisation JSON.
     *
     * @return string La valeur sous forme forme d'un serializable JSON.
     */
    public function jsonSerialize(): string
    {
        return (string) $this->value;
    }

    /**
     * Retourne la valeur sous forme de chaîne de caractères.
     *
     * @return string La valeur sous forme de chaîne de caractères.
     */
    public function __toString(): string
    {
        return (string) $this->value;
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes utilitaires.
    // -
    // ------------------------------------------------------

    /**
     * Créé une instance à partir d'une valeur brute.
     *
     * @param BigNumber|self|int|float|string $value La valeur brute.
     *
     * @return self L'instance correspondante.
     */
    public static function of(BigNumber|self|int|float|string $value): self
    {
        return new self(BigDecimal::of(self::unwrap($value)));
    }

    /**
     * Créé un instance à partir d'une valeur entière et de son échelle.
     *
     * @param BigNumber|int|string $value La valeur entière (e.g. `1`).
     * @param int $scale Le nombre de décimales à appliquer (e.g. `2` => `0.01`).
     *
     * @return self L'instance correspondante.
     */
    public static function ofUnscaledValue(BigNumber|int|string $value, int $scale = 0): self
    {
        return new self(BigDecimal::ofUnscaledValue($value, $scale));
    }

    /**
     * Créé une instance valant zéro.
     *
     * @return self Une instance valant zéro.
     */
    public static function zero(): self
    {
        return new self(BigDecimal::zero());
    }

    /**
     * Créé une instance valant un.
     *
     * @return self Une instance valant un.
     */
    public static function one(): self
    {
        return new self(BigDecimal::one());
    }

    /**
     * Retourne le plus petit des décimaux fournis.
     *
     * @param BigNumber|self|int|float|string ...$values Les valeurs à comparer.
     *
     * @return self Le plus petit des décimaux.
     */
    public static function min(BigNumber|self|int|float|string ...$values): self
    {
        return new self(BigDecimal::min(...array_map(self::unwrap(...), $values)));
    }

    /**
     * Retourne le plus grand des décimaux fournis.
     *
     * @param BigNumber|self|int|float|string ...$values Les valeurs à comparer.
     *
     * @return self Le plus grand des décimaux.
     */
    public static function max(BigNumber|self|int|float|string ...$values): self
    {
        return new self(BigDecimal::max(...array_map(self::unwrap(...), $values)));
    }

    /**
     * Répartit une valeur au prorata d'une liste de "poids", puis répartition
     * du reliquat selon la règle du plus fort reste (méthode d'Hamilton).
     *
     * @param self $value La valeur à répartir.
     * @param array<array-key, self|BigNumber|int|float|string> $weights Les poids, indexés par clé.
     * @param int $scale Le nombre de décimales des parts (Défaut: 2).
     *
     * @return array<array-key, self> Les parts, par clé.
     */
    public static function allocate(self $value, array $weights, int $scale = 2): array
    {
        $totalWeight = array_reduce(
            $weights,
            static fn (self $carry, mixed $weight): self => (
                $carry->plus($weight)
            ),
            self::zero(),
        );

        // - Poids totaux nuls, aucune répartition possible.
        if ($totalWeight->isZero()) {
            return array_map(
                static fn () => self::zero()->toScale($scale),
                $weights,
            );
        }

        // - On calcule les planchers (les parts arrondies à l'inférieur) et,
        //   pour chaque part, le "poids" de son reste à l'échelle du poids total.
        //   Exemple:
        //      Pour 100 réparti avec des poids [1, 2] (poids total = 3), précision 10^-2 :
        //      - Planchers : [33.33, 66.66]
        //      - Restes : [0.00333..., 0.00666...] soit [0.01, 0.02].
        $floors = [];
        $remainders = [];
        $assigned = self::zero()->toScale($scale);
        foreach ($weights as $key => $weight) {
            $share = $value->multipliedBy($weight);
            $floor = $share->dividedBy($totalWeight, $scale, RoundingMode::FLOOR);

            $floors[$key] = $floor;
            $remainders[$key] = $share->minus($floor->multipliedBy($totalWeight));

            $assigned = $assigned->plus($floor);
        }

        // - Quantité restante sous forme entière.
        //   Exemple en reprenant les valeurs au dessus :
        //       = 100 - (33.33 + 66.66) = 0.01 = 1
        $leftover = $value
            ->minus($assigned)
            ->toScale($scale, RoundingMode::HALF_UP)
            ->toUnscaledValue();

        // - S'il y a une quantité restante, on l'assigne au plus fort reste.
        if ($leftover > 0) {
            $weightIsNegative = $totalWeight->isNegative();

            // - Récupère les clés, ordonnées par plus fort reste.
            $order = array_keys($weights);
            usort($order, static function (int|string $a, int|string $b) use ($remainders, $weightIsNegative): int {
                $comparison = $weightIsNegative
                    ? $remainders[$a]->compareTo($remainders[$b])
                    : $remainders[$b]->compareTo($remainders[$a]);

                // - On commence par le reste, et s'il est égal,
                //   on compare le nom de la clé.
                return $comparison === 0
                    ? strcmp((string) $a, (string) $b)
                    : $comparison;
            });

            // - Le plus petit incrément à cette précision : La valeur
            //   `1` ramenée à l'échelle $scale (e.g. `0.01` en 10^-2).
            $unit = self::ofUnscaledValue(1, $scale);

            // - On incrémente les parts (qui sont ordonnées avec le
            //   plus fort reste en premier) une à une jusqu'à ce qu'il
            //   n'y ait plus de reste à répartir.
            foreach ($order as $key) {
                if ($leftover === 0) {
                    break;
                }
                $floors[$key] = $floors[$key]->plus($unit);
                $leftover--;
            }
        }

        return $floors;
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes.
    // -
    // ------------------------------------------------------

    private static function unwrap(BigNumber|self|int|float|string $value): BigNumber|int|string
    {
        if ($value instanceof self) {
            return $value->value;
        }
        return is_float($value) ? (string) $value : $value;
    }
}
