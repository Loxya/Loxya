import './index.scss';
import { Step } from '..';
import config from '@/globals/config';
import { defineComponent, inject } from 'vue';
import { EstimateResync } from '@/stores/api/estimates';
import { GoToStepKey } from '../../_constants';
import BillingEditor from '@/themes/default/components/BillingEditor';
import FormField from '@/themes/default/components/FormField';
import SwitchToggle from '@/themes/default/components/SwitchToggle';
import Button from '@/themes/default/components/Button';
import BuyerSelect from './BuyerSelect';

import type { EditData } from '../../_types';
import type { Injected, PropType } from 'vue';
import type { BuyerSource } from '@/utils/invoicing';
import type { Beneficiary } from '@/stores/api/beneficiaries';
import type { ExtraBillingData } from '@/stores/api/bookings';
import type { EstimateDetails, EstimateMaterial } from '@/stores/api/estimates';
import type { BillingData, BillingContext } from '@/themes/default/components/BillingEditor';

type Props = {
    /** Les données éditées du devis. */
    data: EditData,

    /** Le devis en cours de modification, le cas échéant. */
    estimate?: EstimateDetails,

    /** Les lignes figées (matériel du booking lié) du devis. */
    materials: EstimateMaterial[],

    /** Les lignes du devis telles qu'elles sont actuellement enregistrées. */
    savedLines: ExtraBillingData[],

    /** Les éventuelles erreurs de validation. */
    errors?: Record<string, any> | null,

    /** La resynchronisation est-elle imposée (= l'acheteur a été changé) ? */
    isResyncForced: boolean,

    /** Les lignes éditées peuvent-elles être reportées dans le booking lié ? */
    canSyncBookingExtras: boolean,

    /**
     * Fonction appelée lorsqu'un ou plusieurs champs édités changent.
     *
     * @param data - Les données éditées mises à jour.
     */
    onChange?(data: EditData): void,

    /**
     * Fonction appelée lorsque l'utilisateur demande
     * à changer le mode de resynchronisation du devis.
     *
     * @param resync - Le mode de resynchronisation demandé.
     */
    onResyncChange?(resync: EstimateResync): void,

    /**
     * Fonction appelée quand l'utilisateur
     * demande à annuler l'opération.
     */
    onCancel?(): void,
};

type InstanceProperties = {
    goToStep: Injected<typeof GoToStepKey>,
};

/** Étape 1 de l'édition d'un devis : Acheteur et lignes. */
const EstimateEditStepBuyerAndLines = defineComponent({
    name: 'EstimateEditStepBuyerAndLines',
    props: {
        data: {
            type: Object as PropType<Props['data']>,
            required: true,
        },
        estimate: {
            type: Object as PropType<Props['estimate']>,
            default: undefined,
        },
        materials: {
            type: Array as PropType<Props['materials']>,
            required: true,
        },
        savedLines: {
            type: Array as PropType<Props['savedLines']>,
            required: true,
        },
        errors: {
            type: Object as PropType<Props['errors']>,
            default: null,
        },
        isResyncForced: {
            type: Boolean as PropType<Props['isResyncForced']>,
            required: true,
        },
        canSyncBookingExtras: {
            type: Boolean as PropType<Props['canSyncBookingExtras']>,
            required: true,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onChange: {
            type: Function as PropType<Props['onChange']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onResyncChange: {
            type: Function as PropType<Props['onResyncChange']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onCancel: {
            type: Function as PropType<Props['onCancel']>,
            default: undefined,
        },
    },
    emits: ['change', 'resyncChange', 'cancel'],
    setup: (): InstanceProperties => ({
        goToStep: inject(GoToStepKey)!,
    }),
    computed: {
        isBookingLinked(): boolean {
            if (this.estimate === undefined) {
                return false;
            }
            return !this.estimate.is_standalone;
        },

        isBillingEmpty(): boolean {
            return (
                this.data.lines.length === 0 &&
                this.materials.every((line: EstimateMaterial) => (
                    line.is_hidden_on_bill &&
                    line.unit_price.isZero() &&
                    line.total_without_taxes.isZero()
                ))
            );
        },

        isFilled(): boolean {
            return this.data.buyer !== null && !this.isBillingEmpty;
        },

        isResyncable(): boolean {
            return this.estimate?.is_resyncable ?? false;
        },

        isOutdated(): boolean {
            if (!this.isResyncable) {
                return false;
            }
            return this.estimate?.is_outdated ?? false;
        },

        isResyncEnabled(): boolean {
            return (
                this.isResyncForced ||
                this.data.resync !== EstimateResync.NONE
            );
        },

        isContentResynced(): boolean {
            // - Seul un devis qui n'est plus à jour voit son
            //   contenu remplacé par celui du booking.
            return (
                this.isOutdated &&
                this.isBookingLinked &&
                this.data.resync !== EstimateResync.NONE
            );
        },

        buyer(): BuyerSource | null {
            const { estimate, data, isResyncEnabled } = this;
            if (estimate === undefined || isResyncEnabled) {
                return data.buyer;
            }

            // - Sans resynchronisation, un devis conserve
            //   l'acheteur tel qu'il y a été figé.
            return estimate.buyer['@frozen'];
        },

        billingContext(): BillingContext {
            const { buyer } = this;

            return {
                buyer,
                entity: 'standalone',
                currency: config.currency,
                lines: this.data.lines,
                saved_lines: this.savedLines,
                materials: this.materials,
                global_discount_rate: this.data.global_discount_rate,
            };
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleBuyerChange(buyer: Beneficiary | null) {
            // - L'acheteur d'un devis lié à un booking est celui du booking.
            if (this.isBookingLinked) {
                return;
            }

            // - Lorsque l'acheteur a une langue par défaut, on aligne la langue
            //   du devis dessus. Sinon, on conserve la langue courante.
            const lang = buyer?.language ?? this.data.lang;
            this.$emit('change', { ...this.data, buyer, lang });
        },

        handleRestoreBuyerClick() {
            const { estimate, isBookingLinked } = this;
            if (estimate === undefined || isBookingLinked) {
                return;
            }

            this.$emit('change', {
                ...this.data,
                buyer: estimate.buyer,
                lang: estimate.lang,
            });
        },

        handleBillingChange(billingData: BillingData) {
            this.$emit('change', {
                ...this.data,
                lines: billingData.extras,
                global_discount_rate: billingData.global_discount_rate,
            });
        },

        handleResyncChange(enabled: boolean) {
            const { estimate, isResyncable, isResyncForced } = this;
            if (estimate === undefined || isResyncForced) {
                return;
            }

            if (enabled && !isResyncable) {
                return;
            }

            this.$emit('resyncChange', enabled ? EstimateResync.SIMPLE : EstimateResync.NONE);
        },

        handleSyncBookingExtrasChange(enabled: boolean) {
            if (!this.canSyncBookingExtras) {
                return;
            }

            // - Un devis déjà à jour n'a pas d'autre resynchronisation à conserver.
            const disabledMode = this.isOutdated ? EstimateResync.SIMPLE : EstimateResync.NONE;
            this.$emit('resyncChange', enabled ? EstimateResync.FULL : disabledMode);
        },

        handleNextClick() {
            if (!this.isFilled) {
                return;
            }
            this.goToStep(Step.OTHER_INFORMATIONS);
        },

        handleCancelClick() {
            this.$emit('cancel');
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            if (!key.startsWith('global.')) {
                if (!key.startsWith('modal.')) {
                    key = `modal.steps.buyer-and-lines.${key}`;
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
            data,
            estimate,
            buyer,
            materials,
            billingContext,
            errors,
            isFilled,
            isBookingLinked,
            isOutdated,
            isResyncEnabled,
            isResyncForced,
            isContentResynced,
            canSyncBookingExtras,
            handleNextClick,
            handleCancelClick,
            handleBuyerChange,
            handleResyncChange,
            handleBillingChange,
            handleRestoreBuyerClick,
            handleSyncBookingExtrasChange,
        } = this;

        return (
            <div class="EstimateEditStepBuyerAndLines">
                <div class="EstimateEditStepBuyerAndLines__body">
                    {(estimate !== undefined && isOutdated && !isResyncForced) && (
                        <div class="EstimateEditStepBuyerAndLines__resync">
                            <div class="EstimateEditStepBuyerAndLines__resync__text">
                                <span class="EstimateEditStepBuyerAndLines__resync__label">
                                    {__('fields.resync.label')}
                                </span>
                                <p class="EstimateEditStepBuyerAndLines__resync__help">
                                    {(
                                        estimate.booking !== null
                                            ? __(`fields.resync.help.${estimate.booking.entity}`)
                                            : __('fields.resync.help.standalone')
                                    )}
                                </p>
                            </div>
                            <SwitchToggle
                                class="EstimateEditStepBuyerAndLines__resync__input"
                                value={isResyncEnabled}
                                onChange={handleResyncChange}
                            />
                        </div>
                    )}
                    <FormField
                        type="custom"
                        class="EstimateEditStepBuyerAndLines__buyer"
                        label={__('fields.buyer.label')}
                        error={errors?.buyer_id}
                        required
                    >
                        <div class="EstimateEditStepBuyerAndLines__buyer__field">
                            <BuyerSelect
                                class="EstimateEditStepBuyerAndLines__buyer__select"
                                value={buyer}
                                readonly={isBookingLinked}
                                onChange={handleBuyerChange}
                            />
                            {(estimate !== undefined && !isBookingLinked && buyer === null) && (
                                <Button
                                    icon="undo"
                                    class="EstimateEditStepBuyerAndLines__buyer__restore"
                                    onClick={handleRestoreBuyerClick}
                                >
                                    {__('fields.buyer.restore')}
                                </Button>
                            )}
                        </div>
                    </FormField>
                    <div class="EstimateEditStepBuyerAndLines__lines">
                        {materials.length === 0 && (
                            <div class="EstimateEditStepBuyerAndLines__lines__title">
                                {__('fields.lines.label')}
                            </div>
                        )}
                        <div class="EstimateEditStepBuyerAndLines__lines__body">
                            <BillingEditor
                                key={isContentResynced ? 'resynced' : 'saved'}
                                context={billingContext}
                                errors={errors ?? undefined}
                                onChange={handleBillingChange}
                                scopedSlots={!canSyncBookingExtras ? undefined : {
                                    beforeExtras: () => (
                                        <div class="EstimateEditStepBuyerAndLines__sync-booking">
                                            <div class="EstimateEditStepBuyerAndLines__sync-booking__text">
                                                <span class="EstimateEditStepBuyerAndLines__sync-booking__label">
                                                    {__(`fields.sync-booking-extras.label.${estimate!.booking!.entity}`)}
                                                </span>
                                                <p class="EstimateEditStepBuyerAndLines__sync-booking__help">
                                                    {__('fields.sync-booking-extras.help')}
                                                </p>
                                            </div>
                                            <SwitchToggle
                                                class="EstimateEditStepBuyerAndLines__sync-booking__input"
                                                value={data.resync === EstimateResync.FULL}
                                                onChange={handleSyncBookingExtrasChange}
                                            />
                                        </div>
                                    ),
                                }}
                                compact
                            />
                        </div>
                    </div>
                </div>
                <div class="EstimateEditStepBuyerAndLines__actions">
                    <Button onClick={handleCancelClick}>
                        {__('global.cancel')}
                    </Button>
                    <Button
                        type="primary"
                        icon={{ name: 'arrow-right', position: 'after' }}
                        disabled={!isFilled}
                        onClick={handleNextClick}
                    >
                        {__('modal.actions.next-step')}
                    </Button>
                </div>
            </div>
        );
    },
});

export default EstimateEditStepBuyerAndLines;
