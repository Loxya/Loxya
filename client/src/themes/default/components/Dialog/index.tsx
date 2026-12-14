import './index.scss';
import { defineComponent } from 'vue';
import { Type, ICONS } from './_constants';
import Button from '@/themes/default/components/Button';
import Icon from '@/themes/default/components/Icon';

import type { PropType } from 'vue';

type Props = {
    /**
     * Type de l'alerte.
     *
     * @see {@link Type}.
     */
    type: Type | `${Type}`,

    /** Titre de l'alerte. */
    title?: string,

    /** Message affiché sous le titre. */
    message: string,

    /**
     * Permet de fermer automatiquement l'alerte.
     *
     * Deux valeurs sont possibles :
     * - Un booléen, qui active / désactive la fonctionnalité (délai de 20s par défaut).
     * - Un nombre, en millisecondes, pour customiser le délai avant fermeture.
     *
     * @default false
     */
    autoClose?: boolean | number,

    /** Fonction appelée lorsque l'alerte est fermée. */
    onClose?(): void,
};

type InstanceProperties = {
    animationId: ReturnType<typeof requestAnimationFrame> | undefined,
};

type Data = {
    timerRemainingPercent: number,
};

/** Alerte modale (succès, erreur, warning ou information). */
const Dialog = defineComponent({
    name: 'Dialog',
    modal: {
        width: 400,
        dismissible: true,
    },
    props: {
        type: {
            type: String as PropType<Props['type']>,
            required: true,
        },
        title: {
            type: String as PropType<Props['title']>,
            default: undefined,
        },
        message: {
            type: String as PropType<Props['message']>,
            required: true,
        },
        autoClose: {
            type: [Boolean, Number] as PropType<Required<Props>['autoClose']>,
            default: false,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onClose: {
            type: Function as PropType<Props['onClose']>,
            default: undefined,
        },
    },
    emits: ['close'],
    setup: (): InstanceProperties => ({
        animationId: undefined,
    }),
    data: (): Data => ({
        timerRemainingPercent: 100,
    }),
    computed: {
        autoCloseDelay(): number | undefined {
            const { autoClose } = this;
            if (typeof autoClose === 'number') {
                return autoClose;
            }
            return autoClose ? 20_000 : undefined;
        },
    },
    mounted() {
        const { autoCloseDelay } = this;
        if (autoCloseDelay === undefined) {
            return;
        }

        // - Gestion de la fermeture automatique (barre + auto-close).
        const start = performance.now();
        const tick = (now: number): void => {
            const progress = Math.min((now - start) / autoCloseDelay, 1);
            this.timerRemainingPercent = (1 - progress) * 100;

            if (progress >= 1) {
                this.handleClose();
                return;
            }
            this.animationId = requestAnimationFrame(tick);
        };
        this.animationId = requestAnimationFrame(tick);
    },
    beforeDestroy() {
        if (this.animationId !== undefined) {
            cancelAnimationFrame(this.animationId);
        }
    },
    methods: {
        handleClose() {
            if (this.animationId !== undefined) {
                cancelAnimationFrame(this.animationId);
            }
            this.$emit('close');
        },
    },
    render() {
        const {
            $t: __,
            type,
            title,
            message,
            autoCloseDelay,
            timerRemainingPercent,
            handleClose,
        } = this;

        return (
            <div class={['Dialog', `Dialog--${type}`]}>
                <div class="Dialog__icon">
                    <Icon name={ICONS[type as Type]} />
                </div>
                {(title ?? '').length > 0 && (
                    <h2 class="Dialog__title">{title}</h2>
                )}
                <p class="Dialog__message">{message}</p>
                <div class="Dialog__actions">
                    <Button type="primary" onClick={handleClose}>
                        {__('close')}
                    </Button>
                </div>
                {autoCloseDelay !== undefined && (
                    <div class="Dialog__timer">
                        <div
                            class="Dialog__timer__bar"
                            style={{ width: `${timerRemainingPercent}%` }}
                        />
                    </div>
                )}
            </div>
        );
    },
});

export { Type };
export default Dialog;
