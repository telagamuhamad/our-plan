import { CalendarHeart, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { BackLink } from '@/components/BackLink';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { Fab } from '@/components/Fab';
import { FormSheet, useResetOnOpen } from '@/components/FormSheet';
import { Button, Card, Chip, EmptyState, Skeleton, TextField, toast } from '@/components/ui';
import { formatDate } from '@/lib/format';
import type { SpecialDate, SpecialDateKind } from '@/lib/types';
import { useFormErrors } from '@/lib/useFormErrors';
import { specialDates, useSpecialDates } from './api';

export const KINDS: Record<SpecialDateKind, { emoji: string; label: string }> = {
    anniversary: { emoji: '💞', label: 'Anniversary' },
    birthday: { emoji: '🎂', label: 'Ulang tahun' },
    other: { emoji: '⭐', label: 'Lainnya' },
};

export function countdownLabel(days: number | null): string {
    if (days === null) return 'Sudah lewat';
    if (days === 0) return 'Hari ini!';
    if (days === 1) return 'Besok';

    return `${days} hari lagi`;
}

export function SpecialDatesPage() {
    const dates = useSpecialDates();
    const [editing, setEditing] = useState<SpecialDate | 'new' | null>(null);

    return (
        <>
            <div className="pt-2">
                <BackLink to="/us" label="Kita" />
            </div>
            <header className="mt-1 mb-4">
                <h1 className="font-display text-[28px] leading-tight font-semibold">Tanggal spesial</h1>
                <p className="mt-1 text-[15px] text-muted">Diingatkan H-7, H-1, dan di harinya</p>
            </header>

            {dates.isPending ? (
                <Skeleton className="h-40 rounded-[var(--radius-card)]" aria-label="Memuat" />
            ) : !dates.data?.length ? (
                <Card>
                    <EmptyState icon={<CalendarHeart />} title="Belum ada tanggal" description="Anniversary, ulang tahun, hari pertama ketemu…" action={<Button onClick={() => setEditing('new')}>Tambah tanggal</Button>} />
                </Card>
            ) : (
                <ul className="space-y-3 pb-16">
                    {dates.data.map((date) => (
                        <li key={date.id}>
                            <button type="button" onClick={() => setEditing(date)} className="block w-full text-left">
                                <Card className="flex items-center gap-3 p-4">
                                    <span aria-hidden className="text-2xl">
                                        {KINDS[date.kind].emoji}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-semibold">{date.title}</span>
                                        <span className="block text-sm text-muted">
                                            {formatDate(date.next_date ?? date.date)}
                                            {date.years ? ` · ke-${date.years}` : ''}
                                        </span>
                                    </span>
                                    <span className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold ${date.days_until !== null && date.days_until <= 7 ? 'bg-primary-soft text-on-primary-soft' : 'bg-surface-2 text-muted'}`}>
                                        {countdownLabel(date.days_until)}
                                    </span>
                                </Card>
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <Fab label="Tambah tanggal spesial" onClick={() => setEditing('new')} />
            <SpecialDateSheet initial={editing === 'new' ? null : editing} open={editing !== null} onOpenChange={(open) => !open && setEditing(null)} />
        </>
    );
}

function SpecialDateSheet({ open, onOpenChange, initial }: { open: boolean; onOpenChange: (open: boolean) => void; initial: SpecialDate | null }) {
    const save = specialDates.useSave();
    const remove = specialDates.useDelete();
    const form = useFormErrors(['title', 'date', 'kind']);
    const [title, setTitle] = useState('');
    const [date, setDate] = useState('');
    const [kind, setKind] = useState<SpecialDateKind>('anniversary');
    const [yearly, setYearly] = useState(true);
    const [confirming, setConfirming] = useState(false);

    useResetOnOpen(open, () => {
        form.clear();
        setTitle(initial?.title ?? '');
        setDate(initial?.date ?? '');
        setKind(initial?.kind ?? 'anniversary');
        setYearly(initial?.repeats_yearly ?? true);
    });

    const submit = () =>
        save.mutate(
            { id: initial?.id, title: title.trim(), date, kind, repeats_yearly: yearly },
            {
                onSuccess: () => {
                    toast.success('Tanggal disimpan. 🗓️');
                    onOpenChange(false);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <>
            <FormSheet open={open && !confirming} onOpenChange={onOpenChange} title={initial ? 'Ubah tanggal' : 'Tanggal spesial'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
                <div role="radiogroup" aria-label="Jenis" className="flex flex-wrap gap-2">
                    {(Object.keys(KINDS) as SpecialDateKind[]).map((key) => (
                        <Chip key={key} role="radio" aria-checked={kind === key} selected={kind === key} onClick={() => setKind(key)}>
                            {KINDS[key].emoji} {KINDS[key].label}
                        </Chip>
                    ))}
                </div>
                <TextField label="Nama" placeholder="mis. Anniversary jadian" value={title} maxLength={100} onChange={(e) => setTitle(e.target.value)} error={form.errors.title} required />
                <TextField label="Tanggal" type="date" value={date} onChange={(e) => setDate(e.target.value)} error={form.errors.date} required />
                <label className="flex min-h-11 items-center gap-3 text-[15px]">
                    <input type="checkbox" className="size-5 accent-[var(--primary-strong)]" checked={yearly} onChange={(e) => setYearly(e.target.checked)} />
                    Berulang tiap tahun
                </label>
                {initial ? (
                    <Button type="button" variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={() => setConfirming(true)}>
                        Hapus tanggal ini
                    </Button>
                ) : null}
            </FormSheet>
            <ConfirmSheet
                open={confirming}
                onOpenChange={setConfirming}
                title={`Hapus ${initial?.title ?? ''}?`}
                description="Pengingatnya juga berhenti."
                loading={remove.isPending}
                onConfirm={() =>
                    initial &&
                    remove.mutate(initial.id, {
                        onSuccess: () => {
                            toast.success('Tanggal dihapus.');
                            setConfirming(false);
                            onOpenChange(false);
                        },
                        onError: () => toast.error('Gagal menghapus.'),
                    })
                }
            />
        </>
    );
}
