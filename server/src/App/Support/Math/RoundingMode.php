<?php
declare(strict_types=1);

namespace Loxya\Support\Math;

use Brick\Math\RoundingMode as BrickRoundingMode;

/** Mode d'arrondi. */
enum RoundingMode
{
    case UNNECESSARY;
    case UP;
    case DOWN;
    case CEILING;
    case FLOOR;
    case HALF_UP;
    case HALF_DOWN;
    case HALF_CEILING;
    case HALF_FLOOR;
    case HALF_EVEN;

    /**
     * Convertit vers une valeur utilisable avec `brick/math`.
     *
     * @return BrickRoundingMode La valeur d'enum correspondante utilisable avec `brick/math`.
     */
    public function toBrick(): BrickRoundingMode
    {
        return match ($this) {
            self::UNNECESSARY => BrickRoundingMode::Unnecessary,
            self::UP => BrickRoundingMode::Up,
            self::DOWN => BrickRoundingMode::Down,
            self::CEILING => BrickRoundingMode::Ceiling,
            self::FLOOR => BrickRoundingMode::Floor,
            self::HALF_UP => BrickRoundingMode::HalfUp,
            self::HALF_DOWN => BrickRoundingMode::HalfDown,
            self::HALF_CEILING => BrickRoundingMode::HalfCeiling,
            self::HALF_FLOOR => BrickRoundingMode::HalfFloor,
            self::HALF_EVEN => BrickRoundingMode::HalfEven,
        };
    }
}
