import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { apiData } from '@/lib/api';
import type { HomeData, Mood, MoodKey, Question, StatusKey, UserStatus } from '@/lib/types';

export const homeKeys = {
    home: ['home'] as const,
};

/** Seluruh beranda dalam satu request; diperbarui tiap menit dan saat app dibuka lagi. */
export function useHome() {
    const query = useQuery({
        queryKey: homeKeys.home,
        queryFn: ({ signal }) => apiData<HomeData>('/home', { signal }),
        refetchInterval: 60_000,
    });

    // Angka di ikon app (Android/desktop, iOS 16.4+ terpasang) = notifikasi belum dibaca.
    const unread = query.data?.unread_notifications;
    useEffect(() => {
        if (unread === undefined || typeof navigator === 'undefined') return;
        if (unread > 0) void navigator.setAppBadge?.(unread).catch(() => undefined);
        else void navigator.clearAppBadge?.().catch(() => undefined);
    }, [unread]);

    return query;
}

/** Ubah sebagian data beranda di cache (hasil mutasi langsung terlihat). */
function usePatchHome() {
    const queryClient = useQueryClient();

    return (patch: (home: HomeData) => HomeData) => queryClient.setQueryData<HomeData>(homeKeys.home, (home) => (home ? patch(home) : home));
}

export function useSetMood() {
    const patch = usePatchHome();

    return useMutation({
        mutationFn: (body: { mood: MoodKey; note?: string | null }) => apiData<Mood>('/moods/today', { method: 'PUT', body }),
        onSuccess: (mood) => patch((home) => ({ ...home, me: { ...home.me, mood_today: mood } })),
    });
}

export function useAnswerQuestion() {
    const patch = usePatchHome();

    return useMutation({
        mutationFn: ({ id, ...body }: { id: number; answer?: string; answer_mode?: 'app' | 'call' }) =>
            apiData<Question>(`/questions/${id}/answer`, { method: 'PUT', body }),
        onSuccess: (question) => patch((home) => ({ ...home, question_today: question })),
    });
}

export function useSetStatus() {
    const patch = usePatchHome();

    return useMutation({
        mutationFn: (body: { status: StatusKey; note?: string | null; minutes?: number | null }) => apiData<UserStatus>('/status', { method: 'PUT', body }),
        onSuccess: (status) => patch((home) => ({ ...home, my_status: status })),
    });
}

export function useClearStatus() {
    const patch = usePatchHome();

    return useMutation({
        mutationFn: () => apiData<void>('/status', { method: 'DELETE' }),
        onSuccess: () => patch((home) => ({ ...home, my_status: null })),
    });
}

export interface MissingYouResult {
    id: number;
    message: string;
    sent_at: string | null;
    remaining_quota: number;
}

export function useMissingYou() {
    return useMutation({
        mutationFn: () => apiData<MissingYouResult>('/missing-you', { method: 'POST', body: {} }),
    });
}
