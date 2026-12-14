import './index.scss';
import { defineComponent } from 'vue';

import type { PropType } from 'vue';
import type { Park } from '@/stores/api/parks';
import type { MaterialWithAvailability as Material } from '@/stores/api/materials';

type Props = {
    /** Le matériel pour lequel on veut afficher les quantités. */
    material: Material,

    /** L'éventuel filtre par parc courant, ou `null`. */
    parkFilter?: Park['id'] | null,
};

// @vue/component
const MaterialsQuantities = defineComponent({
    name: 'MaterialsQuantities',
    props: {
        material: {
            type: Object as PropType<Required<Props>['material']>,
            required: true,
        },
        parkFilter: {
            type: Number as PropType<Required<Props>['parkFilter']>,
            default: null,
        },
    },
    computed: {
        effectiveParkFilter(): Park['id'] | null {
            return this.parkFilter;
        },

        stockQuantity(): number {
            const { material } = this;
            return material.stock_quantity;
        },

        availableQuantity(): number {
            const { material, effectiveParkFilter } = this;
            if (effectiveParkFilter === null) {
                return typeof material.available_quantity !== 'number'
                    ? material.available_quantity.scoped
                    : material.available_quantity;
            }

            const parkQuantities = material.parks_quantity.find(
                ({ id }) => id === effectiveParkFilter,
            );
            return parkQuantities?.available ?? 0;
        },

        uncertainQuantity(): number {
            const { material, effectiveParkFilter } = this;
            if (effectiveParkFilter === null) {
                return material.uncertain_quantity;
            }

            const parkQuantities = material.parks_quantity.find(
                ({ id }) => id === effectiveParkFilter,
            );
            return parkQuantities?.uncertain ?? 0;
        },

        pessimisticQuantity(): number {
            return this.availableQuantity - this.uncertainQuantity;
        },

        hasUncertainty(): boolean {
            return this.uncertainQuantity > 0;
        },

        hasUnavailabilities(): boolean {
            const { stockQuantity, pessimisticQuantity } = this;
            return pessimisticQuantity < stockQuantity;
        },
    },
    render() {
        const {
            stockQuantity,
            hasUncertainty,
            availableQuantity,
            pessimisticQuantity,
            hasUnavailabilities,
        } = this;

        const classNames = ['MaterialsQuantities', {
            'MaterialsQuantities--with-unavailabilities': hasUnavailabilities,
            'MaterialsQuantities--exhausted': availableQuantity === 0,
        }];

        return (
            <div class={classNames}>
                {(() => {
                    if (!hasUncertainty) {
                        return (
                            <span class="MaterialsQuantities__available">
                                {availableQuantity}
                            </span>
                        );
                    }

                    return (
                        <span
                            class={[
                                'MaterialsQuantities__available',
                                'MaterialsQuantities__available--uncertain',
                            ]}
                        >
                            {pessimisticQuantity}-{availableQuantity}
                        </span>
                    );
                })()}
                &nbsp;/&nbsp;
                <span class="MaterialsQuantities__stock">
                    {stockQuantity}
                </span>
            </div>
        );
    },
});

export default MaterialsQuantities;
