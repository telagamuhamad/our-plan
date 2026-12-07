import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError, apiData } from './api';
import { disablePush, usePush } from './push';
import { stageOf } from './stage';
import type { Couple, User } from './types';

export const sessionKeys = {
    me: ['me'] as const,
    couple: ['couple'] as const,
};

/** User login, atau null bila belum login (401 bukan error di sini). */
export function useMe() {
    return useQuery({
        queryKey: sessionKeys.me,
        queryFn: async ({ signal }) => {
            try {
                return await apiData<User>('/me', { signal });
            } catch (error) {
                if (error instanceof ApiError && error.status === 401) {
                    return null;
                }
                throw error;
            }
        },
        staleTime: 60_000,
    });
}

export function useCouple(enabled: boolean, options: { poll?: boolean } = {}) {
    return useQuery({
        queryKey: sessionKeys.couple,
        queryFn: ({ signal }) => apiData<Couple | null>('/couple', { signal }),
        enabled,
        staleTime: 30_000,
        // Saat menunggu pasangan join/konfirmasi.
        refetchInterval: options.poll ? 5_000 : false,
    });
}

/** Gabungan me + couple → tahap alur (guest/pairing/onboarding/app). */
export function useSession() {
    const me = useMe();
    const user = me.data ?? null;
    const couple = useCouple(user !== null);

    const loading = me.isPending || (user !== null && couple.isPending);
    const error = me.error ?? couple.error ?? null;

    return {
        user,
        couple: couple.data ?? null,
        loading,
        error,
        stage: loading ? null : stageOf(user, couple.data ?? null),
        refetch: () => Promise.all([me.refetch(), user ? couple.refetch() : null]),
    };
}

/**
 * True setelah user menekan Keluar sendiri (bukan sesi kedaluwarsa). Guard lalu mengarahkan ke
 * login tanpa ?next=, supaya akun berikutnya di HP itu tidak dilempar ke halaman terakhir.
 */
let loggedOutOnPurpose = false;

export function wasLoggedOutOnPurpose() {
    return loggedOutOnPurpose;
}

/** Simpan hasil login/register ke cache supaya guard langsung tahu tahapnya. */
export function useSetSession() {
    const queryClient = useQueryClient();

    return async (user: User) => {
        loggedOutOnPurpose = false;
        queryClient.setQueryData(sessionKeys.me, user);
        await queryClient.invalidateQueries({ queryKey: sessionKeys.couple });
    };
}

export function useLogout() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async () => {
            // HP bisa dipakai bergantian: push untuk akun ini berhenti dulu (selagi masih login).
            await disablePush().catch(() => undefined);
            usePush.setState({ state: null });
            await apiData<void>('/auth/logout', { method: 'POST' }).catch(() => undefined);
        },
        onSettled: async () => {
            loggedOutOnPurpose = true;
            // Set me = null dulu (guard langsung mengarahkan ke login), baru buang data lain.
            // Jangan queryClient.clear(): observer aktif kehilangan query-nya dan UI tidak ikut berubah.
            queryClient.setQueryData(sessionKeys.me, null);
            queryClient.removeQueries({ predicate: (query) => query.queryKey[0] !== sessionKeys.me[0] });
            // Data pribadi yang di-cache service worker ikut dihapus.
            if ('caches' in window) {
                await Promise.all(['api-v1', 'media'].map((name) => caches.delete(name)));
            }
        },
    });
}
