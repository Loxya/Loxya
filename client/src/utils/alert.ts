import Vue from 'vue';
import Dialog, { Type as DialogType } from '@/themes/default/components/Dialog';
import Confirm from '@/themes/default/components/Confirm';

import type { Type as ConfirmType } from '@/themes/default/components/Confirm';

/** Options pour la boîte de confirmation. */
export type ConfirmOptions = {
    /**
     * Type de confirmation.
     *
     * @default 'info'
     */
    type?: ConfirmType | `${ConfirmType}`,

    /**
     * Titre de la boîte de confirmation.
     *
     * @default "Veuillez confirmer..." (localisé)
     */
    title?: string,

    /**
     * Texte du message affiché dans la
     * boîte de confirmation.
     */
    text: string,

    /**
     * Texte du bouton de confirmation.
     *
     * @default "Confirmer" (localisé)
     */
    action?: string,
};

export const alert = {
    /**
     * Affiche une alerte de type "success".
     *
     * @param title - Le titre de l'alerte.
     * @param message - Le texte de l'alerte.
     * @param autoClose - Permet de fermer automatiquement l'alerte.
     *                    Deux valeurs sont possibles:
     *                    - Un booléen, auquel cas ceci activera / désactivera la
     *                      fonctionnalité (avec un délai de 20s par défaut)
     *                    - Un nombre, en millisecondes, permettant de customiser le
     *                      délai avant fermeture automatique.
     */
    async success(title: string, message: string, autoClose: boolean | number = false): Promise<void> {
        await Vue.modal.show(Dialog, { type: DialogType.SUCCESS, title, message, autoClose });
    },

    /**
     * Affiche une alerte de type "error".
     *
     * @param title - Le titre de l'alerte.
     * @param message - Le texte de l'alerte.
     * @param autoClose - Permet de fermer automatiquement l'alerte.
     *                    Deux valeurs sont possibles:
     *                    - Un booléen, auquel cas ceci activera / désactivera la
     *                      fonctionnalité (avec un délai de 20s par défaut)
     *                    - Un nombre, en millisecondes, permettant de customiser le
     *                      délai avant fermeture automatique.
     */
    async error(title: string, message: string, autoClose: boolean | number = false): Promise<void> {
        await Vue.modal.show(Dialog, { type: DialogType.ERROR, title, message, autoClose });
    },

    /**
     * Affiche une alerte de type "warning".
     *
     * @param title - Le titre de l'alerte.
     * @param message - Le texte de l'alerte.
     * @param autoClose - Permet de fermer automatiquement l'alerte.
     *                    Deux valeurs sont possibles:
     *                    - Un booléen, auquel cas ceci activera / désactivera la
     *                      fonctionnalité (avec un délai de 20s par défaut)
     *                    - Un nombre, en millisecondes, permettant de customiser le
     *                      délai avant fermeture automatique.
     */
    async warning(title: string, message: string, autoClose: boolean | number = false): Promise<void> {
        await Vue.modal.show(Dialog, { type: DialogType.WARNING, title, message, autoClose });
    },

    /**
     * Affiche une alerte de type "info".
     *
     * @param title - Le titre de l'alerte.
     * @param message - Le texte de l'alerte.
     * @param autoClose - Permet de fermer automatiquement l'alerte.
     *                    Deux valeurs sont possibles:
     *                    - Un booléen, auquel cas ceci activera / désactivera la
     *                      fonctionnalité (avec un délai de 20s par défaut)
     *                    - Un nombre, en millisecondes, permettant de customiser le
     *                      délai avant fermeture automatique.
     */
    async info(title: string, message: string, autoClose: boolean | number = false): Promise<void> {
        await Vue.modal.show(Dialog, { type: DialogType.INFO, title, message, autoClose });
    },
};

/**
 * Affiche une boîte de confirmation.
 *
 * @param options - Deux formats possibles :
 *                  - Une chaîne de caractère: Sera utilisée comme texte du message
 *                    affiché dans la boîte de confirmation. Les autres valeurs seront
 *                    celles par défaut.
 *                  - Un objet littéral permettant de customiser les options de manière
 *                    avancée, voir {@link ConfirmOptions}.
 *
 * @returns Une promesse résolue avec `true` si l'utilisateur à confirmé, `false` sinon.
 */
export const confirm = async (options: string | ConfirmOptions): Promise<boolean> => {
    const { type, title, text, action } = typeof options === 'string'
        ? { text: options } as ConfirmOptions
        : options;

    const isConfirmed = await Vue.modal.show(Confirm, { type, title, text, action });
    return isConfirmed === true;
};
