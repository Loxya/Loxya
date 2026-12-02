import './index.scss';
import DateTime from '@/utils/datetime';
import upperFirst from 'lodash/upperFirst';
import { defineComponent, markRaw } from 'vue';
import { CLOCK_DRIFT_TOLERANCE } from './_constants';

import type { PropType, Raw } from 'vue';

type Props = {
    /** La date à afficher en temps relatif. */
    date: DateTime,

    /**
     * Le composant est-il utilisé au milieu d'une phrase ?
     * Si oui, la première lettre n'est pas mise en majuscule.
     *
     * @default false
     */
    inSentence?: boolean,
};

type InstanceProperties = {
    nowTimer: ReturnType<typeof setInterval> | undefined,
};

type Data = {
    now: Raw<DateTime>,
};

/** Affiche une date de manière relative. */
const RelativeTime = defineComponent({
    name: 'RelativeTime',
    props: {
        date: {
            type: DateTime as PropType<Props['date']>,
            required: true,
        },
        inSentence: {
            type: Boolean as PropType<Required<Props>['inSentence']>,
            default: false,
        },
    },
    setup: (): InstanceProperties => ({
        nowTimer: undefined,
    }),
    data: (): Data => ({
        now: markRaw(DateTime.now()),
    }),
    computed: {
        formattedTime(): string {
            return this.date.toReadable();
        },

        relativeTime(): string {
            const { date, now } = this;

            // - En fonction du décalage d'horloge avec le serveur, certaines
            //   dates peuvent apparaître sous la forme "Dans quelques instants"
            //   alors qu'elles sont justement passées depuis quelques instants.
            //   On regarde donc si la différence est positive et de moins d'une
            //   minute et si c'est le cas, on part du principe que c'est du passé.
            const isClockDrift = (() => {
                const advance = date.diff(now);
                return advance > 0 && advance < CLOCK_DRIFT_TOLERANCE;
            })();

            return date.from(isClockDrift ? date.add(1, 'milliseconds') : now);
        },
    },
    watch: {
        date() {
            // - Le composant peut être réutilisé pour une date plus récente que
            //   le timestamp courant, qui n'est actualisé qu'une fois par minute.
            this.now = markRaw(DateTime.now());
        },
    },
    mounted() {
        // - Actualise le timestamp courant toutes les minutes.
        this.nowTimer = setInterval(() => { this.now = markRaw(DateTime.now()); }, 60_000);
    },
    beforeDestroy() {
        if (this.nowTimer) {
            clearInterval(this.nowTimer);
        }
    },
    render() {
        const { formattedTime, relativeTime, inSentence } = this;

        return (
            <span class="RelativeTime" v-tooltip={formattedTime}>
                {inSentence ? relativeTime : upperFirst(relativeTime)}
            </span>
        );
    },
});

export default RelativeTime;
