import './index.scss';
import { RequestError } from '@/globals/requester';
import { defineComponent } from 'vue';
import { ApiErrorCode } from '@/stores/api/@codes';
import apiCategories from '@/stores/api/categories';
import FormField from '@/themes/default/components/FormField';
import { VerticalFormKey } from '@/themes/default/components/@constants';
import Button from '@/themes/default/components/Button';

import type { ComponentRef, PropType } from 'vue';
import type { CategoryDetails, CategoryEdit } from '@/stores/api/categories';

type Props = {
    /**
     * La catégorie à modifier.
     * Si non fournie, on considérera que c'est un ajout.
     */
    category?: CategoryDetails,

    /**
     * Fonction appelée lorsque la modale est fermée.
     *
     * @param updatedCategory - La catégorie sauvegardée si la modification a été menée à son terme.
     */
    onClose?(updatedCategory?: CategoryDetails): void,
};

type Data = {
    name: CategoryEdit['name'],
    isSaving: boolean,
    validationErrors: Record<string, string> | null,
};

/** Modale permettant de créer ou modifier une catégorie. */
const EditCategory = defineComponent({
    name: 'EditCategory',
    provide: {
        [VerticalFormKey as symbol]: true,
    },
    modal: {
        width: 600,
        dismissible: false,
    },
    props: {
        category: {
            type: Object as PropType<Props['category']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onClose: {
            type: Function as PropType<Props['onClose']>,
            default: undefined,
        },
    },
    emits: ['saved', 'close'],
    data(): Data {
        return {
            name: this.category?.name ?? '',
            isSaving: false,
            validationErrors: null,
        };
    },
    computed: {
        isNew(): boolean {
            return this.category === undefined;
        },

        title(): string {
            const { __, isNew } = this;

            return isNew
                ? __('title-create')
                : __('title-edit');
        },
    },
    mounted() {
        if (this.isNew) {
            this.$nextTick(() => {
                const $inputName = this.$refs.inputName as ComponentRef<typeof FormField>;
                $inputName?.focus();
            });
        }
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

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
            const { __, category, name } = this;

            try {
                const updatedCategory = category === undefined
                    ? await apiCategories.create({ name })
                    : await apiCategories.update(category.id, { name });

                this.$store.dispatch('categories/refresh');

                this.$emit('saved');
                this.$emit('close', updatedCategory);
            } catch (error) {
                this.isSaving = false;

                if (error instanceof RequestError && error.code === ApiErrorCode.VALIDATION_FAILED) {
                    this.validationErrors = { ...error.details };
                    return;
                }

                // eslint-disable-next-line no-console
                console.error(`Error occurred while saving the category`, error);
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            }
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `modal.edit-category.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },
    },
    render() {
        const {
            __,
            title,
            isSaving,
            validationErrors,
            handleSubmit,
            handleSave,
            handleClose,
        } = this;

        return (
            <div class="EditCategory">
                <header class="EditCategory__header">
                    <h2 class="EditCategory__header__title">{title}</h2>
                    <Button
                        type="close"
                        class="EditCategory__header__close-button"
                        onClick={handleClose}
                    />
                </header>
                <div class="EditCategory__body">
                    <form class="EditCategory__form" onSubmit={handleSubmit}>
                        <FormField
                            type="text"
                            ref="inputName"
                            label={__('category-name')}
                            class="EditCategory__form__input-name"
                            value={this.name}
                            error={validationErrors?.name}
                            onInput={(value: string) => {
                                this.name = value;
                            }}
                            required
                        />
                    </form>
                </div>
                <div class="EditCategory__footer">
                    <Button type="primary" onClick={handleSave} loading={isSaving}>
                        {isSaving ? __('global.saving') : __('global.save')}
                    </Button>
                    <Button onClick={handleClose}>
                        {__('global.cancel')}
                    </Button>
                </div>
            </div>
        );
    },
});

export default EditCategory;
