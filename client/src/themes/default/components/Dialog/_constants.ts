/** Type d'alerte. */
export enum Type {
    SUCCESS = 'success',
    ERROR = 'error',
    WARNING = 'warning',
    INFO = 'info',
}

/** Icône utilisée pour chaque type. */
export const ICONS: Record<Type, string> = {
    [Type.SUCCESS]: 'check',
    [Type.ERROR]: 'times',
    [Type.WARNING]: 'exclamation',
    [Type.INFO]: 'info',
};
