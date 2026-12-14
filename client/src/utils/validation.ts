import core from 'zod';
import { markRaw } from 'vue';
import Decimal from '@/utils/decimal';
import invariant from 'invariant';
import Color from '@/utils/color';
import Period, { SerializedPeriodSchema } from '@/utils/period';
import DateTime from '@/utils/datetime';
import Currency from '@/utils/currency';
import Country from '@/utils/country';
import Phone from '@/utils/phone';
import Day from '@/utils/day';

import type { Raw } from 'vue';
import type { SerializedPeriod } from '@/utils/period';
import type { ZodObject, RefinementCtx, ZodRawShape, ZodUnion } from 'zod';

/**
 * Prise en charge d'une période sérialisée.
 *
 * @returns Un wrapper de validation d'une période "brute" (= sérialisée).
 *          La période ne sera pas transformée, elle restera "brute".
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const serializedPeriod = () => SerializedPeriodSchema;

/**
 * Prise en charge d'une période, qu'elle soit sous forme d'instance ou sérialisée.
 *
 * @returns Un wrapper de validation de période (sérialisée ou non).
 *          Le retour sera en instance de `Period`.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const period = () => (
    core
        .union([serializedPeriod(), core.instanceof(Period)])
        .transform((value: Period | SerializedPeriod, context: RefinementCtx): Raw<Period> => {
            try {
                return markRaw(Period.from(value));
            } catch (error) {
                context.addIssue({
                    code: 'custom',
                    params: {
                        code: 'invalid-period',
                        cause: error,
                    },
                });
                return core.NEVER;
            }
        })
);

/**
 * Prise en charge d'une date + heure, qu'elle soit sous forme d'instance ou sérialisée.
 *
 * @returns Un wrapper de validation de date + heure (sérialisée ou non).
 *          Le retour sera en instance de `DateTime`.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const datetime = () => (
    core
        .union([core.string(), core.instanceof(DateTime)])
        .transform((value: string | DateTime, context: RefinementCtx): Raw<DateTime> => {
            try {
                return markRaw(new DateTime(value));
            } catch (error) {
                context.addIssue({
                    code: 'custom',
                    params: {
                        code: 'invalid-datetime',
                        cause: error,
                    },
                });
                return core.NEVER;
            }
        })
);

/**
 * Prise en charge d'une date sans heure (= une journée), qu'elle soit sous forme d'instance ou sérialisée.
 *
 * @returns Un wrapper de validation de date sans heure (sérialisée ou non).
 *          Le retour sera en instance de `Day`.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const day = () => (
    core
        .union([core.string(), core.instanceof(Day)])
        .transform((value: string | Day, context: RefinementCtx): Raw<Day> => {
            try {
                return markRaw(new Day(value));
            } catch (error) {
                context.addIssue({
                    code: 'custom',
                    params: {
                        code: 'invalid-day',
                        cause: error,
                    },
                });
                return core.NEVER;
            }
        })
);

/**
 * Prise en charge d'une valeur décimale, qu'elle soit sous forme
 * d'instance, de nombre ou chaîne de caractère.
 *
 * @returns Un wrapper de validation de valeur décimale (instance, nombre ou chaîne de caractère).
 *          Le retour sera en instance de `Decimal`.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const decimal = () => (
    core
        .union([
            core.string(),
            core.number(),
            core.instanceof(Decimal),
        ])
        .transform((value: string | number | Decimal, context: RefinementCtx): Raw<Decimal> => {
            try {
                return markRaw(Decimal.of(value));
            } catch (error) {
                context.addIssue({
                    code: 'custom',
                    params: {
                        code: 'invalid-decimal',
                        cause: error,
                    },
                });
                return core.NEVER;
            }
        })
);

/**
 * Prise en charge d'une devise, qu'elle soit sous forme d'instance ou sous forme de code ISO.
 *
 * @returns Un wrapper de validation de devise (instance ou chaîne de caractère).
 *          Le retour sera en instance de `Currency`.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const currency = () => (
    core
        .union([core.string(), core.instanceof(Currency)])
        .transform((value: string | Currency, context: RefinementCtx): Raw<Currency> => {
            try {
                return markRaw(new Currency(value));
            } catch (error) {
                context.addIssue({
                    code: 'custom',
                    params: {
                        code: 'invalid-currency',
                        cause: error,
                    },
                });
                return core.NEVER;
            }
        })
);

/**
 * Prise en charge d'un pays, qu'il soit sous forme d'instance ou sous forme de code ISO.
 *
 * @returns Un wrapper de validation de pays (instance ou chaîne de caractère).
 *          Le retour sera en instance de `Country`.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const country = () => (
    core
        .union([core.string().length(2), core.instanceof(Country)])
        .transform((value: string | Country, context: RefinementCtx): Raw<Country> => {
            try {
                return markRaw(new Country(value));
            } catch (error) {
                context.addIssue({
                    code: 'custom',
                    params: {
                        code: 'invalid-country',
                        cause: error,
                    },
                });
                return core.NEVER;
            }
        })
);

/**
 * Prise en charge d'un téléphone, qu'il soit sous forme d'instance ou sous
 * forme de code chaîne de caractères.
 *
 * @returns Un wrapper de validation de téléphone (instance ou chaîne de caractère).
 *          Le retour sera en instance de `Phone`.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const phone = () => (
    core
        .union([core.string(), core.instanceof(Phone)])
        .transform((value: string | Phone, context: RefinementCtx): Raw<Phone> => {
            try {
                return markRaw(new Phone(value, { loose: true }));
            } catch (error) {
                context.addIssue({
                    code: 'custom',
                    params: {
                        code: 'invalid-phone',
                        cause: error,
                    },
                });
                return core.NEVER;
            }
        })
);

/**
 * Prise en charge d'une couleur, qu'elle soit sous forme d'instance ou sous forme de chaîne de caractères.
 *
 * @returns Un wrapper de validation de couleur (instance ou chaîne de caractère).
 *          Le retour sera en instance de `Color`.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const color = () => (
    core
        .union([core.string(), core.instanceof(Color)])
        .transform((value: string | Color, context: RefinementCtx): Raw<Color> => {
            let error: unknown | undefined;
            try {
                if (Color.isValid(value)) {
                    return markRaw(new Color(value));
                }
            } catch (_error) {
                error = _error;
            }

            context.addIssue({
                code: 'custom',
                params: {
                    code: 'invalid-color',
                    cause: error ?? 'Invalid color string.',
                },
            });

            return core.NEVER;
        })
);

/**
 * Prise en charge des valeurs string-like (e.g. 74000 => "74000").
 *
 * @returns Un wrapper de validation de valeur string-like.
 *          Le retour sera une chaîne de caractères.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const stringLike = () => (
    core
        .union([core.string(), core.number()])
        .transform(String)
);

/**
 * Créé un schéma littéral avec une valeur par défaut identique.
 *
 * @param value - La valeur littérale à utiliser comme type et comme valeur par défaut.
 *
 * @returns Un wrapper de validation littéral avec valeur par défaut.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const constant = <T extends NonNullable<core.util.Literal>>(value: T) => (
    core.literal(value).default(value)
);

/**
 * Prise en charge des valeurs number-like (e.g. "1" => 1).
 *
 * @returns Un wrapper de validation de valeur number-like.
 *          Le retour sera un nombre.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const numberLike = () => (
    core
        .union([core.number(), core.string()])
        .transform((value: number | string, context: RefinementCtx): number => {
            const parsed = Number(value);
            if (Number.isNaN(parsed)) {
                context.addIssue({
                    code: 'custom',
                    params: {
                        code: 'invalid-number',
                        cause: 'Invalid number-like.',
                    },
                });

                return core.NEVER;
            }
            return parsed;
        })
);

/**
 * Prise en charge d'un symbole spécifique.
 *
 * @param value - Le symbole attendu.
 *
 * @returns Un wrapper de validation du symbole fourni.
 */
// eslint-disable-next-line @typescript-eslint/explicit-function-return-type
const symbol = <T extends symbol>(value: T) => (
    core.custom<T>((input) => input === value)
);

// ------------------------------------------------------
// -
// -    Variantes (`.variants()`)
// -
// ------------------------------------------------------

const doVariants = function doVariants(this: ZodObject | ZodUnion, ...variants: ZodRawShape[]): ZodUnion {
    const bases = this instanceof core.ZodUnion ? this.options : [this];

    const members = bases.flatMap((base): ZodObject[] => {
        invariant(base instanceof core.ZodObject, '`.variants()` can only be used with object or object union.');
        return variants.map((shape) => base.extend(shape));
    });

    return core.union(members);
};
core.ZodObject.prototype.variants = doVariants as ZodObject['variants'];
core.ZodUnion.prototype.variants = doVariants as ZodUnion['variants'];

// ------------------------------------------------------
// -
// -    Exports
// -
// ------------------------------------------------------

export type {
    infer as SchemaInfer,
    output as SchemaOutput,
    input as SchemaInput,
    ZodType as SchemaType,
} from 'zod';

export const z = {
    ...core,
    decimal,
    period,
    datetime,
    day,
    currency,
    color,
    country,
    phone,
    stringLike,
    numberLike,
    constant,
    symbol,
};
