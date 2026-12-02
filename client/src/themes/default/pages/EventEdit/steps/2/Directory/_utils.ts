import type { Beneficiary } from '@/stores/api/beneficiaries';

export type BeneficiaryGroup = {
    letter: string,
    items: Beneficiary[],
};

const getGroupLetter = (beneficiary: Beneficiary): string => {
    const name = (beneficiary.last_name || beneficiary.full_name || '').trim();
    if (name.length === 0) {
        return '#';
    }

    const letter = name.charAt(0)
        .normalize('NFD')
        .replaceAll(/\p{Diacritic}/gu, '')
        .toUpperCase();

    return /[A-Z]/.test(letter) ? letter : '#';
};

export const getGroups = (allBeneficiaries: Beneficiary[]): BeneficiaryGroup[] => {
    const groups = new Map<string, Beneficiary[]>();

    allBeneficiaries.forEach((beneficiary: Beneficiary) => {
        const letter = getGroupLetter(beneficiary);
        if (!groups.has(letter)) {
            groups.set(letter, []);
        }
        groups.get(letter)!.push(beneficiary);
    });

    return Array.from(groups, ([letter, items]: [string, Beneficiary[]]) => ({ letter, items }));
};
