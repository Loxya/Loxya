import './index.scss';
import invariant from 'invariant';
import { defineComponent } from 'vue';
import { RequestError } from '@/globals/requester';
import { ApiErrorCode } from '@/stores/api/@codes';
import apiSubcategories from '@/stores/api/subcategories';
import FormField from '@/themes/default/components/FormField';
import { VerticalFormKey } from '@/themes/default/components/@constants';
import Button from '@/themes/default/components/Button';

import type { ComponentRef, PropType } from 'vue';
import type { CategoryDetails } from '@/stores/api/categories';
import type { SubCategory, SubCategoryCreate } from '@/stores/api/subcategories';

type Props = {
    /**
     * La catégorie parente de la sous-catégorie.
     *
     * Note : Requise uniquement à la création.
     */
    parent?: CategoryDetails,

    /**
     * La sous-catégorie à modifier.
     * Si non fournie, on considérera que c'est un ajout.
     */
    subCategory?: SubCategory,

    /**
     * Fonction appelée lorsque la modale est fermée.
     *
     * @param updatedSubCategory - La sous-catégorie sauvegardée si la modification a été menée à son terme.
     */
    onClose?(updatedSubCategory?: SubCategory): void,
};

type Data = {
    name: SubCategoryCreate['name'],
    isSaving: boolean,
    validationErrors: Record<string, string> | null,
};

/** Modale permettant de créer ou modifier une sous-catégorie. */
const EditSubCategory = defineComponent({
    name: 'EditSubCategory',
    provide: {
        [VerticalFormKey as symbol]: true,
    },
    modal: {
        width: 600,
        dismissible: false,
    },
    props: {
        parent: {
            type: Object as PropType<Props['parent']>,
            default: undefined,
        },
        subCategory: {
            type: Object as PropType<Props['subCategory']>,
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
            name: this.subCategory?.name ?? '',
            isSaving: false,
            validationErrors: null,
        };
    },
    computed: {
        isNew(): boolean {
            return this.subCategory === undefined;
        },

        title(): string {
            const { __, isNew, parent } = this;

            return isNew
                ? __('title-create', { categoryName: parent!.name })
                : __('title-edit');
        },
    },
    created() {
        invariant(
            !this.isNew || this.parent !== undefined,
            'A parent category is required to create a subcategory.',
        );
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
            const { __, parent, subCategory, name } = this;

            try {
                const updatedSubCategory = subCategory === undefined
                    ? await apiSubcategories.create({ name, category_id: parent!.id })
                    : await apiSubcategories.update(subCategory.id, { name });

                this.$store.dispatch('categories/refresh');

                this.$emit('saved');
                this.$emit('close', updatedSubCategory);
            } catch (error) {
                this.isSaving = false;

                if (error instanceof RequestError && error.code === ApiErrorCode.VALIDATION_FAILED) {
                    this.validationErrors = { ...error.details };
                    return;
                }

                // eslint-disable-next-line no-console
                console.error(`Error occurred while saving the subcategory`, error);
                this.$toasted.error(__('global.errors.unexpected-while-saving'));
            }
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `modal.edit-subcategory.${key}`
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
            <div class="EditSubCategory">
                <header class="EditSubCategory__header">
                    <h2 class="EditSubCategory__header__title">{title}</h2>
                    <Button
                        type="close"
                        class="EditSubCategory__header__close-button"
                        onClick={handleClose}
                    />
                </header>
                <div class="EditSubCategory__body">
                    <form class="EditSubCategory__form" onSubmit={handleSubmit}>
                        <FormField
                            type="text"
                            ref="inputName"
                            label={__('subcategory-name')}
                            class="EditSubCategory__form__input-name"
                            value={this.name}
                            error={validationErrors?.name}
                            onInput={(value: string) => {
                                this.name = value;
                            }}
                            required
                        />
                    </form>
                </div>
                <div class="EditSubCategory__footer">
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

export default EditSubCategory;
