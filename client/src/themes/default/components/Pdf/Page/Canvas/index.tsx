import { defineComponent, markRaw } from 'vue';
import { getMaxCanvasPixels } from '@/globals/terminal';

import type { PropType, Raw } from 'vue';
import type { PDFPage, PDFRenderTask } from '@/utils/pdf';

type Props = {
    /** L'instance de la page à afficher. */
    page: Raw<PDFPage>,

    /** L'échelle souhaitée à appliquer à la page lors du rendu. */
    scale?: number,

    /**
     * Une largeur arbitraire optionnelle à appliquer au canvas.
     *
     * Si elle est spécifiée et différente de la taille "logique" pour l'échelle donnée,
     * le rendu sera "étiré" ou "contracté" (= qualité inférieure).
     *
     * Cela peut être utile pour patienter pendant la transition vers une meilleure
     * résolution qui est en cours de rendu, par exemple.
     */
    width?: number,

    /**
     * Une hauteur arbitraire optionnelle a appliquer au canvas.
     *
     * Voir {@link Props#width} pour plus de details a ce sujet (fonctionnement similaire).
     */
    height?: number,
};

type Data = {
    renderingTask: Raw<PDFRenderTask> | null,
    hasCriticalError: boolean,
};

/** Une page d'un PDF. */
const PdfPageCanvas = defineComponent({
    name: 'PdfPageCanvas',
    props: {
        page: {
            type: Object as PropType<Props['page']>,
            required: true,
        },
        scale: {
            type: Number as PropType<Required<Props>['scale']>,
            default: 1,
        },
        width: {
            type: Number as PropType<Props['width']>,
            default: undefined,
        },
        height: {
            type: Number as PropType<Props['height']>,
            default: undefined,
        },
    },
    data: (): Data => ({
        renderingTask: null,
        hasCriticalError: false,
    }),
    computed: {
        maxCanvasPixels(): number {
            return getMaxCanvasPixels();
        },
    },
    watch: {
        page() {
            this.doRender();
        },
        scale() {
            this.doRender();
        },
        hasCriticalError(hasCriticalError: boolean) {
            if (hasCriticalError) {
                throw new Error('Critical error occurred.');
            }
        },
    },
    mounted() {
        this.doRender();
    },
    beforeDestroy() {
        this.cancelRender();
    },
    methods: {
        async doRender() {
            const { page, scale, maxCanvasPixels } = this;
            const $canvas = this.$el as HTMLCanvasElement;

            this.cancelRender();

            let task: PDFRenderTask | null = null;
            try {
                const base = page.getViewport({ scale: 1 });
                const devicePixelRatio = window.devicePixelRatio || 1;

                // - Bride l'aire et chaque côté du canvas réel pour éviter l'erreur
                //   « Canvas area exceeds the maximum limit » (ou un rendu corrompu).
                // @see https://pqina.nl/blog/canvas-area-exceeds-the-maximum-limit/
                const maxSide = Math.sqrt(maxCanvasPixels);
                const maxTotalScale = Math.min(
                    Math.sqrt(maxCanvasPixels / (base.width * base.height)),
                    maxSide / base.width,
                    maxSide / base.height,
                );

                // - Échelle de rendu (pixels physiques), densité d'écran comprise.
                const renderScale = Math.min(scale * devicePixelRatio, maxTotalScale);
                const viewport = page.getViewport({ scale: renderScale });

                $canvas.width = Math.floor(viewport.width);
                $canvas.height = Math.floor(viewport.height);

                // - Taille d'affichage (CSS), bridée si l'échelle dépasse à elle seule la limite.
                const displayScale = Math.min(scale, maxTotalScale);
                if (!this.width) {
                    $canvas.style.width = `${Math.floor(base.width * displayScale)}px`;
                }
                if (!this.height) {
                    $canvas.style.height = `${Math.floor(base.height * displayScale)}px`;
                }

                const context = $canvas.getContext('2d', { willReadFrequently: true })!;

                task = markRaw(page.render({
                    canvas: $canvas,
                    intent: 'display',
                    canvasContext: context,
                    viewport,
                }));
                this.renderingTask = task;

                await task.promise;
            } catch (error) {
                if (task === this.renderingTask) {
                    // eslint-disable-next-line no-console
                    console.error('Error occurred while rendering a PDF page', error);

                    this.hasCriticalError = true;
                }
            } finally {
                if (task === this.renderingTask) {
                    this.renderingTask = null;
                }
            }
        },

        cancelRender() {
            const task = this.renderingTask;
            this.renderingTask = null;
            task?.cancel();
        },
    },
    render() {
        const { width, height } = this;

        return (
            <canvas
                style={{
                    width: width !== undefined ? `${width}px` : undefined,
                    height: height !== undefined ? `${height}px` : undefined,
                }}
            />
        );
    },
});

export default PdfPageCanvas;
