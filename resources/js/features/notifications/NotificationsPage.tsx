import { useInfiniteQuery, useMutation, useQueryClient, type InfiniteData } from '@tanstack/react-query';
import { ArrowLeft, BellOff, CheckCheck } from 'lucide-react';
import { Link, useNavigate } from 'react-router';
import { PageHeader } from '@/app/AppShell';
import { Avatar, Button, Card, EmptyState, Skeleton, toast } from '@/components/ui';
import { api, apiData } from '@/lib/api';
import { cn } from '@/lib/cn';
import { timeAgo } from '@/lib/format';
import type { AppNotification, CursorPage } from '@/lib/types';
import { homeKeys } from '@/features/home/api';

const notificationKeys = { list: ['notifications'] as const };

function useNotifications() {
    return useInfiniteQuery({
        queryKey: notificationKeys.list,
        queryFn: ({ pageParam, signal }) =>
            api<CursorPage<AppNotification>>(`/notifications?per_page=30${pageParam ? `&cursor=${encodeURIComponent(pageParam)}` : ''}`, { signal }),
        initialPageParam: null as string | null,
        getNextPageParam: (page) => page.meta.next_cursor,
    });
}

function useMarkRead() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (body: { ids: number[] } | { all: true }) => apiData<{ updated: number }>('/notifications/read', { method: 'POST', body }),
        onMutate: (body) => {
            const read = (notification: AppNotification) => ('all' in body || body.ids.includes(notification.id) ? { ...notification, is_read: true } : notification);
            queryClient.setQueryData<InfiniteData<CursorPage<AppNotification>>>(notificationKeys.list, (list) =>
                list ? { ...list, pages: list.pages.map((page) => ({ ...page, data: page.data.map(read) })) } : list,
            );
        },
        onSettled: () => {
            void queryClient.invalidateQueries({ queryKey: homeKeys.home });
            if ('clearAppBadge' in navigator) void navigator.clearAppBadge().catch(() => undefined);
        },
    });
}

/** Kotak masuk notifikasi di dalam app. Ketuk untuk membuka hal yang dimaksud. */
export function NotificationsPage() {
    const list = useNotifications();
    const markRead = useMarkRead();
    const navigate = useNavigate();
    const notifications = list.data?.pages.flatMap((page) => page.data) ?? [];
    const unread = notifications.some((notification) => !notification.is_read);

    const open = (notification: AppNotification) => {
        if (!notification.is_read) markRead.mutate({ ids: [notification.id] });
        void navigate(notification.path || '/');
    };

    return (
        <>
            <div className="pt-2">
                <Link to="/" className="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-full px-2 font-semibold text-muted hover:bg-surface-2">
                    <ArrowLeft aria-hidden className="size-5" /> Beranda
                </Link>
            </div>
            <PageHeader
                title="Notifikasi"
                action={
                    unread ? (
                        <Button
                            variant="ghost"
                            className="whitespace-nowrap"
                            icon={<CheckCheck aria-hidden className="size-4" />}
                            onClick={() => markRead.mutate({ all: true }, { onError: () => toast.error('Gagal menandai dibaca.') })}
                        >
                            Baca semua
                        </Button>
                    ) : null
                }
            />

            {list.isPending ? (
                <div className="space-y-2" aria-busy="true" aria-label="Memuat notifikasi">
                    {[0, 1, 2].map((index) => (
                        <Skeleton key={index} className="h-18 rounded-2xl" />
                    ))}
                </div>
            ) : list.isError ? (
                <Card>
                    <EmptyState icon={<BellOff />} title="Notifikasi belum bisa dimuat" action={<Button onClick={() => void list.refetch()}>Coba lagi</Button>} />
                </Card>
            ) : notifications.length === 0 ? (
                <Card>
                    <EmptyState icon={<BellOff />} title="Belum ada notifikasi" description="Reaksi, komentar, dan pesan kangen dari pasanganmu akan muncul di sini." />
                </Card>
            ) : (
                <Card className="p-1.5">
                    <ul>
                        {notifications.map((notification) => (
                            <li key={notification.id}>
                                <button
                                    type="button"
                                    onClick={() => open(notification)}
                                    className="flex w-full items-start gap-3 rounded-2xl p-3 text-left hover:bg-surface-2"
                                >
                                    {notification.actor ? (
                                        <Avatar name={notification.actor.name} src={notification.actor.avatar_url} size="sm" />
                                    ) : (
                                        <span aria-hidden className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-primary-soft">
                                            💌
                                        </span>
                                    )}
                                    <span className="min-w-0 flex-1">
                                        <span className={cn('block text-[15px] break-words', !notification.is_read && 'font-semibold')}>{notification.message}</span>
                                        <span className="block text-xs text-muted">{timeAgo(notification.created_at)}</span>
                                    </span>
                                    {!notification.is_read ? (
                                        <span className="mt-2 size-2.5 shrink-0 rounded-full bg-primary">
                                            <span className="sr-only">Belum dibaca</span>
                                        </span>
                                    ) : null}
                                </button>
                            </li>
                        ))}
                    </ul>
                    {list.hasNextPage ? (
                        <div className="flex justify-center p-2">
                            <Button variant="ghost" loading={list.isFetchingNextPage} onClick={() => void list.fetchNextPage()}>
                                Muat lebih banyak
                            </Button>
                        </div>
                    ) : null}
                </Card>
            )}
        </>
    );
}
