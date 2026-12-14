/**
 * Compare deux chaînes selon les règles de la locale courante,
 * en prenant en compte l'ordre naturel des nombres.
 *
 * Par défaut (mode souple), la comparaison ignore la ponctuation (espaces compris),
 * la casse et les accents. En mode strict, ils sont pris en compte.
 *
 * @param a - La première chaîne à comparer.
 * @param b - La seconde chaîne à comparer.
 * @param strict - Si `true`, tient compte de la ponctuation, de la casse et des
 *                 accents. Par défaut `false` (comparaison souple).
 *
 * @returns Un nombre négatif si `a` se situe avant `b`, positif si `a` se
 *          situe après `b`, `0` si les deux chaînes sont équivalentes.
 */
const stringCompare = (a: string, b: string, strict: boolean = false): number => {
    const result = a.localeCompare(b, undefined, {
        numeric: true,
        ignorePunctuation: !strict,
        sensitivity: strict ? 'variant' : 'base',
    });

    // NOTE: Corrige les différences de support en fonction des navigateurs.
    // (Qui, en fonction des versions, peuvent retourner des valeurs différentes de -1, 0 et 1)
    // Voir https://developer.mozilla.org/fr/docs/Web/JavaScript/Reference/Global_Objects/String/localeCompare
    return result !== 0 ? (result > 0 ? 1 : -1) : 0;
};

export default stringCompare;
