import { useState } from 'react';
import { FormSheet, useResetOnOpen } from '@/components/FormSheet';
import { Chip, Field, Select, TextField, Textarea, toast } from '@/components/ui';
import { todayIn } from '@/lib/format';
import { ASSIGNEES, GOAL_CATEGORIES, GOAL_STATUSES, JOURNAL_MOODS, PRIORITIES } from '@/lib/plans';
import { useSession } from '@/lib/session';
import type { Assignee, Goal, GoalCategory, GoalStatus, Journal, JournalMood, MeetingDetail, Task, Trip } from '@/lib/types';
import { useFormErrors } from '@/lib/useFormErrors';
import { useGoals, useMeetings, useSaveGoal, useSaveJournal, useSaveMeeting, useSaveTask, useSaveTrip } from './api';

interface SheetProps<T> {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Ada = ubah, kosong = buat baru. */
    initial?: T | null;
    onSaved?: (saved: T) => void;
}

/* ---------- Ketemuan ---------- */

export function MeetingFormSheet({ open, onOpenChange, initial, onSaved }: SheetProps<MeetingDetail>) {
    const { user, couple } = useSession();
    const save = useSaveMeeting();
    const form = useFormErrors(['location', 'start_date', 'end_date', 'note', 'travelling_user_id']);
    const [location, setLocation] = useState('');
    const [start, setStart] = useState('');
    const [end, setEnd] = useState('');
    const [traveller, setTraveller] = useState('');
    const [note, setNote] = useState('');

    useResetOnOpen(open, () => {
        form.clear();
        setLocation(initial?.location ?? '');
        setStart(initial?.start_date ?? '');
        setEnd(initial?.end_date ?? '');
        setTraveller(initial?.travelling_user_id ? String(initial.travelling_user_id) : '');
        setNote(initial?.note ?? '');
    });

    const submit = () =>
        save.mutate(
            { id: initial?.id, location: location.trim(), start_date: start, end_date: end || start, travelling_user_id: traveller ? Number(traveller) : null, note: note.trim() || null },
            {
                onSuccess: (saved) => {
                    toast.success(initial ? 'Ketemuan diperbarui.' : 'Ketemuan dibuat. Hitung mundur dimulai! 🧳');
                    onOpenChange(false);
                    onSaved?.(saved);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title={initial ? 'Ubah ketemuan' : 'Rencana ketemuan'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
            <TextField label="Di mana?" placeholder="mis. Bandung" value={location} maxLength={255} onChange={(e) => setLocation(e.target.value)} error={form.errors.location} required />
            <div className="grid grid-cols-2 gap-3">
                <TextField label="Mulai" type="date" value={start} onChange={(e) => setStart(e.target.value)} error={form.errors.start_date} required />
                <TextField label="Sampai" type="date" value={end} min={start || undefined} onChange={(e) => setEnd(e.target.value)} error={form.errors.end_date} />
            </div>
            <Field label="Siapa yang berangkat?" error={form.errors.travelling_user_id}>
                {(field) => (
                    <Select {...field} value={traveller} onChange={(e) => setTraveller(e.target.value)}>
                        <option value="">Belum ditentukan</option>
                        {user ? <option value={user.id}>Aku</option> : null}
                        {couple?.partner ? <option value={couple.partner.id}>{couple.partner.name}</option> : null}
                    </Select>
                )}
            </Field>
            <Field label="Catatan" error={form.errors.note}>
                {(field) => <Textarea {...field} placeholder="Rencana, alamat penginapan, dll." value={note} maxLength={5000} onChange={(e) => setNote(e.target.value)} />}
            </Field>
        </FormSheet>
    );
}

/* ---------- Perjalanan ---------- */

export function TripFormSheet({ open, onOpenChange, initial, onSaved, meetingId }: SheetProps<Trip> & { meetingId?: number }) {
    const meetings = useMeetings();
    const save = useSaveTrip();
    const form = useFormErrors(['destination', 'visit_date', 'meeting_id']);
    const [destination, setDestination] = useState('');
    const [date, setDate] = useState('');
    const [meeting, setMeeting] = useState('');

    useResetOnOpen(open, () => {
        form.clear();
        setDestination(initial?.destination ?? '');
        setDate(initial?.visit_date ?? '');
        setMeeting(String(initial?.meeting_id ?? meetingId ?? ''));
    });

    const submit = () =>
        save.mutate(
            { id: initial?.id, destination: destination.trim(), visit_date: date || null, meeting_id: meeting ? Number(meeting) : null },
            {
                onSuccess: (saved) => {
                    toast.success(initial ? 'Perjalanan diperbarui.' : 'Perjalanan ditambahkan ✈️');
                    onOpenChange(false);
                    onSaved?.(saved);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title={initial ? 'Ubah perjalanan' : 'Rencana jalan'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
            <TextField label="Mau ke mana?" placeholder="mis. Kawah Putih" value={destination} maxLength={255} onChange={(e) => setDestination(e.target.value)} error={form.errors.destination} required />
            <TextField label="Tanggal (opsional)" type="date" value={date} onChange={(e) => setDate(e.target.value)} error={form.errors.visit_date} />
            <Field label="Bagian dari ketemuan" error={form.errors.meeting_id}>
                {(field) => (
                    <Select {...field} value={meeting} onChange={(e) => setMeeting(e.target.value)}>
                        <option value="">Tidak terkait ketemuan</option>
                        {(meetings.data ?? []).map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.location ?? 'Ketemuan'} {m.start_date ? `· ${m.start_date}` : ''}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
        </FormSheet>
    );
}

/* ---------- Jurnal ---------- */

export function JournalFormSheet({ open, onOpenChange, initial, onSaved, tripId }: SheetProps<Journal> & { tripId?: number }) {
    const { user } = useSession();
    const save = useSaveJournal();
    const form = useFormErrors(['title', 'content', 'journal_date', 'location', 'weather']);
    const [title, setTitle] = useState('');
    const [content, setContent] = useState('');
    const [date, setDate] = useState('');
    const [mood, setMood] = useState<JournalMood | null>(null);
    const [place, setPlace] = useState('');

    useResetOnOpen(open, () => {
        form.clear();
        setTitle(initial?.title ?? '');
        setContent(initial?.content ?? '');
        setDate(initial?.journal_date ?? todayIn(user?.timezone ?? 'Asia/Jakarta'));
        setMood(initial?.mood ?? null);
        setPlace(initial?.location ?? '');
    });

    const submit = () =>
        save.mutate(
            { id: initial?.id, trip_id: initial ? initial.trip_id : (tripId ?? null), title: title.trim(), content: content.trim(), journal_date: date || null, mood, location: place.trim() || null },
            {
                onSuccess: (saved) => {
                    toast.success('Jurnal tersimpan 📝');
                    onOpenChange(false);
                    onSaved?.(saved);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title={initial ? 'Ubah jurnal' : 'Tulis jurnal'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
            <TextField label="Judul" value={title} maxLength={255} onChange={(e) => setTitle(e.target.value)} error={form.errors.title} required />
            <Field label="Cerita" error={form.errors.content}>
                {(field) => <Textarea {...field} rows={5} placeholder="Apa yang paling berkesan hari ini?" value={content} maxLength={20000} onChange={(e) => setContent(e.target.value)} />}
            </Field>
            <div className="grid grid-cols-2 gap-3">
                <TextField label="Tanggal" type="date" value={date} onChange={(e) => setDate(e.target.value)} error={form.errors.journal_date} />
                <TextField label="Lokasi" value={place} maxLength={255} onChange={(e) => setPlace(e.target.value)} error={form.errors.location} />
            </div>
            <div>
                <p className="mb-2 text-sm font-medium">Perasaan</p>
                <div className="flex flex-wrap gap-2" role="group" aria-label="Perasaan">
                    {(Object.keys(JOURNAL_MOODS) as JournalMood[]).map((key) => (
                        <Chip key={key} selected={mood === key} onClick={() => setMood(mood === key ? null : key)}>
                            <span aria-hidden>{JOURNAL_MOODS[key].emoji}</span> {JOURNAL_MOODS[key].label}
                        </Chip>
                    ))}
                </div>
            </div>
        </FormSheet>
    );
}

/* ---------- Goals ---------- */

export function GoalFormSheet({ open, onOpenChange, initial, onSaved }: SheetProps<Goal>) {
    const save = useSaveGoal();
    const form = useFormErrors(['title', 'description', 'category', 'target_date', 'status']);
    const [title, setTitle] = useState('');
    const [description, setDescription] = useState('');
    const [category, setCategory] = useState<GoalCategory | ''>('');
    const [date, setDate] = useState('');
    const [status, setStatus] = useState<GoalStatus>('pending');

    useResetOnOpen(open, () => {
        form.clear();
        setTitle(initial?.title ?? '');
        setDescription(initial?.description ?? '');
        setCategory(initial?.category ?? '');
        setDate(initial?.target_date ?? '');
        setStatus(initial?.status ?? 'pending');
    });

    const submit = () =>
        save.mutate(
            { id: initial?.id, title: title.trim(), description: description.trim() || null, category: category || null, target_date: date || null, ...(initial ? { status } : {}) },
            {
                onSuccess: (saved) => {
                    toast.success(initial ? 'Goal diperbarui.' : 'Goal baru dibuat 🎯');
                    onOpenChange(false);
                    onSaved?.(saved);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title={initial ? 'Ubah goal' : 'Goal baru'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
            <TextField label="Mau mencapai apa berdua?" placeholder="mis. Liburan ke Jepang" value={title} maxLength={255} onChange={(e) => setTitle(e.target.value)} error={form.errors.title} required />
            <Field label="Keterangan" error={form.errors.description}>
                {(field) => <Textarea {...field} value={description} maxLength={2000} onChange={(e) => setDescription(e.target.value)} />}
            </Field>
            <div className="grid grid-cols-2 gap-3">
                <Field label="Kategori" error={form.errors.category}>
                    {(field) => (
                        <Select {...field} value={category} onChange={(e) => setCategory(e.target.value as GoalCategory | '')}>
                            <option value="">Tanpa kategori</option>
                            {(Object.keys(GOAL_CATEGORIES) as GoalCategory[]).map((key) => (
                                <option key={key} value={key}>
                                    {GOAL_CATEGORIES[key].emoji} {GOAL_CATEGORIES[key].label}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
                <TextField label="Target tanggal" type="date" value={date} onChange={(e) => setDate(e.target.value)} error={form.errors.target_date} />
            </div>
            {initial ? (
                <Field label="Status" error={form.errors.status}>
                    {(field) => (
                        <Select {...field} value={status} onChange={(e) => setStatus(e.target.value as GoalStatus)}>
                            {(Object.keys(GOAL_STATUSES) as GoalStatus[]).map((key) => (
                                <option key={key} value={key}>
                                    {GOAL_STATUSES[key]}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
            ) : null}
        </FormSheet>
    );
}

/* ---------- Tugas ---------- */

export function TaskFormSheet({ open, onOpenChange, initial, onSaved, goalId }: SheetProps<Task> & { goalId?: number }) {
    const { couple } = useSession();
    const goals = useGoals();
    const save = useSaveTask();
    const form = useFormErrors(['title', 'description', 'due_date', 'assignee', 'priority', 'goal_id']);
    const [title, setTitle] = useState('');
    const [assignee, setAssignee] = useState<Assignee>('both');
    const [priority, setPriority] = useState<Task['priority']>('medium');
    const [due, setDue] = useState('');
    const [goal, setGoal] = useState('');

    useResetOnOpen(open, () => {
        form.clear();
        setTitle(initial?.title ?? '');
        setAssignee(initial?.assignee ?? 'both');
        setPriority(initial?.priority ?? 'medium');
        setDue(initial?.due_date ?? '');
        setGoal(String(initial?.goal_id ?? goalId ?? ''));
    });

    const partnerName = couple?.partner?.name ?? 'Dia';

    const submit = () =>
        save.mutate(
            { id: initial?.id, title: title.trim(), assignee, priority, due_date: due || null, goal_id: goal ? Number(goal) : null },
            {
                onSuccess: (saved) => {
                    toast.success(initial ? 'Tugas diperbarui.' : 'Tugas ditambahkan.');
                    onOpenChange(false);
                    onSaved?.(saved);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title={initial ? 'Ubah tugas' : 'Tugas baru'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
            <TextField label="Tugas" placeholder="mis. Beli tiket kereta" value={title} maxLength={255} onChange={(e) => setTitle(e.target.value)} error={form.errors.title} required />
            <div>
                <p className="mb-2 text-sm font-medium">Siapa yang mengerjakan?</p>
                <div className="grid grid-cols-3 gap-2" role="group" aria-label="Siapa yang mengerjakan">
                    {(Object.keys(ASSIGNEES) as Assignee[]).map((key) => (
                        <Chip key={key} className="justify-center" selected={assignee === key} onClick={() => setAssignee(key)}>
                            {key === 'partner' ? partnerName : ASSIGNEES[key]}
                        </Chip>
                    ))}
                </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
                <TextField label="Tenggat" type="date" value={due} onChange={(e) => setDue(e.target.value)} error={form.errors.due_date} />
                <Field label="Prioritas" error={form.errors.priority}>
                    {(field) => (
                        <Select {...field} value={priority} onChange={(e) => setPriority(e.target.value as Task['priority'])}>
                            {(Object.keys(PRIORITIES) as Task['priority'][]).map((key) => (
                                <option key={key} value={key}>
                                    {PRIORITIES[key]}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
            </div>
            <Field label="Bagian dari goal" error={form.errors.goal_id}>
                {(field) => (
                    <Select {...field} value={goal} onChange={(e) => setGoal(e.target.value)}>
                        <option value="">Tanpa goal</option>
                        {(goals.data ?? []).map((g) => (
                            <option key={g.id} value={g.id}>
                                {g.title}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
        </FormSheet>
    );
}
