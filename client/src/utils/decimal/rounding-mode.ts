import DecimalJs from 'decimal.js';

/** Mode d'arrondi. */
enum RoundingMode {
    UNNECESSARY = 'unnecessary',
    UP = 'up',
    DOWN = 'down',
    CEILING = 'ceiling',
    FLOOR = 'floor',
    HALF_UP = 'half-up',
    HALF_DOWN = 'half-down',
    HALF_CEILING = 'half-ceiling',
    HALF_FLOOR = 'half-floor',
    HALF_EVEN = 'half-even',
}

/** Correspondance vers les constantes d'arrondi de `decimal.js`. */
const RAW_ROUNDING_MAP: Partial<Record<RoundingMode, DecimalJs.Rounding>> = Object.freeze({
    [RoundingMode.UP]: DecimalJs.ROUND_UP,
    [RoundingMode.DOWN]: DecimalJs.ROUND_DOWN,
    [RoundingMode.CEILING]: DecimalJs.ROUND_CEIL,
    [RoundingMode.FLOOR]: DecimalJs.ROUND_FLOOR,
    [RoundingMode.HALF_UP]: DecimalJs.ROUND_HALF_UP,
    [RoundingMode.HALF_DOWN]: DecimalJs.ROUND_HALF_DOWN,
    [RoundingMode.HALF_CEILING]: DecimalJs.ROUND_HALF_CEIL,
    [RoundingMode.HALF_FLOOR]: DecimalJs.ROUND_HALF_FLOOR,
    [RoundingMode.HALF_EVEN]: DecimalJs.ROUND_HALF_EVEN,
});

/**
 * Convertit un mode d'arrondi vers la valeur correspondante utilisable avec `decimal.js`.
 *
 * @param value - Le mode d'arrondi à convertir.
 *
 * @returns La valeur d'arrondi `decimal.js` correspondante.
 */
export const toDecimalJsRounding = (value: RoundingMode): DecimalJs.Rounding => {
    if (!Object.keys(RAW_ROUNDING_MAP).includes(value)) {
        throw new Error('Unsupported rounding mode.');
    }
    return RAW_ROUNDING_MAP[value]!;
};

export default RoundingMode;
