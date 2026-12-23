import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { FormSheet, MoneyField, useResetOnOpen } from '@/components/FormSheet';
import { Button, Chip, Field, Select, TextField, toast } from '@/components/ui';
import { useSavings } from '@/features/savings/api';
import { cn } from '@/lib/cn';
import { formatRupiah, todayIn } from '@/lib/format';
import { useSession } from '@/lib/session';
import type { FinanceCategory, FinancePocket, FinanceTransaction, FinanceType } from '@/lib/types';
import { useFormErrors } from '@/lib/useFormErrors';
import { useSaveFinanceTransaction, useSavePocket } from './api';
import { CATEGORY_LABELS, FINANCE_CATEGORIES } from './categories';

export function pocketLabel(pocket: { name: string | null; icon: string | null }): string {
    return `${pocket.icon ?? '👛'} ${pocket.name ?? 'Pocket'}`;
}

interface FormProps<T> {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initial?: T | null;
    onDelete: () => void;
}

/* ---------- Pocket ---------- */

export function PocketFormSheet({ open, onOpenChange, initial, onDelete }: FormProps<FinancePocket>) {
    const save = useSavePocket();
    const form = useFormErrors(['name', 'icon', 'opening_balance']);
    const [name, setName] = useState('');
    const [icon, setIcon] = useState('');
    const [opening, setOpening] = useState<number | null>(null);

    useResetOnOpen(open, () => {
        form.clear();
        setName(initial?.name ?? '');
        setIcon(initial?.icon ?? '');
        setOpening(initial?.opening_balance || null);
    });

    const submit = () =>
        save.mutate(
            { id: initial?.id, name: name.trim(), icon: icon.trim() || null, opening_balance: opening ?? 0 },
            {
                onSuccess: () => {
                    toast.success(initial ? 'Pocket diperbarui.' : 'Pocket dibuat. 👛');
                    onOpenChange(false);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title={initial ? 'Ubah pocket' : 'Pocket baru'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
            <div className="grid grid-cols-[4.5rem_1fr] gap-2">
                <TextField label="Ikon" placeholder="👛" value={icon} maxLength={16} onChange={(e) => setIcon(e.target.value)} error={form.errors.icon} />
                <TextField label="Nama pocket" placeholder="mis. Jajan" value={name} maxLength={50} onChange={(e) => setName(e.target.value)} error={form.errors.name} required />
            </div>
            <MoneyField label="Saldo awal" value={opening} onChange={setOpening} error={form.errors.opening_balance} hint="Uang yang sudah ada sebelum mulai mencatat." />
            {initial ? (
                <Button variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={onDelete}>
                    Hapus pocket
                </Button>
            ) : null}
        </FormSheet>
    );
}

/* ---------- Pemasukan / pengeluaran ---------- */

const TYPES: { value: FinanceType; label: string }[] = [
    { value: 'expense', label: 'Pengeluaran' },
    { value: 'income', label: 'Pemasukan' },
];

export function FinanceTransactionSheet({ open, onOpenChange, initial, onDelete, pockets }: FormProps<FinanceTransaction> & { pockets: FinancePocket[] }) {
    const { user } = useSession();
    const today = todayIn(user?.timezone ?? 'Asia/Jakarta');
    const save = useSaveFinanceTransaction();
    const form = useFormErrors(['type', 'category', 'name', 'amount', 'pocket_id', 'transaction_date', 'saving_id']);
    const [type, setType] = useState<FinanceType>('expense');
    const [category, setCategory] = useState<FinanceCategory | null>(null);
    const [name, setName] = useState('');
    const [amount, setAmount] = useState<number | null>(null);
    const [pocket, setPocket] = useState('');
    const [date, setDate] = useState('');
    const [saving, setSaving] = useState('');
    const isSaving = type === 'expense' && category === 'savings';
    // Catatan lama bisa berasal dari pocket yang sudah dihapus: tetap tampilkan sebagai pilihan.
    const removedPocket = initial && !pockets.some((item) => item.id === initial.pocket_id) ? initial.pocket : null;

    useResetOnOpen(open, () => {
        form.clear();
        setType(initial?.type ?? 'expense');
        setCategory(initial?.category ?? null);
        setName(initial?.name ?? '');
        setAmount(initial?.amount ?? null);
        setPocket(String(initial?.pocket_id ?? pockets[0]?.id ?? ''));
        setDate(initial?.transaction_date ?? today);
        setSaving(initial?.saving_id ? String(initial.saving_id) : '');
    });

    const changeType = (next: FinanceType) => {
        setType(next);
        if (category && !FINANCE_CATEGORIES[next].includes(category)) setCategory(null);
    };

    const submit = () =>
        save.mutate(
            {
                id: initial?.id,
                type,
                category,
                name: name.trim() || (isSaving ? 'Nabung' : ''),
                amount: amount ?? 0,
                pocket_id: pocket ? Number(pocket) : null,
                transaction_date: date,
                saving_id: isSaving && saving ? Number(saving) : null,
            },
            {
                onSuccess: () => {
                    toast.success(initial ? 'Catatan diperbarui.' : isSaving ? 'Dicatat dan masuk ke tabungan. 🐷' : type === 'income' ? 'Pemasukan dicatat.' : 'Pengeluaran dicatat.');
                    onOpenChange(false);
                },
                onError: (error) => form.handle(error),
            },
        );

    return (
        <FormSheet open={open} onOpenChange={onOpenChange} title={initial ? 'Ubah catatan' : 'Catat keuangan'} submitLabel="Simpan" loading={save.isPending} onSubmit={submit}>
            <div className="grid grid-cols-2 gap-1 rounded-full bg-surface-2 p-1" role="radiogroup" aria-label="Tipe catatan">
                {TYPES.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        role="radio"
                        aria-checked={type === option.value}
                        onClick={() => changeType(option.value)}
                        className={cn('min-h-10 rounded-full px-2 text-sm font-semibold', type === option.value ? 'bg-surface text-text shadow-[0_1px_4px_rgb(28_25_23/0.12)]' : 'text-muted')}
                    >
                        {option.label}
                    </button>
                ))}
            </div>
            <MoneyField label="Jumlah" value={amount} onChange={setAmount} error={form.errors.amount} />
            <div className="grid grid-cols-2 gap-3">
                <Field label={type === 'income' ? 'Masuk ke pocket' : 'Dari pocket'} error={form.errors.pocket_id}>
                    {(field) => (
                        <Select {...field} value={pocket} onChange={(e) => setPocket(e.target.value)}>
                            {removedPocket ? <option value={removedPocket.id}>{pocketLabel(removedPocket)} (dihapus)</option> : null}
                            {pockets.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {pocketLabel(item)}
                                </option>
                            ))}
                        </Select>
                    )}
                </Field>
                <TextField label="Tanggal" type="date" value={date} max={today} onChange={(e) => setDate(e.target.value)} error={form.errors.transaction_date} required />
            </div>
            <div className="space-y-1.5">
                <p id="finance-category" className="text-sm font-medium">
                    Jenis
                </p>
                <div role="radiogroup" aria-labelledby="finance-category" className="flex flex-wrap gap-2">
                    {FINANCE_CATEGORIES[type].map((key) => (
                        <Chip key={key} role="radio" aria-checked={category === key} selected={category === key} onClick={() => setCategory(key)}>
                            <span aria-hidden>{CATEGORY_LABELS[key].emoji}</span> {CATEGORY_LABELS[key].label}
                        </Chip>
                    ))}
                </div>
                {form.errors.category ? (
                    <p role="alert" className="text-sm text-danger">
                        {form.errors.category}
                    </p>
                ) : null}
            </div>
            {isSaving ? <SavingField value={saving} onChange={setSaving} error={form.errors.saving_id} current={initial?.saving ?? null} /> : null}
            <TextField
                label={isSaving ? 'Nama (opsional)' : type === 'income' ? 'Nama pemasukan' : 'Nama pengeluaran'}
                placeholder={isSaving ? 'Nabung' : type === 'income' ? 'mis. Gaji Desember' : 'mis. Makan siang'}
                value={name}
                maxLength={100}
                onChange={(e) => setName(e.target.value)}
                error={form.errors.name}
            />
            {initial ? (
                <Button variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={onDelete}>
                    Hapus catatan
                </Button>
            ) : null}
        </FormSheet>
    );
}

/** Pilihan tabungan tujuan; daftar tabungan baru dimuat saat jenis "Tabungan" dipilih. */
function SavingField({ value, onChange, error, current }: { value: string; onChange: (value: string) => void; error?: string; current: { id: number; name: string } | null }) {
    const savings = useSavings();
    const active = savings.data?.filter((item) => !item.is_completed) ?? [];
    const selected = savings.data?.find((item) => String(item.id) === value);
    // Tabungan yang sudah tercapai atau dihapus tetap terlihat saat mengubah catatannya.
    const missing = current && !active.some((item) => item.id === current.id) ? current : null;

    if (savings.data && active.length === 0 && !missing) {
        return (
            <p className="rounded-2xl bg-surface-2 px-3 py-2 text-sm">
                Belum ada tabungan yang berjalan.{' '}
                <Link to="/savings" className="font-semibold text-primary-strong">
                    Buat tabungan dulu
                </Link>
            </p>
        );
    }

    return (
        <Field label="Untuk tabungan apa?" error={error ?? (savings.isError ? 'Daftar tabungan belum bisa dimuat.' : undefined)} hint={selected ? `Saldo sekarang ${formatRupiah(selected.current_amount)}` : 'Saldo tabungannya bertambah otomatis.'}>
            {(field) => (
                <Select {...field} value={value} onChange={(e) => onChange(e.target.value)}>
                    <option value="">{savings.isPending ? 'Memuat…' : 'Pilih tabungan'}</option>
                    {missing ? <option value={missing.id}>{missing.name}</option> : null}
                    {active.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </Select>
            )}
        </Field>
    );
}
