import type { I18nTranslateWithDefault } from 'vuex-i18n';
import type { Company } from '@/stores/api/companies';

/**
 * Retourne l'identifiant à afficher pour une société.
 *
 * @param __ - La fonction de traduction.
 * @param company - La société dont on veut l'identifiant à afficher.
 *
 * @returns L'identifiant à afficher, ou `null` si la société n'en a aucun.
 */
const formatCompanyIdentifier = (__: I18nTranslateWithDefault, company: Company): string | null => {
    // - On utilise en priorité le numéro d'enregistrement de la société.
    if ((company.registration_id ?? '').length > 0) {
        return company.registration_id;
    }

    // - Sinon, l'identifiant d'association.
    if ((company.association_identifier ?? '').length > 0) {
        const identifier = company.association_identifier!;

        // - On préfixe l'identifiant d'association pour le distinguer du numéro d'enregistrement.
        const label = __(`association-identifier-value.${company.country.code}`, '', { identifier });
        return label !== '' ? label : __('association-identifier-value.generic', { identifier });
    }

    return null;
};

export default formatCompanyIdentifier;
