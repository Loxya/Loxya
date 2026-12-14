import './index.scss';
import Address from '@/utils/address';
import { defineComponent } from 'vue';
import Icon from '@/themes/default/components/Icon';
import Button from '@/themes/default/components/Button';

import type { PropType } from 'vue';
import type { Company } from '@/stores/api/companies';
import type { Beneficiary } from '@/stores/api/beneficiaries';

type Props = {
    /** Le bénéficiaire à afficher. */
    beneficiary: Beneficiary,

    /** Fonction appelée lorsque la carte est choisie. */
    onSelect?(): void,
};

/** Un bénéficiaire dans l'annuaire. */
const EventEditStepBeneficiariesDirectoryItem = defineComponent({
    name: 'EventEditStepBeneficiariesDirectoryItem',
    props: {
        beneficiary: {
            type: Object as PropType<Props['beneficiary']>,
            required: true,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onSelect: {
            type: Function as PropType<Props['onSelect']>,
            default: undefined,
        },
    },
    emits: ['select'],
    computed: {
        company(): Company | null {
            return this.beneficiary.company;
        },

        locality(): string | null {
            const { beneficiary } = this;

            return new Address(beneficiary.country)
                .withAddressLine1(beneficiary.street)
                .withAddressLine2(beneficiary.additional_street)
                .withPostalCode(beneficiary.postal_code)
                .withAdministrativeArea(beneficiary.administrative_area)
                .withLocality(beneficiary.locality)
                .formatLocality();
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleClick() {
            this.$emit('select');
        },

        handleAddClick(e: MouseEvent) {
            e.stopPropagation();

            this.$emit('select');
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `page.event-edit.steps.beneficiaries.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },
    },
    render() {
        const { full_name: fullName, phone } = this.beneficiary;
        const { __, company, locality, handleClick, handleAddClick } = this;

        return (
            <div
                class="EventEditStepBeneficiariesDirectoryItem"
                onClick={handleClick}
            >
                <div class="EventEditStepBeneficiariesDirectoryItem__content">
                    <span class="EventEditStepBeneficiariesDirectoryItem__heading">
                        <span class="EventEditStepBeneficiariesDirectoryItem__identity">
                            <span class="EventEditStepBeneficiariesDirectoryItem__identity__name">
                                {fullName}
                            </span>
                        </span>
                        {company !== null && (
                            <span class="EventEditStepBeneficiariesDirectoryItem__company">
                                <Icon
                                    name="building"
                                    class="EventEditStepBeneficiariesDirectoryItem__company__icon"
                                />
                                <span class="EventEditStepBeneficiariesDirectoryItem__company__name">
                                    {company.legal_name}
                                </span>
                            </span>
                        )}
                    </span>
                    {(locality !== null || phone !== null) && (
                        <span class="EventEditStepBeneficiariesDirectoryItem__meta">
                            {locality !== null && (
                                <span
                                    class={[
                                        'EventEditStepBeneficiariesDirectoryItem__meta__item',
                                        'EventEditStepBeneficiariesDirectoryItem__meta__item--locality',
                                    ]}
                                >
                                    {locality}
                                </span>
                            )}
                            {phone !== null && (
                                <span
                                    class={[
                                        'EventEditStepBeneficiariesDirectoryItem__meta__item',
                                        'EventEditStepBeneficiariesDirectoryItem__meta__item--phone',
                                    ]}
                                >
                                    {phone.toReadable()}
                                </span>
                            )}
                        </span>
                    )}
                </div>
                <Button
                    type="add"
                    class="EventEditStepBeneficiariesDirectoryItem__add"
                    aria-label={__('select-beneficiary')}
                    onClick={handleAddClick}
                />
            </div>
        );
    },
});

export default EventEditStepBeneficiariesDirectoryItem;
