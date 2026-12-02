import './index.scss';
import config from '@/globals/config';
import { defineComponent } from 'vue';
import debounce from 'lodash/debounce';
import apiBeneficiaries from '@/stores/api/beneficiaries';
import { DEBOUNCE_WAIT_DURATION } from '@/globals/constants';
import formatOptions from '@/utils/formatOptions';
import Button from '@/themes/default/components/Button';
import Select from '@/themes/default/components/Select';

import type { PropType } from 'vue';
import type { DebouncedMethod } from 'lodash';
import type { BuyerSource } from '@/utils/invoicing';
import type { Beneficiary } from '@/stores/api/beneficiaries';
import type { Options, Option } from '@/themes/default/components/Select';

type Props = {
    /**
     * L'acheteur actuellement sélectionné (ou tel qu'il
     * a été figé dans un devis), ou `null` si aucun.
     */
    value: BuyerSource | null,

    /** L'acheteur sélectionné est-il non modifiable ? */
    readonly?: boolean,

    /**
     * Fonction appelée quand l'utilisateur sélectionne un acheteur
     * ou retire sa sélection.
     *
     * @param buyer - Le nouvel acheteur sélectionné, ou `null` si retiré.
     */
    onChange?(buyer: Beneficiary | null): void,
};

type InstanceProperties = {
    debouncedSearch: (
        | DebouncedMethod<typeof EstimateEditStepBuyerAndLinesBuyerSelect, 'search'>
        | undefined
    ),
};

type Data = {
    list: Beneficiary[],
};

/** Champ de sélection d'un acheteur pour la création d'un devis. */
const EstimateEditStepBuyerAndLinesBuyerSelect = defineComponent({
    name: 'EstimateEditStepBuyerAndLinesBuyerSelect',
    props: {
        value: {
            type: Object as PropType<Props['value']>,
            default: null,
        },
        readonly: {
            type: Boolean as PropType<Props['readonly']>,
            default: false,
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
    data: (): Data => ({
        list: [],
    }),
    computed: {
        options(): Options<Beneficiary['id'], Beneficiary> {
            const { list } = this;

            const options = formatOptions(list, (beneficiary: Beneficiary) => {
                const { full_name: fullName, reference, company } = beneficiary;

                let label = fullName;
                if (reference && reference.length > 0) {
                    label += ` (${reference})`;
                }
                if (company && company.legal_name.length > 0) {
                    label += ` − ${company.legal_name}`;
                }
                return label;
            });

            return options.map((option) => ({
                ...option,
                disabled: !option.data.is_estimable,
            }));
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

        handleSelect(id: Beneficiary['id'] | null) {
            if (id === null) {
                this.$emit('change', null);
                return;
            }

            const selected = this.list.find(
                ({ id: beneficiaryId }: Beneficiary) => beneficiaryId === id,
            );
            this.$emit('change', selected ?? null);
        },

        handleClear() {
            this.$emit('change', null);
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        async search(term: string): Promise<void> {
            try {
                const { data } = await apiBeneficiaries.all({ search: term, limit: 20 });
                this.list = data;
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error(`Error while searching a beneficiary (term: "${term}").`, error);
            }
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            if (!key.startsWith('global.')) {
                if (!key.startsWith('modal.')) {
                    key = `modal.steps.buyer-and-lines.fields.buyer.${key}`;
                }
                key = key.replace(/^modal\./, 'modal.estimate-edit.');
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
            readonly,
            debouncedSearch,
            handleSelect,
            handleClear,
        } = this;

        const renderContent = (): JSX.Element => {
            if (value === null) {
                return (
                    <Select
                        value={null}
                        options={options}
                        placeholder={__('placeholder')}
                        searcher={debouncedSearch}
                        renderer={(option: Option<Beneficiary['id'], Beneficiary>) => {
                            const { label, data: beneficiary } = option;
                            if (beneficiary!.is_estimable) {
                                return (
                                    <span class="EstimateEditStepBuyerAndLinesBuyerSelect__option">
                                        <span class="EstimateEditStepBuyerAndLinesBuyerSelect__option__label">
                                            {label}
                                        </span>
                                    </span>
                                );
                            }

                            return (
                                <span
                                    class={[
                                        'EstimateEditStepBuyerAndLinesBuyerSelect__option',
                                        'EstimateEditStepBuyerAndLinesBuyerSelect__option--not-estimable',
                                    ]}
                                    v-tooltip={(
                                        beneficiary!.company !== null
                                            ? __('not-estimable.tooltip.with-company')
                                            : __('not-estimable.tooltip.without-company')
                                    )}
                                >
                                    <span class="EstimateEditStepBuyerAndLinesBuyerSelect__option__label">
                                        {label}
                                    </span>
                                    <span class="EstimateEditStepBuyerAndLinesBuyerSelect__option__warning">
                                        {__('not-estimable.label')}
                                    </span>
                                </span>
                            );
                        }}
                        onInput={handleSelect}
                    />
                );
            }

            const { company } = value;
            const { address: rawAddress, country } = company !== null ? company : value;
            const address = !country.isSame(config.organization.country)
                ? [rawAddress, country.name].join('\n')
                : rawAddress;

            return (
                <div class="EstimateEditStepBuyerAndLinesBuyerSelect__selected">
                    <div class="EstimateEditStepBuyerAndLinesBuyerSelect__selected__info">
                        <span class="EstimateEditStepBuyerAndLinesBuyerSelect__selected__name">
                            <span class="EstimateEditStepBuyerAndLinesBuyerSelect__selected__name__value">
                                {company !== null ? company.legal_name : value.full_name}
                            </span>
                        </span>
                        {company !== null && (
                            <span class="EstimateEditStepBuyerAndLinesBuyerSelect__selected__contact">
                                {__('global.contact-name', { name: value.full_name })}
                            </span>
                        )}
                        {address !== null && (
                            <address class="EstimateEditStepBuyerAndLinesBuyerSelect__selected__address">
                                {address}
                            </address>
                        )}
                    </div>
                    {!readonly && (
                        <Button icon="exchange-alt" onClick={handleClear}>
                            {__('change')}
                        </Button>
                    )}
                </div>
            );
        };

        return (
            <div class="EstimateEditStepBuyerAndLinesBuyerSelect">
                {renderContent()}
            </div>
        );
    },
});

export default EstimateEditStepBuyerAndLinesBuyerSelect;
