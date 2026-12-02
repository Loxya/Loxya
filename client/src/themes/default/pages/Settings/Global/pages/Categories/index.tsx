import './index.scss';
import { defineComponent } from 'vue';
import { confirm } from '@/utils/alert';
import apiCategories from '@/stores/api/categories';
import EditCategory from '@/themes/default/modals/EditCategory';
import CriticalError from '@/themes/default/components/CriticalError';
import Loading from '@/themes/default/components/Loading';
import Button from '@/themes/default/components/Button';
import EmptyMessage from '@/themes/default/components/EmptyMessage';
import Item from './components/Item';
import SubPage from '../../components/SubPage';

import type { CategoryDetails } from '@/stores/api/categories';

type Data = {
    hasCriticalError: boolean,
    isFetching: boolean,
    isFetched: boolean,
    categories: CategoryDetails[],
};

/** Page des paramètres des catégories de matériel. */
const CategoriesGlobalSettings = defineComponent({
    name: 'CategoriesGlobalSettings',
    data: (): Data => ({
        hasCriticalError: false,
        isFetching: false,
        isFetched: false,
        categories: [],
    }),
    mounted() {
        this.fetchData();
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        async handleClickNewCategory() {
            const newCategory = await this.$modal.show(EditCategory);
            if (newCategory === undefined) {
                return;
            }

            const { __ } = this;
            this.$toasted.success(__('saved'));

            this.fetchData();
        },

        async handleEditCategory(id: CategoryDetails['id']) {
            const category = this.categories.find((_category) => _category.id === id);
            if (category === undefined) {
                return;
            }

            const updatedCategory = await this.$modal.show(EditCategory, { category });
            if (updatedCategory === undefined) {
                return;
            }

            const { __ } = this;
            this.$toasted.success(__('saved'));

            this.fetchData();
        },

        async handleDeleteCategory(id: CategoryDetails['id']) {
            const { __ } = this;
            const isConfirmed = await confirm({
                type: 'danger',
                text: __('confirm-permanently-delete'),
                action: __(`global.yes-permanently-delete`),
            });
            if (!isConfirmed) {
                return;
            }

            try {
                await apiCategories.remove(id);
                this.fetchData();
                this.$toasted.success(__('deleted'));
                this.$store.dispatch('categories/refresh');
            } catch {
                this.$toasted.error(__('global.errors.unexpected-while-deleting'));
            }
        },

        handleSubCategoryChange() {
            this.fetchData();
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        async fetchData() {
            if (this.isFetching) {
                return;
            }

            try {
                this.isFetching = true;
                this.categories = await apiCategories.all();
            } catch {
                this.hasCriticalError = true;
            } finally {
                this.isFetching = false;
                this.isFetched = true;
            }
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `page.settings.categories.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },
    },
    render() {
        const {
            __,
            hasCriticalError,
            isFetched,
            categories,
            handleClickNewCategory,
            handleEditCategory,
            handleDeleteCategory,
            handleSubCategoryChange,
        } = this;

        if (hasCriticalError || !isFetched) {
            return (
                <SubPage
                    class="CategoriesGlobalSettings"
                    title={__('title')}
                    help={__('help')}
                    centered
                >
                    {hasCriticalError ? <CriticalError /> : <Loading />}
                </SubPage>
            );
        }

        // - Actions de la page.
        const actions = [
            <Button
                type="primary"
                icon="plus"
                class="CategoriesGlobalSettings__create"
                onClick={handleClickNewCategory}
                collapsible
            >
                {__('new-category')}
            </Button>,
        ];

        if (categories.length === 0) {
            return (
                <SubPage
                    class="CategoriesGlobalSettings"
                    title={__('title')}
                    help={__('help')}
                    actions={actions}
                    centered
                >
                    <EmptyMessage
                        message={__('no-category-yet')}
                        action={{
                            type: 'primary',
                            icon: 'plus',
                            label: __('create-a-first-category'),
                            onClick: handleClickNewCategory,
                        }}
                    />
                </SubPage>
            );
        }

        return (
            <SubPage
                class="CategoriesGlobalSettings"
                title={__('title')}
                help={__('help')}
                actions={actions}
            >
                <ul class="CategoriesGlobalSettings__list">
                    {categories.map((category: CategoryDetails) => (
                        <Item
                            key={category.id}
                            class="CategoriesGlobalSettings__item"
                            category={category}
                            onEditCategory={handleEditCategory}
                            onDeleteCategory={handleDeleteCategory}
                            onSubCategoryChange={handleSubCategoryChange}
                        />
                    ))}
                </ul>
            </SubPage>
        );
    },
});

export default CategoriesGlobalSettings;
