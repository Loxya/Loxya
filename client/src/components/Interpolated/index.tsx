import Fragment from '../Fragment';
import { defineComponent } from 'vue';

import type { PropType } from 'vue';

export type TagFunction = (content: string) => JSX.Node;

// @see https://regex101.com/r/jdpDxQ/1
const PLACEHOLDER_REGEX = /<(?<tag>[\w-]+)(?:\s*\/>|>(?<content>.*?)<\/\k<tag>>)/gs;

type Props = {
    /** La chaîne contenant les balises à remplacer. */
    text: string,

    /**
     * Dictionnaire des remplacements. La clé correspond au nom de balise
     * (ex. `'terms'` pour la balise `<terms>`).
     *
     * La valeur est soit une fonction qui transforme le contenu
     * de la balise, soit directement le nœud à insérer.
     */
    placeholders: Record<string, TagFunction | JSX.Node>,
};

/**
 * Interpole dynamiquement du contenu dans une chaîne de texte.
 *
 * Pour chaque balise trouvée dans `text`, utilise la fonction correspondante
 * dans `placeholders` pour générer un composant avec le contenu associé.
 *
 * Les balises auto-fermantes (`<tag />`) sont également prises en charge. Pour
 * ces simples points d'insertion, la valeur associée dans `placeholders` peut
 * être directement le nœud à insérer, plutôt qu'une fonction.
 *
 * @example
 * ```tsx
 * <Interpolated
 *     text="Cliquez sur <link>ce lien</link> pour voir notre site."
 *     placeholders={{ link: (text: string) => <a href="https://loxya.com">{text}</a> }}
 * />
 * ```
 */
const Interpolated = defineComponent({
    name: 'Interpolated',
    props: {
        text: {
            type: String as PropType<Props['text']>,
            required: true,
        },
        placeholders: {
            type: Object as PropType<Props['placeholders']>,
            required: true,
        },
    },
    computed: {
        parsed(): JSX.Node[] {
            const { text, placeholders } = this;

            const output: JSX.Node[] = [];

            const cursor: number = [...text.matchAll(PLACEHOLDER_REGEX)].reduce(
                (_cursor: number, { 0: full, index, groups }: RegExpExecArray) => {
                    const { tag, content = '' } = groups!;

                    // - Texte avant la balise.
                    if (index > _cursor) {
                        output.push(this.text.slice(_cursor, index));
                    }

                    const renderer = placeholders[tag];
                    if (renderer !== undefined) {
                        output.push((
                            typeof renderer === 'function'
                                ? renderer(content)
                                : renderer
                        ));
                    } else {
                        if (process.env.NODE_ENV === 'development') {
                            // eslint-disable-next-line no-console
                            console.warn(`<Interpolated>: No renderer for tag: <${tag}>.`);
                        }
                        output.push(content);
                    }

                    return index + full.length;
                },
                0,
            );

            // - Texte après la dernière balise.
            if (cursor < this.text.length) {
                output.push(this.text.slice(cursor));
            }

            return output;
        },
    },
    render() {
        return <Fragment>{this.parsed}</Fragment>;
    },
});

export default Interpolated;
