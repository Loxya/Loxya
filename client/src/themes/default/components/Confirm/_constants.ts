import type { Type as ButtonType } from '@/themes/default/components/Button';

/** Type de boite de confirmation. */
export enum Type {
    INFO = 'info',
    WARNING = 'warning',
    DANGER = 'danger',
    SUCCESS = 'success',
}

/** Icône utilisée pour chaque type. */
export const ICONS: Record<Type, string> = {
    [Type.INFO]: 'question',
    [Type.WARNING]: 'exclamation',
    [Type.DANGER]: 'exclamation',
    [Type.SUCCESS]: 'check',
};

/** Variante de bouton de validation à utiliser pour chaque type. */
export const CONFIRM_BUTTON_TYPES: Record<Type, ButtonType> = {
    [Type.INFO]: 'primary',
    [Type.WARNING]: 'warning',
    [Type.DANGER]: 'danger',
    [Type.SUCCESS]: 'success',
};
