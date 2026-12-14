import './index.scss';
import { defineComponent } from 'vue';

import type { PropType } from 'vue';

type Props = {
    /**
     * Un éventuelle message de chargement personnalisé.
     *
     * @default "Chargement en cours..."
     */
    message?: string,

    /** Permet d'utiliser une présentation horizontale (= "à plat"). */
    horizontal?: boolean,

    /**
     * Permet d'utiliser une présentation minimaliste.
     *
     * Dans ce mode, seul le spinner sera affiché, pas de texte.
     */
    minimalist?: boolean,

    /**
     * Affiche l'indicateur immédiatement, sans le court délai anti-flash.
     *
     * Utile lorsque le chargement est déclenché par une action explicite de
     * l'utilisateur et qu'un retour visuel instantané est attendu.
     *
     * @default false
     */
    immediate?: boolean,
};

type InstanceProperties = {
    shownTimer: ReturnType<typeof setTimeout> | undefined,
};

type Data = {
    shown: boolean,
};

/** Un indicateur de chargement. */
const Loading = defineComponent({
    name: 'Loading',
    props: {
        message: {
            type: String as PropType<Props['message']>,
            default: undefined,
        },
        horizontal: {
            type: Boolean as PropType<Required<Props>['horizontal']>,
            default: false,
        },
        minimalist: {
            type: Boolean as PropType<Required<Props>['minimalist']>,
            default: false,
        },
        immediate: {
            type: Boolean as PropType<Required<Props>['immediate']>,
            default: false,
        },
    },
    setup: (): InstanceProperties => ({
        shownTimer: undefined,
    }),
    data(): Data {
        return {
            shown: this.immediate,
        };
    },
    created() {
        // - Permet de reporter l'affichage du loading après 300ms pour éviter
        //   les flashs dans l'interface pour les loadings affichés très brièvement.
        if (!this.immediate) {
            this.shownTimer = setTimeout(() => { this.shown = true; }, 300);
        }
    },
    beforeDestroy() {
        if (this.shownTimer) {
            clearTimeout(this.shownTimer);
        }
    },
    render() {
        const {
            $t: __,
            message,
            horizontal,
            minimalist,
            shown,
        } = this;

        if (!shown) {
            return null;
        }

        const classNames = ['Loading', {
            'Loading--horizontal': horizontal,
            'Loading--minimalist': minimalist,
        }];

        return (
            <div class={classNames}>
                <svg class="Loading__spinner" viewBox="0 0 50 50">
                    <circle class="Loading__spinner__path" cx="25" cy="25" r="20" fill="none" />
                </svg>
                {!minimalist && <span class="Loading__text">{message ?? __('loading')}</span>}
            </div>
        );
    },
});

export default Loading;
