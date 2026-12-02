import apiInvoices from '@/stores/api/invoices';

import type { RootState } from '.';
import type { InvoiceStats } from '@/stores/api/invoices';
import type { Module, ActionContext } from 'vuex';

export type State = (
    | { data: null, isFetched: false }
    | { data: InvoiceStats, isFetched: true }
);

const InvoicesStatsStore: Module<State, RootState> = {
    namespaced: true,
    state: {
        isFetched: false,
        data: null,
    },
    getters: {
        failuresCount: (state: State): number => {
            if (!state.isFetched) {
                return 0;
            }
            return state.data.failures_count;
        },

        issuesCount: (state: State): number => {
            if (!state.isFetched) {
                return 0;
            }
            return state.data.issues_count;
        },
    },
    mutations: {
        set(state: State, data) {
            state.data = data;
            state.isFetched = true;
        },
    },
    actions: {
        async boot({ dispatch, state }: ActionContext<State, RootState>) {
            if (state.isFetched) {
                return;
            }
            await dispatch('fetch');

            const refresh = async (): Promise<void> => {
                await dispatch('fetch');
            };
            setInterval(refresh, 60_000); // - 1 minute.
        },

        async fetch({ commit }: ActionContext<State, RootState>) {
            try {
                commit('set', await apiInvoices.stats());
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error(error);
            }
        },
    },
};

export default InvoicesStatsStore;
