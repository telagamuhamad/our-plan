import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { FormSheet, MoneyField, useResetOnOpen } from '@/components/FormSheet';
import { Button, Chip, Field, Select, Sheet, TextField, toast } from '@/components/ui';
import { formatRupiah, todayIn } from '@/lib/format';
import { FREQUENCIES } from '@/lib/plans';
import { useSession } from '@/lib/session';
import type { Frequency, RecurringSaving, Saving, SavingCategory } from '@/lib/types';
import { useFormErrors } from '@/lib/useFormErrors';
import { useAddTransaction, useDeleteCategory, useSaveCategory, useSaveRecurring, useSaveSaving, useSavingCategories, useSavings, useTransfer } from './api';

interface SheetProps<T> {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initial?: T | null;
    onSaved?: (saved: T) => void;
}

export function categoryLabel(category: SavingCategory | null | undefined): string {
    if (!category) return 'Tanpa kategori';

    return category.icon ? `${category.icon} ${category.name}` : category.name;
}

/* ---------- Tabungan ---------- */

export function SavingFormSheet({ open, onOpenChange, initial, onSaved }: SheetProps<Saving>) {
    const save = useSaveSaving();
    const categories = useSavingCategories();
    const form = useFormErrors(['name', 'target_amount', 'target_date', 'category_id']);
    const [name, setName] = useState('');
    const [general, setGeneral] = useState(false);
    const [target, setTarget] = useState<number | null>(null);
    const [date, setDate] = useState('');
    const [category, setCategory] = useState('');

    useResetOnOpen(open, () => {
        form.clear();
        setName(initial?.name ?? '');
        setGeneral(initial?.is_shared ?? false);
        setTarget(initial?.target_amount ?? null);
        setDate(initial?.target_date ?? '');
        setCategory(initial?.category_id ? String(initial.category_id) : '');
    });

    const submit = () =>
        save.mutate(
            {
                id: initial?.id,
                name: name.trim(),
                is_shared: general,
                target_amount: general ? target : (target ?? undefined),
                target_date: general ? null : date || null,
                category_id: category ? Number(category) : null,
            },
            {
                onSuccess: (saved) => {
                    toast.success(initial ? 'Tabungan diperbarui.' : 'Tabungan dibuat. Semangat nabungnya! 🐷');
                    onOpenChange(false);
                    onSaved?.(saved);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title={initial ? 'Ubah tabungan' : 'Tabungan baru'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
            <TextField label="Nabung untuk apa?" placeholder="mis. Tiket ke Bali" value={name} maxLength={255} onChange={(e) => setName(e.target.value)} error={form.errors.name} required />
            <div className="grid grid-cols-2 gap-1 rounded-full bg-surface-2 p-1" role="radiogroup" aria-label="Jenis tabungan">
                {[
                    { value: false, label: 'Ada targetnya' },
                    { value: true, label: 'Tabungan umum' },
                ].map((option) => (
                    <button
                        key={option.label}
                        type="button"
                        role="radio"
                        aria-checked={general === option.value}
                        onClick={() => setGeneral(option.value)}
                        className={`min-h-10 rounded-full px-2 text-sm font-semibold ${general === option.value ? 'bg-surface text-text shadow-[0_1px_4px_rgb(28_25_23/0.12)]' : 'text-muted'}`}
                    >
                        {option.label}
                    </button>
                ))}
            </div>
            <MoneyField label={general ? 'Target (opsional)' : 'Targetnya berapa?'} value={target} onChange={setTarget} error={form.errors.target_amount} />
            {general ? null : <TextField label="Kapan harus terkumpul? (opsional)" type="date" value={date} onChange={(e) => setDate(e.target.value)} error={form.errors.target_date} />}
            <Field label="Kategori" error={form.errors.category_id}>
                {(field) => (
                    <Select {...field} value={category} onChange={(e) => setCategory(e.target.value)}>
                        <option value="">Tanpa kategori</option>
                        {categories.data?.map((item) => (
                            <option key={item.id} value={item.id}>
                                {categoryLabel(item)}
                            </option>
                        ))}
                    </Select>
                )}
            </Field>
        </FormSheet>
    );
}

/* ---------- Setor / tarik ---------- */

export function TransactionSheet({ open, onOpenChange, saving, type }: { open: boolean; onOpenChange: (open: boolean) => void; saving: Saving; type: 'deposit' | 'withdrawal' }) {
    const add = useAddTransaction(saving.id);
    const form = useFormErrors(['amount', 'note']);
    const [amount, setAmount] = useState<number | null>(null);
    const [note, setNote] = useState('');
    const deposit = type === 'deposit';

    useResetOnOpen(open, () => {
        form.clear();
        setAmount(null);
        setNote('');
    });

    const submit = () =>
        add.mutate(
            { type, amount: amount ?? 0, note: note.trim() || null },
            {
                onSuccess: ({ saving: updated }) => {
                    toast.success(deposit ? (updated.is_completed ? 'Target tercapai! 🎉' : 'Setoran dicatat. 💪') : 'Penarikan dicatat.');
                    onOpenChange(false);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={deposit ? 'Setor' : 'Tarik'}
            description={`${saving.name} · saldo ${formatRupiah(saving.current_amount)}`}
            submitLabel={deposit ? 'Setor' : 'Tarik'}
            loading={add.isPending}
            onSubmit={submit}
        >
            <MoneyField label="Jumlah" value={amount} onChange={setAmount} error={form.errors.amount} autoFocus />
            <TextField label="Catatan (opsional)" placeholder={deposit ? 'mis. Sisa gaji' : 'mis. Bayar DP hotel'} value={note} maxLength={500} onChange={(e) => setNote(e.target.value)} error={form.errors.note} />
        </FormSheet>
    );
}

/* ---------- Pindah saldo ---------- */

export function TransferSheet({ open, onOpenChange, sourceId }: { open: boolean; onOpenChange: (open: boolean) => void; sourceId?: number }) {
    const savings = useSavings();
    const transfer = useTransfer();
    const form = useFormErrors(['source_saving_id', 'target_saving_id', 'amount']);
    const [source, setSource] = useState('');
    const [target, setTarget] = useState('');
    const [amount, setAmount] = useState<number | null>(null);
    const active = savings.data?.filter((item) => !item.is_completed) ?? [];
    const sourceSaving = savings.data?.find((item) => String(item.id) === source);

    useResetOnOpen(open, () => {
        form.clear();
        setSource(sourceId ? String(sourceId) : '');
        setTarget('');
        setAmount(null);
    });

    const submit = () =>
        transfer.mutate(
            { source_saving_id: Number(source), target_saving_id: Number(target), amount: amount ?? 0 },
            {
                onSuccess: () => {
                    toast.success('Saldo dipindahkan.');
                    onOpenChange(false);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title="Pindah saldo" description="Geser uang dari satu tabungan ke tabungan lain." submitLabel="Pindahkan" loading={transfer.isPending} onSubmit={submit}>
            <Field label="Dari" error={form.errors.source_saving_id}>
                {(field) => (
                    <Select {...field} value={source} onChange={(e) => setSource(e.target.value)}>
                        <option value="">Pilih tabungan</option>
                        {savings.data
                            ?.filter((item) => item.current_amount > 0)
                            .map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name} ({formatRupiah(item.current_amount)})
                                </option>
                            ))}
                    </Select>
                )}
            </Field>
            <Field label="Ke" error={form.errors.target_saving_id}>
                {(field) => (
                    <Select {...field} value={target} onChange={(e) => setTarget(e.target.value)}>
                        <option value="">Pilih tabungan</option>
                        {active
                            .filter((item) => String(item.id) !== source)
                            .map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                    </Select>
                )}
            </Field>
            <MoneyField label="Jumlah" value={amount} onChange={setAmount} error={form.errors.amount} hint={sourceSaving ? `Maks. ${formatRupiah(sourceSaving.current_amount)}` : undefined} />
        </FormSheet>
    );
}

/* ---------- Setoran rutin ---------- */

export function RecurringFormSheet({ open, onOpenChange, initial, savingId }: SheetProps<RecurringSaving> & { savingId: number }) {
    const { user } = useSession();
    const save = useSaveRecurring();
    const form = useFormErrors(['name', 'amount', 'frequency', 'start_date', 'end_date']);
    const [amount, setAmount] = useState<number | null>(null);
    const [frequency, setFrequency] = useState<Frequency>('monthly');
    const [start, setStart] = useState('');
    const [end, setEnd] = useState('');
    const [name, setName] = useState('');
    const today = todayIn(user?.timezone ?? 'Asia/Jakarta');

    useResetOnOpen(open, () => {
        form.clear();
        setAmount(initial?.amount ?? null);
        setFrequency(initial?.frequency ?? 'monthly');
        setStart(initial?.start_date ?? today);
        setEnd(initial?.end_date ?? '');
        setName(initial?.name ?? '');
    });

    const submit = () =>
        save.mutate(
            initial
                ? { id: initial.id, name: name.trim() || null, amount: amount ?? 0, frequency, end_date: end || null }
                : { saving_id: savingId, name: name.trim() || null, amount: amount ?? 0, frequency, start_date: start, end_date: end || null },
            {
                onSuccess: () => {
                    toast.success(initial ? 'Setoran rutin diperbarui.' : 'Setoran rutin dijadwalkan. 🗓️');
                    onOpenChange(false);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={initial ? 'Ubah setoran rutin' : 'Setoran rutin'}
            description="Dicatat otomatis sesuai jadwal, jadi nggak lupa."
            submitLabel="Simpan"
            loading={save.isPending}
            onSubmit={submit}
        >
            <MoneyField label="Jumlah tiap setor" value={amount} onChange={setAmount} error={form.errors.amount} hint="Minimal Rp 1.000" />
            <div role="radiogroup" aria-label="Seberapa sering" className="flex flex-wrap gap-2">
                {(Object.keys(FREQUENCIES) as Frequency[]).map((key) => (
                    <Chip key={key} role="radio" aria-checked={frequency === key} selected={frequency === key} onClick={() => setFrequency(key)}>
                        {FREQUENCIES[key]}
                    </Chip>
                ))}
            </div>
            {form.errors.frequency ? <p className="text-sm text-danger">{form.errors.frequency}</p> : null}
            <div className="grid grid-cols-2 gap-3">
                {initial ? null : <TextField label="Mulai" type="date" value={start} min={today} onChange={(e) => setStart(e.target.value)} error={form.errors.start_date} required />}
                <TextField label="Sampai (opsional)" type="date" value={end} min={start || undefined} onChange={(e) => setEnd(e.target.value)} error={form.errors.end_date} />
            </div>
            <TextField label="Nama (opsional)" placeholder="mis. Sisihkan gajian" value={name} maxLength={255} onChange={(e) => setName(e.target.value)} error={form.errors.name} />
        </FormSheet>
    );
}

/* ---------- Kategori ---------- */

export function CategoriesSheet({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
    const categories = useSavingCategories();
    const save = useSaveCategory();
    const remove = useDeleteCategory();
    const form = useFormErrors(['name', 'icon']);
    const [editing, setEditing] = useState<SavingCategory | null>(null);
    const [deleting, setDeleting] = useState<SavingCategory | null>(null);
    const [name, setName] = useState('');
    const [icon, setIcon] = useState('');

    const reset = (category: SavingCategory | null) => {
        form.clear();
        setEditing(category);
        setName(category?.name ?? '');
        setIcon(category?.icon ?? '');
    };

    useResetOnOpen(open, () => reset(null));

    const submit = () =>
        save.mutate(
            { id: editing?.id, name: name.trim(), icon: icon.trim() || null },
            {
                onSuccess: () => {
                    toast.success(editing ? 'Kategori diperbarui.' : 'Kategori ditambahkan.');
                    reset(null);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <>
            <Sheet open={open && deleting === null} onOpenChange={onOpenChange} title="Kategori tabungan">
                <div className="space-y-4 pb-2">
                    <ul className="divide-y divide-border">
                        {categories.data?.map((category) => (
                            <li key={category.id} className="flex min-h-12 items-center gap-2">
                                <span className="min-w-0 flex-1 truncate">{categoryLabel(category)}</span>
                                <span className="text-sm text-muted tabular">{category.savings_count ?? 0}</span>
                                {category.is_editable ? (
                                    <>
                                        <button type="button" aria-label={`Ubah ${category.name}`} onClick={() => reset(category)} className="inline-flex size-11 items-center justify-center rounded-full text-muted hover:bg-surface-2">
                                            <Pencil aria-hidden className="size-4" />
                                        </button>
                                        <button type="button" aria-label={`Hapus ${category.name}`} onClick={() => setDeleting(category)} className="inline-flex size-11 items-center justify-center rounded-full text-muted hover:bg-surface-2">
                                            <Trash2 aria-hidden className="size-4" />
                                        </button>
                                    </>
                                ) : (
                                    <span className="w-[5.5rem] text-right text-xs text-muted">bawaan</span>
                                )}
                            </li>
                        ))}
                    </ul>
                    <form
                        className="space-y-3 rounded-2xl bg-surface-2 p-3"
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            submit();
                        }}
                    >
                        <p className="text-sm font-semibold">{editing ? `Ubah "${editing.name}"` : 'Tambah kategori'}</p>
                        <div className="grid grid-cols-[4.5rem_1fr] gap-2">
                            <TextField label="Ikon" placeholder="🏖️" value={icon} maxLength={16} onChange={(e) => setIcon(e.target.value)} error={form.errors.icon} />
                            <TextField label="Nama" placeholder="mis. Liburan" value={name} maxLength={50} onChange={(e) => setName(e.target.value)} error={form.errors.name} required />
                        </div>
                        <div className="flex gap-2">
                            <Button type="submit" loading={save.isPending}>
                                {editing ? 'Simpan' : 'Tambah'}
                            </Button>
                            {editing ? (
                                <Button type="button" variant="ghost" onClick={() => reset(null)}>
                                    Batal
                                </Button>
                            ) : null}
                        </div>
                    </form>
                </div>
            </Sheet>
            <ConfirmSheet
                open={deleting !== null}
                onOpenChange={(value) => !value && setDeleting(null)}
                title={`Hapus kategori ${deleting?.name ?? ''}?`}
                description="Tabungan di kategori ini tetap ada, hanya jadi tanpa kategori."
                loading={remove.isPending}
                onConfirm={() =>
                    deleting &&
                    remove.mutate(deleting.id, {
                        onSuccess: () => {
                            toast.success('Kategori dihapus.');
                            if (editing?.id === deleting.id) reset(null);
                            setDeleting(null);
                        },
                        onError: () => toast.error('Gagal menghapus.'),
                    })
                }
            />
        </>
    );
}
