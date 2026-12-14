import 'vue';
import 'vuex-i18n';

declare module 'vuex-i18n' {
    export type I18nTranslate = (key: string, params?: Record<string, number | string>, count?: number) => string;

    export type I18nTranslateWithDefault = (
        & ((key: string, params?: Record<string, number | string>, count?: number) => string)
        & ((key: string, defaultValue: string, params?: Record<string, number | string>, count?: number) => string)
    );

    interface Ii18n {
        translate(key: string, params?: Record<string, number | string>, count?: number): string;
        translate(key: string, defaultValue: string, params?: Record<string, number | string>, count?: number): string;
    }
}

declare module 'vue/types/vue' {
    interface Vue {
        $t(key: string, params?: Record<string, number | string>, count?: number): string;
        $t(key: string, defaultValue: string, params?: Record<string, number | string>, count?: number): string;
    }
}
