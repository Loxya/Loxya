import './index.scss';
import { defineComponent } from 'vue';
import Icon from '@/themes/default/components/Icon';
import Link from '@/themes/default/components/Link';

import type { PropType } from 'vue';

type Props = {
    /**
     * Le nom de l'icône à afficher à gauche de l'encart.
     *
     * Pour une liste exhaustive des codes, voir: https://fontawesome.com/v5.15/icons?m=free
     */
    icon?: string,

    /**
     * L'URL cible (externe) du lien « En savoir plus ».
     *
     * Si non définie, aucun lien n'est affiché.
     */
    url?: string,
};

/** Un encart promotionnel. */
const Ad = defineComponent({
    name: 'Ad',
    props: {
        icon: {
            type: String as PropType<Props['icon']>,
            default: undefined,
        },
        url: {
            type: String as PropType<Props['url']>,
            default: undefined,
        },
    },
    methods: {
        handleClick() {
            if (this.url === undefined) {
                return;
            }
            window.open(this.url, '_blank', 'noopener,noreferrer');
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `components.Ad.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },
    },
    render() {
        const { __, icon, url, handleClick } = this;
        const children = this.$slots.default;

        const classNames = ['Ad', {
            'Ad--clickable': url !== undefined,
        }];

        return (
            <aside class={classNames} onClick={handleClick}>
                {icon !== undefined && (
                    <Icon name={icon} class="Ad__icon" />
                )}
                <div class="Ad__body">
                    <p class="Ad__text">{children}</p>
                    {url !== undefined && (
                        <Link icon="external-link-alt" class="Ad__link">
                            {__('learn-more')}
                        </Link>
                    )}
                </div>
            </aside>
        );
    },
});

export default Ad;
