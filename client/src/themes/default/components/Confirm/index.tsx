import './index.scss';
import { defineComponent } from 'vue';
import { Type, ICONS, CONFIRM_BUTTON_TYPES } from './_constants';
import Button from '@/themes/default/components/Button';
import Icon from '@/themes/default/components/Icon';

import type { PropType } from 'vue';

type Props = {
    /**
     * Type de boite de confirmation.
     *
     * Voir {@link Type}.
     *
     * @default Type.INFO
     */
    type?: Type | `${Type}`,

    /**
     * Titre de la confirmation.
     *
     * @default "Veuillez confirmer..." (localisé)
     */
    title?: string,

    /** Message affiché sous le titre. */
    text: string,

    /**
     * Libellé du bouton de validation.
     *
     * @default "Confirmer" (localisé)
     */
    action?: string,

    /**
     * Fonction appelée lorsque la confirmation est fermée.
     *
     * @param isConfirmed - `true` si l'utilisateur a validé, `false` sinon.
     */
    onClose?(isConfirmed: boolean): void,
};

/** Une boite de confirmation. */
const Confirm = defineComponent({
    name: 'Confirm',
    modal: {
        width: 400,
        dismissible: true,
    },
    props: {
        type: {
            type: String as PropType<Required<Props>['type']>,
            default: Type.INFO,
        },
        title: {
            type: String as PropType<Props['title']>,
            default: undefined,
        },
        text: {
            type: String as PropType<Props['text']>,
            required: true,
        },
        action: {
            type: String as PropType<Props['action']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onClose: {
            type: Function as PropType<Props['onClose']>,
            default: undefined,
        },
    },
    emits: ['close'],
    computed: {
        normalizedTitle(): string {
            const { $t: __, title } = this;
            return title ?? __('please-confirm');
        },

        normalizedAction(): string {
            const { $t: __, action } = this;
            return action ?? __('confirm');
        },
    },
    methods: {
        handleConfirm() {
            this.$emit('close', true);
        },

        handleCancel() {
            this.$emit('close', false);
        },
    },
    render() {
        const {
            $t: __,
            type,
            text,
            normalizedTitle: title,
            normalizedAction: action,
            handleConfirm,
            handleCancel,
        } = this;

        return (
            <div class={['Confirm', `Confirm--${type}`]}>
                <div class="Confirm__icon">
                    <Icon name={ICONS[type as Type]} />
                </div>
                <h2 class="Confirm__title">{title}</h2>
                <p class="Confirm__text">{text}</p>
                <div class="Confirm__actions">
                    <Button type={CONFIRM_BUTTON_TYPES[type as Type]} onClick={handleConfirm}>
                        {action}
                    </Button>
                    <Button type="default" onClick={handleCancel}>
                        {__('cancel')}
                    </Button>
                </div>
            </div>
        );
    },
});

export type { Type };
export default Confirm;
