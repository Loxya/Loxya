import './index.scss';
import pick from 'lodash/pick';
import { defineComponent } from 'vue';
import config, { BillingMode } from '@/globals/config';
import { RequestError } from '@/globals/requester';
import { AddressField } from '@/utils/address';
import { ApiErrorCode } from '@/stores/api/@codes';
import apiCompanies from '@/stores/api/companies';
import { VerticalFormKey } from '@/themes/default/components/@constants';
import Fieldset from '@/themes/default/components/Fieldset';
import FormField from '@/themes/default/components/FormField';
import SwitchToggle from '@/themes/default/components/SwitchToggle';
import Alert, { Type as AlertType } from '@/themes/default/components/Alert';
import SelectCountry from '@/themes/default/components/SelectCountry';
import Button from '@/themes/default/components/Button';

import type Country from '@/utils/country';
import type { ComponentRef, PropType } from 'vue';
import type { AddressFieldDefinition } from '@/utils/country';
import type { Company, CompanyEdit } from '@/stores/api/companies';

type Props = {
    /**
     * La société à modifier.
     * Si non fourni, on considérera que c'est un ajout.
     */
    company?: Company,

    /**
     * Raison sociale à pré-remplir.
     * (en mode création uniquement)
     */
    name?: string,

    /**
     * Fonction appelée lorsque la modale est fermée.
     *
     * @param company - La société créée / modifiée si l'opération a été
     *                   menée à son terme.
     */
    onClose?(company?: Company): void,
};

type Data = {
    data: CompanyEdit,
    isSaving: boolean,
    usesCustomInvoiceIdentifier: boolean,
    validationErrors: Partial<Record<keyof CompanyEdit, string>> | null,
};

const getDefaults = (savedData: Company | undefined, requestedLegalName: string | undefined): CompanyEdit => {
    const BASE_DEFAULTS: CompanyEdit = {
        legal_name: requestedLegalName ?? null,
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
        note: null,
    };

    const data = {
        ...BASE_DEFAULTS,
        ...pick(savedData ?? {}, Object.keys(BASE_DEFAULTS)),
        country: savedData?.country ?? config.mainCountry,
    };

    if ((savedData?.phone ?? null) !== null) {
        const shouldUseInternationalFormat = (
            !data.country.isSame(config.mainCountry) ||
            !savedData!.phone!.country?.isSame(config.mainCountry)
        );
        data.phone = shouldUseInternationalFormat
            ? savedData!.phone!.formatInternational()
            : savedData!.phone!.formatNational();
    }

    return data;
};

/** Modale de création / édition d'une société. */
const EditCompanyModal = defineComponent({
    name: 'EditCompanyModal',
    provide: {
        [VerticalFormKey as symbol]: true,
    },
    modal: {
        width: 700,
        dismissible: false,
    },
    props: {
        company: {
            type: Object as PropType<Props['company']>,
            default: undefined,
        },
        name: {
            type: String as PropType<Props['name']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onClose: {
            type: Function as PropType<Props['onClose']>,
            default: undefined,
        },
    },
    emits: ['close'],
    data(): Data {
        const data = getDefaults(this.company, this.name);

        // - Si l'identifiant est personnalisé, on affiche le champ
        //   de customisation de l'identifiant e-facturation.
        const usesCustomInvoiceIdentifier = data.invoice_identifier !== null;

        return {
            data,
            usesCustomInvoiceIdentifier,
            isSaving: false,
            validationErrors: null,
        };
    },
    computed: {
        sellerCountry(): Country {
            return config.organization.country;
        },

        isNew(): boolean {
            return this.company === undefined;
        },

        title(): string {
            const { __, isNew, company } = this;

            return isNew
                ? __('title-create')
                : __('title-edit', { name: company!.legal_name });
        },

        isLegalNameFilled(): boolean {
            return (this.data.legal_name?.trim() ?? '') !== '';
        },

        addressFields(): AddressFieldDefinition[][] {
            return this.data.country.getAddressFields(true);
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
            return this.data.is_public_entity;
        },

        showUnregistered(): boolean {
            // - Une entité publique est toujours immatriculée.
            return !this.isPublicEntity;
        },

        showRegistrationId(): boolean {
            // - Une entité sans immatriculation n'a, par
            //   définition, aucun numéro d'immatriculation.
            return !this.data.is_unregistered;
        },

        showAssociationIdentifier(): boolean {
            // - L'identifiant d'association ne concerne que les associations, et
            //   uniquement dans les pays qui en disposent.
            return (
                this.data.is_association &&
                this.data.country.hasAssociationIdentifier
            );
        },

        isInSameVatArea(): boolean {
            return this.sellerCountry.isSameVatArea(this.data.country);
        },

        isInSameEuVatArea(): boolean {
            return this.isInSameVatArea && this.sellerCountry.isEuVatMember;
        },

        showVatRelated(): boolean {
            // - Une entité sans immatriculation n'a pas de numéro de T.V.A., et la
            //   question de son assujettissement ne se pose donc pas davantage.
            if (this.data.is_unregistered) {
                return false;
            }

            // - Si le numéro de T.V.A. est requis, il est évidemment demandé.
            if (this.sellerCountry.requireBuyerVatNumber(this.data.country)) {
                return true;
            }

            // - Sinon, si le pays relève de la même zone T.V.A. que le vendeur
            //   (ou bien qu'ils font partie du même pays "étendu").
            return (
                this.isInSameVatArea ||
                this.sellerCountry.isSame(this.data.country, true)
            );
        },

        isVatExempted(): boolean {
            return this.data.is_vat_exempted;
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

            return this.sellerCountry.requireBuyerVatNumber(this.data.country);
        },

        isRegistrationIdRequired(): boolean {
            if (!this.isBillingEnabled) {
                return false;
            }

            // - Une entité sans immatriculation n'a pas à
            //   fournir de numéro d'immatriculation.
            if (this.data.is_unregistered) {
                return false;
            }

            return this.sellerCountry.requireBuyerRegistrationId(this.data.country);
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
            if (this.data.is_unregistered) {
                return false;
            }

            // TODO: Permettre le remplissage de ce champ pour les sociétés étrangères quand Peppol est utilisé.
            //       (validation de l'identifiant à retravailler côté back-end en même temps)
            return this.sellerCountry.isSame(this.data.country, true);
        },

        canInferDefaultInvoiceIdentifier(): boolean {
            const buyerCountry = this.data.country;
            return buyerCountry.canInferDefaultInvoiceRoutingIdentifier;
        },

        inferredInvoiceIdentifier(): string | null {
            const registrationId = this.data.registration_id;
            if (!this.canInferDefaultInvoiceIdentifier || registrationId === null) {
                return null;
            }

            const buyerCountry = this.data.country;
            return buyerCountry.inferDefaultInvoiceRoutingIdentifier(registrationId);
        },
    },
    mounted() {
        if (!this.isLegalNameFilled) {
            this.$nextTick(() => {
                const $inputLegalName = this.$refs.inputLegalName as ComponentRef<typeof FormField>;
                $inputLegalName?.focus();
            });
        }
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleChangeIsPublicEntity(value: boolean) {
            this.data.is_public_entity = value;

            // - Le code de service ne concerne que les entités publiques.
            if (!value) {
                this.data.service_code = null;
            }

            // - Une entité publique est toujours immatriculée.
            if (value) {
                this.data.is_unregistered = false;
            }
        },

        handleChangeIsAssociation(value: boolean) {
            this.data.is_association = value;

            // - L'identifiant d'association ne concerne que les associations.
            if (!value) {
                this.data.association_identifier = null;
            }
        },

        handleChangeUnregistered(value: boolean) {
            this.data.is_unregistered = value;

            // - Une entité sans immatriculation n'a ni numéro d'immatriculation (SIREN),
            //   ni numéro de T.V.A., ni identifiant de routage de facturation.
            if (value) {
                this.data.is_vat_exempted = true;
                this.data.registration_id = null;
                this.data.vat_number = null;
                this.data.invoice_identifier = null;
                this.usesCustomInvoiceIdentifier = false;
            }
        },

        handleChangeVatExempted(value: boolean) {
            this.data.is_vat_exempted = value;

            // - Si l'entité est exemptée de T.V.A., elle n'a
            //   logiquement pas de numéro de T.V.A.
            if (value) {
                this.data.vat_number = null;
            }
        },

        handleChangeCountry(newCountry: Country) {
            const wasSameInheritedCountry = newCountry.isSame(this.data.country, true);
            this.data.country = newCountry;

            // - On reset l'identifiant e-invoicing si le pays change.
            if (!wasSameInheritedCountry) {
                this.data.invoice_identifier = null;
                this.usesCustomInvoiceIdentifier = false;
            }

            // - L'identifiant d'association n'existe pas dans tous les pays :
            //   => On le vide si le nouveau pays n'en dispose pas.
            if (!newCountry.hasAssociationIdentifier) {
                this.data.association_identifier = null;
            }

            // - Le numéro de T.V.A. et l'assujettissement n'ont d'usage que si le
            //   numéro est exigé, ou utilisable dans la zone T.V.A. du vendeur.
            const showVatRelated = (
                this.sellerCountry.requireBuyerVatNumber(newCountry) ||
                this.sellerCountry.isSameVatArea(newCountry) ||
                this.sellerCountry.isSame(newCountry, true)
            );
            if (!showVatRelated) {
                this.data.vat_number = null;
                this.data.is_vat_exempted = this.data.is_unregistered;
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
                    this.data[dataKey] = null;
                }
            });
        },

        handleChangeCustomizeInvoiceIdentifier(usesCustomIdentifier: boolean) {
            this.usesCustomInvoiceIdentifier = usesCustomIdentifier;

            if (!usesCustomIdentifier) {
                this.data.invoice_identifier = null;
            }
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
            const { __, company, data } = this;

            const doRequest = (): Promise<Company> => (
                !this.isNew
                    ? apiCompanies.update(company!.id, data)
                    : apiCompanies.create(data)
            );

            try {
                const savedCompany = await doRequest();

                this.validationErrors = null;

                this.$toasted.success(__('saved'));
                this.$emit('close', savedCompany);
            } catch (error) {
                this.isSaving = false;

                if (error instanceof RequestError && error.code === ApiErrorCode.VALIDATION_FAILED) {
                    this.validationErrors = { ...error.details };

                    // - On remonte en haut de la zone défilante pour rendre les erreurs visibles.
                    this.$nextTick(() => {
                        const $body = this.$refs.body as HTMLElement | undefined;
                        $body?.scrollTo({ top: 0, left: 0, behavior: 'smooth' });
                    });
                    return;
                }

                // eslint-disable-next-line no-console
                console.error(`Error occurred while saving the company`, error);
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            }
        },

        __(key: string, params?: Record<string, number | string> | string, count?: number): string {
            key = !key.startsWith('global.')
                ? `modal.edit-company.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count)!;
        },
    },
    render() {
        const {
            __,
            data,
            title,
            isSaving,
            validationErrors: errors,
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
            handleChangeCountry,
            handleChangeVatExempted,
            handleChangeIsPublicEntity,
            handleChangeIsAssociation,
            handleChangeUnregistered,
            handleChangeCustomizeInvoiceIdentifier,
            handleSubmit,
            handleSave,
            handleClose,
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
                    <Alert type={AlertType.INFO} class="EditCompanyModal__alert">
                        {__(`reporting-notice.unregistered.domestic.${_variant}`)}
                    </Alert>
                );
            }

            // - À l'étranger, les factures ne sont pas transmises au client.
            //   Le mode de transmission peut lui aussi varier en fonction de
            //   la présence d'une immatriculation / numéro de T.V.A. ou non.
            return (
                <Alert type={AlertType.INFO} class="EditCompanyModal__alert">
                    {((): string => {
                        const _variant = isInSameEuVatArea ? 'in-ue' : 'default';
                        if (useElectronicReporting) {
                            if (data.is_unregistered) {
                                return __(`reporting-notice.unregistered.foreign.${_variant}`);
                            }
                            if (data.is_vat_exempted && isInSameVatArea) {
                                return __(`reporting-notice.vat-exempted.foreign.${_variant}`);
                            }
                        }
                        return __(`reporting-notice.foreign.${_variant}`);
                    })()}
                </Alert>
            );
        };

        return (
            <div class="EditCompanyModal">
                <header class="EditCompanyModal__header">
                    <h2 class="EditCompanyModal__header__title">
                        {title}
                    </h2>
                    <Button
                        type="close"
                        class="EditCompanyModal__header__close-button"
                        onClick={handleClose}
                    />
                </header>
                <div ref="body" class="EditCompanyModal__body">
                    <form class="Form EditCompanyModal__form" onSubmit={handleSubmit}>
                        <Fieldset>
                            <div class="EditCompanyModal__legal-name">
                                <FormField
                                    ref="inputLegalName"
                                    label={__('global.legal-name')}
                                    autocomplete="off"
                                    value={data.legal_name}
                                    error={errors?.legal_name}
                                    onInput={(value: string) => {
                                        data.legal_name = value;
                                    }}
                                    required
                                />
                                <div class="EditCompanyModal__natures">
                                    <FormField
                                        type="switch"
                                        label={__('is-public-entity')}
                                        class="EditCompanyModal__natures__item"
                                        value={data.is_public_entity}
                                        onChange={handleChangeIsPublicEntity}
                                    />
                                    <FormField
                                        type="switch"
                                        label={__('is-association')}
                                        class="EditCompanyModal__natures__item"
                                        value={data.is_association}
                                        onChange={handleChangeIsAssociation}
                                    />
                                    {showUnregistered && (
                                        <FormField
                                            type="switch"
                                            label={__('is-unregistered')}
                                            class="EditCompanyModal__natures__item"
                                            value={data.is_unregistered}
                                            onChange={handleChangeUnregistered}
                                        />
                                    )}
                                </div>
                            </div>
                            {showLegalNumbers && (
                                <div class="EditCompanyModal__legal-numbers">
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
                                            class="EditCompanyModal__registration-id"
                                            autocomplete="off"
                                            value={data.registration_id}
                                            error={errors?.registration_id}
                                            required={isRegistrationIdRequired}
                                            onInput={(value: string) => {
                                                data.registration_id = value;
                                            }}
                                        />
                                    )}
                                    {showAssociationIdentifier && (
                                        <FormField
                                            label={(() => {
                                                const label: string = __(`global.association-identifier.${data.country.code}`, '');
                                                return label !== '' ? label : __('global.association-identifier.generic');
                                            })()}
                                            class="EditCompanyModal__association-identifier"
                                            autocomplete="off"
                                            value={data.association_identifier}
                                            error={errors?.association_identifier}
                                            onInput={(value: string) => {
                                                data.association_identifier = value;
                                            }}
                                        />
                                    )}
                                    {isPublicEntity && (
                                        <FormField
                                            label={__('service-code')}
                                            class="EditCompanyModal__service-code"
                                            autocomplete="off"
                                            value={data.service_code}
                                            error={errors?.service_code}
                                            onInput={(value: string) => {
                                                data.service_code = value;
                                            }}
                                        />
                                    )}
                                    {showVatRelated && (
                                        <div class={['EditCompanyModal__vat', {
                                            'EditCompanyModal__vat--exempted': isVatExempted,
                                        }]}
                                        >
                                            {!isVatExempted && (
                                                <FormField
                                                    label={(() => {
                                                        const { code } = data.country;
                                                        const label: string = __(`global.vat-number.${code}`, '');
                                                        return label !== '' ? label : __('global.vat-number.generic');
                                                    })()}
                                                    class="EditCompanyModal__vat__number"
                                                    autocomplete="off"
                                                    required={isVatNumberRequired}
                                                    value={data.vat_number}
                                                    error={errors?.vat_number}
                                                    onInput={(value: string) => {
                                                        data.vat_number = value;
                                                    }}
                                                />
                                            )}
                                            <div class="EditCompanyModal__vat__switch">
                                                <span class="EditCompanyModal__vat__switch__label">
                                                    {(
                                                        isVatExempted
                                                            ? __('is-vat-exempted.standalone')
                                                            : __('is-vat-exempted.default')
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
                                    data.phone = value;
                                }}
                            />
                        </Fieldset>
                        <Fieldset title={__('global.address')}>
                            <div class="EditCompanyModal__address">
                                {addressFields.map((lineFields: AddressFieldDefinition[], index: number) => (
                                    <div key={index} class="EditCompanyModal__address__group">
                                        {lineFields.map((field: AddressFieldDefinition) => {
                                            switch (field.field) {
                                                case AddressField.ADDRESS_LINE1: {
                                                    return (
                                                        <FormField
                                                            label={__('global.street')}
                                                            class={[
                                                                'EditCompanyModal__address__part',
                                                                'EditCompanyModal__address__part--street',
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
                                                                'EditCompanyModal__address__part',
                                                                'EditCompanyModal__address__part--additional-street',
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
                                                                'EditCompanyModal__address__part',
                                                                'EditCompanyModal__address__part--postal-code',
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
                                                                'EditCompanyModal__address__part',
                                                                'EditCompanyModal__address__part--administrative-area',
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
                                                                'EditCompanyModal__address__part',
                                                                'EditCompanyModal__address__part--locality',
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
                                        label={__('invoice-routing-identifier-customize.label')}
                                        help={(
                                            !usesCustomInvoiceIdentifier
                                                ? __('invoice-routing-identifier-customize.help')
                                                : undefined
                                        )}
                                        value={usesCustomInvoiceIdentifier}
                                        onChange={handleChangeCustomizeInvoiceIdentifier}
                                    />
                                )}
                                {(!canInferDefaultInvoiceIdentifier || usesCustomInvoiceIdentifier) && (
                                    <FormField
                                        label={__('invoice-routing-identifier.label')}
                                        help={__('invoice-routing-identifier.help')}
                                        placeholder={inferredInvoiceIdentifier ?? undefined}
                                        autocomplete="off"
                                        value={data.invoice_identifier}
                                        error={errors?.invoice_identifier}
                                        required={!canInferDefaultInvoiceIdentifier}
                                        onInput={(value: string) => {
                                            data.invoice_identifier = value;
                                        }}
                                    />
                                )}
                            </Fieldset>
                        )}
                        <Fieldset title={__('global.other-infos')}>
                            <FormField
                                label={__('global.notes')}
                                rows={4}
                                type="textarea"
                                value={data.note}
                                error={errors?.note}
                                onInput={(value: string) => {
                                    data.note = value;
                                }}
                            />
                        </Fieldset>
                    </form>
                </div>
                <footer class="EditCompanyModal__footer">
                    <Button icon="save" type="primary" onClick={handleSave} loading={isSaving}>
                        {isSaving ? __('global.saving') : __('global.save')}
                    </Button>
                    <Button onClick={handleClose}>
                        {__('global.cancel')}
                    </Button>
                </footer>
            </div>
        );
    },
});

export default EditCompanyModal;
