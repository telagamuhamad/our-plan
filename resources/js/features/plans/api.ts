import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, apiData } from '@/lib/api';
import { compressImage } from '@/lib/image';
import type { GalleryItem, Goal, Journal, MeetingDetail, MeetingStories, Task, Trip, TripPhoto } from '@/lib/types';
import { homeKeys } from '@/features/home/api';

/** Semua key diawali 'plans': setelah perubahan apa pun, cukup invalidasi prefiks ini (data berdua kecil). */
export const planKeys = {
    all: ['plans'] as const,
    meetings: ['plans', 'meetings'] as const,
    meeting: (id: number) => ['plans', 'meeting', id] as const,
    stories: (id: number) => ['plans', 'stories', id] as const,
    trips: (params: string) => ['plans', 'trips', params] as const,
    trip: (id: number) => ['plans', 'trip', id] as const,
    photos: (tripId: number) => ['plans', 'photos', tripId] as const,
    journals: (params: string) => ['plans', 'journals', params] as const,
    goals: ['plans', 'goals'] as const,
    goal: (id: number) => ['plans', 'goal', id] as const,
    tasks: (params: string) => ['plans', 'tasks', params] as const,
    gallery: (source: string) => ['plans', 'gallery', source] as const,
};

function query(params: Record<string, string | number | boolean | null | undefined>): string {
    const search = new URLSearchParams();
    for (const [key, value] of Object.entries(params)) {
        if (value !== null && value !== undefined && value !== '') search.set(key, String(value === true ? 1 : value === false ? 0 : value));
    }

    return search.toString();
}

/** Mutasi yang menyegarkan semua data rencana + beranda (countdown, momen) setelah berhasil. */
function usePlanMutation<TVars, TData>(fn: (vars: TVars) => Promise<TData>) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: fn,
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: planKeys.all });
            void queryClient.invalidateQueries({ queryKey: homeKeys.home });
        },
    });
}

/* ---------- Ketemuan ---------- */

export function useMeetings() {
    return useQuery({ queryKey: planKeys.meetings, queryFn: ({ signal }) => apiData<MeetingDetail[]>('/meetings?per_page=100', { signal }) });
}

export function useMeeting(id: number) {
    return useQuery({ queryKey: planKeys.meeting(id), queryFn: ({ signal }) => apiData<MeetingDetail>(`/meetings/${id}`, { signal }) });
}

export type MeetingInput = Partial<{
    location: string;
    start_date: string;
    end_date: string;
    note: string | null;
    travelling_user_id: number | null;
    is_departure_transport_ready: boolean;
    is_return_transport_ready: boolean;
    is_rest_place_ready: boolean;
}>;

export function useSaveMeeting() {
    return usePlanMutation(({ id, ...body }: MeetingInput & { id?: number }) =>
        apiData<MeetingDetail>(id ? `/meetings/${id}` : '/meetings', { method: id ? 'PATCH' : 'POST', body }),
    );
}

/** Centang persiapan: langsung terlihat, dibatalkan bila gagal. */
export function useToggleChecklist(meeting: MeetingDetail) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (body: MeetingInput) => apiData<MeetingDetail>(`/meetings/${meeting.id}`, { method: 'PATCH', body }),
        onMutate: (body) => {
            const previous = queryClient.getQueryData<MeetingDetail>(planKeys.meeting(meeting.id));
            const checklist = {
                departure_transport: body.is_departure_transport_ready ?? meeting.checklist.departure_transport,
                return_transport: body.is_return_transport_ready ?? meeting.checklist.return_transport,
                rest_place: body.is_rest_place_ready ?? meeting.checklist.rest_place,
            };
            queryClient.setQueryData<MeetingDetail>(planKeys.meeting(meeting.id), (current) =>
                current ? { ...current, checklist, checklist_ready: Object.values(checklist).filter(Boolean).length } : current,
            );

            return { previous };
        },
        onError: (_, __, context) => queryClient.setQueryData(planKeys.meeting(meeting.id), context?.previous),
        onSuccess: (updated) => queryClient.setQueryData(planKeys.meeting(meeting.id), updated),
        onSettled: () => {
            void queryClient.invalidateQueries({ queryKey: planKeys.meetings });
            void queryClient.invalidateQueries({ queryKey: homeKeys.home });
        },
    });
}

export function useDeleteMeeting() {
    return usePlanMutation((id: number) => apiData<void>(`/meetings/${id}`, { method: 'DELETE' }));
}

/* ---------- Cerita Ketemuan ---------- */

export function useStories(meetingId: number) {
    return useQuery({ queryKey: planKeys.stories(meetingId), queryFn: ({ signal }) => apiData<MeetingStories>(`/meetings/${meetingId}/stories`, { signal }) });
}

function useStoryMutation<TVars>(meetingId: number, fn: (vars: TVars) => Promise<MeetingStories | void>) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: fn,
        onSuccess: (stories) => {
            if (stories) queryClient.setQueryData(planKeys.stories(meetingId), stories);
            else void queryClient.invalidateQueries({ queryKey: planKeys.stories(meetingId) });
            void queryClient.invalidateQueries({ queryKey: planKeys.gallery('all') });
        },
    });
}

export function useWriteStory(meetingId: number) {
    return useStoryMutation(meetingId, (highlight: string) =>
        apiData<MeetingStories>(`/meetings/${meetingId}/stories/mine`, { method: 'PUT', body: { highlight } }),
    );
}

export function useDeleteStory(meetingId: number) {
    return useStoryMutation(meetingId, () => apiData<void>(`/meetings/${meetingId}/stories/mine`, { method: 'DELETE' }));
}

export function useAddStoryPhoto(meetingId: number) {
    return useStoryMutation(meetingId, async (file: File) => {
        const form = new FormData();
        form.append('photo', await compressImage(file));

        return apiData<MeetingStories>(`/meetings/${meetingId}/stories/mine/photos`, { method: 'POST', body: form });
    });
}

export function useDeleteStoryPhoto(meetingId: number) {
    return useStoryMutation(meetingId, (photoId: number) =>
        apiData<MeetingStories>(`/meetings/${meetingId}/stories/mine/photos/${photoId}`, { method: 'DELETE' }),
    );
}

/* ---------- Perjalanan, foto, jurnal ---------- */

export function useTrips(params: { meeting_id?: number } = {}) {
    const qs = query({ per_page: 100, ...params });

    return useQuery({ queryKey: planKeys.trips(qs), queryFn: ({ signal }) => apiData<Trip[]>(`/trips?${qs}`, { signal }) });
}

export function useTrip(id: number) {
    return useQuery({ queryKey: planKeys.trip(id), queryFn: ({ signal }) => apiData<Trip>(`/trips/${id}`, { signal }) });
}

export type TripInput = Partial<{ destination: string; visit_date: string | null; meeting_id: number | null; completed: boolean }>;

export function useSaveTrip() {
    return usePlanMutation(({ id, ...body }: TripInput & { id?: number }) => apiData<Trip>(id ? `/trips/${id}` : '/trips', { method: id ? 'PATCH' : 'POST', body }));
}

export function useDeleteTrip() {
    return usePlanMutation((id: number) => apiData<void>(`/trips/${id}`, { method: 'DELETE' }));
}

export function useTripPhotos(tripId: number) {
    return useQuery({ queryKey: planKeys.photos(tripId), queryFn: ({ signal }) => apiData<TripPhoto[]>(`/trips/${tripId}/photos?per_page=100`, { signal }) });
}

/** Unggah banyak foto (maks. 10 per request), dikompres dulu di HP. */
export function useUploadTripPhotos(tripId: number) {
    return usePlanMutation(async (files: File[]) => {
        const form = new FormData();
        for (const file of await Promise.all(files.map((file) => compressImage(file)))) form.append('photos[]', file);

        return apiData<TripPhoto[]>(`/trips/${tripId}/photos`, { method: 'POST', body: form });
    });
}

export function useUpdatePhotoCaption(tripId: number) {
    return usePlanMutation(({ id, caption }: { id: number; caption: string | null }) =>
        apiData<TripPhoto>(`/trips/${tripId}/photos/${id}`, { method: 'PATCH', body: { caption } }),
    );
}

export function useDeleteTripPhoto(tripId: number) {
    return usePlanMutation((id: number) => apiData<void>(`/trips/${tripId}/photos/${id}`, { method: 'DELETE' }));
}

export function useJournals(params: { trip_id?: number } = {}) {
    const qs = query({ per_page: 100, ...params });

    return useQuery({ queryKey: planKeys.journals(qs), queryFn: ({ signal }) => apiData<Journal[]>(`/journals?${qs}`, { signal }) });
}

export type JournalInput = Partial<Pick<Journal, 'trip_id' | 'title' | 'content' | 'journal_date' | 'mood' | 'weather' | 'location'>>;

export function useSaveJournal() {
    return usePlanMutation(({ id, ...body }: JournalInput & { id?: number }) =>
        apiData<Journal>(id ? `/journals/${id}` : '/journals', { method: id ? 'PATCH' : 'POST', body }),
    );
}

export function useFavoriteJournal() {
    return usePlanMutation((id: number) => apiData<Journal>(`/journals/${id}/favorite`, { method: 'POST', body: {} }));
}

export function useDeleteJournal() {
    return usePlanMutation((id: number) => apiData<void>(`/journals/${id}`, { method: 'DELETE' }));
}

/* ---------- Goals & tugas ---------- */

export function useGoals() {
    return useQuery({ queryKey: planKeys.goals, queryFn: ({ signal }) => apiData<Goal[]>('/goals?per_page=100', { signal }) });
}

export function useGoal(id: number) {
    return useQuery({ queryKey: planKeys.goal(id), queryFn: ({ signal }) => apiData<Goal>(`/goals/${id}`, { signal }) });
}

export type GoalInput = Partial<Pick<Goal, 'title' | 'description' | 'category' | 'status' | 'target_date'>>;

export function useSaveGoal() {
    return usePlanMutation(({ id, ...body }: GoalInput & { id?: number }) => apiData<Goal>(id ? `/goals/${id}` : '/goals', { method: id ? 'PATCH' : 'POST', body }));
}

export function useDeleteGoal() {
    return usePlanMutation((id: number) => apiData<void>(`/goals/${id}`, { method: 'DELETE' }));
}

export type TaskFilter = { assignee?: 'me' | 'partner' | 'all'; status?: 'pending' | 'completed'; goal_id?: number };

export function useTasks(filter: TaskFilter = {}) {
    const qs = query({ per_page: 100, ...filter });

    return useQuery({ queryKey: planKeys.tasks(qs), queryFn: ({ signal }) => apiData<Task[]>(`/tasks?${qs}`, { signal }) });
}

export type TaskInput = Partial<Pick<Task, 'title' | 'description' | 'priority' | 'due_date' | 'assignee' | 'goal_id' | 'is_completed'>>;

export function useSaveTask() {
    return usePlanMutation(({ id, ...body }: TaskInput & { id?: number }) => apiData<Task>(id ? `/tasks/${id}` : '/tasks', { method: id ? 'PATCH' : 'POST', body }));
}

export function useDeleteTask() {
    return usePlanMutation((id: number) => apiData<void>(`/tasks/${id}`, { method: 'DELETE' }));
}

/* ---------- Galeri ---------- */

interface GalleryPage {
    data: GalleryItem[];
    meta: { current_page: number; has_more: boolean; per_page: number };
}

export function useGallery(source: 'all' | 'trip' | 'moment' | 'story' = 'all') {
    return useInfiniteQuery({
        queryKey: planKeys.gallery(source),
        queryFn: ({ pageParam, signal }) => api<GalleryPage>(`/gallery?${query({ source, page: pageParam, per_page: 60 })}`, { signal }),
        initialPageParam: 1,
        getNextPageParam: (page) => (page.meta.has_more ? page.meta.current_page + 1 : undefined),
    });
}
