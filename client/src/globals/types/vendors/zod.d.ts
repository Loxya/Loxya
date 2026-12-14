import type { ZodObject, ZodRawShape, ZodUnion, core as ZodCore } from 'zod';

type ExtendShape<A extends ZodRawShape, B extends ZodRawShape> = {
    [K in keyof A | keyof B]: K extends keyof B ? B[K] : K extends keyof A ? A[K] : never;
};

type ExtendWith<S, V extends ZodRawShape> =
    S extends ZodObject<infer Shape extends ZodRawShape, infer Config>
        ? ZodObject<ExtendShape<Shape, V>, Config>
        : never;

type ApplyVariants<S, V extends readonly ZodRawShape[]> =
    V extends readonly [infer First extends ZodRawShape, ...infer Rest extends ZodRawShape[]]
        ? [ExtendWith<S, First>, ...ApplyVariants<S, Rest>]
        : [];

type DistributeVariants<Members extends readonly ZodObject[], V extends readonly ZodRawShape[]> =
    Members extends readonly [infer First extends ZodObject, ...infer Rest extends ZodObject[]]
        ? [...ApplyVariants<First, V>, ...DistributeVariants<Rest, V>]
        : [];

declare module 'zod' {
    interface ZodObject<
        // @ts-expect-error -- Cast de variance (cf. `zod/v4/classic/schemas.d.ts`.
        out Shape extends ZodCore.$ZodShape = ZodCore.$ZodLooseShape,
        out Config extends ZodCore.$ZodObjectConfig = ZodCore.$strip,
    > {
        variants<V extends [ZodRawShape, ZodRawShape, ...ZodRawShape[]]>(...variants: V): (
            ApplyVariants<ZodObject<Shape, Config>, V> extends
            infer R extends [ZodObject, ZodObject, ...ZodObject[]]
                ? ZodUnion<R>
                : never
        );
    }

    interface ZodUnion<T extends readonly ZodCore.SomeType[] = readonly ZodCore.$ZodType[]> {
        variants<V extends [ZodRawShape, ...ZodRawShape[]]>(...variants: V): (
            DistributeVariants<
                T extends readonly ZodObject[] ? T : never,
                V
            > extends infer R extends [ZodObject, ZodObject, ...ZodObject[]]
                ? ZodUnion<R>
                : never
        );
    }
}
