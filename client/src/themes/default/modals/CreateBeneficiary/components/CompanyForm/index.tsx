import './index.scss';
import config from '@/globals/config';
import { defineComponent } from 'vue';
import { confirm } from '@/utils/alert';
import Button from '@/themes/default/components/Button';
import { CompanyMode } from '../../_constants';
import Selector from './Selector';
import Form from './Form';

import type { PropType } from 'vue';
import type { CompanyState } from '../../_types';
import type { Company, CompanyEdit } from '@/stores/api/companies';

type Props = {
    /** L'état de rattachement à une entreprise. */
    value: CompanyState | null,

    /**
     * Liste des erreurs de validation de l'entreprise.
     * (en mode création uniquement).
     */
    errors?: Partial<Record<keyof CompanyEdit, string>> | null,

    /**
     * Fonction appelée lorsque l'état de rattachement à une entreprise change.
     *
     * @param state - Le nouvel état.
     */
    onChange?(state: CompanyState | null): void,
};

const getCompanyDefaults = (): CompanyEdit => ({
    legal_name: null,
    is_public_entity: false,
    is_association: false,
    is_unregistered: false,
    is_vat_exempted: false,
    registration_id: null,
    association_identifier: null,
    vat_number: null,
    service_code: null,
    invoice_identifier: null,
    phone: null,
    street: null,
    additional_street: null,
    postal_code: null,
    administrative_area: null,
    locality: null,
    country: config.mainCountry,
});

/**
 * Champ de rattachement d'un bénéficiaire à une
 * entreprise (existante ou nouvelle).
 */
const CreateBeneficiaryCompanyForm = defineComponent({
    name: 'CreateBeneficiaryCompanyForm',
    props: {
        value: {
            // TODO [vue@>3]: Mettre `[CompanyState, null]` en Vue 3.
            // @see https://github.com/vuejs/core/issues/3948#issuecomment-860466204
            type: null as unknown as PropType<Props['value']>,
            required: true,
            validator: (value: unknown): boolean => (
                value === null || typeof value === 'object'
            ),
        },
        errors: {
            type: Object as PropType<Required<Props>['errors']>,
            default: null,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onChange: {
            type: Function as PropType<Props['onChange']>,
            default: undefined,
        },
    },
    emits: ['change'],
    computed: {
        isCreating(): boolean {
            return this.value?.mode === CompanyMode.NEW;
        },

        selectedId(): Company['id'] | null {
            return this.value?.mode === CompanyMode.EXISTING ? this.value.id : null;
        },

        newCompany(): CompanyEdit | null {
            return this.value?.mode === CompanyMode.NEW ? this.value.data : null;
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleSelectExisting(id: Company['id'] | null) {
            this.$emit('change', id !== null ? { mode: CompanyMode.EXISTING, id } : null);
        },

        handleRequestCreate(name?: string) {
            const data = { ...getCompanyDefaults(), legal_name: name ?? null };
            this.$emit('change', { mode: CompanyMode.NEW, data });
        },

        async handleCancelCreate() {
            const { __ } = this;

            const isConfirmed = await confirm({
                type: 'danger',
                text: __('new.confirm-cancel'),
            });
            if (!isConfirmed) {
                return;
            }
            this.$emit('change', null);
        },

        handleNewCompanyChange(data: CompanyEdit) {
            this.$emit('change', { mode: CompanyMode.NEW, data });
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            if (!key.startsWith('global.')) {
                if (!key.startsWith('modal.')) {
                    key = `modal.company.${key}`;
                }
                key = key.replace(/^modal\./, 'modal.create-beneficiary.');
            } else {
                key = key.replace(/^global\./, '');
            }
            return this.$t(key, params, count);
        },
    },
    render() {
        const {
            __,
            errors,
            selectedId,
            newCompany,
            isCreating,
            handleSelectExisting,
            handleRequestCreate,
            handleCancelCreate,
            handleNewCompanyChange,
        } = this;

        if (!isCreating) {
            return (
                <div class="CreateBeneficiaryCompanyForm">
                    <Selector
                        value={selectedId}
                        onRequestCreate={handleRequestCreate}
                        onChange={handleSelectExisting}
                    />
                </div>
            );
        }

        return (
            <div class="CreateBeneficiaryCompanyForm CreateBeneficiaryCompanyForm--creating">
                <div class="CreateBeneficiaryCompanyForm__header">
                    <span class="CreateBeneficiaryCompanyForm__header__title">
                        {__('new.title')}
                    </span>
                    <Button
                        type="default"
                        icon="times"
                        onClick={handleCancelCreate}
                    >
                        {__('new.cancel')}
                    </Button>
                </div>
                <Form
                    value={newCompany!}
                    errors={errors}
                    onChange={handleNewCompanyChange}
                />
            </div>
        );
    },
});

export default CreateBeneficiaryCompanyForm;
