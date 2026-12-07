import { CalendarHeart, ChevronRight, Images, LayoutGrid, Luggage, MapPin, Target } from 'lucide-react';
import { useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { PageHeader } from '@/app/AppShell';
import { Fab } from '@/components/Fab';
import { Button, Card, Chip, EmptyState, Skeleton } from '@/components/ui';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { GOAL_CATEGORIES, GOAL_STATUSES, dateRange } from '@/lib/plans';
import type { Goal, MeetingDetail, Trip } from '@/lib/types';
import { DatesTab } from '@/features/ldr/DatesTab';
import { useGoals, useMeetings, useTasks, useTrips, type TaskFilter } from './api';
import { GoalFormSheet, MeetingFormSheet, TaskFormSheet, TripFormSheet } from './forms';
import { TaskList } from './TaskList';

type Tab = 'meetings' | 'trips' | 'dates' | 'goals';

const TABS: { key: Tab; label: string }[] = [
    { key: 'meetings', label: 'Ketemuan' },
    { key: 'trips', label: 'Jalan-jalan' },
    { key: 'dates', label: 'Jadwal' },
    { key: 'goals', label: 'Goals' },
];

/** Tab Rencana: ketemuan, perjalanan (+ foto & jurnal), goals & tugas. Tab aktif disimpan di ?tab=. */
export function PlansPage() {
    const [params, setParams] = useSearchParams();
    const tab = (TABS.find((item) => item.key === params.get('tab'))?.key ?? 'meetings') as Tab;
    const [creating, setCreating] = useState<Tab | 'task' | null>(null);

    return (
        <>
            <PageHeader
                title="Rencana"
                subtitle="Ketemuan, jadwal, dan target"
                action={
                    <Link to="/gallery" className="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-full bg-surface-2 px-4 text-sm font-semibold">
                        <LayoutGrid aria-hidden className="size-4" /> Galeri
                    </Link>
                }
            />

            <div role="tablist" aria-label="Bagian rencana" className="mb-4 grid grid-cols-4 gap-1 rounded-full bg-surface-2 p-1">
                {TABS.map((item) => (
                    <button
                        key={item.key}
                        type="button"
                        role="tab"
                        aria-selected={tab === item.key}
                        onClick={() => setParams({ tab: item.key }, { replace: true })}
                        className={cn(
                            'min-h-10 rounded-full px-1 text-sm font-semibold transition-colors',
                            tab === item.key ? 'bg-surface text-text shadow-[0_1px_4px_rgb(28_25_23/0.12)]' : 'text-muted',
                        )}
                    >
                        {item.label}
                    </button>
                ))}
            </div>

            <div role="tabpanel" aria-label={TABS.find((item) => item.key === tab)?.label} className="pb-16">
                {tab === 'meetings' ? <MeetingsTab onCreate={() => setCreating('meetings')} /> : null}
                {tab === 'trips' ? <TripsTab onCreate={() => setCreating('trips')} /> : null}
                {tab === 'dates' ? <DatesTab creating={creating === 'dates'} onCreatingChange={(open) => setCreating(open ? 'dates' : null)} /> : null}
                {tab === 'goals' ? <GoalsTab onCreateGoal={() => setCreating('goals')} onCreateTask={() => setCreating('task')} /> : null}
            </div>

            <Fab label={tab === 'meetings' ? 'Tambah ketemuan' : tab === 'trips' ? 'Tambah perjalanan' : tab === 'dates' ? 'Tambah jadwal' : 'Tambah tugas'} onClick={() => setCreating(tab === 'goals' ? 'task' : tab)} />

            <MeetingFormSheet open={creating === 'meetings'} onOpenChange={(open) => !open && setCreating(null)} />
            <TripFormSheet open={creating === 'trips'} onOpenChange={(open) => !open && setCreating(null)} />
            <GoalFormSheet open={creating === 'goals'} onOpenChange={(open) => !open && setCreating(null)} />
            <TaskFormSheet open={creating === 'task'} onOpenChange={(open) => !open && setCreating(null)} />
        </>
    );
}

function ListSkeleton() {
    return (
        <div className="space-y-3" aria-busy="true" aria-label="Memuat">
            {[0, 1, 2].map((index) => (
                <Skeleton key={index} className="h-20 rounded-[var(--radius-card)]" />
            ))}
        </div>
    );
}

function LoadError({ onRetry }: { onRetry: () => void }) {
    return (
        <Card>
            <EmptyState icon={<CalendarHeart />} title="Belum bisa dimuat" description="Periksa koneksi, lalu coba lagi." action={<Button onClick={onRetry}>Coba lagi</Button>} />
        </Card>
    );
}

function SectionTitle({ children }: { children: React.ReactNode }) {
    return <h2 className="mt-5 mb-2 px-1 text-sm font-semibold text-muted first:mt-0">{children}</h2>;
}

/* ---------- Ketemuan ---------- */

function MeetingsTab({ onCreate }: { onCreate: () => void }) {
    const meetings = useMeetings();

    if (meetings.isPending) return <ListSkeleton />;
    if (meetings.isError) return <LoadError onRetry={() => void meetings.refetch()} />;

    const all = meetings.data;
    const coming = all.filter((m) => m.status !== 'done').sort((a, b) => (a.start_date ?? '9999').localeCompare(b.start_date ?? '9999'));
    const past = all.filter((m) => m.status === 'done');

    if (all.length === 0) {
        return (
            <Card>
                <EmptyState icon={<Luggage />} title="Belum ada rencana ketemu" description="Tentukan tanggalnya, hitung mundurnya muncul di beranda kalian berdua." action={<Button onClick={onCreate}>Rencanakan ketemuan</Button>} />
            </Card>
        );
    }

    return (
        <>
            {coming.length ? (
                <>
                    <SectionTitle>Akan datang</SectionTitle>
                    <div className="space-y-3">
                        {coming.map((meeting) => (
                            <MeetingCard key={meeting.id} meeting={meeting} />
                        ))}
                    </div>
                </>
            ) : null}
            {past.length ? (
                <>
                    <SectionTitle>Kenangan</SectionTitle>
                    <div className="space-y-3">
                        {past.map((meeting) => (
                            <MeetingCard key={meeting.id} meeting={meeting} />
                        ))}
                    </div>
                </>
            ) : null}
        </>
    );
}

export function MeetingBadge({ meeting }: { meeting: MeetingDetail }) {
    const text =
        meeting.status === 'ongoing'
            ? 'Sedang bersama 💞'
            : meeting.status === 'upcoming'
              ? meeting.days_until === 0
                  ? 'Hari ini!'
                  : meeting.days_until === 1
                    ? 'Besok!'
                    : `${meeting.days_until} hari lagi`
              : meeting.status === 'done'
                ? 'Selesai'
                : 'Belum dijadwalkan';

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center rounded-full px-2.5 py-1 text-xs font-semibold',
                meeting.status === 'done' ? 'bg-surface-2 text-muted' : 'bg-[color-mix(in_srgb,var(--accent-2)_24%,transparent)] text-text',
            )}
        >
            {text}
        </span>
    );
}

function MeetingCard({ meeting }: { meeting: MeetingDetail }) {
    return (
        <Link to={`/plans/meetings/${meeting.id}`} className="block">
            <Card className="flex items-center gap-3 p-4">
                <span aria-hidden className="inline-flex size-11 shrink-0 items-center justify-center rounded-2xl bg-[color-mix(in_srgb,var(--accent-2)_20%,transparent)] text-xl">
                    {meeting.status === 'done' ? '💞' : '🧳'}
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block truncate font-semibold">{meeting.location ?? 'Ketemuan'}</span>
                    <span className="block text-sm text-muted">{dateRange(meeting.start_date, meeting.end_date)}</span>
                    {meeting.status !== 'done' ? (
                        <span className="block text-xs text-muted">
                            Persiapan {meeting.checklist_ready}/{meeting.checklist_total}
                        </span>
                    ) : null}
                </span>
                <MeetingBadge meeting={meeting} />
            </Card>
        </Link>
    );
}

/* ---------- Perjalanan ---------- */

function TripsTab({ onCreate }: { onCreate: () => void }) {
    const trips = useTrips();

    if (trips.isPending) return <ListSkeleton />;
    if (trips.isError) return <LoadError onRetry={() => void trips.refetch()} />;

    if (trips.data.length === 0) {
        return (
            <Card>
                <EmptyState icon={<MapPin />} title="Belum ada rencana jalan" description="Catat tempat yang mau kalian datangi, lalu simpan foto dan jurnalnya di sini." action={<Button onClick={onCreate}>Tambah tempat</Button>} />
            </Card>
        );
    }

    const planned = trips.data.filter((trip) => !trip.completed);
    const visited = trips.data.filter((trip) => trip.completed);

    return (
        <>
            {planned.length ? (
                <>
                    <SectionTitle>Mau ke sana</SectionTitle>
                    <TripGrid trips={planned} />
                </>
            ) : null}
            {visited.length ? (
                <>
                    <SectionTitle>Sudah dikunjungi</SectionTitle>
                    <TripGrid trips={visited} />
                </>
            ) : null}
        </>
    );
}

export function TripGrid({ trips }: { trips: Trip[] }) {
    return (
        <ul className="grid grid-cols-2 gap-3">
            {trips.map((trip) => (
                <li key={trip.id}>
                    <Link to={`/plans/trips/${trip.id}`} className="block">
                        <Card className="overflow-hidden p-0">
                            <div className="aspect-[4/3] bg-surface-2">
                                {trip.cover_thumb_url ? (
                                    <img src={trip.cover_thumb_url} alt="" loading="lazy" className="size-full object-cover" />
                                ) : (
                                    <div className="flex size-full items-center justify-center text-muted">
                                        <Images aria-hidden className="size-7" />
                                    </div>
                                )}
                            </div>
                            <div className="p-3">
                                <p className="truncate font-semibold">{trip.destination}</p>
                                <p className="truncate text-xs text-muted">
                                    {[trip.visit_date ? formatDate(trip.visit_date) : null, trip.photos_count ? `${trip.photos_count} foto` : null].filter(Boolean).join(' · ') || 'Belum ada tanggal'}
                                </p>
                            </div>
                        </Card>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

/* ---------- Goals & tugas ---------- */

const TASK_FILTERS: { key: NonNullable<TaskFilter['assignee']>; label: string }[] = [
    { key: 'all', label: 'Semua' },
    { key: 'me', label: 'Tugasku' },
    { key: 'partner', label: 'Tugas dia' },
];

function GoalsTab({ onCreateGoal, onCreateTask }: { onCreateGoal: () => void; onCreateTask: () => void }) {
    const [assignee, setAssignee] = useState<NonNullable<TaskFilter['assignee']>>('all');
    const [showDone, setShowDone] = useState(false);
    const tasks = useTasks({ assignee, status: showDone ? 'completed' : 'pending' });
    const goals = useGoals();

    return (
        <>
            <div className="mb-2 flex items-center justify-between gap-2 px-1">
                <h2 className="text-sm font-semibold text-muted">Tugas</h2>
                <button type="button" className="min-h-9 text-sm font-semibold text-primary-strong" onClick={() => setShowDone(!showDone)}>
                    {showDone ? 'Lihat yang belum' : 'Lihat yang selesai'}
                </button>
            </div>
            <div className="mb-2 flex gap-2 overflow-x-auto" role="group" aria-label="Filter tugas">
                {TASK_FILTERS.map((filter) => (
                    <Chip key={filter.key} selected={assignee === filter.key} onClick={() => setAssignee(filter.key)}>
                        {filter.label}
                    </Chip>
                ))}
            </div>
            <Card className="p-1.5">
                {tasks.isPending ? (
                    <Skeleton className="m-2 h-10 rounded-xl" />
                ) : tasks.isError ? (
                    <p className="p-3 text-[15px] text-muted">Tugas belum bisa dimuat.</p>
                ) : (
                    <TaskList tasks={tasks.data} empty={showDone ? 'Belum ada tugas yang selesai.' : 'Tidak ada tugas yang menunggu. 🎉'} />
                )}
                {!showDone ? (
                    <button type="button" onClick={onCreateTask} className="min-h-11 w-full rounded-2xl px-3 text-left text-[15px] font-semibold text-primary-strong hover:bg-surface-2">
                        + Tambah tugas
                    </button>
                ) : null}
            </Card>

            <div className="mt-6 mb-2 flex items-center justify-between gap-2 px-1">
                <h2 className="text-sm font-semibold text-muted">Goals berdua</h2>
                <button type="button" className="min-h-9 text-sm font-semibold text-primary-strong" onClick={onCreateGoal}>
                    + Goal baru
                </button>
            </div>
            {goals.isPending ? (
                <ListSkeleton />
            ) : goals.isError ? (
                <LoadError onRetry={() => void goals.refetch()} />
            ) : goals.data.length === 0 ? (
                <Card>
                    <EmptyState icon={<Target />} title="Belum ada goal" description="Impian besar berdua, dipecah jadi tugas kecil." action={<Button onClick={onCreateGoal}>Buat goal</Button>} />
                </Card>
            ) : (
                <div className="space-y-3">
                    {goals.data.map((goal) => (
                        <GoalCard key={goal.id} goal={goal} />
                    ))}
                </div>
            )}
        </>
    );
}

export function GoalProgress({ goal }: { goal: Goal }) {
    const percent = Math.round(goal.progress.percentage);

    return (
        <div className="mt-3 h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100} aria-label={`Progres ${goal.title}`}>
            <div className="h-full rounded-full bg-accent" style={{ width: `${percent}%` }} />
        </div>
    );
}

function GoalCard({ goal }: { goal: Goal }) {
    const category = goal.category ? GOAL_CATEGORIES[goal.category] : null;

    return (
        <Link to={`/plans/goals/${goal.id}`} className="block">
            <Card className="p-4">
                <div className="flex items-center gap-3">
                    <span aria-hidden className="text-2xl">
                        {category?.emoji ?? '🎯'}
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className={cn('block truncate font-semibold', goal.status === 'cancelled' && 'text-muted line-through')}>{goal.title}</span>
                        <span className="block text-sm text-muted">
                            {GOAL_STATUSES[goal.status]} · {goal.progress.completed_tasks}/{goal.progress.total_tasks} tugas
                            {goal.target_date ? ` · ${formatDate(goal.target_date)}` : ''}
                        </span>
                    </span>
                    <ChevronRight aria-hidden className="size-5 shrink-0 text-muted" />
                </div>
                {goal.progress.total_tasks ? <GoalProgress goal={goal} /> : null}
            </Card>
        </Link>
    );
}
