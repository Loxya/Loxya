import './index.scss';
import { defineComponent } from 'vue';
import cloneDeep from 'lodash/cloneDeep';
import config, { BillingMode } from '@/globals/config';
import { RequestError } from '@/globals/requester';
import { AddressField } from '@/utils/address';
import { ApiErrorCode } from '@/stores/api/@codes';
import apiBeneficiaries from '@/stores/api/beneficiaries';
import { VerticalFormKey } from '@/themes/default/components/@constants';
import Fieldset from '@/themes/default/components/Fieldset';
import FormField from '@/themes/default/components/FormField';
import SelectCountry from '@/themes/default/components/SelectCountry';
import Button from '@/themes/default/components/Button';
import CompanyForm from './components/CompanyForm';
import { CompanyMode } from './_constants';

import type Country from '@/utils/country';
import type { CompanyState } from './_types';
import type { ComponentRef, PropType } from 'vue';
import type { CompanyEdit } from '@/stores/api/companies';
import type { AddressFieldDefinition } from '@/utils/country';
import type { BeneficiaryDetails, BeneficiaryEdit } from '@/stores/api/beneficiaries';

type BeneficiaryData = Omit<BeneficiaryEdit, 'company_id'>;

type ValidationErrors = (
    & Partial<Record<Exclude<keyof BeneficiaryEdit, 'company'>, string>>
    & { company?: Partial<Record<keyof CompanyEdit, string>> }
);

type Props = {
    /**
     * Fonction appelée à la fermeture de la modale.
     *
     * @param newBeneficiary - Le bénéficiaire créé si la création a
     *                         été menée à son terme.
     */
    onClose?(newBeneficiary?: BeneficiaryDetails): void,
};

type Data = {
    isSaving: boolean,
    showAdvanced: boolean,
    data: BeneficiaryData,
    companyState: CompanyState | null,
    validationErrors: ValidationErrors | null,
};

/** Champs regroupés dans la section "champs avancés". */
const ADVANCED_FIELDS: Array<keyof BeneficiaryData> = [
    'phone',
    'street',
    'additional_street',
    'postal_code',
    'administrative_area',
    'locality',
];

const getDefaults = (): BeneficiaryData => ({
    first_name: '',
    last_name: '',
    reference: null,
    email: null,
    phone: null,
    street: null,
    additional_street: null,
    postal_code: null,
    administrative_area: null,
    locality: null,
    country: config.mainCountry,
});

/** Modale de création d'un bénéficiaire. */
const CreateBeneficiary = defineComponent({
    name: 'CreateBeneficiary',
    provide: {
        [VerticalFormKey as symbol]: true,
    },
    modal: {
        width: 800,
        dismissible: false,
    },
    props: {
        // eslint-disable-next-line vue/no-unused-properties
        onClose: {
            type: Function as PropType<Props['onClose']>,
            default: undefined,
        },
    },
    emits: ['close'],
    data: (): Data => ({
        isSaving: false,
        showAdvanced: false,
        data: getDefaults(),
        companyState: null,
        validationErrors: null,
    }),
    computed: {
        addressFields(): AddressFieldDefinition[][] {
            return this.data.country.getAddressFields(true);
        },

        isBillingEnabled(): boolean {
            return config.billingMode !== BillingMode.NONE;
        },

        isAddressRequired(): boolean {
            // - Si la facturation est désactivée, on ne rend pas les adresses obligatoires.
            if (!this.isBillingEnabled) {
                return false;
            }

            // - Si le bénéficiaire est lié à une société,
            //   les exigences s'appliquent à la société.
            if (this.companyState !== null) {
                return false;
            }

            const sellerCountry = config.organization.country;
            return sellerCountry.requireBuyerAddress(false);
        },
    },
    watch: {
        validationErrors(errors: Data['validationErrors']) {
            if (errors === null) {
                return;
            }

            // - S'il y a une erreur sur un champ avancé, on affiche la section.
            const hasErrorsInAdvancedFields = ADVANCED_FIELDS.some(
                (field: keyof BeneficiaryData) => errors[field] !== undefined,
            );
            if (hasErrorsInAdvancedFields) {
                this.showAdvanced = true;
            }
        },
        isAddressRequired: {
            immediate: true,
            handler(isAddressRequired: boolean) {
                // - On affiche la section des champs avancés si
                //   l'adresse est obligatoire.
                if (isAddressRequired) {
                    this.showAdvanced = true;
                }
            },
        },
    },
    mounted() {
        this.$nextTick(() => {
            const $inputFirstName = this.$refs.inputFirstName as ComponentRef<typeof FormField>;
            $inputFirstName?.focus();
        });
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleCompanyChange(state: CompanyState | null) {
            // - Le rattachement à l'entreprise change de nature (création annulée,
            //   re-création, sélection) : Les erreurs de l'entreprise précédente ne
            //   sont plus pertinentes et ne doivent pas s'afficher sur un formulaire neuf.
            if (this.companyState?.mode !== state?.mode && this.validationErrors !== null) {
                this.validationErrors = { ...this.validationErrors, company: undefined };
            }
            this.companyState = state;
        },

        handleShowAdvanced() {
            this.showAdvanced = true;
        },

        handleChangeCountry(newCountry: Country) {
            this.data.country = newCountry;

            const fieldMap = {
                [AddressField.ADDRESS_LINE1]: 'street',
                [AddressField.ADDRESS_LINE2]: 'additional_street',
                [AddressField.POSTAL_CODE]: 'postal_code',
                [AddressField.ADMINISTRATIVE_AREA]: 'administrative_area',
                [AddressField.LOCALITY]: 'locality',
            } as const;
            const newAddressFields = newCountry.getUsedAddressField();
            Object.entries(fieldMap).forEach(([field, dataKey]) => {
                if (!newAddressFields.includes(field as AddressField)) {
                    this.data[dataKey] = null;
                }
            });
        },

        handleSubmit(e: SubmitEvent) {
            e?.preventDefault();

            this.save();
        },

        handleSave() {
            this.save();
        },

        handleClose() {
            this.$emit('close', undefined);
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        async save() {
            if (this.isSaving) {
                return;
            }
            this.isSaving = true;
            const { __, companyState } = this;

            const payload: BeneficiaryEdit = {
                ...cloneDeep(this.data),
                company_id: companyState?.mode === CompanyMode.EXISTING ? companyState.id : null,
                ...((companyState?.mode === CompanyMode.NEW) && { company: companyState.data }),
            };

            try {
                const beneficiary = await apiBeneficiaries.create(payload);

                this.validationErrors = null;

                this.$toasted.success(__('created'));
                this.$emit('close', beneficiary);
            } catch (error) {
                this.isSaving = false;

                if (error instanceof RequestError && error.code === ApiErrorCode.VALIDATION_FAILED) {
                    this.validationErrors = { ...error.details as ValidationErrors };

                    // - On remonte en haut de la zone défilante pour rendre les erreurs visibles.
                    this.$nextTick(() => {
                        const $body = this.$refs.body as HTMLElement | undefined;
                        $body?.scrollTo({ top: 0, left: 0, behavior: 'smooth' });
                    });
                    return;
                }

                // eslint-disable-next-line no-console
                console.error(`Error occurred while creating the beneficiary`, error);
                this.$toasted.error(__('global.errors.unexpected-while-creating'));
            }
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `modal.create-beneficiary.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },
    },
    render() {
        const {
            __,
            data,
            isSaving,
            showAdvanced,
            companyState,
            validationErrors: errors,
            addressFields,
            isAddressRequired,
            handleCompanyChange,
            handleChangeCountry,
            handleShowAdvanced,
            handleSubmit,
            handleSave,
            handleClose,
        } = this;

        return (
            <div class="CreateBeneficiary">
                <header class="CreateBeneficiary__header">
                    <h2 class="CreateBeneficiary__header__title">
                        {__('title')}
                    </h2>
                    <Button
                        type="close"
                        class="CreateBeneficiary__header__close-button"
                        onClick={handleClose}
                    />
                </header>
                <div ref="body" class="CreateBeneficiary__body">
                    <form class="Form CreateBeneficiary__form" onSubmit={handleSubmit}>
                        <Fieldset>
                            <div class="CreateBeneficiary__name">
                                <FormField
                                    ref="inputFirstName"
                                    label="first-name"
                                    class="CreateBeneficiary__first-name"
                                    v-model={data.first_name}
                                    error={errors?.first_name}
                                    autocomplete="off"
                                    required
                                />
                                <FormField
                                    label="last-name"
                                    class="CreateBeneficiary__last-name"
                                    v-model={data.last_name}
                                    error={errors?.last_name}
                                    autocomplete="off"
                                    required
                                />
                            </div>
                            <FormField
                                label={__('reference.label')}
                                help={__('reference.help')}
                                v-model={data.reference}
                                error={errors?.reference}
                            />
                            <FormField
                                label="email"
                                type="email"
                                autocomplete="off"
                                v-model={data.email}
                                error={errors?.email}
                            />
                        </Fieldset>
                        <Fieldset title={__('global.company')}>
                            <CompanyForm
                                value={companyState}
                                errors={errors?.company}
                                onChange={handleCompanyChange}
                            />
                        </Fieldset>
                        {((): JSX.Node => {
                            if (!showAdvanced) {
                                return (
                                    <div
                                        class={[
                                            'CreateBeneficiary__form__advanced',
                                            'CreateBeneficiary__form__advanced--collapsed',
                                        ]}
                                    >
                                        <Button
                                            type="transparent"
                                            icon={{ name: 'chevron-down', position: 'before' }}
                                            class="CreateBeneficiary__form__advanced__toggle"
                                            onClick={handleShowAdvanced}
                                        >
                                            {__('show-advanced-fields')}
                                        </Button>
                                    </div>
                                );
                            }

                            return (
                                <div class="CreateBeneficiary__form__advanced">
                                    <Fieldset
                                        title={(
                                            companyState !== null
                                                ? __('global.contact-person-details')
                                                : __('global.contact-details')
                                        )}
                                    >
                                        <FormField
                                            label="phone"
                                            type="tel"
                                            autocomplete="off"
                                            v-model={data.phone}
                                            error={errors?.phone}
                                        />
                                        <div class="CreateBeneficiary__address">
                                            {addressFields.map((lineFields: AddressFieldDefinition[], index: number) => (
                                                <div key={index} class="CreateBeneficiary__address__group">
                                                    {lineFields.map((field: AddressFieldDefinition) => {
                                                        switch (field.field) {
                                                            case AddressField.ADDRESS_LINE1: {
                                                                return (
                                                                    <FormField
                                                                        label={__('global.street')}
                                                                        class={[
                                                                            'CreateBeneficiary__address__part',
                                                                            'CreateBeneficiary__address__part--street',
                                                                        ]}
                                                                        autocomplete="off"
                                                                        value={data.street}
                                                                        error={errors?.street}
                                                                        required={isAddressRequired && field.required}
                                                                        onInput={(value: string) => {
                                                                            data.street = value;
                                                                        }}
                                                                    />
                                                                );
                                                            }
                                                            case AddressField.ADDRESS_LINE2: {
                                                                return (
                                                                    <FormField
                                                                        label={__('global.additional-street')}
                                                                        class={[
                                                                            'CreateBeneficiary__address__part',
                                                                            'CreateBeneficiary__address__part--additional-street',
                                                                        ]}
                                                                        autocomplete="off"
                                                                        value={data.additional_street}
                                                                        error={errors?.additional_street}
                                                                        required={isAddressRequired && field.required}
                                                                        onInput={(value: string) => {
                                                                            data.additional_street = value;
                                                                        }}
                                                                    />
                                                                );
                                                            }
                                                            case AddressField.POSTAL_CODE: {
                                                                return (
                                                                    <FormField
                                                                        label={__(`global.postal-code.${field.type}`)}
                                                                        class={[
                                                                            'CreateBeneficiary__address__part',
                                                                            'CreateBeneficiary__address__part--postal-code',
                                                                        ]}
                                                                        autocomplete="off"
                                                                        value={data.postal_code}
                                                                        error={errors?.postal_code}
                                                                        required={isAddressRequired && field.required}
                                                                        onInput={(value: string) => {
                                                                            data.postal_code = value;
                                                                        }}
                                                                    />
                                                                );
                                                            }
                                                            case AddressField.ADMINISTRATIVE_AREA: {
                                                                return (
                                                                    <FormField
                                                                        label={__(`global.administrative-area.${field.type}`)}
                                                                        class={[
                                                                            'CreateBeneficiary__address__part',
                                                                            'CreateBeneficiary__address__part--administrative-area',
                                                                        ]}
                                                                        autocomplete="off"
                                                                        value={data.administrative_area}
                                                                        error={errors?.administrative_area}
                                                                        required={isAddressRequired && field.required}
                                                                        onInput={(value: string) => {
                                                                            data.administrative_area = value;
                                                                        }}
                                                                    />
                                                                );
                                                            }
                                                            case AddressField.LOCALITY: {
                                                                return (
                                                                    <FormField
                                                                        label={__(`global.locality.${field.type}`)}
                                                                        class={[
                                                                            'CreateBeneficiary__address__part',
                                                                            'CreateBeneficiary__address__part--locality',
                                                                        ]}
                                                                        autocomplete="off"
                                                                        value={data.locality}
                                                                        error={errors?.locality}
                                                                        required={isAddressRequired && field.required}
                                                                        onInput={(value: string) => {
                                                                            data.locality = value;
                                                                        }}
                                                                    />
                                                                );
                                                            }
                                                            default: {
                                                                return null;
                                                            }
                                                        }
                                                    })}
                                                </div>
                                            ))}
                                        </div>
                                        <FormField label="country" type="custom" error={errors?.country}>
                                            <SelectCountry
                                                placeholder={false}
                                                value={data.country}
                                                onChange={handleChangeCountry}
                                            />
                                        </FormField>
                                    </Fieldset>
                                </div>
                            );
                        })()}
                    </form>
                </div>
                <footer class="CreateBeneficiary__footer">
                    <Button icon="save" type="primary" onClick={handleSave} loading={isSaving}>
                        {isSaving ? __('global.saving') : __('action')}
                    </Button>
                    <Button onClick={handleClose}>
                        {__('global.cancel')}
                    </Button>
                </footer>
            </div>
        );
    },
});

export default CreateBeneficiary;
