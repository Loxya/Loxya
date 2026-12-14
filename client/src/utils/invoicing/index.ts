import type { SetOptional } from 'type-fest';
import type { CompanySummary } from '@/stores/api/companies';
import type { BeneficiarySummary } from '@/stores/api/beneficiaries';
import type LegalEntityType from '@/stores/api/@enums/legal-entity-type';

/** Représente un acheteur de type "personne physique". */
export type BuyerIndividual = SetOptional<Omit<BeneficiarySummary, 'company'>, 'id'>;

/** Représente un acheteur de type "personne morale". */
export type BuyerCompany = SetOptional<CompanySummary, 'id'>;

/**
 * Représente la source d'un acheteur
 * Une personne physique avec son son éventuelle société.
 */
export type BuyerSource = (
    & BuyerIndividual
    & { company: BuyerCompany | null }
);

/** Représente un acheteur (personne physique ou morale). */
export type Buyer = (
    | { type: LegalEntityType.INDIVIDUAL, data: BuyerIndividual }
    | { type: LegalEntityType.COMPANY, data: BuyerCompany }
);
