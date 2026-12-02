import './index.scss';
import { getGroups } from './_utils';
import { defineComponent } from 'vue';
import debounce from 'lodash/debounce';
import apiBeneficiaries from '@/stores/api/beneficiaries';
import { Group } from '@/stores/api/groups';
import { DEBOUNCE_WAIT_DURATION } from '@/globals/constants';
import Input from '@/themes/default/components/Input';
import Button from '@/themes/default/components/Button';
import Loading from '@/themes/default/components/Loading';
import CriticalError from '@/themes/default/components/CriticalError';
import EmptyMessage, { EmptyMessageVariant } from '@/themes/default/components/EmptyMessage';
import CreateBeneficiary from '@/themes/default/modals/CreateBeneficiary';
import Item from './Item';

import type { BeneficiaryGroup } from './_utils';
import type { PropType } from 'vue';
import type { DebouncedMethod } from 'lodash';
import type { Beneficiary } from '@/stores/api/beneficiaries';

/** Nombre de résultats récupérés par "page". */
const RESULTS_PER_PAGE = 20;

type Props = {
    /** Identifiants des bénéficiaires à exclure des résultats. */
    excludeIds?: Array<Beneficiary['id']>,

    /**
     * Fonction appelée lorsqu'un bénéficiaire est choisi (dans l'annuaire
     * ou fraîchement créé via la modale).
     *
     * @param beneficiary - Le bénéficiaire choisi.
     */
    onSelect?(beneficiary: Beneficiary): void,
};

type InstanceProperties = {
    debouncedRefresh: (
        | DebouncedMethod<typeof EventEditStepBeneficiariesDirectory, 'refresh'>
        | undefined
    ),
    observer: IntersectionObserver | undefined,
};

type Data = {
    searchTerm: string,
    isFetched: boolean,
    isFetching: boolean,
    hasCriticalError: boolean,
    beneficiaries: Beneficiary[],
    currentPage: number,
    totalPages: number,
};

/** Annuaire de recherche de bénéficiaires. */
const EventEditStepBeneficiariesDirectory = defineComponent({
    name: 'EventEditStepBeneficiariesDirectory',
    props: {
        excludeIds: {
            type: Array as PropType<Required<Props>['excludeIds']>,
            default: () => [],
        },
        // eslint-disable-next-line vue/no-unused-properties
        onSelect: {
            type: Function as PropType<Props['onSelect']>,
            default: undefined,
        },
    },
    emits: ['select'],
    setup: (): InstanceProperties => ({
        debouncedRefresh: undefined,
        observer: undefined,
    }),
    data: (): Data => ({
        searchTerm: '',
        isFetched: false,
        isFetching: false,
        hasCriticalError: false,
        beneficiaries: [],
        currentPage: 0,
        totalPages: 0,
    }),
    computed: {
        canCreateBeneficiary(): boolean {
            return this.$store.getters['auth/is']([
                Group.ADMINISTRATION,
                Group.SUPERVISION,
                Group.OPERATION,
            ]);
        },

        available(): Beneficiary[] {
            return this.beneficiaries.filter(({ id }: Beneficiary) => (
                !this.excludeIds.includes(id)
            ));
        },

        groups(): BeneficiaryGroup[] {
            return getGroups(this.available);
        },

        hasMore(): boolean {
            return this.currentPage < this.totalPages;
        },
    },
    created() {
        this.debouncedRefresh = debounce(
            this.refresh.bind(this),
            DEBOUNCE_WAIT_DURATION.asMilliseconds(),
        );
    },
    mounted() {
        this.fetch();

        // - On observe l'arrivée à la fin de la liste pour charger la suite.
        this.observer = new IntersectionObserver(
            (entries: IntersectionObserverEntry[]) => {
                if (entries.some((entry: IntersectionObserverEntry) => entry.isIntersecting)) {
                    this.handleEndListReached();
                }
            },
            { rootMargin: '150px' },
        );
        this.observeSentinel();
    },
    beforeDestroy() {
        this.debouncedRefresh?.cancel();
        this.observer?.disconnect();
    },
    methods: {
        // ------------------------------------------------------
        // -
        // -    Handlers
        // -
        // ------------------------------------------------------

        handleSearchChange(value: string) {
            this.searchTerm = value;
            this.debouncedRefresh?.();
        },

        handleSelect(beneficiary: Beneficiary) {
            this.$emit('select', beneficiary);
        },

        async handleCreateClick() {
            const beneficiary = await this.$modal.show(CreateBeneficiary);
            if (beneficiary === undefined) {
                return;
            }
            this.$emit('select', beneficiary);

            // - On recharge l'annuaire pour y intégrer le nouveau bénéficiaire :
            //   ainsi il réapparaîtra s'il est retiré des sélectionnés.
            this.refresh();
        },

        handleEndListReached() {
            this.fetchMore();
        },

        // ------------------------------------------------------
        // -
        // -    Méthodes internes
        // -
        // ------------------------------------------------------

        observeSentinel() {
            const $sentinel = this.$refs.sentinel as HTMLElement | undefined;
            if (this.observer === undefined || $sentinel === undefined) {
                return;
            }

            // - On ré-observe pour forcer une nouvelle évaluation de l'intersection :
            //   Si la sentinelle est toujours visible, la page suivante se charge.
            this.observer.unobserve($sentinel);
            this.observer.observe($sentinel);
        },

        refresh(): void {
            this.beneficiaries = [];
            this.currentPage = 0;
            this.totalPages = 0;

            this.fetch();
        },

        fetchMore(): void {
            if (!this.isFetched || this.isFetching || !this.hasMore) {
                return;
            }
            this.fetch();
        },

        async fetch(): Promise<void> {
            if (this.isFetching) {
                return;
            }
            this.isFetching = true;

            const page = this.currentPage + 1;
            const currentSearch = this.searchTerm;
            try {
                const { data, pagination } = await apiBeneficiaries.all({
                    page,
                    search: currentSearch,
                    limit: RESULTS_PER_PAGE,
                    orderBy: 'full_name',
                    ascending: true,
                });

                // - Une recherche a pu être relancée entre-temps :
                //   => On ignore les résultats obsolètes.
                if (currentSearch !== this.searchTerm) {
                    return;
                }

                this.isFetched = true;
                this.currentPage = pagination.currentPage;
                this.totalPages = pagination.total.pages;
                this.beneficiaries = page !== 1
                    ? [...this.beneficiaries, ...data]
                    : data;
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error(`Error occurred while searching a beneficiary.`, error);
                this.hasCriticalError = true;
            } finally {
                this.isFetching = false;

                // - Une fois la liste mise à jour, on ré-évalue l'intersection de la
                //   sentinelle (défilement infini fiable même si la liste ne déborde pas).
                if (this.hasMore) {
                    this.$nextTick(() => { this.observeSentinel(); });
                }
            }
        },

        __(key: string, params?: Record<string, number | string>, count?: number): string {
            key = !key.startsWith('global.')
                ? `page.event-edit.steps.beneficiaries.${key}`
                : key.replace(/^global\./, '');

            return this.$t(key, params, count);
        },
    },
    render() {
        const {
            __,
            searchTerm,
            groups,
            available,
            beneficiaries,
            isFetched,
            isFetching,
            hasCriticalError,
            canCreateBeneficiary,
            handleSelect,
            handleSearchChange,
            handleCreateClick,
        } = this;
        const isLoading = !isFetched || (isFetching && available.length === 0);
        const isEmpty = isFetched && !isFetching && available.length === 0;
        const hasSearch = searchTerm.length > 0;

        const renderContent = (): JSX.Element => {
            if (hasCriticalError || isLoading) {
                return (
                    <div class="EventEditStepBeneficiariesDirectory__state">
                        {hasCriticalError ? <CriticalError /> : <Loading />}
                    </div>
                );
            }

            if (isEmpty) {
                if (hasSearch) {
                    return (
                        <div class="EventEditStepBeneficiariesDirectory__state">
                            <EmptyMessage
                                size="small"
                                variant={EmptyMessageVariant.NO_RESULTS}
                                message={__('global.no-result-found-try-another-search')}
                            />
                        </div>
                    );
                }

                return (
                    <div class="EventEditStepBeneficiariesDirectory__state">
                        <EmptyMessage
                            variant={EmptyMessageVariant.EMPTY}
                            message={(
                                beneficiaries.length === 0
                                    ? __('empty.at-all')
                                    : __('empty.no-more')
                            )}
                            action={!canCreateBeneficiary ? undefined : {
                                icon: 'user-plus',
                                type: 'success',
                                label: __('create-beneficiary'),
                                onClick: handleCreateClick,
                            }}
                        />
                    </div>
                );
            }

            return (
                <ul class="EventEditStepBeneficiariesDirectory__list">
                    {groups.map((group: BeneficiaryGroup) => (
                        <li
                            key={`group-${group.letter}`}
                            class="EventEditStepBeneficiariesDirectory__group"
                        >
                            <h4 class="EventEditStepBeneficiariesDirectory__group__letter">
                                {group.letter}
                            </h4>
                            <ul class="EventEditStepBeneficiariesDirectory__group__list">
                                {group.items.map((beneficiary: Beneficiary) => (
                                    <li
                                        key={beneficiary.id}
                                        class="EventEditStepBeneficiariesDirectory__group__list__item"
                                    >
                                        <Item
                                            beneficiary={beneficiary}
                                            onSelect={() => { handleSelect(beneficiary); }}
                                        />
                                    </li>
                                ))}
                            </ul>
                        </li>
                    ))}
                </ul>
            );
        };

        return (
            <div class="EventEditStepBeneficiariesDirectory">
                {isFetched && (!isEmpty || hasSearch) && (
                    <div class="EventEditStepBeneficiariesDirectory__heading">
                        <Input
                            type="text"
                            value={searchTerm}
                            class="EventEditStepBeneficiariesDirectory__heading__search"
                            placeholder={__('search-placeholder')}
                            onInput={handleSearchChange}
                        />
                        {canCreateBeneficiary && (
                            <Button
                                type="success"
                                icon="user-plus"
                                class="EventEditStepBeneficiariesDirectory__heading__create"
                                onClick={handleCreateClick}
                            >
                                {__('create-beneficiary')}
                            </Button>
                        )}
                    </div>
                )}
                {renderContent()}
                <div ref="sentinel" class="EventEditStepBeneficiariesDirectory__sentinel">
                    {(isFetching && available.length > 0) && (
                        <Loading horizontal immediate />
                    )}
                </div>
            </div>
        );
    },
});

export default EventEditStepBeneficiariesDirectory;
