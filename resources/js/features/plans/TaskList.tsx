import { Check, Trash2 } from 'lucide-react';
import { motion } from 'motion/react';
import { useState } from 'react';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { formatDate, todayIn } from '@/lib/format';
import { haptic } from '@/lib/haptics';
import { ASSIGNEES } from '@/lib/plans';
import { useSession } from '@/lib/session';
import type { Task } from '@/lib/types';
import { useDeleteTask, useSaveTask } from './api';
import { TaskFormSheet } from './forms';

/** Daftar tugas: ketuk lingkaran untuk centang, ketuk judul untuk ubah. */
export function TaskList({ tasks, empty }: { tasks: Task[]; empty: string }) {
    const [editing, setEditing] = useState<Task | null>(null);
    const [deleting, setDeleting] = useState<Task | null>(null);
    const remove = useDeleteTask();

    if (tasks.length === 0) {
        return <p className="px-1 py-2 text-[15px] text-muted">{empty}</p>;
    }

    return (
        <>
            <ul className="space-y-1">
                {tasks.map((task) => (
                    <TaskRow key={task.id} task={task} onEdit={() => setEditing(task)} onDelete={() => setDeleting(task)} />
                ))}
            </ul>
            <TaskFormSheet open={editing !== null} onOpenChange={(open) => !open && setEditing(null)} initial={editing} />
            <ConfirmSheet
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title="Hapus tugas ini?"
                description={deleting?.title}
                loading={remove.isPending}
                onConfirm={() =>
                    deleting &&
                    remove.mutate(deleting.id, {
                        onSuccess: () => {
                            toast.success('Tugas dihapus.');
                            setDeleting(null);
                        },
                        onError: () => toast.error('Gagal menghapus tugas.'),
                    })
                }
            />
        </>
    );
}

function TaskRow({ task, onEdit, onDelete }: { task: Task; onEdit: () => void; onDelete: () => void }) {
    const { user, couple } = useSession();
    const save = useSaveTask();
    const [done, setDone] = useState(task.is_completed);
    const today = todayIn(user?.timezone ?? 'Asia/Jakarta');
    const overdue = !done && task.due_date !== null && task.due_date < today;
    const who = task.assignee === 'partner' ? (couple?.partner?.name ?? 'Dia') : ASSIGNEES[task.assignee];

    const toggle = () => {
        haptic(done ? 6 : [10, 30, 10]);
        const next = !done;
        setDone(next);
        save.mutate(
            { id: task.id, is_completed: next },
            {
                onSuccess: () => next && toast.success('Sip, satu beres ✅'),
                onError: (error) => {
                    setDone(!next);
                    toast.error(error instanceof ApiError ? error.message : 'Gagal menyimpan.');
                },
            },
        );
    };

    return (
        <li className="flex items-center gap-1 rounded-2xl">
            <motion.button
                type="button"
                role="checkbox"
                aria-checked={done}
                aria-label={`Selesai: ${task.title}`}
                whileTap={{ scale: 0.85 }}
                onClick={toggle}
                className="inline-flex size-11 shrink-0 items-center justify-center"
            >
                <span
                    className={cn(
                        'inline-flex size-6 items-center justify-center rounded-full ring-2 ring-inset transition-colors',
                        done ? 'bg-primary-strong text-on-primary ring-primary-strong' : 'ring-muted',
                    )}
                >
                    {done ? <Check aria-hidden className="size-4" strokeWidth={3} /> : null}
                </span>
            </motion.button>
            <button type="button" onClick={onEdit} className="min-w-0 flex-1 py-2 text-left">
                <span className={cn('block text-[15px] break-words', done && 'text-muted line-through')}>{task.title}</span>
                <span className="block text-xs text-muted">
                    {who}
                    {task.priority === 'high' ? ' · Penting' : ''}
                    {task.due_date ? <span className={cn(overdue && 'font-semibold text-danger')}> · {overdue ? 'Lewat ' : ''}{formatDate(task.due_date)}</span> : null}
                </span>
            </button>
            <button type="button" aria-label={`Hapus ${task.title}`} onClick={onDelete} className="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-surface-2">
                <Trash2 aria-hidden className="size-4" />
            </button>
        </li>
    );
}
