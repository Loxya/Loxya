import './index.scss';
import debounce from 'lodash/debounce';
import { defineComponent } from 'vue';
import { DEBOUNCE_WAIT_DURATION } from '@/globals/constants';
import formatOptions from '@/utils/formatOptions';
import formatCompanyIdentifier from '@/utils/formatCompanyIdentifier';
import Select from '@/themes/default/components/Select';
import Button from '@/themes/default/components/Button';
import apiCompanies from '@/stores/api/companies';

// - Modales
import EditCompanyModal from '@/themes/default/modals/EditCompany';

import type { DebouncedMethod } from 'lodash';
import type { PropType } from 'vue';
import type { Company } from '@/stores/api/companies';
import type { Options } from '@/utils/formatOptions';

type Props = {
    /** La société sélectionnée par défaut. */
    defaultCompany?: Company | null,

    /**
     * Fonction appelée lorsque la société sélectionnée change.
     *
     * @param id - Identifiant de la société sélectionnée, ou `null` si aucune.
     */
    onChange?(id: Company['id'] | null): void,
};

type InstanceProperties = {
    debouncedSearch: (
        | DebouncedMethod<typeof BeneficiaryEditSelectCompany, 'search'>
        | undefined
    ),
};

type Data = {
    companies: Company[],
    value: Company['id'] | null,
};

/** Champ de formulaire de sélection d'une société. */
const BeneficiaryEditSelectCompany = defineComponent({
    name: 'BeneficiaryEditSelectCompany',
    props: {
        defaultCompany: {
            type: Object as PropType<Required<Props>['defaultCompany']>,
            default: null,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onChange: {
            type: Function as PropType<Props['onChange']>,
            default: undefined,
        },
    },
    emits: ['change'],
    setup: (): InstanceProperties => ({
        debouncedSearch: undefined,
    }),
    data(): Data {
        const { defaultCompany } = this;

        return {
            value: defaultCompany?.id ?? null,
            companies: defaultCompany ? [defaultCompany] : [],
        };
    },
    computed: {
        options(): Options<Company> {
            const formatLabel = (company: Company): string => {
                let label = company.legal_name;
                const identifier = formatCompanyIdentifier(this.$t, company);
                if (identifier !== null) {
                    label += ` (${identifier})`;
                }
                return label;
            };
            return formatOptions<Company>(this.companies, formatLabel);
        },
    },
    created() {
        this.debouncedSearch = debounce(
            this.search.bind(this),
            DEBOUNCE_WAIT_DURATION.asMilliseconds(),
        );
    },
    beforeDestroy() {
        this.debouncedSearch?.cancel();
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleChange(value: Company['id'] | null) {
            this.value = value;
            this.$emit('change', value);
        },

        async handleCreate(name?: string) {
            const company = await this.$modal.show(EditCompanyModal, { name });
            if (company === undefined) {
                return;
            }

            // - On sélectionne la société fraîchement créée.
            const existingCompanies = this.companies.filter(({ id }: Company) => id !== company.id);
            this.companies = [company, ...existingCompanies];
            this.value = company.id;
            this.$emit('change', company.id);
        },

        async handleEdit() {
            const company = this.companies.find(({ id }: Company) => id === this.value);
            if (company === undefined) {
                return;
            }

            const updated = await this.$modal.show(EditCompanyModal, { company });
            if (updated === undefined) {
                return;
            }

            // - On met à jour la société modifiée dans la liste.
            this.companies = this.companies.map((existing: Company) => (
                existing.id === updated.id ? updated : existing
            ));
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        async search(search: string): Promise<void> {
            try {
                const { data } = await apiCompanies.all({ search, limit: 20 });
                this.companies = data;
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error(`Error while searching a company (term: "${search}").`, error);
            }
        },
    },
    render() {
        const {
            $t: __,
            value,
            options,
            debouncedSearch,
            handleCreate,
            handleChange,
            handleEdit,
        } = this;

        const renderAction = (): JSX.Node => {
            if (value === null) {
                return (
                    <Button
                        type="add"
                        class="BeneficiaryEditSelectCompany__action-button"
                        onClick={() => { handleCreate(); }}
                    >
                        {__('page.beneficiary-edit.new-company')}
                    </Button>
                );
            }

            return (
                <Button
                    class="BeneficiaryEditSelectCompany__action-button"
                    icon="edit"
                    type="default"
                    onClick={handleEdit}
                >
                    {__('action-edit')}
                </Button>
            );
        };

        return (
            <div class="BeneficiaryEditSelectCompany">
                <Select
                    value={value}
                    options={options}
                    placeholder={__('page.beneficiary-edit.company-placeholder')}
                    class="BeneficiaryEditSelectCompany__select"
                    createLabel={__('create-this-company')}
                    searcher={debouncedSearch}
                    onCreate={handleCreate}
                    onInput={handleChange}
                    canCreate
                />
                {renderAction()}
            </div>
        );
    },
});

export default BeneficiaryEditSelectCompany;
