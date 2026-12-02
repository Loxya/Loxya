import './index.scss';
import { defineComponent } from 'vue';
import { AddressField } from '@/utils/address';
import config, { BillingMode } from '@/globals/config';
import Fieldset from '@/themes/default/components/Fieldset';
import FormField from '@/themes/default/components/FormField';
import SwitchToggle from '@/themes/default/components/SwitchToggle';
import Alert, { Type as AlertType } from '@/themes/default/components/Alert';
import { VerticalFormKey } from '@/themes/default/components/@constants';
import SelectCountry from '@/themes/default/components/SelectCountry';

import type { PropType } from 'vue';
import type Country from '@/utils/country';
import type { AddressFieldDefinition } from '@/utils/country';
import type { CompanyEdit } from '@/stores/api/companies';

type Props = {
    /** Les données de la nouvelle entreprise. */
    value: CompanyEdit,

    /** Liste des erreurs de validation éventuelles. */
    errors?: Partial<Record<keyof CompanyEdit, string>> | null,

    /**
     * Fonction appelée lorsque les données de l'entreprise changent.
     *
     * @param data - Les nouvelles données.
     */
    onChange?(data: CompanyEdit): void,
};

type Data = {
    usesCustomInvoiceIdentifier: boolean,
};

/** Formulaire de création d'une nouvelle entreprise. */
const CreateBeneficiaryNewCompanyForm = defineComponent({
    name: 'CreateBeneficiaryNewCompanyForm',
    provide: {
        [VerticalFormKey as symbol]: true,
    },
    props: {
        value: {
            type: Object as PropType<Props['value']>,
            required: true,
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
    data(): Data {
        const { value: data } = this;

        // - Si l'identifiant est personnalisé, on affiche le champ
        //   de customisation de l'identifiant e-facturation.
        const usesCustomInvoiceIdentifier = data.invoice_identifier !== null;

        return { usesCustomInvoiceIdentifier };
    },
    computed: {
        sellerCountry(): Country {
            return config.organization.country;
        },

        addressFields(): AddressFieldDefinition[][] {
            return this.value.country.getAddressFields(true);
        },

        isBillingEnabled(): boolean {
            return config.billingMode !== BillingMode.NONE;
        },

        isAddressRequired(): boolean {
            // - Si la facturation est désactivée, on ne rend pas le champ obligatoire.
            if (!this.isBillingEnabled) {
                return false;
            }

            return this.sellerCountry.requireBuyerAddress(true);
        },

        isPublicEntity(): boolean {
            return this.value.is_public_entity;
        },

        showUnregistered(): boolean {
            // - Une entité publique est toujours immatriculée.
            return !this.isPublicEntity;
        },

        showRegistrationId(): boolean {
            // - Une entité sans immatriculation n'a, par
            //   définition, aucun numéro d'immatriculation.
            return !this.value.is_unregistered;
        },

        showAssociationIdentifier(): boolean {
            // - L'identifiant d'association ne concerne que les associations, et
            //   uniquement dans les pays qui en disposent.
            return (
                this.value.is_association &&
                this.value.country.hasAssociationIdentifier
            );
        },

        isInSameVatArea(): boolean {
            return this.sellerCountry.isSameVatArea(this.value.country);
        },

        isInSameEuVatArea(): boolean {
            return this.isInSameVatArea && this.sellerCountry.isEuVatMember;
        },

        showVatRelated(): boolean {
            // - Une entité sans immatriculation n'a pas de numéro de T.V.A., et la
            //   question de son assujettissement ne se pose donc pas davantage.
            if (this.value.is_unregistered) {
                return false;
            }

            // - Si le numéro de T.V.A. est requis, il est évidemment demandé.
            if (this.sellerCountry.requireBuyerVatNumber(this.value.country)) {
                return true;
            }

            // - Sinon, si le pays relève de la même zone T.V.A. que le vendeur
            //   (ou bien qu'ils font partie du même pays "étendu").
            return (
                this.isInSameVatArea ||
                this.sellerCountry.isSame(this.value.country, true)
            );
        },

        isVatExempted(): boolean {
            return this.value.is_vat_exempted;
        },

        showLegalNumbers(): boolean {
            return (
                this.showRegistrationId ||
                this.showAssociationIdentifier ||
                this.showVatRelated ||
                this.isPublicEntity
            );
        },

        isVatNumberRequired(): boolean {
            // - Seul un acheteur européen établi hors du pays courant est identifié
            //   par son numéro de T.V.A. : ailleurs, il n'est pas exigé.
            if (!this.isBillingEnabled) {
                return false;
            }

            return this.sellerCountry.requireBuyerVatNumber(this.value.country);
        },

        isRegistrationIdRequired(): boolean {
            if (!this.isBillingEnabled) {
                return false;
            }

            // - Une entité sans immatriculation n'a pas à
            //   fournir de numéro d'immatriculation.
            if (this.value.is_unregistered) {
                return false;
            }

            return this.sellerCountry.requireBuyerRegistrationId(this.value.country);
        },

        useElectronicInvoices(): boolean {
            if (!this.isBillingEnabled) {
                return false;
            }

            return this.sellerCountry.useElectronicInvoices;
        },

        useElectronicReporting(): boolean {
            if (!this.isBillingEnabled) {
                return false;
            }

            return this.sellerCountry.useElectronicReporting;
        },

        showInvoiceIdentifierFields(): boolean {
            if (!this.isBillingEnabled || !this.useElectronicInvoices) {
                return false;
            }

            // - Une entité sans immatriculation n'a pas
            //   d'identifiant de routage de facturation.
            if (this.value.is_unregistered) {
                return false;
            }

            // TODO: Permettre le remplissage de ce champ pour les sociétés étrangères quand Peppol est utilisé.
            //       (validation de l'identifiant à retravailler côté back-end en même temps)
            return this.sellerCountry.isSame(this.value.country, true);
        },

        canInferDefaultInvoiceIdentifier(): boolean {
            const buyerCountry = this.value.country;
            return buyerCountry.canInferDefaultInvoiceRoutingIdentifier;
        },

        inferredInvoiceIdentifier(): string | null {
            const registrationId = this.value.registration_id;
            if (!this.canInferDefaultInvoiceIdentifier || registrationId === null) {
                return null;
            }

            const buyerCountry = this.value.country;
            return buyerCountry.inferDefaultInvoiceRoutingIdentifier(registrationId);
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleUpdateField<T extends keyof CompanyEdit>(field: T, value: CompanyEdit[T]) {
            this.$emit('change', { ...this.value, [field]: value });
        },

        handleChangeIsPublicEntity(value: boolean) {
            const next: CompanyEdit = { ...this.value, is_public_entity: value };

            // - Le code de service ne concerne que les entités publiques.
            if (!value) {
                next.service_code = null;
            }

            // - Une entité publique est toujours immatriculée.
            if (value) {
                next.is_unregistered = false;
            }

            this.$emit('change', next);
        },

        handleChangeIsAssociation(value: boolean) {
            const next: CompanyEdit = { ...this.value, is_association: value };

            // - L'identifiant d'association ne concerne que les associations.
            if (!value) {
                next.association_identifier = null;
            }

            this.$emit('change', next);
        },

        handleChangeUnregistered(value: boolean) {
            const next: CompanyEdit = { ...this.value, is_unregistered: value };

            // - Une entité sans immatriculation n'a ni numéro d'immatriculation (SIREN),
            //   ni numéro de T.V.A., ni identifiant de routage de facturation.
            if (value) {
                next.is_vat_exempted = true;
                next.registration_id = null;
                next.vat_number = null;
                next.invoice_identifier = null;
                this.usesCustomInvoiceIdentifier = false;
            }

            this.$emit('change', next);
        },

        handleChangeVatExempted(value: boolean) {
            const next: CompanyEdit = { ...this.value, is_vat_exempted: value };

            // - Si l'entité est exemptée de T.V.A., elle n'a
            //   logiquement pas de numéro de T.V.A.
            if (value) {
                next.vat_number = null;
            }

            this.$emit('change', next);
        },

        handleChangeCountry(newCountry: Country) {
            const wasSameInheritedCountry = newCountry.isSame(this.value.country, true);
            const next: CompanyEdit = { ...this.value, country: newCountry };

            // - On reset l'identifiant e-invoicing si le pays change.
            if (!wasSameInheritedCountry) {
                next.invoice_identifier = null;
                this.usesCustomInvoiceIdentifier = false;
            }

            // - L'identifiant d'association n'existe pas dans tous les pays :
            //   => On le vide si le nouveau pays n'en dispose pas.
            if (!newCountry.hasAssociationIdentifier) {
                next.association_identifier = null;
            }

            // - Le numéro de T.V.A. et l'assujettissement n'ont d'usage que si le
            //   numéro est exigé, ou utilisable dans la zone T.V.A. du vendeur.
            const showVatRelated = (
                this.sellerCountry.requireBuyerVatNumber(newCountry) ||
                this.sellerCountry.isSameVatArea(newCountry) ||
                this.sellerCountry.isSame(newCountry, true)
            );
            if (!showVatRelated) {
                next.vat_number = null;
                next.is_vat_exempted = next.is_unregistered;
            }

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
                    next[dataKey] = null;
                }
            });
            this.$emit('change', next);
        },

        handleChangeCustomizeInvoiceIdentifier(usesCustomIdentifier: boolean) {
            this.usesCustomInvoiceIdentifier = usesCustomIdentifier;

            if (!usesCustomIdentifier) {
                const next: CompanyEdit = { ...this.value, invoice_identifier: null };
                this.$emit('change', next);
            }
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        __(key: string, params?: Record<string, number | string> | string, count?: number): string {
            if (!key.startsWith('global.')) {
                if (!key.startsWith('modal.')) {
                    key = `modal.company.${key}`;
                }
                key = key.replace(/^modal\./, 'modal.create-beneficiary.');
            } else {
                key = key.replace(/^global\./, '');
            }
            return this.$t(key, params, count)!;
        },
    },
    render() {
        const {
            __,
            errors,
            value: data,
            addressFields,
            sellerCountry,
            isBillingEnabled,
            isAddressRequired,
            isPublicEntity,
            showUnregistered,
            showRegistrationId,
            showAssociationIdentifier,
            isVatExempted,
            isInSameVatArea,
            isInSameEuVatArea,
            showVatRelated,
            showLegalNumbers,
            isVatNumberRequired,
            isRegistrationIdRequired,
            useElectronicReporting,
            useElectronicInvoices,
            usesCustomInvoiceIdentifier,
            showInvoiceIdentifierFields,
            canInferDefaultInvoiceIdentifier,
            inferredInvoiceIdentifier,
            handleUpdateField,
            handleChangeCountry,
            handleChangeVatExempted,
            handleChangeIsPublicEntity,
            handleChangeIsAssociation,
            handleChangeUnregistered,
            handleChangeCustomizeInvoiceIdentifier,
        } = this;

        const renderReportingAlert = (): JSX.Element | null => {
            // - Sans transmission électronique chez le vendeur, rien de tout ceci
            //   ne s'applique : aucune facture n'est jamais transmise.
            if (!config.features.eInvoicing || !useElectronicInvoices) {
                return null;
            }

            // - En domestique, seule l'absence d'immatriculation empêche l'acheminement.
            if (sellerCountry.isSame(data.country, true)) {
                if (!data.is_unregistered) {
                    return null;
                }

                const _variant = useElectronicReporting ? 'with-reporting' : 'default';
                return (
                    <Alert type={AlertType.INFO} class="CreateBeneficiaryNewCompanyForm__alert">
                        {__(`new.fields.reporting-notice.unregistered.domestic.${_variant}`)}
                    </Alert>
                );
            }

            // - À l'étranger, les factures ne sont pas transmises au client.
            //   Le mode de transmission peut lui aussi varier en fonction de
            //   la présence d'une immatriculation / numéro de T.V.A. ou non.
            return (
                <Alert type={AlertType.INFO} class="CreateBeneficiaryNewCompanyForm__alert">
                    {((): string => {
                        const _variant = isInSameEuVatArea ? 'in-ue' : 'default';
                        if (useElectronicReporting) {
                            if (data.is_unregistered) {
                                return __(`new.fields.reporting-notice.unregistered.foreign.${_variant}`);
                            }
                            if (data.is_vat_exempted && isInSameVatArea) {
                                return __(`new.fields.reporting-notice.vat-exempted.foreign.${_variant}`);
                            }
                        }
                        return __(`new.fields.reporting-notice.foreign.${_variant}`);
                    })()}
                </Alert>
            );
        };

        return (
            <div class="CreateBeneficiaryNewCompanyForm">
                <Fieldset>
                    <div class="CreateBeneficiaryNewCompanyForm__legal-name">
                        <FormField
                            label={__('global.legal-name')}
                            autocomplete="off"
                            value={data.legal_name}
                            error={errors?.legal_name}
                            onInput={(value: string) => {
                                handleUpdateField('legal_name', value);
                            }}
                            required
                        />
                        <div class="CreateBeneficiaryNewCompanyForm__natures">
                            <FormField
                                type="switch"
                                label={__('new.fields.is-public-entity')}
                                class="CreateBeneficiaryNewCompanyForm__natures__item"
                                value={data.is_public_entity}
                                onChange={handleChangeIsPublicEntity}
                            />
                            <FormField
                                type="switch"
                                label={__('new.fields.is-association')}
                                class="CreateBeneficiaryNewCompanyForm__natures__item"
                                value={data.is_association}
                                onChange={handleChangeIsAssociation}
                            />
                            {showUnregistered && (
                                <FormField
                                    type="switch"
                                    label={__('new.fields.is-unregistered')}
                                    class="CreateBeneficiaryNewCompanyForm__natures__item"
                                    value={data.is_unregistered}
                                    onChange={handleChangeUnregistered}
                                />
                            )}
                        </div>
                    </div>
                    {showLegalNumbers && (
                        <div class="CreateBeneficiaryNewCompanyForm__legal-numbers">
                            {showRegistrationId && (
                                <FormField
                                    label={(() => {
                                        // - Pour une entité publique, on exige un identifiant précis (ex. SIRET en France).
                                        const group = isPublicEntity ? 'precise-registration-id' : 'registration-id';

                                        // - À défaut de libellé propre au territoire, celui du pays de rattachement
                                        //   fait l'affaire (ex. le SIREN en Guadeloupe).
                                        const { code, inheritedCode } = data.country;
                                        return (
                                            __(`global.${group}.${code}`, '') ||
                                            __(`global.${group}.${inheritedCode}`, '') ||
                                            __(`global.${group}.generic`)
                                        );
                                    })()}
                                    class="CreateBeneficiaryNewCompanyForm__registration-id"
                                    autocomplete="off"
                                    value={data.registration_id}
                                    error={errors?.registration_id}
                                    required={isRegistrationIdRequired}
                                    onInput={(value: string) => {
                                        handleUpdateField('registration_id', value);
                                    }}
                                />
                            )}
                            {showAssociationIdentifier && (
                                <FormField
                                    label={(() => {
                                        const label: string = __(`global.association-identifier.${data.country.code}`, '');
                                        return label !== '' ? label : __('global.association-identifier.generic');
                                    })()}
                                    class="CreateBeneficiaryNewCompanyForm__association-identifier"
                                    autocomplete="off"
                                    value={data.association_identifier}
                                    error={errors?.association_identifier}
                                    onInput={(value: string) => {
                                        handleUpdateField('association_identifier', value);
                                    }}
                                />
                            )}
                            {isPublicEntity && (
                                <FormField
                                    label={__('new.fields.service-code')}
                                    class="CreateBeneficiaryNewCompanyForm__service-code"
                                    autocomplete="off"
                                    value={data.service_code}
                                    error={errors?.service_code}
                                    onInput={(value: string) => {
                                        handleUpdateField('service_code', value);
                                    }}
                                />
                            )}
                            {showVatRelated && (
                                <div
                                    class={['CreateBeneficiaryNewCompanyForm__vat', {
                                        'CreateBeneficiaryNewCompanyForm__vat--exempted': isVatExempted,
                                    }]}
                                >
                                    {!isVatExempted && (
                                        <FormField
                                            label={(() => {
                                                const { code } = data.country;
                                                const label: string = __(`global.vat-number.${code}`, '');
                                                return label !== '' ? label : __('global.vat-number.generic');
                                            })()}
                                            class="CreateBeneficiaryNewCompanyForm__vat__number"
                                            autocomplete="off"
                                            required={isVatNumberRequired}
                                            value={data.vat_number}
                                            error={errors?.vat_number}
                                            onInput={(value: string) => {
                                                handleUpdateField('vat_number', value);
                                            }}
                                        />
                                    )}
                                    <div class="CreateBeneficiaryNewCompanyForm__vat__switch">
                                        <span class="CreateBeneficiaryNewCompanyForm__vat__switch__label">
                                            {(
                                                isVatExempted
                                                    ? __('new.fields.is-vat-exempted.standalone')
                                                    : __('new.fields.is-vat-exempted.default')
                                            )}
                                        </span>
                                        <SwitchToggle
                                            value={data.is_vat_exempted}
                                            onInput={handleChangeVatExempted}
                                        />
                                    </div>
                                </div>
                            )}
                        </div>
                    )}
                    {renderReportingAlert()}
                    <FormField
                        label={__('global.phone')}
                        type="tel"
                        autocomplete="off"
                        value={data.phone}
                        error={errors?.phone}
                        onInput={(value: string) => {
                            handleUpdateField('phone', value);
                        }}
                    />
                </Fieldset>
                <Fieldset title={__('global.address')}>
                    <div class="CreateBeneficiaryNewCompanyForm__address">
                        {addressFields.map((lineFields: AddressFieldDefinition[], index: number) => (
                            <div key={index} class="CreateBeneficiaryNewCompanyForm__address__group">
                                {lineFields.map((field: AddressFieldDefinition) => {
                                    switch (field.field) {
                                        case AddressField.ADDRESS_LINE1: {
                                            return (
                                                <FormField
                                                    label={__('global.street')}
                                                    class={[
                                                        'CreateBeneficiaryNewCompanyForm__address__part',
                                                        'CreateBeneficiaryNewCompanyForm__address__part--street',
                                                    ]}
                                                    autocomplete="off"
                                                    value={data.street}
                                                    error={errors?.street}
                                                    required={isAddressRequired && field.required}
                                                    onInput={(value: string) => {
                                                        handleUpdateField('street', value);
                                                    }}
                                                />
                                            );
                                        }
                                        case AddressField.ADDRESS_LINE2: {
                                            return (
                                                <FormField
                                                    label={__('global.additional-street')}
                                                    class={[
                                                        'CreateBeneficiaryNewCompanyForm__address__part',
                                                        'CreateBeneficiaryNewCompanyForm__address__part--additional-street',
                                                    ]}
                                                    autocomplete="off"
                                                    value={data.additional_street}
                                                    error={errors?.additional_street}
                                                    required={isAddressRequired && field.required}
                                                    onInput={(value: string) => {
                                                        handleUpdateField('additional_street', value);
                                                    }}
                                                />
                                            );
                                        }
                                        case AddressField.POSTAL_CODE: {
                                            return (
                                                <FormField
                                                    label={__(`global.postal-code.${field.type}`)}
                                                    class={[
                                                        'CreateBeneficiaryNewCompanyForm__address__part',
                                                        'CreateBeneficiaryNewCompanyForm__address__part--postal-code',
                                                    ]}
                                                    autocomplete="off"
                                                    value={data.postal_code}
                                                    error={errors?.postal_code}
                                                    required={isAddressRequired && field.required}
                                                    onInput={(value: string) => {
                                                        handleUpdateField('postal_code', value);
                                                    }}
                                                />
                                            );
                                        }
                                        case AddressField.ADMINISTRATIVE_AREA: {
                                            return (
                                                <FormField
                                                    label={__(`global.administrative-area.${field.type}`)}
                                                    class={[
                                                        'CreateBeneficiaryNewCompanyForm__address__part',
                                                        'CreateBeneficiaryNewCompanyForm__address__part--administrative-area',
                                                    ]}
                                                    autocomplete="off"
                                                    value={data.administrative_area}
                                                    error={errors?.administrative_area}
                                                    required={isAddressRequired && field.required}
                                                    onInput={(value: string) => {
                                                        handleUpdateField('administrative_area', value);
                                                    }}
                                                />
                                            );
                                        }
                                        case AddressField.LOCALITY: {
                                            return (
                                                <FormField
                                                    label={__(`global.locality.${field.type}`)}
                                                    class={[
                                                        'CreateBeneficiaryNewCompanyForm__address__part',
                                                        'CreateBeneficiaryNewCompanyForm__address__part--locality',
                                                    ]}
                                                    autocomplete="off"
                                                    value={data.locality}
                                                    error={errors?.locality}
                                                    required={isAddressRequired && field.required}
                                                    onInput={(value: string) => {
                                                        handleUpdateField('locality', value);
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
                    <FormField
                        type="custom"
                        label={__('global.country')}
                        error={errors?.country}
                    >
                        <SelectCountry
                            placeholder={false}
                            value={data.country}
                            onChange={handleChangeCountry}
                        />
                    </FormField>
                </Fieldset>
                {(isBillingEnabled && showInvoiceIdentifierFields) && (
                    <Fieldset title={__('global.billing-infos')}>
                        {canInferDefaultInvoiceIdentifier && (
                            <FormField
                                type="switch"
                                label={__('new.fields.invoice-routing-identifier-customize.label')}
                                help={(
                                    !usesCustomInvoiceIdentifier
                                        ? __('new.fields.invoice-routing-identifier-customize.help')
                                        : undefined
                                )}
                                value={usesCustomInvoiceIdentifier}
                                onChange={handleChangeCustomizeInvoiceIdentifier}
                            />
                        )}
                        {(!canInferDefaultInvoiceIdentifier || usesCustomInvoiceIdentifier) && (
                            <FormField
                                label={__('new.fields.invoice-routing-identifier.label')}
                                help={__('new.fields.invoice-routing-identifier.help')}
                                placeholder={inferredInvoiceIdentifier ?? undefined}
                                autocomplete="off"
                                value={data.invoice_identifier}
                                error={errors?.invoice_identifier}
                                required={!canInferDefaultInvoiceIdentifier}
                                onInput={(value: string) => {
                                    handleUpdateField('invoice_identifier', value);
                                }}
                            />
                        )}
                    </Fieldset>
                )}
            </div>
        );
    },
});

export default CreateBeneficiaryNewCompanyForm;
