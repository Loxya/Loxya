import './index.scss';
import Day from '@/utils/day';
import warning from 'warning';
import Period from '@/utils/period';
import DateTime from '@/utils/datetime';
import { computed, defineComponent, inject, markRaw } from 'vue';
import { computePosition, autoUpdate, flip, shift, offset } from '@floating-ui/dom';
import { DisabledKey, InvalidKey } from '@/themes/default/components/@constants';
import CoreDatePicker from 'vue2-datepicker';
import Fragment from '@/components/Fragment';
import Switch from '@/themes/default/components/SwitchToggle';
import Button from '@/themes/default/components/Button';
import frPickerTranslations from 'vue2-datepicker/locale/es/fr';
import enPickerTranslations from 'vue2-datepicker/locale/es/en';
import { RANGE_SNIPPETS, DATE_SNIPPETS } from './utils/snippets';
import { Type } from './_types';
import {
    normalizeInputValue,
    normalizeCoreValue,
    convertValueType,
    MINUTES_STEP,
} from './utils/normalizer';

import type { ComponentRef, Injected, PropType, Raw } from 'vue';
import type {
    Formatter,
    Translations,
    DatePickerEmit,
    TimePickerOptions,
    DatePickerSlotParams,
} from 'vue2-datepicker';
import type {
    Value,
    CoreValue,
    Snippet,
    RawDateSnippet,
    RawRangeSnippet,
    DisableDateFunction,
} from './_types';

/** Séparateur des valeurs en mode "période". */
export const RANGE_SEPARATOR = '  ⇒  ';

type Props<
    T extends Type = Type,
    IsRange extends boolean = boolean,
    WithFullDaysToggle extends boolean = boolean,
> = {
    /**
     * Le nom du champ (attribut `[name]`) associé.
     *
     * Ceci permettra notamment de récupérer la valeur du picker dans
     * le jeu de données d'un formulaire parent lors de la soumission
     * (`submit`) de celui-ci.
     *
     * Note : N'a aucun effet en mode `standalone`.
     */
    name?: string,

    /**
     * Le type de sélecteur de date parmi :
     * - `date`: Sélection de date sans heure.
     * - `datetime`: Sélection de date et heure.
     *
     * @default Type.DATE
     */
    type?: T | `${T}`,

    /**
     * Mode "période".
     *
     * - Si `true`, une date de début et de fin devront être sélectionnées.
     * - Si `false`, une seule date devra être sélectionnée.
     *
     * @default false
     */
    range?: IsRange,

    /**
     * Active la permutation des "Jours entiers".
     *
     * Ce mode est uniquement utilisable avec les types `date` et `datetime`.
     *
     * - Si `true`, l'utilisateur pourra choisir d'activer ou non le mode "Jour(s) entier(s)".
     * - Si `false`, le mode "Jour(s) entier(s)" ne sera pas proposé.
     *
     * Si cette option est activée, il faudra veiller à observer l'événement `onChange` et notamment
     * son deuxième paramètre (qui ne sera passé que quand cette option est activée) qui contiendra
     * un booléen `isFullDays`. S'il est à `true`, il faudra veiller à changer le `type` en `DATE` et
     * dans le cas contraire en `DATETIME`.
     *
     * À noter aussi que si cette option est activée et que la prop. `name` est spécifiée, un champ
     * hidden `isFullDays` sera utilisé pour stocker la valeur courante du switch (disponible
     * uniquement mode non `standalone`).
     *
     * @default false
     */
    withFullDaysToggle?: WithFullDaysToggle,

    /**
     * Active l'affichage des "snippets" / raccourcis de sélection de période.
     * (e.g. "Cette semaine", "Ce mois", etc.)
     */
    withSnippets?: boolean,

    /**
     * En mode `datetime`, doit-on cacher la sélection des minutes ?
     *
     * @default false
     */
    withoutMinutes?: boolean,

    /** Date minimum sélectionnable dans le sélecteur. */
    minDate?: 'now' | DateTime | Day,

    /** Date maximum sélectionnable dans le sélecteur. */
    maxDate?: 'now' | DateTime | Day,

    /**
     * Une éventuelle fonction permettant de désactiver certaines dates.
     *
     * - Si la fonction renvoie `true`, la date ne sera pas sélectionnable.
     * - Si elle renvoie `false`, elle le sera.
     */
    disabledDate?: DisableDateFunction,

    /** La valeur actuelle du sélecteur. */
    value?: Value<T, IsRange>,

    /**
     * L'éventuel texte affiché en filigrane dans le
     * champ associé quand celui-ci est vide.
     *
     * Note : N'a aucun effet en mode `standalone`.
     */
    placeholder?: string,

    /**
     * Le sélecteur est-il désactivé ?
     *
     * @default false
     */
    disabled?: boolean,

    /**
     * Le champ doit-il être mis en surbrillance ?
     *
     * Note : N'a aucun effet en mode `standalone`.
     *
     * @default false
     */
    highlight?: boolean,

    /**
     * Le sélecteur est-il en lecture seule ?
     *
     * Cette prop. peut recevoir les valeurs suivantes:
     * - Un booléen qui aura un effet similaire à la prop. `disabled`.
     * - Les chaînes `start` ou `end`, uniquement utilisables quand le sélecteur
     *   de date est en mode `range`. Ceci aura pour effet de mettre en lecture
     *   seule seulement la partie indiqué tout en laissant l'autre modifiable.
     *
     * @default false
     */
    readonly?: boolean | 'start' | 'end',

    /**
     * Le champ associé doit-il être marqué comme invalide ?
     *
     * Note : N'a aucun effet en mode `standalone`.
     *
     * @default false
     */
    invalid?: boolean,

    /**
     * Le champ associé peut-il être vidé ?
     *
     * Note : N'a aucun effet en mode `standalone`.
     *
     * @default false
     */
    clearable?: boolean,

    /**
     * Le sélecteur est-il en mode "autonome" ?
     * (affiché directement, sans champ de formulaire)
     *
     * @default false
     */
    standalone?: boolean,

    /**
     * Fonction appelée lorsque la valeur du sélecteur / champ associé change.
     *
     * @param newValue - La nouvelle valeur du champ.
     * @param isFullDays - Est-ce que la période est en jours entiers ?
     *                     (Note: uniquement passé si `withFullDaysToggle` est à `true`)
     */
    onInput?: WithFullDaysToggle extends true
        ? (newValue: Value<T, IsRange>, isFullDays: boolean) => void
        : (newValue: Value<T, IsRange>) => void,

    /**
     * Fonction appelée lorsque la valeur du sélecteur / champ associé change.
     *
     * @param newValue - La nouvelle valeur du champ.
     * @param isFullDays - Est-ce que la période est en jours entiers ?
     *                     (Note: uniquement passé si `withFullDaysToggle` est à `true`)
     */
    onChange?: WithFullDaysToggle extends true
        ? (newValue: Value<T, IsRange>, isFullDays: boolean) => void
        : (newValue: Value<T, IsRange>) => void,
};

type InstanceProperties = {
    injectedInvalid: Injected<typeof InvalidKey>,
    injectedDisabled: Injected<typeof DisabledKey>,
    nowTimer: ReturnType<typeof setInterval> | undefined,
};

type Data = {
    showTimePanel: boolean,
    now: Raw<DateTime>,
};

const FORMATTER: Formatter = {
    stringify: (date: Date | null | undefined, format: string): string => (
        date ? new DateTime(date).format(format) : ''
    ),
    parse: (value: string | null | undefined, format: string): Date | null => {
        if (!value) {
            return null;
        }

        // - La valeur peut provenir d'une saisie manuelle de l'utilisateur :
        //   on accepte alors aussi le format court local (e.g. `15/12/2026 14:00`).
        for (const acceptedFormat of [format, 'L HH:mm', 'L']) {
            try {
                return DateTime.fromFormat(value, acceptedFormat).toDate();
            } catch {
                // - Format suivant.
            }
        }

        // - Sinon, si c'est illisible, le sélecteur attend une date invalide...
        return new Date(NaN);
    },
};

const PICKER_TRANSLATIONS: Record<string, Translations> = {
    fr: frPickerTranslations,
    en: enPickerTranslations,
};

/** Un sélecteur de date(s), heure(s) et période. */
const DatePicker = defineComponent({
    name: 'DatePicker',
    props: {
        name: {
            type: String as PropType<Props['name']>,
            default: undefined,
        },
        type: {
            type: String as PropType<Required<Props>['type']>,
            default: Type.DATE,
            validator: (value: unknown) => {
                if (typeof value !== 'string') {
                    return false;
                }
                return (Object.values(Type) as string[]).includes(value);
            },
        },
        value: {
            type: [Period, DateTime, Day] as PropType<Required<Props>['value']>,
            default: null,
        },
        range: {
            type: Boolean as PropType<Required<Props>['range']>,
            default: false,
        },
        disabledDate: {
            type: Function as PropType<Props['disabledDate']>,
            default: undefined,
        },
        minDate: {
            type: [String, DateTime, Day] as PropType<Props['minDate']>,
            default: undefined,
        },
        maxDate: {
            type: [String, DateTime, Day] as PropType<Props['maxDate']>,
            default: undefined,
        },
        withFullDaysToggle: {
            type: Boolean as PropType<Required<Props>['withFullDaysToggle']>,
            default: false,
        },
        withSnippets: {
            type: Boolean as PropType<Required<Props>['withSnippets']>,
            default: false,
        },
        withoutMinutes: {
            type: Boolean as PropType<Required<Props>['withoutMinutes']>,
            default: false,
        },
        disabled: {
            type: Boolean as PropType<Props['disabled']>,
            default: undefined,
        },
        highlight: {
            type: Boolean as PropType<Props['highlight']>,
            default: false,
        },
        readonly: {
            type: [Boolean, String] as PropType<Required<Props>['readonly']>,
            default: false,
        },
        invalid: {
            type: Boolean as PropType<Props['invalid']>,
            default: undefined,
        },
        clearable: {
            type: Boolean as PropType<Props['clearable']>,
            default: false,
        },
        standalone: {
            type: Boolean as PropType<Props['standalone']>,
            default: false,
        },
        placeholder: {
            type: String as PropType<Props['placeholder']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onInput: {
            type: Function as PropType<Props['onInput']>,
            default: undefined,
        },
        // eslint-disable-next-line vue/no-unused-properties
        onChange: {
            type: Function as PropType<Props['onChange']>,
            default: undefined,
        },
    },
    emits: ['input', 'change'],
    setup(props): InstanceProperties {
        warning(
            typeof props.readonly === 'boolean' || props.range,
            'The prop `readonly` should be passed as boolean when used with a non-range `<Datepicker />`.',
        );
        warning(
            props.standalone === false ||
            (
                props.name === undefined &&
                props.placeholder === undefined &&
                props.invalid === undefined &&
                props.highlight === false &&
                props.clearable === false
            ),
            'The prop `name`, `placeholder`, `highlight`, `invalid` and `clearable` ' +
            'cannot be user with a standalone `<Datepicker />`.',
        );
        return {
            nowTimer: undefined,
            injectedInvalid: inject(InvalidKey, computed(() => false)),
            injectedDisabled: inject(DisabledKey, computed(() => false)),
        };
    },
    data: (): Data => ({
        showTimePanel: false,
        now: markRaw(DateTime.now()),
    }),
    computed: {
        isFullDays(): boolean {
            return this.type === Type.DATE;
        },

        normalizedValue(): Value {
            return normalizeInputValue(
                this.value,
                this.type as Type,
                this.range,
                this.withoutMinutes,
            );
        },

        coreValue(): CoreValue {
            const value = this.normalizedValue;
            if (value === null) {
                return this.range ? [null, null] : null;
            }

            if (this.range) {
                return [
                    (value as Period).start.toString(),
                    (value as Period).end.toString(),
                ];
            }

            return (value as DateTime | Day).toString();
        },

        inheritedInvalid(): boolean {
            if (this.standalone || this.invalid !== undefined) {
                return this.invalid ?? false;
            }
            return this.injectedInvalid;
        },

        inheritedDisabled(): boolean {
            if (this.standalone || this.disabled !== undefined) {
                return this.disabled ?? false;
            }
            return !!this.injectedDisabled;
        },

        normalizedReadonly(): boolean | 'start' | 'end' {
            if (typeof this.readonly === 'boolean') {
                return this.readonly;
            }
            return this.range ? this.readonly : true;
        },

        timePickerOptions(): TimePickerOptions {
            const step = !this.withoutMinutes
                ? `00:${MINUTES_STEP.toString().padStart(2, '0')}`
                : '01:00';

            // - Dans le cas ou on veut les minutes, on récupère la dernière "step" la prochaine
            //   heure (e.g. Step: 15min => `XX:45`, Step: 10min => `XX:50`), sinon, on utilise
            //   la minute `0`.
            const endMinute = !this.withoutMinutes
                ? (((60 / MINUTES_STEP) - 1) * MINUTES_STEP)
                : 0;

            return {
                start: '00:00',
                step,
                end: `23:${endMinute.toString().padStart(2, '0')}`,
                format: 'HH:mm',
            };
        },

        displayFormat(): string {
            const dateFormat = this.range ? 'll' : 'LL';

            return this.type === Type.DATETIME
                ? `${dateFormat} HH:mm`
                : dateFormat;
        },

        valueFormat(): string {
            return this.type === Type.DATETIME
                ? 'YYYY-MM-DD HH:mm:ss'
                : 'YYYY-MM-DD';
        },

        dateFormat(): string {
            const currentLocaleData = DateTime.localeData();
            return currentLocaleData.longDateFormat('LL');
        },

        translations(): Translations {
            const { locale } = this.$store.state.i18n;
            return PICKER_TRANSLATIONS[locale] ?? undefined;
        },

        disabledDateFactory(): ((granularity: 'day' | 'minute') => (rawDate: Date) => boolean) {
            const {
                now,
                disabledDate,
                type,
                minDate: rawMinDate,
                maxDate: rawMaxDate,
            } = this;
            const withHours = type === Type.DATETIME;
            const withMinutes = withHours && !this.withoutMinutes;

            return (granularity: 'day' | 'minute') => (rawDate: Date): boolean => {
                const date = new DateTime(rawDate);

                if (disabledDate !== undefined && disabledDate(date, granularity)) {
                    return true;
                }

                if (rawMinDate !== undefined) {
                    const minDate: DateTime = (() => {
                        if (rawMinDate === 'now') {
                            if (withHours) {
                                if (withMinutes) {
                                    return now.startOfMinute();
                                }
                                return now.startOfHour();
                            }
                            return now.startOfDay();
                        }

                        return rawMinDate instanceof Day
                            ? rawMinDate.toDateTime().startOfDay()
                            : rawMinDate;
                    })();
                    if (date.isBefore(minDate, granularity)) {
                        return true;
                    }
                }

                if (rawMaxDate !== undefined) {
                    const maxDate: DateTime = (() => {
                        if (rawMaxDate === 'now') {
                            if (withHours) {
                                if (withMinutes) {
                                    return now.endOfMinute(true);
                                }
                                return now.endOfHour(true);
                            }
                            return now.endOfDay(true);
                        }

                        return rawMaxDate instanceof Day
                            ? rawMaxDate.toDateTime().endOfDay(true)
                            : rawMaxDate;
                    })();
                    if (date.isAfter(maxDate, granularity)) {
                        return true;
                    }
                }

                return false;
            };
        },

        snippets(): Snippet[][] {
            if (this.disabled) {
                return [];
            }
            const { __, now } = this;

            if (!this.range) {
                return DATE_SNIPPETS.map((snippetGroup: RawDateSnippet[]): Snippet[] => (
                    snippetGroup.map((snippet: RawDateSnippet): Snippet => {
                        const { labelKey, period: periodFunction } = snippet;
                        const currentDate = this.normalizedValue as Value<Type, false>;
                        const snippetDay = periodFunction(new Day(now));

                        return {
                            label: __(labelKey),
                            periodLabel: snippetDay.format('ll'),
                            isActive: (
                                currentDate !== null
                                    ? snippetDay.isSame(currentDate, 'day')
                                    : false
                            ),
                            period: (
                                this.type !== Type.DATETIME
                                    ? snippetDay.toDateTime().toDate()
                                    : snippetDay.toDateTime().set('hour', 12).toDate()
                            ),
                        };
                    })
                ));
            }

            return RANGE_SNIPPETS.map((snippetGroup: RawRangeSnippet[]): Snippet[] => (
                snippetGroup.map((snippet: RawRangeSnippet): Snippet => {
                    const { labelKey, period: periodFunction } = snippet;
                    const currentPeriod = this.normalizedValue as Value<Type, true>;
                    const snippetPeriod = periodFunction(new Day(now));

                    let periodLabelParts: [string, string];
                    if (snippetPeriod.start.isSame(snippetPeriod.end, 'year')) {
                        periodLabelParts = [
                            snippetPeriod.start.format(__('range-format.same-year.start')),
                            snippetPeriod.end.format(__('range-format.same-year.end')),
                        ];
                    } else {
                        periodLabelParts = [
                            snippetPeriod.start.format(__('range-format.full.start')),
                            snippetPeriod.end.format(__('range-format.full.end')),
                        ];
                    }

                    return {
                        label: __(labelKey),
                        periodLabel: periodLabelParts.join(' - '),
                        isActive: ((): boolean => {
                            if (currentPeriod === null) {
                                return false;
                            }

                            return (
                                snippetPeriod.start.isSame(currentPeriod.start, 'day') &&
                                snippetPeriod.end.isSame(currentPeriod.end, 'day')
                            );
                        })(),
                        period: (
                            [snippetPeriod.start, snippetPeriod.end].map((day: Day) => (
                                this.type !== Type.DATETIME
                                    ? day.toDateTime().toDate()
                                    : day.toDateTime().set('hour', 12).toDate()
                            )) as [Date, Date]
                        ),
                    };
                })
            ));
        },
    },
    mounted() {
        // - Actualise le timestamp courant toutes les 10 secondes.
        this.nowTimer = setInterval(() => { this.now = markRaw(DateTime.now()); }, 10_000);
    },
    beforeDestroy() {
        if (this.nowTimer) {
            clearInterval(this.nowTimer);
        }
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleInput(newValue: CoreValue) {
            if (this.inheritedDisabled) {
                return;
            }

            const coreValue = normalizeCoreValue(
                newValue,
                this.type as Type,
                this.range,
            );
            const normalizedValue = coreValue === null ? null : (
                markRaw(normalizeInputValue(
                    coreValue,
                    this.type as Type,
                    this.range,
                    this.withoutMinutes,
                )!)
            );

            if (this.withFullDaysToggle) {
                this.$emit('input', normalizedValue, this.isFullDays);
                this.$emit('change', normalizedValue, this.isFullDays);
            } else {
                this.$emit('input', normalizedValue);
                this.$emit('change', normalizedValue);
            }
        },

        handleToggleFullDays() {
            if (!this.withFullDaysToggle || this.inheritedDisabled) {
                return;
            }

            const newIsFullDays = !this.isFullDays;
            const newValue = convertValueType(
                this.normalizedValue,
                newIsFullDays ? Type.DATE : Type.DATETIME,
                this.range,
                this.withoutMinutes,
            );

            this.$emit('input', newValue, newIsFullDays);
            this.$emit('change', newValue, newIsFullDays);
        },

        handleToggleMode() {
            if (this.type !== Type.DATETIME) {
                this.showTimePanel = false;
                return;
            }
            this.showTimePanel = !this.showTimePanel;
        },

        handleClose() {
            this.showTimePanel = false;
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        calculatePopupPosition($popup: HTMLElement, $field: HTMLElement): () => void {
            return autoUpdate($field, $popup, async () => {
                const { x, y } = await computePosition($field, $popup, {
                    placement: 'bottom-start',
                    strategy: 'fixed',
                    middleware: [
                        offset(3),
                        flip({ padding: 8 }),
                        shift({ padding: 8 }),
                    ],
                });

                // - On ne fait rien si la popup a été détachée du DOM avant
                //   que la promesse de `computePosition` ne se résolve.
                if (!$popup.isConnected) {
                    return;
                }

                Object.assign($popup.style, {
                    position: 'fixed',
                    top: `${y}px`,
                    left: `${x}px`,
                });
            });
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `components.DatePicker.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },
    },
    render() {
        const {
            __,
            name,
            range,
            type,
            snippets,
            isFullDays,
            translations,
            coreValue,
            normalizedValue: value,
            inheritedDisabled: disabled,
            normalizedReadonly: readonly,
            inheritedInvalid: invalid,
            showTimePanel,
            displayFormat,
            valueFormat,
            dateFormat,
            placeholder,
            disabledDateFactory,
            withFullDaysToggle,
            withoutMinutes,
            withSnippets,
            highlight,
            clearable,
            standalone,
            timePickerOptions,
            calculatePopupPosition,
            handleToggleFullDays,
            handleToggleMode,
            handleInput,
            handleClose,
        } = this;

        const withHeader = withFullDaysToggle && !disabled;
        const renderHeader = (): JSX.Element | null => {
            if (!withHeader) {
                return null;
            }

            return (
                <div class="DatePicker__full-days">
                    <label class="DatePicker__full-days__label">
                        {range ? __('full-days') : __('full-day')}
                    </label>
                    <Switch
                        class="DatePicker__full-days__switch"
                        onInput={handleToggleFullDays}
                        value={isFullDays}
                    />
                </div>
            );
        };

        const withFooter = type === Type.DATETIME && !disabled;
        const renderFooter = (): JSX.Element | null => {
            if (!withFooter) {
                return null;
            }

            const message = showTimePanel
                ? (range ? __('select-dates') : __('select-date'))
                : (range ? __('select-hours') : __('select-hour'));

            return (
                <Button
                    class="DatePicker__toggle-mode"
                    icon={showTimePanel ? 'calendar' : 'clock'}
                    onClick={handleToggleMode}
                >
                    {message}
                </Button>
            );
        };

        const withSidebar = withSnippets && !disabled && snippets.length > 0;
        const renderSidebar = (changeDate: DatePickerEmit): JSX.Element | null => {
            if (!withSidebar) {
                return null;
            }

            return (
                <div class="DatePicker__snippets">
                    <div class="DatePicker__snippets__container">
                        {snippets.map((snippetGroup: Snippet[], index: number) => (
                            <dl key={index} class="DatePicker__snippets__group">
                                {snippetGroup.map((snippet: Snippet) => (
                                    <div
                                        key={`${index}-${snippet.label}`}
                                        onClick={() => { changeDate(snippet.period); }}
                                        class={['DatePicker__snippet', {
                                            'DatePicker__snippet--active': snippet.isActive,
                                        }]}
                                    >
                                        <dt class="DatePicker__snippet__label">{snippet.label}</dt>
                                        <dt class="DatePicker__snippet__value">{snippet.periodLabel}</dt>
                                    </div>
                                ))}
                            </dl>
                        ))}
                    </div>
                </div>
            );
        };

        const renderHiddenInput = (): JSX.Element | null => {
            if (standalone || !name || disabled) {
                return null;
            }

            if (range) {
                const currentPeriod = value as Value<Type, true>;

                return (
                    <Fragment>
                        <input
                            type="hidden"
                            name={`${name}[start]`}
                            value={currentPeriod?.start.toString() ?? ''}
                        />
                        <input
                            type="hidden"
                            name={`${name}[end]`}
                            value={currentPeriod?.end.toString() ?? ''}
                        />
                        <input
                            type="hidden"
                            name={`${name}[isFullDays]`}
                            value={(
                                currentPeriod !== null
                                    ? (currentPeriod.isFullDays ? 1 : 0)
                                    : ''
                            )}
                        />
                    </Fragment>
                );
            }

            const currentDate = value as Value<Type, false>;
            return <input type="hidden" name={name} value={currentDate?.toString() ?? ''} />;
        };

        const className = ['DatePicker', {
            'DatePicker--invalid': invalid,
            'DatePicker--highlight': highlight,
            'DatePicker--standalone': highlight,
        }];

        return (
            <div class={className}>
                <CoreDatePicker
                    ref="picker"
                    class="DatePicker__input"
                    popupClass="DatePicker__popup"
                    calculatePosition={calculatePopupPosition}
                    disabled={disabled}
                    readonly={readonly}
                    type={type}
                    range={range}
                    lang={translations}
                    value={coreValue}
                    minuteStep={MINUTES_STEP}
                    showMinute={!withoutMinutes}
                    showSecond={false}
                    clearable={clearable}
                    showTimeHeader={type === Type.DATETIME}
                    placeholder={placeholder}
                    formatter={FORMATTER}
                    format={displayFormat}
                    valueType={valueFormat}
                    titleFormat={dateFormat}
                    timeTitleFormat={dateFormat}
                    disabledDate={disabledDateFactory('day')}
                    disabledTime={disabledDateFactory('minute')}
                    showTimePanel={showTimePanel}
                    timePickerOptions={timePickerOptions}
                    inline={standalone}
                    rangeSeparator={RANGE_SEPARATOR}
                    confirmText={__('global.done')}
                    scopedSlots={{
                        ...(withHeader && { header: () => renderHeader() }),
                        ...(withFooter && { footer: () => renderFooter() }),
                        ...(withSidebar && {
                            sidebar: ({ emit: changeDate }: DatePickerSlotParams) => (
                                renderSidebar(changeDate)
                            ),
                        }),
                    }}
                    onClose={handleClose}
                    onInput={handleInput}
                />
                {renderHiddenInput()}
            </div>
        );
    },
});

//
// - Exports
//

type DatePickerGeneric = <
    T extends Type = Type.DATE,
    IsRange extends boolean = false,
    WithFullDaysToggle extends boolean = false,
>(props: Props<T, IsRange, WithFullDaysToggle>) => JSX.Element;

export type DatePickerRef = ComponentRef<typeof DatePicker>;
export type { Value, DisableDateFunction };

export { Type };
export default DatePicker as any as DatePickerGeneric;
