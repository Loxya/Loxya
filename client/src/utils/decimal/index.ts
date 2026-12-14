import DecimalJs from 'decimal.js';
import RoundingMode, { toDecimalJsRounding } from './rounding-mode';

/** Une valeur utilisable comme valeur d'entrée. */
export type DecimalInput = DecimalJs | Decimal | number | string;

/** Un nombre décimal. */
class Decimal {
    private readonly _value: DecimalJs;

    constructor(input: DecimalInput) {
        this._value = !(input instanceof Decimal)
            ? new DecimalJs(input)
            : input.toRaw();
    }

    /**
     * Retourne le nombre de décimales.
     *
     * @returns Le nombre de décimales.
     */
    public getScale(): number {
        return this._value.decimalPlaces();
    }

    /**
     * Retourne le nombre de chiffres significatifs.
     *
     * @returns Le nombre de chiffres significatifs.
     */
    public getPrecision(): number {
        return this._value.precision();
    }

    /**
     * Additionne une valeur.
     *
     * @param that - La valeur à additionner.
     *
     * @returns Le résultat de l'addition.
     */
    public plus(that: DecimalInput): Decimal {
        return new Decimal(this._value.plus(Decimal.unwrap(that)));
    }

    /**
     * Soustrait une valeur.
     *
     * @param that - La valeur à soustraire.
     *
     * @returns Le résultat de la soustraction.
     */
    public minus(that: DecimalInput): Decimal {
        return new Decimal(this._value.minus(Decimal.unwrap(that)));
    }

    /**
     * Multiplie par une valeur.
     *
     * @param that - La valeur par laquelle multiplier.
     *
     * @returns Le résultat de la multiplication.
     */
    public multipliedBy(that: DecimalInput): Decimal {
        return new Decimal(this._value.times(Decimal.unwrap(that)));
    }

    /**
     * Divise par une valeur, à l'échelle donnée.
     *
     * @param that - La valeur par laquelle diviser.
     * @param scale - Le nombre de décimales du résultat.
     * @param roundingMode - Le mode d'arrondi à appliquer.
     *
     * @returns Le résultat de la division.
     */
    public dividedBy(
        that: DecimalInput,
        scale: number,
        roundingMode: RoundingMode = RoundingMode.UNNECESSARY,
    ): Decimal {
        const quotient = this._value.dividedBy(Decimal.unwrap(that));
        return new Decimal(Decimal.round(quotient, scale, roundingMode));
    }

    /**
     * Ajuste le nombre de décimales.
     *
     * @param scale - Le nombre de décimales voulu.
     * @param roundingMode - Le mode d'arrondi à appliquer.
     *
     * @returns Le décimal à l'échelle voulue.
     */
    public toScale(scale: number, roundingMode: RoundingMode = RoundingMode.UNNECESSARY): Decimal {
        return new Decimal(Decimal.round(this._value, scale, roundingMode));
    }

    /**
     * Retourne la valeur absolue.
     *
     * @returns La valeur absolue.
     */
    public abs(): Decimal {
        return new Decimal(this._value.abs());
    }

    /**
     * Retourne l'opposé.
     *
     * @returns L'opposé de la valeur.
     */
    public negated(): Decimal {
        return new Decimal(this._value.negated());
    }

    /**
     * Compare à une valeur.
     *
     * @param that - La valeur à comparer.
     *
     * @returns `-1`, `0` ou `1` selon que la valeur est inférieure, égale ou supérieure.
     */
    public compareTo(that: DecimalInput): number {
        return this._value.comparedTo(Decimal.unwrap(that));
    }

    /**
     * Permet de vérifier qu'une valeur est égale à une autre.
     *
     * @param that - La valeur à comparer.
     *
     * @returns `true` si les valeurs sont égales, `false` sinon.
     */
    public isEqualTo(that: DecimalInput): boolean {
        return this._value.equals(Decimal.unwrap(that));
    }

    /**
     * Permet de vérifier qu'une valeur est inférieure à une autre.
     *
     * @param that - La valeur à comparer.
     *
     * @returns `true` si la valeur est inférieure, `false` sinon.
     */
    public isLessThan(that: DecimalInput): boolean {
        return this._value.lessThan(Decimal.unwrap(that));
    }

    /**
     * Permet de vérifier qu'une valeur est inférieure ou égale à une autre.
     *
     * @param that - La valeur à comparer.
     *
     * @returns `true` si la valeur est inférieure ou égale, `false` sinon.
     */
    public isLessThanOrEqualTo(that: DecimalInput): boolean {
        return this._value.lessThanOrEqualTo(Decimal.unwrap(that));
    }

    /**
     * Permet de vérifier qu'une valeur est supérieure à une autre.
     *
     * @param that - La valeur à comparer.
     *
     * @returns `true` si la valeur est supérieure, `false` sinon.
     */
    public isGreaterThan(that: DecimalInput): boolean {
        return this._value.greaterThan(Decimal.unwrap(that));
    }

    /**
     * Permet de vérifier qu'une valeur est supérieure ou égale à une autre.
     *
     * @param that - La valeur à comparer.
     *
     * @returns `true` si la valeur est supérieure ou égale, `false` sinon.
     */
    public isGreaterThanOrEqualTo(that: DecimalInput): boolean {
        return this._value.greaterThanOrEqualTo(Decimal.unwrap(that));
    }

    /**
     * Permet de vérifier qu'une valeur est nulle.
     *
     * @returns `true` si la valeur est nulle, `false` sinon.
     */
    public isZero(): boolean {
        return this._value.comparedTo(0) === 0;
    }

    /**
     * Permet de vérifier qu'une valeur est strictement positive.
     *
     * @returns `true` si la valeur est strictement positive, `false` sinon.
     */
    public isPositive(): boolean {
        return this._value.comparedTo(0) > 0;
    }

    /**
     * Permet de vérifier qu'une valeur est strictement négative.
     *
     * @returns `true` si la valeur est strictement négative, `false` sinon.
     */
    public isNegative(): boolean {
        return this._value.comparedTo(0) < 0;
    }

    /**
     * Permet de vérifier qu'une valeur est négative ou nulle.
     *
     * @returns `true` si la valeur est négative ou nulle, `false` sinon.
     */
    public isNegativeOrZero(): boolean {
        return this._value.comparedTo(0) <= 0;
    }

    /**
     * Retourne l'instance sous forme d'instance brute de `decimal.js`.
     *
     * Note: Ce format pourra être ré-utilisé en entrée.
     *
     * @returns Une instance de `decimal.js` équivalente à la présente instance.
     */
    public toRaw(): DecimalJs {
        return new DecimalJs(this._value);
    }

    /**
     * Retourne la valeur sous forme de nombre.
     *
     * @returns La valeur sous forme de nombre.
     */
    public toNumber(): number {
        return this._value.toNumber();
    }

    /**
     * Retourne la valeur sous forme entière, pour une échelle donnée.
     *
     * @param scale - Le nombre de décimales de la valeur.
     *
     * @returns La valeur sous forme entière.
     */
    public toUnscaledValue(scale: number): number {
        const factor = new DecimalJs(10).toPower(scale);
        return this._value.times(factor).toNumber();
    }

    /**
     * Retourne la valeur avec un nombre fixe de décimales.
     *
     * @param scale - Le nombre de décimales voulu.
     * @param roundingMode - Le mode d'arrondi à appliquer.
     *
     * @returns La valeur formatée sous forme de chaîne de caractères.
     */
    public toFixed(scale: number, roundingMode: RoundingMode = RoundingMode.UNNECESSARY): string {
        return Decimal.round(this._value, scale, roundingMode).toFixed(scale);
    }

    /**
     * Retourne l'instance sous forme serializable dans un objet JSON.
     *
     * Note: Ce format pourra être ré-utilisé en entrée.
     *
     * @returns L'instance sous forme sérialisée.
     */
    public toJSON(): string {
        return this._value.toString();
    }

    /**
     * Retourne la valeur sous forme de chaîne de caractères.
     *
     * @returns La valeur sous forme de chaîne de caractères.
     */
    public toString(): string {
        return this._value.toString();
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes utilitaires.
    // -
    // ------------------------------------------------------

    /**
     * Créé une instance à partir d'une valeur brute.
     *
     * @param value - La valeur brute.
     *
     * @returns L'instance correspondante.
     */
    public static of(value: DecimalInput): Decimal {
        return new Decimal(new DecimalJs(this.unwrap(value)));
    }

    /**
     * Créé un instance à partir d'une valeur entière et de son échelle.
     *
     * @param value - La valeur entière (e.g. `1`).
     * @param scale - Le nombre de décimales à appliquer (e.g. `2` => `0.01`).
     *
     * @returns L'instance correspondante.
     */
    public static ofUnscaledValue(value: number | string, scale: number = 0): Decimal {
        const factor = new DecimalJs(10).toPower(scale);
        return new Decimal(new DecimalJs(value).dividedBy(factor));
    }

    /**
     * Créé une instance valant zéro.
     *
     * @returns Une instance valant zéro.
     */
    public static zero(): Decimal {
        return new Decimal(new DecimalJs(0));
    }

    /**
     * Créé une instance valant un.
     *
     * @returns Une instance valant un.
     */
    public static one(): Decimal {
        return new Decimal(new DecimalJs(1));
    }

    /**
     * Retourne le plus petit des décimaux fournis.
     *
     * @param values - Les valeurs à comparer.
     *
     * @returns Le plus petit des décimaux.
     */
    public static min(...values: DecimalInput[]): Decimal {
        return new Decimal(DecimalJs.min(...values.map((value) => this.unwrap(value))));
    }

    /**
     * Retourne le plus grand des décimaux fournis.
     *
     * @param values - Les valeurs à comparer.
     *
     * @returns Le plus grand des décimaux.
     */
    public static max(...values: DecimalInput[]): Decimal {
        return new Decimal(DecimalJs.max(...values.map((value) => this.unwrap(value))));
    }

    /**
     * Répartit une valeur au prorata d'une liste de "poids", puis répartition
     * du reliquat selon la règle du plus fort reste (méthode d'Hamilton).
     *
     * @param value - La valeur à répartir.
     * @param weights - Les poids, indexés par clé.
     * @param scale - Le nombre de décimales des parts (Défaut: 2).
     *
     * @returns Les parts, par clé.
     */
    public static allocate(
        value: Decimal,
        weights: Map<string, DecimalInput>,
        scale: number = 2,
    ): Map<string, Decimal> {
        const totalWeight = [...weights.values()].reduce(
            (carry: Decimal, weight: DecimalInput): Decimal => (
                carry.plus(weight)
            ),
            this.zero(),
        );

        // - Poids totaux nuls, aucune répartition possible.
        if (totalWeight.isZero()) {
            return new Map(
                [...weights.keys()].map((key: string): [string, Decimal] => (
                    [key, this.zero().toScale(scale)]
                )),
            );
        }

        // - On calcule les planchers (les parts arrondies à l'inférieur) et,
        //   pour chaque part, le "poids" de son reste à l'échelle du poids total.
        //   Exemple:
        //      Pour 100 réparti avec des poids [1, 2] (poids total = 3), précision 10^-2 :
        //      - Planchers : [33.33, 66.66]
        //      - Restes : [0.00333..., 0.00666...] soit [0.01, 0.02].
        const floors = new Map<string, Decimal>();
        const remainders = new Map<string, Decimal>();
        let assigned = this.zero().toScale(scale);
        weights.forEach((weight: DecimalInput, key: string) => {
            const share = value.multipliedBy(weight);
            const floor = share.dividedBy(totalWeight, scale, RoundingMode.FLOOR);

            floors.set(key, floor);
            remainders.set(key, share.minus(floor.multipliedBy(totalWeight)));

            assigned = assigned.plus(floor);
        });

        // - Quantité restante sous forme entière.
        //   Exemple en reprenant les valeurs au dessus :
        //       = 100 - (33.33 + 66.66) = 0.01 = 1
        let leftover = value
            .minus(assigned)
            .toScale(scale, RoundingMode.HALF_UP)
            .toUnscaledValue(scale);

        // - S'il y a une quantité restante, on l'assigne au plus fort reste.
        if (leftover > 0) {
            const weightIsNegative = totalWeight.isNegative();

            // - Récupère les clés, ordonnées par plus fort reste.
            const order = [...weights.keys()].sort((a: string, b: string): number => {
                const comparison = weightIsNegative
                    ? remainders.get(a)!.compareTo(remainders.get(b)!)
                    : remainders.get(b)!.compareTo(remainders.get(a)!);

                // - On commence par le reste, et s'il est égal,
                //   on compare le nom de la clé.
                return comparison === 0
                    // eslint-disable-next-line unicorn/no-nested-ternary
                    ? (a < b ? -1 : (a > b ? 1 : 0))
                    : comparison;
            });

            // - Le plus petit incrément à cette précision : La valeur
            //   `1` ramenée à l'échelle $scale (e.g. `0.01` en 10^-2).
            const unit = this.ofUnscaledValue(1, scale);

            // - On incrémente les parts (qui sont ordonnées avec le
            //   plus fort reste en premier) une à une jusqu'à ce qu'il
            //   n'y ait plus de reste à répartir.
            for (const key of order) {
                if (leftover === 0) {
                    break;
                }
                floors.set(key, floors.get(key)!.plus(unit));
                leftover -= 1;
            }
        }

        return floors;
    }

    // ------------------------------------------------------
    // -
    // -    Méthodes internes.
    // -
    // ------------------------------------------------------

    private static unwrap(value: DecimalInput): DecimalJs | number | string {
        return value instanceof this ? value.toRaw() : value;
    }

    private static round(value: DecimalJs, scale: number, roundingMode: RoundingMode): DecimalJs {
        if (roundingMode === RoundingMode.UNNECESSARY) {
            if (value.decimalPlaces() > scale) {
                throw new Error((
                    'This decimal number cannot be represented ' +
                    'at the requested scale without rounding.'
                ));
            }
            return value.toDecimalPlaces(scale, DecimalJs.ROUND_HALF_UP);
        }
        return value.toDecimalPlaces(scale, toDecimalJsRounding(roundingMode));
    }
}

export { RoundingMode };

export default Decimal;
