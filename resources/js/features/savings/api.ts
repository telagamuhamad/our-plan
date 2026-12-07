import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError, apiData } from '@/lib/api';
import type { Frequency, RecurringSaving, Saving, SavingCategory, SavingTransaction, SavingsInsights, SavingsSummary } from '@/lib/types';
import { homeKeys } from '@/features/home/api';

/** Semua key diawali 'savings': setiap perubahan saldo menyentuh ringkasan, grafik, dan daftar sekaligus. */
export const savingKeys = {
    all: ['savings'] as const,
    summary: ['savings', 'summary'] as const,
    insights: (months: number) => ['savings', 'insights', months] as const,
    list: ['savings', 'list'] as const,
    detail: (id: number) => ['savings', 'detail', id] as const,
    transactions: (id: number) => ['savings', 'transactions', id] as const,
    recurring: (id: number) => ['savings', 'recurring', id] as const,
    categories: ['savings', 'categories'] as const,
};

function useSavingMutation<TVars, TData>(fn: (vars: TVars) => Promise<TData>) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: fn,
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: savingKeys.all });
            void queryClient.invalidateQueries({ queryKey: homeKeys.home });
        },
    });
}

export function useSavingsSummary() {
    return useQuery({ queryKey: savingKeys.summary, queryFn: ({ signal }) => apiData<SavingsSummary>('/savings/summary', { signal }) });
}

export function useSavingsInsights(months: number) {
    return useQuery({
        queryKey: savingKeys.insights(months),
        queryFn: ({ signal }) => apiData<SavingsInsights>(`/savings/insights?months=${months}`, { signal }),
        placeholderData: (previous) => previous,
    });
}

export function useSavings() {
    return useQuery({ queryKey: savingKeys.list, queryFn: ({ signal }) => apiData<Saving[]>('/savings?per_page=100', { signal }) });
}

export function useSaving(id: number) {
    return useQuery({ queryKey: savingKeys.detail(id), queryFn: ({ signal }) => apiData<Saving>(`/savings/${id}`, { signal }) });
}

export type SavingInput = Partial<{
    name: string;
    is_shared: boolean;
    target_amount: number | null;
    target_date: string | null;
    category_id: number | null;
    completed: boolean;
}>;

export function useSaveSaving() {
    return useSavingMutation(({ id, ...body }: SavingInput & { id?: number }) => apiData<Saving>(id ? `/savings/${id}` : '/savings', { method: id ? 'PATCH' : 'POST', body }));
}

export function useDeleteSaving() {
    return useSavingMutation((id: number) => apiData<void>(`/savings/${id}`, { method: 'DELETE' }));
}

/* ---------- Transaksi ---------- */

export function useTransactions(savingId: number) {
    return useQuery({
        queryKey: savingKeys.transactions(savingId),
        queryFn: ({ signal }) => apiData<SavingTransaction[]>(`/savings/${savingId}/transactions?per_page=100`, { signal }),
    });
}

export type TransactionInput = { type: 'deposit' | 'withdrawal'; amount: number; note: string | null };

export function useAddTransaction(savingId: number) {
    return useSavingMutation((body: TransactionInput) =>
        apiData<{ transaction: SavingTransaction; saving: Saving }>(`/savings/${savingId}/transactions`, { method: 'POST', body }),
    );
}

export function useTransfer() {
    return useSavingMutation((body: { source_saving_id: number; target_saving_id: number; amount: number }) =>
        apiData<{ source: Saving; target: Saving }>('/savings/transfers', { method: 'POST', body }),
    );
}

/* ---------- Setoran rutin ---------- */

export function useRecurring(savingId: number) {
    return useQuery({
        queryKey: savingKeys.recurring(savingId),
        queryFn: ({ signal }) => apiData<RecurringSaving[]>(`/recurring-savings?saving_id=${savingId}&per_page=100`, { signal }),
    });
}

export type RecurringInput = Partial<{
    saving_id: number;
    name: string | null;
    amount: number;
    frequency: Frequency;
    start_date: string;
    end_date: string | null;
    status: 'active' | 'paused';
    skip: true;
}>;

export function useSaveRecurring() {
    return useSavingMutation(({ id, ...body }: RecurringInput & { id?: number }) =>
        apiData<RecurringSaving>(id ? `/recurring-savings/${id}` : '/recurring-savings', { method: id ? 'PATCH' : 'POST', body }),
    );
}

export function useDeleteRecurring() {
    return useSavingMutation((id: number) => apiData<void>(`/recurring-savings/${id}`, { method: 'DELETE' }));
}

/* ---------- Kategori ---------- */

export function useSavingCategories() {
    return useQuery({ queryKey: savingKeys.categories, queryFn: ({ signal }) => apiData<SavingCategory[]>('/saving-categories?per_page=100', { signal }) });
}

export function useSaveCategory() {
    return useSavingMutation(({ id, ...body }: { id?: number; name: string; icon: string | null }) =>
        apiData<SavingCategory>(id ? `/saving-categories/${id}` : '/saving-categories', { method: id ? 'PATCH' : 'POST', body }),
    );
}

export function useDeleteCategory() {
    return useSavingMutation((id: number) => apiData<void>(`/saving-categories/${id}`, { method: 'DELETE' }));
}

/* ---------- Ekspor ---------- */

/** Unduh riwayat transaksi (CSV). Lewat fetch supaya error bisa ditampilkan, bukan halaman kosong. */
export async function downloadSavingsCsv(): Promise<void> {
    let response: Response;
    try {
        response = await fetch('/api/v1/savings/export', { credentials: 'same-origin', headers: { Accept: 'text/csv', 'X-Requested-With': 'XMLHttpRequest' } });
    } catch {
        throw new ApiError('Tidak ada koneksi. Coba lagi saat sinyal kembali.', 0);
    }
    if (!response.ok) throw new ApiError('Gagal mengunduh. Coba lagi.', response.status);

    const name = /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? 'tabungan.csv';
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 10_000);
}
