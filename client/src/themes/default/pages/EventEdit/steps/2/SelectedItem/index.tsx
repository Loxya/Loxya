import './index.scss';
import { defineComponent } from 'vue';
import Icon from '@/themes/default/components/Icon';
import Button from '@/themes/default/components/Button';
import Badge, { Type as BadgeType } from '@/themes/default/components/Badge';

import type { PropType } from 'vue';
import type { Company } from '@/stores/api/companies';
import type { Beneficiary } from '@/stores/api/beneficiaries';

type Props = {
    /** Le bénéficiaire à afficher. */
    beneficiary: Beneficiary,

    /**
     * Le bénéficiaire est-il le bénéficiaire principal ?
     *
     * @default false
     */
    isMain?: boolean,

    /**
     * La carte peut-elle être déplacée ?
     * Si `true`, une "poignée" sera affichée.
     *
     * @default false
     */
    draggable?: boolean,

    /** Fonction appelée lorsque le bénéficiaire est retiré. */
    onRemove?(): void,
};

/** Un bénéficiaire sélectionné pour l'événement. */
const EventEditStepBeneficiariesSelectedItem = defineComponent({
    name: 'EventEditStepBeneficiariesSelectedItem',
    props: {
        beneficiary: {
            type: Object as PropType<Props['beneficiary']>,
            required: true,
        },
        isMain: {
            type: Boolean as PropType<Required<Props>['isMain']>,
            default: false,
        },
        draggable: {
            type: Boolean as PropType<Required<Props>['draggable']>,
            default: false,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onRemove: {
            type: Function as PropType<Props['onRemove']>,
            default: undefined,
        },
    },
    emits: ['remove'],
    computed: {
        company(): Company | null {
            return this.beneficiary.company;
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleRemoveClick() {
            this.$emit('remove');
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
        const { full_name: fullName, phone, email, address } = this.beneficiary;
        const { __, isMain, draggable, company, handleRemoveClick } = this;

        const classNames = ['EventEditStepBeneficiariesSelectedItem', {
            'EventEditStepBeneficiariesSelectedItem--draggable': draggable,
        }];

        return (
            <div class={classNames}>
                {draggable && (
                    <span class="EventEditStepBeneficiariesSelectedItem__drag-handle" aria-hidden="true">
                        <Icon
                            name="arrows-alt-v"
                            class="EventEditStepBeneficiariesSelectedItem__drag-handle__icon"
                        />
                    </span>
                )}
                <div class="EventEditStepBeneficiariesSelectedItem__body">
                    <div class="EventEditStepBeneficiariesSelectedItem__heading">
                        <div class="EventEditStepBeneficiariesSelectedItem__heading__data">
                            <div class="EventEditStepBeneficiariesSelectedItem__identity">
                                <span class="EventEditStepBeneficiariesSelectedItem__identity__name">
                                    {fullName}
                                </span>
                            </div>
                            {company !== null && (
                                <div class="EventEditStepBeneficiariesSelectedItem__company">
                                    <Icon
                                        name="building"
                                        class="EventEditStepBeneficiariesSelectedItem__company__icon"
                                    />
                                    <span class="EventEditStepBeneficiariesSelectedItem__company__name">
                                        {company.legal_name}
                                    </span>
                                </div>
                            )}
                        </div>
                        {isMain && (
                            <Badge
                                type={BadgeType.INFO}
                                label={__('global.main-beneficiary')}
                                class="EventEditStepBeneficiariesSelectedItem__heading__badge"
                            />
                        )}
                    </div>
                    {(address !== null || phone !== null || email !== null) && (
                        <div class="EventEditStepBeneficiariesSelectedItem__meta">
                            {address !== null && (
                                <div class="EventEditStepBeneficiariesSelectedItem__meta__item">
                                    <span class="EventEditStepBeneficiariesSelectedItem__meta__item__label">
                                        {__('global.address')}
                                    </span>
                                    <span class="EventEditStepBeneficiariesSelectedItem__meta__item__value">
                                        {address}
                                    </span>
                                </div>
                            )}
                            {phone !== null && (
                                <div class="EventEditStepBeneficiariesSelectedItem__meta__item">
                                    <span class="EventEditStepBeneficiariesSelectedItem__meta__item__label">
                                        {__('global.phone')}
                                    </span>
                                    <span class="EventEditStepBeneficiariesSelectedItem__meta__item__value">
                                        <a
                                            href={phone.toURI()}
                                            class="EventEditStepBeneficiariesSelectedItem__meta__item__value__link"
                                        >
                                            {phone.toReadable()}
                                        </a>
                                    </span>
                                </div>
                            )}
                            {email !== null && (
                                <div class="EventEditStepBeneficiariesSelectedItem__meta__item">
                                    <span class="EventEditStepBeneficiariesSelectedItem__meta__item__label">
                                        {__('global.email')}
                                    </span>
                                    <span class="EventEditStepBeneficiariesSelectedItem__meta__item__value">
                                        <a
                                            href={`mailto:${email}`}
                                            class="EventEditStepBeneficiariesSelectedItem__meta__item__value__link"
                                        >
                                            {email}
                                        </a>
                                    </span>
                                </div>
                            )}
                        </div>
                    )}
                </div>
                <div class="EventEditStepBeneficiariesSelectedItem__actions">
                    <Button
                        icon="times"
                        class="EventEditStepBeneficiariesSelectedItem__remove"
                        aria-label={__('remove-beneficiary')}
                        onClick={handleRemoveClick}
                    />
                </div>
            </div>
        );
    },
});

export default EventEditStepBeneficiariesSelectedItem;
