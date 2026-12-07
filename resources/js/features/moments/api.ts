import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type InfiniteData } from '@tanstack/react-query';
import { api, apiData } from '@/lib/api';
import type { Comment, CursorPage, Moment, ReactionKey } from '@/lib/types';
import { homeKeys } from '@/features/home/api';

export const momentKeys = {
    feed: ['moments', 'feed'] as const,
    detail: (id: number) => ['moments', 'detail', id] as const,
    comments: (id: number) => ['moments', 'comments', id] as const,
};

/** Feed momen, infinite scroll (cursor pagination), terbaru dulu. */
export function useMomentsFeed() {
    return useInfiniteQuery({
        queryKey: momentKeys.feed,
        queryFn: ({ pageParam, signal }) =>
            api<CursorPage<Moment>>(`/moments?per_page=15${pageParam ? `&cursor=${encodeURIComponent(pageParam)}` : ''}`, { signal }),
        initialPageParam: null as string | null,
        getNextPageParam: (page) => page.meta.next_cursor,
    });
}

export function useMoment(id: number) {
    const queryClient = useQueryClient();

    return useQuery({
        queryKey: momentKeys.detail(id),
        queryFn: ({ signal }) => apiData<Moment>(`/moments/${id}`, { signal }),
        // Tampilkan dulu versi dari feed (bila ada), sambil memuat yang terbaru.
        placeholderData: () =>
            queryClient
                .getQueryData<InfiniteData<CursorPage<Moment>>>(momentKeys.feed)
                ?.pages.flatMap((page) => page.data)
                .find((moment) => moment.id === id),
    });
}

/** Ganti satu momen di semua cache (feed, detail, beranda). */
function useReplaceMoment() {
    const queryClient = useQueryClient();

    return (id: number, update: (moment: Moment) => Moment | null) => {
        queryClient.setQueryData<InfiniteData<CursorPage<Moment>>>(momentKeys.feed, (feed) =>
            feed
                ? {
                      ...feed,
                      pages: feed.pages.map((page) => ({
                          ...page,
                          data: page.data.flatMap((moment) => (moment.id === id ? (update(moment) ?? []) : [moment])),
                      })),
                  }
                : feed,
        );
        queryClient.setQueryData<Moment>(momentKeys.detail(id), (moment) => (moment ? (update(moment) ?? undefined) : moment));
        void queryClient.invalidateQueries({ queryKey: homeKeys.home });
    };
}

export function useCreateMoment() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: ({ content, photo, voice }: { content: string; photo: File | null; voice?: { file: File; durationMs: number } | null }) => {
            const form = new FormData();
            form.append('type', voice ? 'voice' : photo ? 'photo' : 'text');
            if (content.trim()) form.append('content', content.trim());
            if (voice) {
                form.append('attachment', voice.file);
                form.append('duration_ms', String(Math.max(1, Math.round(voice.durationMs))));
            } else if (photo) form.append('attachment', photo);

            return apiData<Moment>('/moments', { method: 'POST', body: form });
        },
        onSuccess: (moment) => {
            queryClient.setQueryData<InfiniteData<CursorPage<Moment>>>(momentKeys.feed, (feed) =>
                feed ? { ...feed, pages: feed.pages.map((page, index) => (index === 0 ? { ...page, data: [moment, ...page.data] } : page)) } : feed,
            );
            void queryClient.invalidateQueries({ queryKey: homeKeys.home });
        },
    });
}

export function useDeleteMoment() {
    const replace = useReplaceMoment();

    return useMutation({
        mutationFn: (id: number) => apiData<void>(`/moments/${id}`, { method: 'DELETE' }),
        onSuccess: (_, id) => replace(id, () => null),
    });
}

/** Satu reaksi per orang: pilih emoji yang sama lagi = batal. Langsung terlihat (optimistis). */
export function useReact(moment: Moment) {
    const replace = useReplaceMoment();

    return useMutation({
        mutationFn: async (emoji: ReactionKey | null): Promise<Moment['reactions'] | null> => {
            if (emoji === null) {
                await apiData<void>(`/moments/${moment.id}/reaction`, { method: 'DELETE' });
                return null;
            }

            return apiData<Moment['reactions']>(`/moments/${moment.id}/reaction`, { method: 'PUT', body: { emoji } });
        },
        onMutate: (emoji) => {
            const previous = moment.reactions;
            const summary = { ...previous.summary };
            if (previous.mine) summary[previous.mine] = Math.max(0, (summary[previous.mine] ?? 1) - 1);
            if (emoji) summary[emoji] = (summary[emoji] ?? 0) + 1;
            for (const key of Object.keys(summary) as ReactionKey[]) if (!summary[key]) delete summary[key];

            replace(moment.id, (current) => ({ ...current, reactions: { summary, mine: emoji } }));

            return { previous };
        },
        onError: (_, __, context) => context && replace(moment.id, (current) => ({ ...current, reactions: context.previous })),
        onSuccess: (reactions) => reactions && replace(moment.id, (current) => ({ ...current, reactions })),
    });
}

export function useComments(momentId: number) {
    return useQuery({
        queryKey: momentKeys.comments(momentId),
        queryFn: ({ signal }) => apiData<Comment[]>(`/moments/${momentId}/comments?per_page=100`, { signal }),
    });
}

export function useAddComment(momentId: number) {
    const queryClient = useQueryClient();
    const replace = useReplaceMoment();

    return useMutation({
        mutationFn: (content: string) => apiData<Comment>(`/moments/${momentId}/comments`, { method: 'POST', body: { content } }),
        onSuccess: (comment) => {
            queryClient.setQueryData<Comment[]>(momentKeys.comments(momentId), (comments) => [...(comments ?? []), comment]);
            replace(momentId, (moment) => ({ ...moment, comments_count: moment.comments_count + 1 }));
        },
    });
}

export function useDeleteComment(momentId: number) {
    const queryClient = useQueryClient();
    const replace = useReplaceMoment();

    return useMutation({
        mutationFn: (commentId: number) => apiData<void>(`/moments/${momentId}/comments/${commentId}`, { method: 'DELETE' }),
        onSuccess: (_, commentId) => {
            queryClient.setQueryData<Comment[]>(momentKeys.comments(momentId), (comments) => comments?.filter((comment) => comment.id !== commentId));
            replace(momentId, (moment) => ({ ...moment, comments_count: Math.max(0, moment.comments_count - 1) }));
        },
    });
}
