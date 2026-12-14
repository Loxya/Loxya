import type { Company, CompanyEdit } from '@/stores/api/companies';
import type { CompanyMode } from './_constants';

export type CompanyState = (
    | { mode: CompanyMode.EXISTING, id: Company['id'] }
    | { mode: CompanyMode.NEW, data: CompanyEdit }
);
