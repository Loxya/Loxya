import './index.scss';
import { Step } from '..';
import Draggable from 'vuedraggable';
import isEqual from 'lodash/isEqual';
import config from '@/globals/config';
import { defineComponent } from 'vue';
import apiEvents from '@/stores/api/events';
import Button from '@/themes/default/components/Button';
import IconMessage from '@/themes/default/components/IconMessage';
import SelectedItem from './SelectedItem';
import Directory from './Directory';

import type { PropType } from 'vue';
import type { EventDetails } from '@/stores/api/events';
import type { Beneficiary } from '@/stores/api/beneficiaries';

type Props = {
    /** L'événement en cours d'édition. */
    event: EventDetails,
};

type Data = {
    values: Beneficiary[],
    showDirectory: boolean,
    forceShowDirectory: boolean,
};

/** Étape 2 de l'edition d'un événement : Sélection des bénéficiaires. */
const EventEditStepBeneficiaries = defineComponent({
    name: 'EventEditStepBeneficiaries',
    props: {
        event: {
            type: Object as PropType<Props['event']>,
            required: true,
        },
    },
    emits: [
        'loading',
        'stopLoading',
        'goToStep',
        'updateEvent',
        'dataChange', // eslint-disable-line vue/no-unused-emit-declarations
        'dataReset', // eslint-disable-line vue/no-unused-emit-declarations
    ],
    data(): Data {
        const { event: { beneficiaries } } = this;

        return {
            values: [...beneficiaries],
            showDirectory: beneficiaries.length === 0,
            forceShowDirectory: false,
        };
    },
    computed: {
        isBillingEnabled(): boolean {
            return this.event.is_billable;
        },

        isTechniciansEnabled(): boolean {
            return config.features.technicians;
        },

        selectedIds(): Array<Beneficiary['id']> {
            return this.values.map((beneficiary: Beneficiary) => beneficiary.id);
        },

        isReOrderable(): boolean {
            return this.values.length > 1;
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleOpenDirectory() {
            this.showDirectory = true;
            this.forceShowDirectory = true;
        },

        handleSelect(beneficiary: Beneficiary) {
            if (this.selectedIds.includes(beneficiary.id)) {
                return;
            }

            this.values.push(beneficiary);

            if (!this.forceShowDirectory) {
                this.showDirectory = false;
            }

            this.notifyChange();
        },

        handleRemove(id: Beneficiary['id']) {
            this.values = this.values.filter((value: Beneficiary) => value.id !== id);

            // - Plus aucun bénéficiaire : On ré-ouvre l'annuaire.
            if (this.values.length === 0) {
                this.showDirectory = true;
            }

            this.notifyChange();
        },

        handleReorder(values: Beneficiary[]) {
            this.values = values;
            this.notifyChange();
        },

        handleSubmit(e: SubmitEvent) {
            e.preventDefault();

            this.saveAndGoToStep((
                this.isTechniciansEnabled
                    ? Step.TECHNICIANS
                    : Step.MATERIALS
            ));
        },

        handlePrevClick(e: MouseEvent) {
            e.preventDefault();

            this.saveAndGoToStep(Step.INFORMATIONS);
        },

        handleNextClick(e: MouseEvent) {
            e.preventDefault();

            this.saveAndGoToStep((
                this.isTechniciansEnabled
                    ? Step.TECHNICIANS
                    : Step.MATERIALS
            ));
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        notifyChange() {
            const savedList = this.event.beneficiaries.map(
                (beneficiary: Beneficiary) => beneficiary.id,
            );

            // - La comparaison est sensible à l'ordre : le premier bénéficiaire est
            //   le bénéficiaire principal, un ré-ordonnancement est donc un changement.
            const hasDifferences = !isEqual(this.selectedIds, savedList);
            this.$emit(hasDifferences ? 'dataChange' : 'dataReset');
        },

        async saveAndGoToStep(nextStep: Step) {
            this.$emit('loading');

            const { id } = this.event;

            try {
                const data = await apiEvents.update(id, {
                    beneficiaries: this.selectedIds,
                });
                this.$emit('updateEvent', data);
                this.$emit('goToStep', nextStep);
            } catch {
                const { __ } = this;
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            } finally {
                this.$emit('stopLoading');
            }
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            if (!key.startsWith('global.')) {
                if (!key.startsWith('page.')) {
                    key = `page.steps.beneficiaries.${key}`;
                }
                key = key.replace(/^page\./, 'page.event-edit.');
            } else {
                key = key.replace(/^global\./, '');
            }
            return this.$t(key, params, count);
        },
    },
    render() {
        const {
            __,
            values,
            selectedIds,
            isBillingEnabled,
            isReOrderable,
            showDirectory,
            forceShowDirectory,
            handleSubmit,
            handlePrevClick,
            handleNextClick,
            handleOpenDirectory,
            handleSelect,
            handleRemove,
            handleReorder,
        } = this;

        const renderSelected = (): JSX.Node => {
            if (values.length === 0) {
                return (
                    <p class="EventEditStepBeneficiaries__selected__empty">
                        {__('no-beneficiary-selected')}
                    </p>
                );
            }

            return (
                <Draggable
                    tag="ul"
                    value={values}
                    animation={150}
                    handle=".EventEditStepBeneficiariesSelectedItem__drag-handle"
                    class="EventEditStepBeneficiaries__selected__list"
                    onInput={handleReorder}
                >
                    {values.map((beneficiary: Beneficiary, index: number) => (
                        <li key={beneficiary.id} class="EventEditStepBeneficiaries__item">
                            <SelectedItem
                                beneficiary={beneficiary}
                                draggable={isReOrderable}
                                isMain={index === 0 && isReOrderable}
                                onRemove={() => {
                                    handleRemove(beneficiary.id);
                                }}
                            />
                        </li>
                    ))}
                </Draggable>
            );
        };

        const renderDirectory = (): JSX.Node => {
            if (!showDirectory && !forceShowDirectory) {
                return (
                    <div class="EventEditStepBeneficiaries__add-more">
                        <Button icon="plus" type="secondary" onClick={handleOpenDirectory}>
                            {__('add-other-beneficiaries')}
                        </Button>
                    </div>
                );
            }

            return (
                <section class="EventEditStepBeneficiaries__section EventEditStepBeneficiaries__directory">
                    <div class="EventEditStepBeneficiaries__section__header">
                        <h3 class="EventEditStepBeneficiaries__section__header__title">
                            {__('directory')}
                        </h3>
                    </div>
                    <Directory
                        excludeIds={selectedIds}
                        onSelect={handleSelect}
                    />
                </section>
            );
        };

        return (
            <form class="EventEditStepBeneficiaries" method="POST" onSubmit={handleSubmit}>
                <div class="EventEditStepBeneficiaries__wrapper">
                    <div class="EventEditStepBeneficiaries__content">
                        <header class="EventEditStepBeneficiaries__header">
                            <h1 class="EventEditStepBeneficiaries__header__title">
                                {__('title')}
                            </h1>
                            {isBillingEnabled && (
                                <p class="EventEditStepBeneficiaries__header__help">
                                    <IconMessage
                                        name="info-circle"
                                        message={__('billing-help')}
                                    />
                                </p>
                            )}
                        </header>
                        <div class="EventEditStepBeneficiaries__manager">
                            <section class="EventEditStepBeneficiaries__section EventEditStepBeneficiaries__selected">
                                <div class="EventEditStepBeneficiaries__section__header">
                                    <h3 class="EventEditStepBeneficiaries__section__header__title">
                                        {__('selected-beneficiaries')}
                                    </h3>
                                    {isReOrderable && (
                                        <p class="EventEditStepBeneficiaries__section__header__hint">
                                            {__('reorder-hint')}
                                        </p>
                                    )}
                                </div>
                                {renderSelected()}
                            </section>
                            {renderDirectory()}
                        </div>
                    </div>
                </div>
                <section class="EventEditStepBeneficiaries__actions">
                    <Button
                        htmlType="submit"
                        type="default"
                        icon={{ name: 'arrow-left', position: 'before' }}
                        onClick={handlePrevClick}
                    >
                        {__('page.save-and-go-to-prev-step')}
                    </Button>
                    <Button
                        htmlType="submit"
                        type="primary"
                        icon={{ name: 'arrow-right', position: 'after' }}
                        onClick={handleNextClick}
                    >
                        {__('page.save-and-go-to-next-step')}
                    </Button>
                </section>
            </form>
        );
    },
});

export default EventEditStepBeneficiaries;
