import './index.scss';
import debounce from 'lodash/debounce';
import { defineComponent } from 'vue';
import { DEBOUNCE_WAIT_DURATION } from '@/globals/constants';
import formatOptions from '@/utils/formatOptions';
import formatCompanyIdentifier from '@/utils/formatCompanyIdentifier';
import apiCompanies from '@/stores/api/companies';
import Button from '@/themes/default/components/Button';
import Select from '@/themes/default/components/Select';

import type { PropType } from 'vue';
import type { DebouncedMethod } from 'lodash';
import type { Options } from '@/utils/formatOptions';
import type { Company } from '@/stores/api/companies';

type Props = {
    /** L'identifiant de l'entreprise sélectionnée (ou `null`). */
    value?: Company['id'] | null,

    /**
     * Fonction appelée lorsque la société sélectionnée change.
     *
     * @param id - Identifiant de la société sélectionnée, ou `null` si aucune.
     */
    onChange?(id: Company['id'] | null): void,

    /**
     * Fonction appelée lorsque l'utilisateur demande
     * la création d'une nouvelle entreprise.
     *
     * @param name - Raison sociale à pré-remplir (si la demande provient
     *               d'une recherche infructueuse), sinon `undefined`.
     */
    onRequestCreate?(name?: string): void,
};

type InstanceProperties = {
    debouncedSearch: (
        | DebouncedMethod<typeof CreateBeneficiaryCompanySelector, 'search'>
        | undefined
    ),
};

type Data = {
    companies: Company[],
};

/** Champ de formulaire de sélection d'une société. */
const CreateBeneficiaryCompanySelector = defineComponent({
    name: 'CreateBeneficiaryCompanySelector',
    props: {
        value: {
            type: Number as PropType<Required<Props>['value']>,
            default: null,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onChange: {
            type: Function as PropType<Props['onChange']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onRequestCreate: {
            type: Function as PropType<Props['onRequestCreate']>,
            default: undefined,
        },
    },
    emits: ['change', 'requestCreate'],
    setup: (): InstanceProperties => ({
        debouncedSearch: undefined,
    }),
    data: (): Data => ({
        companies: [],
    }),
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
            this.$emit('change', value);
        },

        handleCreateClick() {
            this.$emit('requestCreate');
        },

        handleCreateFromSearch(name: string) {
            this.$emit('requestCreate', name);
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
            value,
            options,
            debouncedSearch,
            handleChange,
            handleCreateClick,
            handleCreateFromSearch,
        } = this;

        return (
            <div class="CreateBeneficiaryCompanySelector">
                <Select
                    value={value}
                    options={options}
                    placeholder={__('existing.search-placeholder')}
                    createLabel={__('global.create-this-company')}
                    searcher={debouncedSearch}
                    onInput={handleChange}
                    onCreate={handleCreateFromSearch}
                    class="CreateBeneficiaryCompanySelector__select"
                    canCreate
                />
                {value === null && (
                    <Button
                        type="add"
                        class="CreateBeneficiaryCompanySelector__create"
                        onClick={handleCreateClick}
                    >
                        {__('new.title')}
                    </Button>
                )}
            </div>
        );
    },
});

export default CreateBeneficiaryCompanySelector;
