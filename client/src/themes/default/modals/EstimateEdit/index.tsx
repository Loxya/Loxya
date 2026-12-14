import './index.scss';
import Decimal from '@/utils/decimal';
import { confirm } from '@/utils/alert';
import { GoToStepKey } from './_constants';
import { getSavedBilling } from './_utils';
import { VerticalFormKey } from '@/themes/default/components/@constants';
import { defineComponent, markRaw } from 'vue';
import { RequestError } from '@/globals/requester';
import { ApiErrorCode } from '@/stores/api/@codes';
import { getDefaultLang } from '@/globals/lang';
import Button from '@/themes/default/components/Button';
import apiEstimates, { EstimateResync } from '@/stores/api/estimates';
import Stepper, { StepperOrientation } from '@/themes/default/components/Stepper';
import { getEmbeddedBilling, hasBillingChanged } from '@/themes/default/components/BillingEditor';
import STEPS_COMPONENTS, { Step } from './steps';

import type { PropType } from 'vue';
import type { EditData } from './_types';
import type { Settings } from '@/stores/api/settings';
import type { Beneficiary } from '@/stores/api/beneficiaries';
import type { Booking, BookingMaterial, ExtraBillingData } from '@/stores/api/bookings';
import type { Step as StepData } from '@/themes/default/components/Stepper';
import type {
    EstimateEdit,
    EstimateMaterial,
    EstimateCreate,
    EstimateDetails,
} from '@/stores/api/estimates';

type Props = {
    /**
     * Le devis à modifier.
     * Si non fourni, un nouveau devis "from scratch" sera créé.
     */
    estimate?: EstimateDetails,

    /**
     * Fonction appelée à la fermeture de la modale.
     *
     * @param estimate - Le devis créé ou modifié si l'édition a été menée à son terme.
     */
    onClose?(estimate?: EstimateDetails): void,
};

type Data = {
    currentStep: Step,
    data: EditData,
    isSaving: boolean,
    validationErrors: Record<string, any> | null,
};

/** Modale d'édition d'un devis "from scratch". */
const EstimateEditModal = defineComponent({
    name: 'EstimateEditModal',
    modal: {
        width: 940,
        dismissible: false,
    },
    provide(this: any) {
        return {
            [VerticalFormKey as symbol]: true,
            [GoToStepKey as symbol]: (step: Step) => {
                this.currentStep = step;
            },
        };
    },
    props: {
        estimate: {
            type: Object as PropType<Props['estimate']>,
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
        const { estimate } = this;
        const settings = this.$store.state.settings as Settings;

        const data: EditData = (() => {
            if (estimate !== undefined) {
                const savedBilling = getSavedBilling(estimate);
                return {
                    buyer: estimate.buyer,
                    due_date: estimate.due_date,
                    special_mentions: estimate.special_mentions,
                    lang: estimate.lang,
                    lines: savedBilling.extras,
                    global_discount_rate: savedBilling.global_discount_rate,
                    resync: EstimateResync.NONE,
                };
            }

            return {
                buyer: null,
                due_date: null,
                special_mentions: settings.estimates?.specialMentions ?? null,
                lang: getDefaultLang(),
                lines: [],
                global_discount_rate: markRaw(Decimal.zero()),
                resync: EstimateResync.NONE,
            };
        })();

        return {
            data,
            currentStep: Step.BUYER_AND_LINES,
            isSaving: false,
            validationErrors: null,
        };
    },
    computed: {
        isNew(): boolean {
            return this.estimate === undefined;
        },

        isStandalone(): boolean {
            return this.estimate?.is_standalone ?? true;
        },

        booking(): Booking<true> | null {
            const { estimate, data } = this;
            if (estimate === undefined || data.resync === EstimateResync.NONE) {
                return null;
            }

            // - Un devis déjà à jour conserve son contenu,
            //   identique à celui du booking.
            if (!estimate.is_outdated) {
                return null;
            }

            const { booking } = estimate;
            return booking !== null && booking.is_billable ? booking : null;
        },

        savedLines(): ExtraBillingData[] {
            const { estimate, booking } = this;
            if (booking !== null) {
                return getEmbeddedBilling(booking).extras;
            }
            return estimate !== undefined ? getSavedBilling(estimate).extras : [];
        },

        materials(): EstimateMaterial[] {
            const { estimate, booking } = this;
            if (booking === null) {
                return estimate?.materials ?? [];
            }

            return booking.materials.map((
                (material: BookingMaterial<true>): EstimateMaterial => ({
                    name: material.name,
                    reference: material.reference,
                    description: material.material.description,
                    quantity: material.quantity,
                    unit_price: material.unit_price,
                    degressive_rate: material.degressive_rate,
                    unit_price_period: material.unit_price_period,
                    total_without_discount: material.total_without_discount,
                    discount_rate: material.discount_rate,
                    total_discount: material.total_discount,
                    total_without_taxes: material.total_without_taxes,
                    tax_regime: material.tax_regime,
                    tax_exemption_code: material.tax_exemption_code,
                    tax_id: material.tax_id,
                    taxes: material.taxes,
                    unit_replacement_price: material.unit_replacement_price,
                    total_replacement_price: material.total_replacement_price,
                    is_hidden_on_bill: !!material.material.is_hidden_on_bill,
                })
            ));
        },

        isResyncForced(): boolean {
            const { estimate, data } = this;
            if (estimate === undefined || !estimate.is_standalone) {
                return false;
            }

            // - Changer d'acheteur revient forcément à
            //   reprendre ses données actuelles.
            return data.buyer?.id !== estimate.buyer.id;
        },

        canSyncBookingExtras(): boolean {
            const { estimate, data } = this;
            if (estimate === undefined) {
                return false;
            }

            // - Sans resynchronisation, seul un devis à jour peut reporter ses lignes.
            const isResyncEnabled = data.resync !== EstimateResync.NONE;
            if (!isResyncEnabled && (!estimate.is_resyncable || estimate.is_outdated)) {
                return false;
            }

            const { booking } = estimate;
            return (
                booking !== null &&
                booking.is_billable && booking.is_editable
            );
        },

        hasBookingExtrasChanged(): boolean {
            const { data, savedLines } = this;

            const { global_discount_rate: globalDiscountRate } = data;
            return hasBillingChanged(
                { materials: [], extras: savedLines, global_discount_rate: globalDiscountRate },
                { materials: [], extras: data.lines, global_discount_rate: globalDiscountRate },
            );
        },

        isBuyerAndLinesFilled(): boolean {
            if (this.data.buyer === null) {
                return false;
            }

            return (
                this.data.lines.length > 0 ||
                this.materials.some((line: EstimateMaterial) => (
                    !line.is_hidden_on_bill ||
                    !line.unit_price.isZero() ||
                    !line.total_without_taxes.isZero()
                ))
            );
        },

        steps(): Array<StepData<Step>> {
            const { __, isBuyerAndLinesFilled, currentStep } = this;

            return [
                {
                    id: Step.BUYER_AND_LINES,
                    name: __('steps.buyer-and-lines.title'),
                    filled: isBuyerAndLinesFilled,
                    reachable: true,
                },
                {
                    id: Step.OTHER_INFORMATIONS,
                    name: __('steps.other-informations.title'),
                    filled: false,
                    reachable: (
                        isBuyerAndLinesFilled ||
                        currentStep === Step.OTHER_INFORMATIONS
                    ),
                },
            ];
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleChange(data: EditData) {
            this.data = data;
        },

        handleOpenStep(step: Step) {
            this.currentStep = step;
        },

        handleSubmit() {
            this.save();
        },

        handleClose() {
            this.$emit('close', undefined);
        },

        async handleResyncChange(resync: EstimateResync) {
            const { __, data, estimate, isStandalone, canSyncBookingExtras } = this;
            if (estimate === undefined || resync === data.resync) {
                return;
            }

            // - Simple changement de mode d'une resynchronisation déjà active
            //   => Il n'y a rien à faire de plus qu'enregistrer le switch.
            const enabled = resync !== EstimateResync.NONE;
            if (enabled && data.resync !== EstimateResync.NONE) {
                if (resync === EstimateResync.FULL && !canSyncBookingExtras) {
                    return;
                }
                this.data = { ...this.data, resync };
                return;
            }

            // - Sans booking lié ou si le devis est déjà à jour, il n'y a aucun contenu
            //   à remplacer => Il n'y a rien à faire de plus qu'enregistrer le mode.
            if (isStandalone || !estimate.is_outdated) {
                if (resync === EstimateResync.FULL && !canSyncBookingExtras) {
                    return;
                }
                this.data = { ...this.data, resync };
                return;
            }

            const { booking } = estimate;
            if (booking === null) {
                return;
            }

            // - Les lignes ne peuvent être reportées que dans un booking modifiable.
            if (resync === EstimateResync.FULL && !booking.is_editable) {
                if (data.resync !== EstimateResync.NONE) {
                    return;
                }
                resync = EstimateResync.SIMPLE;
            }

            const isConfirmed = await confirm({
                type: 'warning',
                text: (
                    enabled
                        ? __(`resync.confirm.enable.${booking.entity}`)
                        : __('resync.confirm.disable')
                ),
                action: __('resync.confirm.action'),
            });
            if (!isConfirmed) {
                return;
            }

            // - Le contenu étant remplacé, les erreurs de
            //   validation qui le concernaient sont caduques.
            this.validationErrors = null;

            if (!enabled || !booking.is_billable) {
                const savedBilling = getSavedBilling(estimate);
                this.data = {
                    ...this.data,
                    buyer: estimate.buyer,
                    lang: estimate.lang,
                    lines: savedBilling.extras,
                    global_discount_rate: savedBilling.global_discount_rate,
                    resync: EstimateResync.NONE,
                };
                return;
            }

            const { extras, global_discount_rate: globalDiscountRate } = getEmbeddedBilling(booking);
            const buyer: Beneficiary | null = [...booking.beneficiaries].shift() ?? null;

            this.data = {
                ...this.data,
                buyer,
                lang: buyer?.language ?? this.data.lang,
                lines: extras,
                global_discount_rate: globalDiscountRate,
                resync,
            };
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        async save() {
            const {
                __,
                data,
                estimate,
                isNew,
                isStandalone,
                canSyncBookingExtras,
                hasBookingExtrasChanged,
            } = this;

            if (this.isSaving || !this.isBuyerAndLinesFilled) {
                return;
            }
            this.isSaving = true;

            const payload: EstimateEdit = {
                lang: data.lang,
                due_date: data.due_date,
                lines: data.lines,
                global_discount_rate: data.global_discount_rate,
                special_mentions: data.special_mentions,
                ...(isStandalone && { buyer_id: data.buyer!.id }),
            };

            const doRequest = (): Promise<EstimateDetails> => {
                if (estimate === undefined) {
                    return apiEstimates.create(payload as EstimateCreate);
                }

                // - Les lignes ne sont reportées dans le booking que si elles en diffèrent encore
                //   (un devis déjà à jour n'a alors plus aucune resynchronisation à faire).
                const shouldSyncBookingExtras = canSyncBookingExtras && hasBookingExtrasChanged;
                const resync = data.resync === EstimateResync.FULL && !shouldSyncBookingExtras
                    ? (estimate.is_outdated ? EstimateResync.SIMPLE : EstimateResync.NONE)
                    : data.resync;

                return apiEstimates.update(estimate.id, payload, resync);
            };

            try {
                const savedEstimate = await doRequest();

                this.validationErrors = null;
                this.$toasted.success(__(isNew ? 'saved.create' : 'saved.update'));
                this.$emit('close', savedEstimate);
            } catch (error) {
                this.isSaving = false;

                if (error instanceof RequestError && error.code === ApiErrorCode.VALIDATION_FAILED) {
                    this.validationErrors = { ...error.details };

                    // - On renvoie l'utilisateur sur l'étape contenant les champs
                    //   en erreur pour qu'il puisse les corriger.
                    const hasFirstStepError = ['buyer_id', 'lines', 'global_discount_rate'].some(
                        (field: string) => this.validationErrors?.[field] !== undefined,
                    );
                    this.currentStep = (
                        hasFirstStepError
                            ? Step.BUYER_AND_LINES
                            : Step.OTHER_INFORMATIONS
                    );
                    return;
                }

                // eslint-disable-next-line no-console
                console.error(`Error occurred while saving the estimate`, error);
                this.$toasted.error(__(
                    isNew
                        ? 'global.errors.unexpected-while-creating'
                        : 'global.errors.unexpected-while-saving',
                ));
            }
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `modal.estimate-edit.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },
    },
    render() {
        const {
            __,
            data,
            steps,
            estimate,
            materials,
            savedLines,
            currentStep,
            validationErrors,
            isNew,
            isSaving,
            isResyncForced,
            canSyncBookingExtras,
            handleChange,
            handleOpenStep,
            handleSubmit,
            handleClose,
            handleResyncChange,
        } = this;

        const renderStep = (): JSX.Element | null => {
            const StepComponent = STEPS_COMPONENTS.get(currentStep)!;
            return (
                <StepComponent
                    data={data}
                    estimate={estimate}
                    materials={materials}
                    savedLines={savedLines}
                    errors={validationErrors}
                    isNew={isNew}
                    isSaving={isSaving}
                    isResyncForced={isResyncForced}
                    canSyncBookingExtras={canSyncBookingExtras}
                    onChange={handleChange}
                    onResyncChange={handleResyncChange}
                    onSubmit={handleSubmit}
                    onCancel={handleClose}
                />
            );
        };

        return (
            <div class="EstimateEditModal">
                <header class="EstimateEditModal__header">
                    <h2 class="EstimateEditModal__header__title">
                        {__(isNew ? 'title.create' : 'title.update')}
                    </h2>
                    <Button
                        type="close"
                        class="EstimateEditModal__header__close-button"
                        onClick={handleClose}
                    />
                </header>
                <div class="EstimateEditModal__stepper">
                    <Stepper
                        steps={steps}
                        currentStepId={currentStep}
                        orientation={StepperOrientation.HORIZONTAL}
                        onOpenStep={handleOpenStep}
                    />
                </div>
                <div class="EstimateEditModal__body">
                    {renderStep()}
                </div>
            </div>
        );
    },
});

export default EstimateEditModal;
