import { Lock, Mail, MailOpen, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { BackLink } from '@/components/BackLink';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { Fab } from '@/components/Fab';
import { FormSheet, useResetOnOpen } from '@/components/FormSheet';
import { Button, Card, Chip, EmptyState, Field, Skeleton, TextField, Textarea, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { useSession } from '@/lib/session';
import type { Letter, LetterUnlock } from '@/lib/types';
import { useFormErrors } from '@/lib/useFormErrors';
import { letters, useLetter, useLetters, useOpenLetter } from './api';
import { formatInZone, utcToZonedInput, zonedToUtc } from './time';

const UNLOCKS: Record<LetterUnlock, string> = { date: 'Pada tanggal', mood: 'Saat lagi sedih', manual: 'Kapan saja' };

function useZone() {
    return useSession().user?.timezone ?? 'Asia/Jakarta';
}

function lockText(letter: Letter, zone: string): string {
    if (letter.opened_at) return 'Sudah dibuka';
    if (letter.can_open) return 'Bisa dibuka sekarang 💌';
    if (letter.unlock_type === 'date' && letter.unlock_at) return `Terbuka ${formatInZone(letter.unlock_at, zone)}`;
    if (letter.unlock_type === 'mood') return 'Untuk saat kamu lagi sedih atau capek';

    return 'Belum dibuka';
}

/** Daftar surat "Buka Saat…": untukku & dariku. */
export function LettersPage() {
    const list = useLetters();
    const zone = useZone();
    const [tab, setTab] = useState<'inbox' | 'sent'>('inbox');
    const [composing, setComposing] = useState(false);
    const items = list.data?.filter((letter) => (tab === 'sent' ? letter.is_mine : !letter.is_mine)) ?? [];

    return (
        <>
            <div className="pt-2">
                <BackLink to="/moments" label="Kembali" />
            </div>
            <header className="mt-1 mb-4">
                <h1 className="font-display text-[28px] leading-tight font-semibold">Surat</h1>
                <p className="mt-1 text-[15px] text-muted">Tulis sekarang, dibuka nanti</p>
            </header>
            <div role="tablist" aria-label="Kotak surat" className="mb-4 grid grid-cols-2 gap-1 rounded-full bg-surface-2 p-1">
                {(['inbox', 'sent'] as const).map((key) => (
                    <button
                        key={key}
                        type="button"
                        role="tab"
                        aria-selected={tab === key}
                        onClick={() => setTab(key)}
                        className={cn('min-h-10 rounded-full text-sm font-semibold', tab === key ? 'bg-surface text-text shadow-[0_1px_4px_rgb(28_25_23/0.12)]' : 'text-muted')}
                    >
                        {key === 'inbox' ? 'Untukku' : 'Dariku'}
                    </button>
                ))}
            </div>

            {list.isPending ? (
                <Skeleton className="h-32 rounded-[var(--radius-card)]" aria-label="Memuat surat" />
            ) : items.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={<Mail />}
                        title={tab === 'inbox' ? 'Belum ada surat untukmu' : 'Belum menulis surat'}
                        description="Surat bisa dikunci sampai tanggal tertentu, atau untuk dibuka saat dia lagi sedih."
                        action={tab === 'sent' ? <Button onClick={() => setComposing(true)}>Tulis surat</Button> : undefined}
                    />
                </Card>
            ) : (
                <ul className="space-y-3 pb-16">
                    {items.map((letter) => (
                        <li key={letter.id}>
                            <Link to={`/letters/${letter.id}`} className="block">
                                <Card className="flex items-center gap-3 p-4">
                                    <span className={cn('inline-flex size-10 shrink-0 items-center justify-center rounded-full', letter.can_open ? 'bg-primary-soft text-on-primary-soft' : 'bg-surface-2 text-muted')}>
                                        {letter.opened_at || letter.is_mine ? <MailOpen aria-hidden className="size-5" /> : letter.can_open ? <Mail aria-hidden className="size-5" /> : <Lock aria-hidden className="size-5" />}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-display text-[17px] font-semibold">{letter.title}</span>
                                        <span className="block text-sm text-muted">{lockText(letter, zone)}</span>
                                    </span>
                                </Card>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            <Fab label="Tulis surat" onClick={() => setComposing(true)} />
            <LetterFormSheet open={composing} onOpenChange={setComposing} />
        </>
    );
}

export function LetterDetailPage() {
    const id = Number(useParams().id);
    const letter = useLetter(id);
    const open = useOpenLetter();
    const remove = letters.useDelete();
    const navigate = useNavigate();
    const zone = useZone();
    const [sheet, setSheet] = useState<'edit' | 'delete' | null>(null);
    const data = letter.data;

    return (
        <>
            <div className="mb-3 pt-2">
                <BackLink to="/letters" label="Surat" />
            </div>
            {!data ? (
                letter.isPending ? (
                    <Skeleton className="h-56 rounded-[var(--radius-card)]" aria-label="Memuat surat" />
                ) : (
                    <Card>
                        <EmptyState icon={<Mail />} title="Surat tidak ditemukan" />
                    </Card>
                )
            ) : (
                <Card className="p-5 pb-6">
                    <p className="text-sm text-muted">{data.is_mine ? 'Suratmu' : `Dari ${data.sender.name ?? 'pasanganmu'}`}</p>
                    <h1 className="mt-1 font-display text-[26px] leading-tight font-semibold break-words">{data.title}</h1>
                    {data.content !== null ? (
                        <p className="mt-4 font-display text-[17px] leading-relaxed break-words whitespace-pre-wrap">{data.content}</p>
                    ) : (
                        <div className="mt-6 flex flex-col items-center gap-3 py-4 text-center">
                            <span className="inline-flex size-16 items-center justify-center rounded-full bg-primary-soft text-on-primary-soft">
                                {data.can_open ? <Mail aria-hidden className="size-7" /> : <Lock aria-hidden className="size-7" />}
                            </span>
                            <p className="text-[15px] text-muted">{lockText(data, zone)}</p>
                            {data.can_open ? (
                                <Button
                                    loading={open.isPending}
                                    onClick={() => open.mutate(data.id, { onError: (error) => toast.error(error instanceof ApiError ? (error.field('letter') ?? error.message) : 'Gagal membuka surat.') })}
                                >
                                    Buka surat
                                </Button>
                            ) : null}
                        </div>
                    )}
                    {data.is_mine ? (
                        <>
                            <p className="mt-4 text-sm text-muted">{data.opened_at ? `Dibuka ${formatInZone(data.opened_at, zone)}` : `Belum dibuka · ${UNLOCKS[data.unlock_type].toLowerCase()}`}</p>
                            <div className="mt-3 flex gap-2">
                                {data.opened_at ? null : (
                                    <Button variant="ghost" onClick={() => setSheet('edit')}>
                                        Ubah
                                    </Button>
                                )}
                                <Button variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={() => setSheet('delete')}>
                                    Hapus
                                </Button>
                            </div>
                        </>
                    ) : null}
                </Card>
            )}
            {data?.is_mine ? <LetterFormSheet open={sheet === 'edit'} onOpenChange={(value) => !value && setSheet(null)} initial={data} /> : null}
            <ConfirmSheet
                open={sheet === 'delete'}
                onOpenChange={(value) => !value && setSheet(null)}
                title="Hapus surat ini?"
                description="Surat hilang dari kotak surat kalian berdua."
                loading={remove.isPending}
                onConfirm={() =>
                    remove.mutate(id, {
                        onSuccess: () => {
                            toast.success('Surat dihapus.');
                            void navigate('/letters', { replace: true });
                        },
                        onError: () => toast.error('Gagal menghapus.'),
                    })
                }
            />
        </>
    );
}

function LetterFormSheet({ open, onOpenChange, initial }: { open: boolean; onOpenChange: (open: boolean) => void; initial?: Letter }) {
    const save = letters.useSave();
    const zone = useZone();
    const form = useFormErrors(['title', 'content', 'unlock_type', 'unlock_at']);
    const [title, setTitle] = useState('');
    const [content, setContent] = useState('');
    const [unlock, setUnlock] = useState<LetterUnlock>('date');
    const [at, setAt] = useState('');

    useResetOnOpen(open, () => {
        form.clear();
        setTitle(initial?.title ?? '');
        setContent(initial?.content ?? '');
        setUnlock(initial?.unlock_type ?? 'date');
        setAt(initial?.unlock_at ? utcToZonedInput(initial.unlock_at, zone) : '');
    });

    const submit = () =>
        save.mutate(
            { id: initial?.id, title: title.trim(), content: content.trim(), unlock_type: unlock, unlock_at: unlock === 'date' && at ? zonedToUtc(at, zone) : null },
            {
                onSuccess: () => {
                    toast.success(initial ? 'Surat diperbarui.' : 'Surat terkirim, tersegel sampai waktunya. 💌');
                    onOpenChange(false);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title={initial ? 'Ubah surat' : 'Tulis surat'} submitLabel={initial ? 'Simpan' : 'Kirim'} loading={save.isPending} onSubmit={submit}>
            <TextField label="Judul" placeholder="mis. Buka saat kamu kangen" value={title} maxLength={150} onChange={(e) => setTitle(e.target.value)} error={form.errors.title} required />
            <Field label="Isi surat" error={form.errors.content}>
                {(field) => <Textarea {...field} rows={7} maxLength={10000} value={content} onChange={(e) => setContent(e.target.value)} />}
            </Field>
            <div>
                <p className="mb-2 text-sm font-semibold">Boleh dibuka</p>
                <div role="radiogroup" aria-label="Boleh dibuka" className="flex flex-wrap gap-2">
                    {(Object.keys(UNLOCKS) as LetterUnlock[]).map((key) => (
                        <Chip key={key} role="radio" aria-checked={unlock === key} selected={unlock === key} onClick={() => setUnlock(key)}>
                            {UNLOCKS[key]}
                        </Chip>
                    ))}
                </div>
            </div>
            {unlock === 'date' ? <TextField label="Tanggal & jam" type="datetime-local" value={at} onChange={(e) => setAt(e.target.value)} error={form.errors.unlock_at} required /> : null}
            {unlock === 'mood' ? <p className="text-sm text-muted">Terbuka di hari dia mengisi mood sedih, marah, capek, atau cemas.</p> : null}
        </FormSheet>
    );
}
