import './index.scss';
import { RequestError, HttpCode } from '@/globals/requester';
import config, { BillingMode } from '@/globals/config';
import parseInteger from '@/utils/parseInteger';
import isTruthy from '@/utils/isTruthy';
import { defineComponent } from 'vue';
import CriticalError, { ErrorType } from '@/themes/default/components/CriticalError';
import apiEvents from '@/stores/api/events';
import { Group } from '@/stores/api/groups';
import Page from '@/themes/default/components/Page';
import Loading from '@/themes/default/components/Loading';
import Stepper from '@/themes/default/components/Stepper';
import MiniSummary from './components/MiniSummary';
import STEPS_COMPONENTS, { Step } from './steps';

import type { RawComponent } from 'vue';
import type { EventDetails } from '@/stores/api/events';
import type { Step as StepData } from '@/themes/default/components/Stepper';

type Data = (
    & {
        id: EventDetails['id'] | null,
        currentStep: Step,
        isLoading: boolean,
        isDirty: boolean,
        criticalError: ErrorType | null,
        stepError: unknown | null,
    }
    & (
        | { isFetched: false, event: null }
        | { isFetched: true, event: EventDetails }
    )
);

/** Page d'édition d'un événement. */
const EventEdit = defineComponent({
    name: 'EventEdit',
    data(): Data {
        return {
            id: parseInteger(this.$route.params.id),
            currentStep: Step.INFORMATIONS,
            isDirty: false,
            isLoading: false,
            isFetched: false,
            event: null,
            stepError: null,
            criticalError: null,
        };
    },
    computed: {
        isNew(): boolean {
            return this.id === null;
        },

        isBillable(): boolean | undefined {
            if (!this.isFetched) {
                return undefined;
            }

            return this.event !== null
                ? this.event.is_billable
                : config.billingMode !== BillingMode.NONE;
        },

        hasBillingStep(): boolean {
            return (
                !!this.isBillable &&
                !this.$store.getters['auth/is'](Group.SCHEDULING)
            );
        },

        isTechniciansEnabled(): boolean {
            return config.features.technicians;
        },

        pageTitle(): string {
            const { $t: __, isNew, isFetched, event } = this;

            if (isNew) {
                return __('page.event-edit.title-create');
            }

            return isFetched
                ? __('page.event-edit.title', { title: event.title })
                : __('page.event-edit.title-simple');
        },

        steps(): Array<StepData<Step>> {
            const { $t: __, event, hasBillingStep, isTechniciansEnabled } = this;
            const isPersisted = event !== null;

            return [
                {
                    id: Step.INFORMATIONS,
                    name: __('page.event-edit.steps.informations.title'),
                    filled: true,
                },
                {
                    id: Step.BENEFICIARIES,
                    name: __('page.event-edit.steps.beneficiaries.title'),
                    reachable: isPersisted,
                    filled: (event?.beneficiaries ?? []).length > 0,
                },
                isTechniciansEnabled && {
                    id: Step.TECHNICIANS,
                    name: __('page.event-edit.steps.technicians.title'),
                    reachable: isPersisted,
                    filled: (event?.technicians ?? []).length > 0,
                },
                {
                    id: Step.MATERIALS,
                    name: __('page.event-edit.steps.materials.title'),
                    reachable: isPersisted,
                    filled: (event?.materials ?? []).length > 0,
                },
                hasBillingStep && {
                    id: Step.BILLING,
                    name: __('page.event-edit.steps.billing.title'),
                    reachable: isPersisted,
                    filled: (
                        (event?.materials ?? []).length > 0 ||
                        ((event as EventDetails<true> | undefined)?.extras ?? []).length > 0
                    ),
                },
                {
                    id: Step.SUMMARY,
                    name: __('page.event-edit.steps.summary.title'),
                    reachable: isPersisted,
                    filled: (
                        (event?.beneficiaries ?? []).length > 0 &&
                        (event?.materials ?? []).length > 0
                    ),
                },
            ].filter(isTruthy);
        },
    },
    mounted() {
        this.fetchData();

        // - Global listeners.
        document.addEventListener('keydown', this.handleKeydown);
    },
    beforeDestroy() {
        document.removeEventListener('keydown', this.handleKeydown);
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleUpdateEvent(event: EventDetails) {
            this.isLoading = false;
            this.event = event;
            this.isDirty = false;

            // - Si l'événement était "nouveau" et qu'il a été persisté, on met
            //   à jour l'URL avec l'identifiant de l'événement tout juste créé.
            //
            // NOTE: On utilise directement l'API History plutôt que `$router.replace()`
            //       car cela changerait la `key` du `<router-view>` et provoquerait un
            //       remontage du composant, et donc de son état actuel.
            if (this.isNew) {
                this.id = event.id;
                const { href } = this.$router.resolve({
                    name: 'edit-event',
                    params: { id: event.id.toString() },
                });
                window.history.replaceState(window.history.state, '', href);
            }
        },

        handleStepDataChange() {
            this.isDirty = true;
        },

        handleStepDataReset() {
            this.isDirty = false;
        },

        handleOpenStep(step: Step) {
            this.currentStep = step;
            this.isDirty = false;
        },

        handleKeydown(e: KeyboardEvent) {
            const { key, altKey, ctrlKey } = e;

            switch (key) {
                case 'ArrowUp':
                case 'ArrowLeft': {
                    if (!altKey || !ctrlKey) {
                        return;
                    }

                    e.preventDefault();
                    const prevReachableStep = ((): StepData<Step> | null => {
                        const { steps, currentStep } = this;

                        let index = steps.findIndex((step: StepData) => step.id === currentStep);
                        if (index === -1) {
                            return null;
                        }

                        // eslint-disable-next-line no-plusplus
                        while (--index >= 0) {
                            if (steps[index].reachable ?? true) {
                                return steps[index];
                            }
                        }

                        return null;
                    })();
                    if (prevReachableStep !== null) {
                        this.currentStep = prevReachableStep.id;
                        this.isDirty = false;
                    }

                    break;
                }
                case 'ArrowDown':
                case 'ArrowRight': {
                    if (!altKey || !ctrlKey) {
                        return;
                    }

                    e.preventDefault();

                    const nextReachableStep = ((): StepData<Step> | null => {
                        const { steps, currentStep } = this;

                        let index = steps.findIndex((step: StepData) => step.id === currentStep);
                        if (index === -1) {
                            return null;
                        }

                        // eslint-disable-next-line no-plusplus
                        while (++index < steps.length) {
                            if (steps[index].reachable ?? true) {
                                return steps[index];
                            }
                        }

                        return null;
                    })();
                    if (nextReachableStep !== null) {
                        this.currentStep = nextReachableStep.id;
                        this.isDirty = false;
                    }
                    break;
                }
                // - No default.
            }
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        async fetchData() {
            if (this.isNew) {
                this.isFetched = true;
                return;
            }

            const { $t: __, id } = this;
            this.isLoading = true;

            try {
                const event = await apiEvents.one(id!);

                if (!event.is_editable) {
                    this.$toasted.error(__('page.event-edit.cannot-be-modified'));
                    this.$router.replace({ name: 'schedule' });
                    return;
                }

                this.event = event;
                this.isDirty = false;
                this.isFetched = true;
            } catch (error) {
                if (error instanceof RequestError && error.httpCode === HttpCode.NotFound) {
                    this.criticalError = ErrorType.NOT_FOUND;
                    return;
                }

                // eslint-disable-next-line no-console
                console.error(`Error occurred while retrieving event #${this.id!} data`, error);
                this.criticalError = ErrorType.UNKNOWN;
            } finally {
                this.isLoading = false;
            }
        },
    },
    render() {
        const {
            pageTitle,
            event,
            steps,
            currentStep,
            isDirty,
            isFetched,
            isLoading,
            criticalError,
            handleOpenStep,
            handleUpdateEvent,
            handleStepDataReset,
            handleStepDataChange,
        } = this;

        if (criticalError || !isFetched) {
            return (
                <Page name="event-edit" title={pageTitle} centered>
                    {criticalError ? <CriticalError type={criticalError} /> : <Loading />}
                </Page>
            );
        }

        const renderStep = (): JSX.Element | null => {
            if (!isFetched) {
                return null;
            }

            const StepComponent: RawComponent | undefined = STEPS_COMPONENTS.get(currentStep);
            return StepComponent === undefined ? null : (
                <StepComponent
                    event={event}
                    onDataChange={handleStepDataChange}
                    onDataReset={handleStepDataReset}
                    onLoading={() => { this.isLoading = true; }}
                    onStopLoading={() => { this.isLoading = false; }}
                    onUpdateEvent={handleUpdateEvent}
                    onGoToStep={handleOpenStep}
                />
            );
        };

        return (
            <Page name="event-edit" title={pageTitle}>
                <div class="EventEdit">
                    <div class="EventEdit__sidebar">
                        <Stepper
                            steps={steps}
                            currentStepId={currentStep}
                            onOpenStep={handleOpenStep}
                        />
                        <MiniSummary
                            event={event}
                            isDirty={isDirty}
                        />
                        {isLoading && <Loading />}
                    </div>
                    <div class="EventEdit__body">
                        {renderStep()}
                    </div>
                </div>
            </Page>
        );
    },
});

export default EventEdit;
