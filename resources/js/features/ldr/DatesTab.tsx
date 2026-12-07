import { Dices, Phone, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { FormSheet, useResetOnOpen } from '@/components/FormSheet';
import { Button, Card, Chip, Field, Skeleton, TextField, Textarea, toast } from '@/components/ui';
import { useSession } from '@/lib/session';
import type { DateIdea, DatePlan, DatePlanKind } from '@/lib/types';
import { useFormErrors } from '@/lib/useFormErrors';
import { dateIdeas, datePlans, randomIdea, useDatePlans } from './api';
import { formatInZone, utcToZonedInput, zonedToUtc } from './time';

const KINDS: Record<DatePlanKind, { emoji: string; label: string }> = {
    call: { emoji: '📞', label: 'Teleponan' },
    online_date: { emoji: '💻', label: 'Date online' },
    offline: { emoji: '🧡', label: 'Ketemu' },
};

/** Tab "Jadwal" di Rencana: jadwal call/date (dua zona waktu) + pengacak ide date. */
export function DatesTab({ creating, onCreatingChange }: { creating: boolean; onCreatingChange: (open: boolean) => void }) {
    const { user, couple } = useSession();
    const plans = useDatePlans();
    const [editing, setEditing] = useState<DatePlan | null>(null);
    const [prefill, setPrefill] = useState('');
    const zone = user?.timezone ?? 'Asia/Jakarta';
    const partnerZone = couple?.partner?.timezone;
    const partnerName = couple?.partner?.name.split(' ')[0] ?? 'Dia';

    return (
        <div className="space-y-4">
            <IdeaShuffler
                onPlan={(idea) => {
                    setPrefill(idea.title);
                    onCreatingChange(true);
                }}
            />

            <section aria-label="Jadwal berikutnya">
                <h2 className="mb-2 px-1 text-sm font-semibold text-muted">Jadwal berikutnya</h2>
                {plans.isPending ? (
                    <Skeleton className="h-20 rounded-[var(--radius-card)]" />
                ) : !plans.data?.length ? (
                    <Card className="p-4 text-[15px] text-muted">Belum ada jadwal. Atur waktu teleponan biar sama-sama siap — diingatkan 15 menit sebelumnya.</Card>
                ) : (
                    <ul className="space-y-3">
                        {plans.data.map((plan) => (
                            <li key={plan.id}>
                                <button type="button" onClick={() => setEditing(plan)} className="block w-full text-left">
                                    <Card className="flex items-center gap-3 p-4">
                                        <span aria-hidden className="text-2xl">
                                            {KINDS[plan.kind].emoji}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-semibold">{plan.title}</span>
                                            <span className="block text-sm tabular">{formatInZone(plan.starts_at, zone)} (kamu)</span>
                                            {partnerZone && partnerZone !== zone ? (
                                                <span className="block text-sm text-muted tabular">
                                                    {formatInZone(plan.starts_at, partnerZone)} ({partnerName})
                                                </span>
                                            ) : null}
                                        </span>
                                    </Card>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <DatePlanSheet
                open={creating || editing !== null}
                onOpenChange={(open) => {
                    if (open) return;
                    onCreatingChange(false);
                    setEditing(null);
                    setPrefill('');
                }}
                initial={editing}
                prefillTitle={prefill}
            />
        </div>
    );
}

function IdeaShuffler({ onPlan }: { onPlan: (idea: DateIdea) => void }) {
    const [idea, setIdea] = useState<DateIdea | null>(null);
    const [loading, setLoading] = useState(false);
    const [adding, setAdding] = useState(false);
    const [title, setTitle] = useState('');
    const add = dateIdeas.useSave();

    const shuffle = async () => {
        setLoading(true);
        try {
            setIdea(await randomIdea(idea?.id));
        } catch {
            toast.error('Gagal mengambil ide.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <Card className="p-4">
            <p className="text-sm font-semibold text-muted">Ide date online</p>
            <p className="mt-1 min-h-7 font-display text-[19px] leading-snug font-semibold" aria-live="polite">
                {idea?.title ?? 'Bingung mau ngapain malam ini?'}
            </p>
            <div className="mt-3 flex flex-wrap gap-2">
                <Button variant="secondary" icon={<Dices aria-hidden className="size-4" />} loading={loading} onClick={() => void shuffle()}>
                    {idea ? 'Acak lagi' : 'Acak ide'}
                </Button>
                {idea ? (
                    <Button variant="ghost" icon={<Phone aria-hidden className="size-4" />} onClick={() => onPlan(idea)}>
                        Jadwalkan
                    </Button>
                ) : null}
                <Button variant="ghost" onClick={() => setAdding((value) => !value)}>
                    + Ide sendiri
                </Button>
            </div>
            {adding ? (
                <form
                    className="mt-3 flex items-end gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!title.trim()) return;
                        add.mutate(
                            { title: title.trim() },
                            {
                                onSuccess: (saved) => {
                                    toast.success('Ide ditambahkan.');
                                    setIdea(saved);
                                    setTitle('');
                                    setAdding(false);
                                },
                                onError: () => toast.error('Gagal menyimpan ide.'),
                            },
                        );
                    }}
                >
                    <div className="flex-1">
                        <TextField label="Ide baru" placeholder="mis. Karaoke online" value={title} maxLength={150} onChange={(e) => setTitle(e.target.value)} />
                    </div>
                    <Button type="submit" loading={add.isPending}>
                        Simpan
                    </Button>
                </form>
            ) : null}
        </Card>
    );
}

function DatePlanSheet({ open, onOpenChange, initial, prefillTitle }: { open: boolean; onOpenChange: (open: boolean) => void; initial: DatePlan | null; prefillTitle: string }) {
    const { user, couple } = useSession();
    const save = datePlans.useSave();
    const remove = datePlans.useDelete();
    const form = useFormErrors(['title', 'kind', 'starts_at', 'duration_minutes', 'note']);
    const zone = user?.timezone ?? 'Asia/Jakarta';
    const partnerZone = couple?.partner?.timezone;
    const [title, setTitle] = useState('');
    const [kind, setKind] = useState<DatePlanKind>('call');
    const [at, setAt] = useState('');
    const [note, setNote] = useState('');
    const [confirming, setConfirming] = useState(false);

    useResetOnOpen(open, () => {
        form.clear();
        setTitle(initial?.title ?? prefillTitle);
        setKind(initial?.kind ?? (prefillTitle ? 'online_date' : 'call'));
        setAt(initial ? utcToZonedInput(initial.starts_at, zone) : '');
        setNote(initial?.note ?? '');
    });

    const iso = at ? zonedToUtc(at, zone) : '';
    const submit = () =>
        save.mutate(
            { id: initial?.id, title: title.trim(), kind, starts_at: iso, note: note.trim() || null },
            {
                onSuccess: () => {
                    toast.success(initial ? 'Jadwal diperbarui.' : 'Dijadwalkan. Nanti diingatkan 15 menit sebelumnya. 📞');
                    onOpenChange(false);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <>
            <FormSheet open={open && !confirming} onOpenChange={onOpenChange} title={initial ? 'Ubah jadwal' : 'Jadwal baru'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
                <div role="radiogroup" aria-label="Jenis" className="flex flex-wrap gap-2">
                    {(Object.keys(KINDS) as DatePlanKind[]).map((key) => (
                        <Chip key={key} role="radio" aria-checked={kind === key} selected={kind === key} onClick={() => setKind(key)}>
                            {KINDS[key].emoji} {KINDS[key].label}
                        </Chip>
                    ))}
                </div>
                <TextField label="Mau ngapain?" placeholder="mis. Video call malam minggu" value={title} maxLength={100} onChange={(e) => setTitle(e.target.value)} error={form.errors.title} required />
                <TextField
                    label="Kapan (waktumu)"
                    type="datetime-local"
                    value={at}
                    onChange={(e) => setAt(e.target.value)}
                    error={form.errors.starts_at}
                    hint={iso && partnerZone && partnerZone !== zone ? `Di tempat dia: ${formatInZone(iso, partnerZone)}` : undefined}
                    required
                />
                <Field label="Catatan (opsional)" error={form.errors.note}>
                    {(field) => <Textarea {...field} rows={2} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} />}
                </Field>
                {initial ? (
                    <Button type="button" variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={() => setConfirming(true)}>
                        Hapus jadwal
                    </Button>
                ) : null}
            </FormSheet>
            <ConfirmSheet
                open={confirming}
                onOpenChange={setConfirming}
                title="Hapus jadwal ini?"
                description="Pengingatnya ikut dibatalkan."
                loading={remove.isPending}
                onConfirm={() =>
                    initial &&
                    remove.mutate(initial.id, {
                        onSuccess: () => {
                            toast.success('Jadwal dihapus.');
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
