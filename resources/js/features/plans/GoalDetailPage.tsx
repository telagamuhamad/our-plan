import { Pencil, Target, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { BackLink } from '@/components/BackLink';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { Button, Card, EmptyState, Skeleton, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { formatDate } from '@/lib/format';
import { GOAL_CATEGORIES, GOAL_STATUSES } from '@/lib/plans';
import type { Goal } from '@/lib/types';
import { useDeleteGoal, useGoal, useTasks } from './api';
import { GoalFormSheet, TaskFormSheet } from './forms';
import { GoalProgress } from './PlansPage';
import { TaskList } from './TaskList';

export function GoalDetailPage() {
    const id = Number(useParams().id);
    const goal = useGoal(id);
    const notFound = goal.error instanceof ApiError && goal.error.status === 404;

    return (
        <>
            <div className="mb-3 pt-2">
                <BackLink to="/plans?tab=goals" label="Rencana" />
            </div>
            {goal.data ? (
                <GoalDetailView goal={goal.data} />
            ) : goal.isPending ? (
                <Skeleton className="h-48 rounded-[var(--radius-card)]" aria-label="Memuat goal" />
            ) : (
                <Card>
                    <EmptyState icon={<Target />} title={notFound ? 'Goal tidak ditemukan' : 'Belum bisa dimuat'} action={notFound ? undefined : <Button onClick={() => void goal.refetch()}>Coba lagi</Button>} />
                </Card>
            )}
        </>
    );
}

function GoalDetailView({ goal }: { goal: Goal }) {
    const navigate = useNavigate();
    const tasks = useTasks({ goal_id: goal.id });
    const remove = useDeleteGoal();
    const [sheet, setSheet] = useState<'edit' | 'delete' | 'task' | null>(null);
    const category = goal.category ? GOAL_CATEGORIES[goal.category] : null;
    const pending = tasks.data?.filter((task) => !task.is_completed) ?? [];
    const done = tasks.data?.filter((task) => task.is_completed) ?? [];

    return (
        <div className="space-y-4 pb-8">
            <Card className="p-5">
                <p className="text-sm text-muted">
                    {category ? `${category.emoji} ${category.label} · ` : ''}
                    {GOAL_STATUSES[goal.status]}
                </p>
                <h1 className="mt-1 font-display text-[26px] leading-tight font-semibold">{goal.title}</h1>
                {goal.description ? <p className="mt-2 text-[15px] break-words whitespace-pre-wrap">{goal.description}</p> : null}
                <p className="mt-3 text-sm text-muted">
                    {goal.progress.completed_tasks} dari {goal.progress.total_tasks} tugas selesai
                    {goal.target_date ? ` · target ${formatDate(goal.target_date)}` : ''}
                </p>
                {goal.progress.total_tasks ? <GoalProgress goal={goal} /> : null}
                <div className="mt-4 flex gap-2">
                    <Button variant="ghost" icon={<Pencil aria-hidden className="size-4" />} onClick={() => setSheet('edit')}>
                        Ubah
                    </Button>
                    <Button variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={() => setSheet('delete')}>
                        Hapus
                    </Button>
                </div>
            </Card>

            <section aria-labelledby="goal-tasks">
                <h2 id="goal-tasks" className="mb-2 px-1 text-sm font-semibold text-muted">
                    Langkah-langkahnya
                </h2>
                <Card className="p-1.5">
                    {tasks.isPending ? <Skeleton className="m-2 h-10 rounded-xl" /> : <TaskList tasks={[...pending, ...done]} empty="Pecah goal ini jadi tugas-tugas kecil." />}
                    <button type="button" onClick={() => setSheet('task')} className="min-h-11 w-full rounded-2xl px-3 text-left text-[15px] font-semibold text-primary-strong hover:bg-surface-2">
                        + Tambah tugas
                    </button>
                </Card>
            </section>

            <GoalFormSheet open={sheet === 'edit'} onOpenChange={(open) => !open && setSheet(null)} initial={goal} />
            <TaskFormSheet open={sheet === 'task'} onOpenChange={(open) => !open && setSheet(null)} goalId={goal.id} />
            <ConfirmSheet
                open={sheet === 'delete'}
                onOpenChange={(open) => !open && setSheet(null)}
                title="Hapus goal ini?"
                description="Semua tugas di dalamnya ikut terhapus. Tidak bisa dibatalkan."
                loading={remove.isPending}
                onConfirm={() =>
                    remove.mutate(goal.id, {
                        onSuccess: () => {
                            toast.success('Goal dihapus.');
                            void navigate('/plans?tab=goals', { replace: true });
                        },
                        onError: () => toast.error('Gagal menghapus.'),
                    })
                }
            />
        </div>
    );
}
