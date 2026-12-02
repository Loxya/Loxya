import './index.scss';
import { defineComponent } from 'vue';
import apiSubcategories from '@/stores/api/subcategories';
import { confirm } from '@/utils/alert';
import Button from '@/themes/default/components/Button';
import EditSubCategory from '@/themes/default/modals/EditSubCategory';
import Dropdown from '@/themes/default/components/Dropdown';

import type { PropType } from 'vue';
import type { CategoryDetails } from '@/stores/api/categories';
import type { SubCategory } from '@/stores/api/subcategories';

type Props = {
    /** La catégorie dans laquelle on souhaite ajouter les approbateurs. */
    category: CategoryDetails,

    /**
     * Fonction appelée lorsque l'utilisateur demande à modifier la catégorie.
     *
     * @param id - Identifiant de la catégorie.
     */
    onEditCategory?(id: CategoryDetails['id']): void,

    /**
     * Fonction appelée lorsque l'utilisateur demande à supprimer la catégorie.
     *
     * @param id - Identifiant de la catégorie supprimée.
     */
    onDeleteCategory?(id: CategoryDetails['id']): void,

    /**
     * Fonction appelée lorsqu'une sous-catégorie de la catégorie
     * a été modifiée.
     */
    onSubCategoryChange?(): void,
};

type Data = {
    isSaving: boolean,
};

/** Une catégorie affichée dans la liste des catégories. */
const CategoriesGlobalSettingsItem = defineComponent({
    name: 'CategoriesGlobalSettingsItem',
    props: {
        category: {
            type: Object as PropType<Props['category']>,
            required: true,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onEditCategory: {
            type: Function as PropType<Props['onEditCategory']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onDeleteCategory: {
            type: Function as PropType<Props['onDeleteCategory']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onSubCategoryChange: {
            type: Function as PropType<Props['onSubCategoryChange']>,
            default: undefined,
        },
    },
    emits: [
        'editCategory',
        'deleteCategory',
        'subCategoryChange',
    ],
    data: (): Data => ({
        isSaving: false,
    }),
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleEditCategory() {
            const { id } = this.category;
            this.$emit('editCategory', id);
        },

        handleRemoveCategory() {
            const { id } = this.category;
            this.$emit('deleteCategory', id);
        },

        async handleCreateSubCategory() {
            const { $t: __, category } = this;

            const newSubCategory = await this.$modal.show(EditSubCategory, { parent: category });
            if (newSubCategory === undefined) {
                return;
            }

            this.$emit('subCategoryChange');
            this.$toasted.success(__('page.settings.categories.subcategory-saved'));
        },

        async handleEditSubCategory(id: SubCategory['id']) {
            const { $t: __, category } = this;
            const subCategory = category.sub_categories.find((_subCategory: SubCategory) => _subCategory.id === id);
            if (subCategory === undefined) {
                return;
            }

            const updatedSubCategory = await this.$modal.show(EditSubCategory, { subCategory });
            if (updatedSubCategory === undefined) {
                return;
            }

            this.$emit('subCategoryChange');
            this.$toasted.success(__('page.settings.categories.subcategory-saved'));
        },

        async handleRemoveSubCategory(id: CategoryDetails['id']) {
            const { $t: __, isSaving } = this;
            if (isSaving) {
                return;
            }

            const isConfirmed = await confirm({
                type: 'danger',
                text: __('page.settings.categories.confirm-permanently-delete-subcategory'),
                action: __('yes-permanently-delete'),
            });
            if (!isConfirmed) {
                return;
            }

            this.isSaving = true;
            try {
                await apiSubcategories.remove(id);
                this.$emit('subCategoryChange');
                this.$toasted.success(__('page.settings.categories.subcategory-deleted'));
                this.$store.dispatch('categories/refresh');
            } catch {
                this.$toasted.error(__('errors.unexpected-while-deleting'));
            } finally {
                this.isSaving = false;
            }
        },

    },
    render() {
        const { id, name, sub_categories: subCategories } = this.category;
        const {
            $t: __,
            handleEditCategory,
            handleRemoveCategory,
            handleCreateSubCategory,
            handleEditSubCategory,
            handleRemoveSubCategory,
        } = this;

        return (
            <li class="CategoriesGlobalSettingsItem">
                <div class="CategoriesGlobalSettingsItem__category">
                    <div class="CategoriesGlobalSettingsItem__category__name">
                        {name}
                    </div>
                    <div class="CategoriesGlobalSettingsItem__category__actions">
                        <Button
                            type="add"
                            icon="folder-plus"
                            onClick={handleCreateSubCategory}
                            tooltip={__('page.settings.categories.add-a-subcategory')}
                        />
                        <Dropdown>
                            <Button
                                icon="list"
                                to={{
                                    name: 'materials',
                                    query: { category: id.toString() },
                                }}
                            >
                                {__('page.settings.categories.display-materials-list')}
                            </Button>
                            <Button
                                icon="edit"
                                type="default"
                                onClick={() => { handleEditCategory(); }}
                            >
                                {__('page.settings.categories.modify')}
                            </Button>
                            <Button
                                type="delete"
                                onClick={() => { handleRemoveCategory(); }}
                            >
                                {__('page.settings.categories.delete')}
                            </Button>
                        </Dropdown>
                    </div>
                </div>
                <ul class="CategoriesGlobalSettingsItem__subcategories">
                    {subCategories.map(({ id: subCategoryId, name: subCategoryName }: SubCategory) => (
                        <li key={subCategoryId} class="CategoriesGlobalSettingsItem__subcategory">
                            <div class="CategoriesGlobalSettingsItem__subcategory__name">
                                {subCategoryName}
                            </div>
                            <div class="CategoriesGlobalSettingsItem__subcategory__actions">
                                <Dropdown>
                                    <Button
                                        to={{
                                            name: 'materials',
                                            query: {
                                                category: id.toString(),
                                                subCategory: subCategoryId.toString(),
                                            },
                                        }}
                                        icon="list"
                                    >
                                        {__('page.settings.categories.display-materials-list')}
                                    </Button>
                                    <Button
                                        type="primary"
                                        icon="edit"
                                        onClick={() => {
                                            handleEditSubCategory(subCategoryId);
                                        }}
                                    >
                                        {__('page.settings.categories.modify-subcategory')}
                                    </Button>
                                    <Button
                                        type="delete"
                                        onClick={() => { handleRemoveSubCategory(subCategoryId); }}
                                    >
                                        {__('page.settings.categories.delete-subcategory')}
                                    </Button>
                                </Dropdown>
                            </div>
                        </li>
                    ))}
                </ul>
            </li>
        );
    },
});

export default CategoriesGlobalSettingsItem;
