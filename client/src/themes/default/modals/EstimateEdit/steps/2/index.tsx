import './index.scss';
import { Step } from '..';
import Day from '@/utils/day';
import config from '@/globals/config';
import { defineComponent, inject } from 'vue';
import FormField from '@/themes/default/components/FormField';
import Button from '@/themes/default/components/Button';
import Alert from '@/themes/default/components/Alert';
import { GoToStepKey } from '../../_constants';

import type { EditData } from '../../_types';
import type { Injected, PropType, Raw } from 'vue';
import type { Options as SelectOptions } from '@/themes/default/components/Select';

type Props = {
    /** Les données éditées du devis. */
    data: EditData,

    /** Les éventuelles erreurs de validation. */
    errors?: Record<string, any> | null,

    /** S'agit-il d'un nouveau devis ? */
    isNew: boolean,

    /** La sauvegarde est-elle en cours ? */
    isSaving: boolean,

    /**
     * Fonction appelée lorsqu'un ou plusieurs champs édités changent.
     *
     * @param data - Les données éditées mises à jour.
     */
    onChange?(data: EditData): void,

    /** Fonction appelée quand l'utilisateur soumet le formulaire. */
    onSubmit?(): void,

    /**
     * Fonction appelée quand l'utilisateur
     * demande à annuler l'opération.
     */
    onCancel?(): void,
};

type InstanceProperties = {
    goToStep: Injected<typeof GoToStepKey>,
};

/** Étape 2 de l'édition d'un devis : Autres informations. */
const EstimateEditStepOtherInformations = defineComponent({
    name: 'EstimateEditStepOtherInformations',
    props: {
        data: {
            type: Object as PropType<Props['data']>,
            required: true,
        },
        errors: {
            type: Object as PropType<Props['errors']>,
            default: null,
        },
        isNew: {
            type: Boolean as PropType<Props['isNew']>,
            required: true,
        },
        isSaving: {
            type: Boolean as PropType<Props['isSaving']>,
            required: true,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onChange: {
            type: Function as PropType<Props['onChange']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onSubmit: {
            type: Function as PropType<Props['onSubmit']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onCancel: {
            type: Function as PropType<Props['onCancel']>,
            default: undefined,
        },
    },
    emits: ['change', 'submit', 'cancel'],
    setup: (): InstanceProperties => ({
        goToStep: inject(GoToStepKey)!,
    }),
    computed: {
        langOptions(): SelectOptions<'fr' | 'en'> {
            const { __ } = this;
            return [
                { label: __('fields.lang.options.fr'), value: 'fr' },
                { label: __('fields.lang.options.en'), value: 'en' },
            ];
        },

        isDueDatePast(): boolean {
            const { isNew, data: { due_date: dueDate } } = this;
            return !isNew && (dueDate?.isBefore(Day.today()) ?? false);
        },
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleChange(changes: Partial<EditData>) {
            this.$emit('change', { ...this.data, ...changes });
        },

        handlePrevClick() {
            this.goToStep(Step.BUYER_AND_LINES);
        },

        handleSubmit(e: SubmitEvent) {
            e.preventDefault();

            this.$emit('submit');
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
                    key = `modal.steps.other-informations.${key}`;
                }
                key = key.replace(/^modal\./, 'modal.estimate-edit.');
            } else {
                key = key.replace(/^global\./, '');
            }
            return this.$t(key, params, count);
        },
    },
    render() {
        const { validityDays } = config.estimates;
        const {
            __,
            data,
            langOptions,
            errors,
            isNew,
            isSaving,
            isDueDatePast,
            handleChange,
            handlePrevClick,
            handleCancelClick,
            handleSubmit,
        } = this;

        return (
            <form class="EstimateEditStepOtherInformations" onSubmit={handleSubmit}>
                <div class="EstimateEditStepOtherInformations__body">
                    {isDueDatePast && (
                        <Alert type="warning" class="EstimateEditStepOtherInformations__alert">
                            {__('warnings.obsolete-due-date')}
                        </Alert>
                    )}
                    <div class="EstimateEditStepOtherInformations__group">
                        <FormField
                            type="select"
                            label={__('fields.lang.label')}
                            class="EstimateEditStepOtherInformations__group__field"
                            value={data.lang}
                            options={langOptions}
                            error={errors?.lang}
                            placeholder={false}
                            onChange={(value: string) => {
                                handleChange({ lang: value });
                            }}
                            required
                        />
                        <FormField
                            type="date"
                            label={__('fields.due-date.label')}
                            class="EstimateEditStepOtherInformations__group__field"
                            value={data.due_date}
                            placeholder={__('fields.due-date.placeholder', { days: validityDays })}
                            minDate="now"
                            error={errors?.due_date}
                            onInput={(value: Raw<Day> | null) => {
                                handleChange({ due_date: value });
                            }}
                            clearable
                        />
                    </div>
                    <FormField
                        type="textarea"
                        label={__('fields.special-mentions')}
                        value={data.special_mentions}
                        error={errors?.special_mentions}
                        rows={3}
                        onInput={(value: string) => {
                            handleChange({ special_mentions: value });
                        }}
                    />
                </div>
                <div class="EstimateEditStepOtherInformations__actions">
                    <Button
                        icon={{ name: 'arrow-left', position: 'before' }}
                        onClick={handlePrevClick}
                    >
                        {__('modal.actions.prev-step')}
                    </Button>
                    <div class="EstimateEditStepOtherInformations__actions__main">
                        <Button onClick={handleCancelClick}>
                            {__('global.cancel')}
                        </Button>
                        <Button icon="save" type="primary" htmlType="submit" loading={isSaving}>
                            {isSaving ? __('global.saving') : __(isNew ? 'action.create' : 'action.update')}
                        </Button>
                    </div>
                </div>
            </form>
        );
    },
});

export default EstimateEditStepOtherInformations;
