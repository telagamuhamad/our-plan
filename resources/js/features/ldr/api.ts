import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiData } from '@/lib/api';
import type { DateIdea, DatePlan, Letter, SpecialDate } from '@/lib/types';
import { homeKeys } from '@/features/home/api';

/** Semua key diawali 'ldr'; data kecil, jadi setiap perubahan cukup invalidasi prefiks ini + beranda. */
export const ldrKeys = {
    all: ['ldr'] as const,
    dates: ['ldr', 'special-dates'] as const,
    letters: ['ldr', 'letters'] as const,
    letter: (id: number) => ['ldr', 'letter', id] as const,
    plans: (scope: string) => ['ldr', 'date-plans', scope] as const,
    ideas: ['ldr', 'date-ideas'] as const,
};

function useLdrMutation<TVars, TData>(fn: (vars: TVars) => Promise<TData>) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: fn,
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ldrKeys.all });
            void queryClient.invalidateQueries({ queryKey: homeKeys.home });
        },
    });
}

/** Simpan (id ada = PATCH, kosong = POST) dan hapus untuk satu resource. */
function crud<T, TInput>(path: string) {
    return {
        useSave: () => useLdrMutation(({ id, ...body }: TInput & { id?: number }) => apiData<T>(id ? `${path}/${id}` : path, { method: id ? 'PATCH' : 'POST', body })),
        useDelete: () => useLdrMutation((id: number) => apiData<void>(`${path}/${id}`, { method: 'DELETE' })),
    };
}

/* ---------- Tanggal spesial ---------- */

export function useSpecialDates() {
    return useQuery({ queryKey: ldrKeys.dates, queryFn: ({ signal }) => apiData<SpecialDate[]>('/special-dates', { signal }) });
}

export type SpecialDateInput = Partial<Pick<SpecialDate, 'title' | 'date' | 'kind' | 'repeats_yearly'>>;
export const specialDates = crud<SpecialDate, SpecialDateInput>('/special-dates');

/* ---------- Surat ---------- */

export function useLetters() {
    return useQuery({ queryKey: ldrKeys.letters, queryFn: ({ signal }) => apiData<Letter[]>('/letters', { signal }) });
}

export function useLetter(id: number) {
    return useQuery({ queryKey: ldrKeys.letter(id), queryFn: ({ signal }) => apiData<Letter>(`/letters/${id}`, { signal }) });
}

export type LetterInput = Partial<Pick<Letter, 'title' | 'content' | 'unlock_type' | 'unlock_at'>>;
export const letters = crud<Letter, LetterInput>('/letters');

export function useOpenLetter() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (id: number) => apiData<Letter>(`/letters/${id}/open`, { method: 'POST', body: {} }),
        onSuccess: (opened) => {
            queryClient.setQueryData(ldrKeys.letter(opened.id), opened);
            void queryClient.invalidateQueries({ queryKey: ldrKeys.letters });
        },
    });
}

/* ---------- Jadwal & ide date ---------- */

export function useDatePlans(scope: 'upcoming' | 'past' = 'upcoming') {
    return useQuery({ queryKey: ldrKeys.plans(scope), queryFn: ({ signal }) => apiData<DatePlan[]>(`/date-plans?scope=${scope}`, { signal }) });
}

export type DatePlanInput = Partial<Pick<DatePlan, 'title' | 'kind' | 'starts_at' | 'duration_minutes' | 'note' | 'meeting_id'>>;
export const datePlans = crud<DatePlan, DatePlanInput>('/date-plans');

export function useDateIdeas() {
    return useQuery({ queryKey: ldrKeys.ideas, queryFn: ({ signal }) => apiData<DateIdea[]>('/date-ideas', { signal }) });
}

export const dateIdeas = crud<DateIdea, { title: string }>('/date-ideas');

export function randomIdea(except?: number) {
    return apiData<DateIdea | null>(`/date-ideas/random${except ? `?except=${except}` : ''}`);
}
