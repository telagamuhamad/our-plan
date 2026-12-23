import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { homeKeys } from '@/features/home/api';
import { savingKeys } from '@/features/savings/api';
import { api, apiData } from '@/lib/api';
import type { FinanceCategory, FinancePerson, FinancePocket, FinanceSummary, FinanceTransaction, FinanceType } from '@/lib/types';

/** Semua key diawali 'finance': satu catatan baru mengubah saldo pocket, ringkasan, dan daftar sekaligus. */
export const financeKeys = {
    all: ['finance'] as const,
    summary: (person: FinancePerson, month: string) => ['finance', 'summary', person, month] as const,
    pockets: (person: FinancePerson) => ['finance', 'pockets', person] as const,
    transactions: (person: FinancePerson, month: string) => ['finance', 'transactions', person, month] as const,
};

function useFinanceMutation<TVars, TData>(fn: (vars: TVars) => Promise<TData>) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: fn,
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: financeKeys.all });
            // Pengeluaran berjenis tabungan ikut mengubah saldo tabungan.
            void queryClient.invalidateQueries({ queryKey: savingKeys.all });
            void queryClient.invalidateQueries({ queryKey: homeKeys.home });
        },
    });
}

export function useFinanceSummary(person: FinancePerson, month: string) {
    return useQuery({
        queryKey: financeKeys.summary(person, month),
        queryFn: ({ signal }) => apiData<FinanceSummary>(`/finance/summary?person=${person}&month=${month}`, { signal }),
    });
}

export function usePockets(person: FinancePerson) {
    return useQuery({ queryKey: financeKeys.pockets(person), queryFn: ({ signal }) => apiData<FinancePocket[]>(`/finance/pockets?person=${person}`, { signal }) });
}

interface TransactionPage {
    data: FinanceTransaction[];
    meta: { current_page: number; last_page: number };
}

export function useFinanceTransactions(person: FinancePerson, month: string) {
    return useInfiniteQuery({
        queryKey: financeKeys.transactions(person, month),
        queryFn: ({ pageParam, signal }) => api<TransactionPage>(`/finance/transactions?person=${person}&month=${month}&per_page=50&page=${pageParam}`, { signal }),
        initialPageParam: 1,
        getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
    });
}

export function useSavePocket() {
    return useFinanceMutation(({ id, ...body }: { id?: number; name: string; icon: string | null; opening_balance: number }) =>
        apiData<FinancePocket>(id ? `/finance/pockets/${id}` : '/finance/pockets', { method: id ? 'PATCH' : 'POST', body }),
    );
}

export function useDeletePocket() {
    return useFinanceMutation((id: number) => apiData<void>(`/finance/pockets/${id}`, { method: 'DELETE' }));
}

export interface FinanceTransactionInput {
    id?: number;
    type: FinanceType;
    category: FinanceCategory | null;
    name: string;
    amount: number;
    pocket_id: number | null;
    transaction_date: string;
    saving_id: number | null;
}

export function useSaveFinanceTransaction() {
    return useFinanceMutation(({ id, ...body }: FinanceTransactionInput) =>
        apiData<FinanceTransaction>(id ? `/finance/transactions/${id}` : '/finance/transactions', { method: id ? 'PATCH' : 'POST', body }),
    );
}

export function useDeleteFinanceTransaction() {
    return useFinanceMutation((id: number) => apiData<void>(`/finance/transactions/${id}`, { method: 'DELETE' }));
}
