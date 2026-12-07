import { AlertCircle, ArrowDownLeft, ArrowLeftRight, ArrowUpRight, CalendarSync, CheckCircle2, Pencil, PiggyBank, RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { BackLink } from '@/components/BackLink';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { Button, Card, EmptyState, Sheet, Skeleton, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { formatDate, formatRupiah } from '@/lib/format';
import { FREQUENCIES } from '@/lib/plans';
import { useSession } from '@/lib/session';
import type { RecurringSaving, Saving, SavingTransaction } from '@/lib/types';
import { useDeleteRecurring, useDeleteSaving, useRecurring, useSaveRecurring, useSaveSaving, useSaving, useTransactions } from './api';
import { RecurringFormSheet, SavingFormSheet, TransactionSheet, TransferSheet, categoryLabel } from './forms';
import { SavingProgress, savingStatusText, usePartnerName } from './SavingsPage';

export function SavingDetailPage() {
    const id = Number(useParams().id);
    const saving = useSaving(id);
    const notFound = saving.error instanceof ApiError && (saving.error.status === 404 || saving.error.status === 403);

    return (
        <>
            <div className="mb-3 pt-2">
                <BackLink to="/savings" label="Tabungan" />
            </div>
            {saving.data ? (
                <SavingDetailView saving={saving.data} />
            ) : saving.isPending ? (
                <Skeleton className="h-56 rounded-[var(--radius-card)]" aria-label="Memuat tabungan" />
            ) : (
                <Card>
                    <EmptyState icon={<PiggyBank />} title={notFound ? 'Tabungan tidak ditemukan' : 'Belum bisa dimuat'} action={notFound ? undefined : <Button onClick={() => void saving.refetch()}>Coba lagi</Button>} />
                </Card>
            )}
        </>
    );
}

type SheetName = 'deposit' | 'withdrawal' | 'transfer' | 'edit' | 'delete' | 'recurring';

function SavingDetailView({ saving }: { saving: Saving }) {
    const navigate = useNavigate();
    const save = useSaveSaving();
    const remove = useDeleteSaving();
    const [sheet, setSheet] = useState<SheetName | null>(null);
    const status = savingStatusText(saving);
    const close = (open: boolean) => !open && setSheet(null);

    const toggleCompleted = () =>
        save.mutate(
            { id: saving.id, completed: !saving.is_completed },
            {
                onSuccess: () => toast.success(saving.is_completed ? 'Tabungan dibuka lagi.' : 'Selamat, target tercapai! 🎉'),
                onError: () => toast.error('Gagal menyimpan.'),
            },
        );

    return (
        <div className="space-y-4 pb-8">
            <Card className="p-5">
                <p className="text-sm text-muted">{saving.is_shared ? 'Tabungan umum' : categoryLabel(saving.category)}</p>
                <h1 className="mt-1 font-display text-[26px] leading-tight font-semibold break-words">{saving.name}</h1>
                <p className="mt-3 font-display text-[32px] leading-tight font-semibold tabular">{formatRupiah(saving.current_amount)}</p>
                {saving.target_amount ? (
                    <>
                        <p className="text-sm text-muted tabular">
                            dari {formatRupiah(saving.target_amount)} · {Math.min(100, Math.round(saving.progress))}%
                        </p>
                        <SavingProgress saving={saving} className="mt-3" />
                    </>
                ) : null}
                {status ? (
                    <p className={`mt-3 flex items-center gap-1 text-sm ${status.danger ? 'font-semibold text-danger' : 'text-muted'}`}>
                        {status.danger ? <AlertCircle aria-hidden className="size-4" /> : null}
                        {status.text}
                    </p>
                ) : null}
                {!saving.is_completed && saving.suggested_monthly_amount ? (
                    <p className="mt-2 rounded-2xl bg-surface-2 px-3 py-2 text-sm">
                        Nabung sekitar <strong className="tabular">{formatRupiah(saving.suggested_monthly_amount)}</strong> per bulan biar tepat waktu.
                    </p>
                ) : null}

                {saving.is_completed ? null : (
                    <div className="mt-4 grid grid-cols-2 gap-2">
                        <Button icon={<ArrowDownLeft aria-hidden className="size-4" />} onClick={() => setSheet('deposit')}>
                            Setor
                        </Button>
                        <Button variant="secondary" icon={<ArrowUpRight aria-hidden className="size-4" />} disabled={saving.current_amount === 0} onClick={() => setSheet('withdrawal')}>
                            Tarik
                        </Button>
                    </div>
                )}

                <div className="mt-3 flex flex-wrap gap-1">
                    <Button variant="ghost" icon={saving.is_completed ? <RotateCcw aria-hidden className="size-4" /> : <CheckCircle2 aria-hidden className="size-4" />} loading={save.isPending} onClick={toggleCompleted}>
                        {saving.is_completed ? 'Buka lagi' : 'Tandai tercapai'}
                    </Button>
                    {saving.current_amount > 0 ? (
                        <Button variant="ghost" icon={<ArrowLeftRight aria-hidden className="size-4" />} onClick={() => setSheet('transfer')}>
                            Pindah
                        </Button>
                    ) : null}
                    <Button variant="ghost" icon={<Pencil aria-hidden className="size-4" />} onClick={() => setSheet('edit')}>
                        Ubah
                    </Button>
                    <Button variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} onClick={() => setSheet('delete')}>
                        Hapus
                    </Button>
                </div>
            </Card>

            {saving.is_completed ? null : <RecurringSection saving={saving} onCreate={() => setSheet('recurring')} />}
            <TransactionsSection saving={saving} />

            <TransactionSheet open={sheet === 'deposit'} onOpenChange={close} saving={saving} type="deposit" />
            <TransactionSheet open={sheet === 'withdrawal'} onOpenChange={close} saving={saving} type="withdrawal" />
            <TransferSheet open={sheet === 'transfer'} onOpenChange={close} sourceId={saving.id} />
            <SavingFormSheet open={sheet === 'edit'} onOpenChange={close} initial={saving} />
            <RecurringFormSheet open={sheet === 'recurring'} onOpenChange={close} savingId={saving.id} />
            <ConfirmSheet
                open={sheet === 'delete'}
                onOpenChange={close}
                title="Hapus tabungan ini?"
                description="Riwayat dan setoran rutinnya ikut hilang dari daftar."
                loading={remove.isPending}
                onConfirm={() =>
                    remove.mutate(saving.id, {
                        onSuccess: () => {
                            toast.success('Tabungan dihapus.');
                            void navigate('/savings', { replace: true });
                        },
                        onError: () => toast.error('Gagal menghapus.'),
                    })
                }
            />
        </div>
    );
}

/* ---------- Setoran rutin ---------- */

function RecurringSection({ saving, onCreate }: { saving: Saving; onCreate: () => void }) {
    const recurring = useRecurring(saving.id);
    const [selected, setSelected] = useState<RecurringSaving | null>(null);
    const items = recurring.data?.filter((item) => item.status !== 'ended') ?? [];

    return (
        <section aria-labelledby="saving-recurring">
            <h2 id="saving-recurring" className="mb-2 px-1 text-sm font-semibold text-muted">
                Setoran rutin
            </h2>
            <Card className="p-1.5">
                {recurring.isPending ? (
                    <Skeleton className="m-2 h-10 rounded-xl" />
                ) : items.length === 0 ? (
                    <p className="px-3 py-2 text-sm text-muted">Jadwalkan setoran otomatis supaya nabungnya konsisten.</p>
                ) : (
                    <ul>
                        {items.map((item) => (
                            <li key={item.id}>
                                <button type="button" onClick={() => setSelected(item)} className="flex min-h-14 w-full items-center gap-3 rounded-2xl px-3 py-2 text-left hover:bg-surface-2">
                                    <CalendarSync aria-hidden className="size-5 shrink-0 text-muted" />
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-semibold tabular">
                                            {formatRupiah(item.amount)} · {FREQUENCIES[item.frequency].toLowerCase()}
                                        </span>
                                        <span className="block text-sm text-muted">
                                            {item.status === 'paused' ? 'Dijeda' : item.next_run_date ? `Berikutnya ${formatDate(item.next_run_date)}` : 'Terjadwal'}
                                            {item.name ? ` · ${item.name}` : ''}
                                        </span>
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <button type="button" onClick={onCreate} className="min-h-11 w-full rounded-2xl px-3 text-left text-[15px] font-semibold text-primary-strong hover:bg-surface-2">
                    + Setoran rutin
                </button>
            </Card>
            <RecurringActionsSheet item={selected} savingId={saving.id} onClose={() => setSelected(null)} />
        </section>
    );
}

function RecurringActionsSheet({ item, savingId, onClose }: { item: RecurringSaving | null; savingId: number; onClose: () => void }) {
    const save = useSaveRecurring();
    const remove = useDeleteRecurring();
    const [mode, setMode] = useState<'menu' | 'edit' | 'delete'>('menu');
    const paused = item?.status === 'paused';

    const finish = () => {
        setMode('menu');
        onClose();
    };

    const update = (body: { status?: 'active' | 'paused'; skip?: true }, message: string) =>
        item &&
        save.mutate(
            { id: item.id, ...body },
            {
                onSuccess: () => {
                    toast.success(message);
                    finish();
                },
                onError: () => toast.error('Gagal menyimpan.'),
            },
        );

    return (
        <>
            <Sheet open={item !== null && mode === 'menu'} onOpenChange={(open) => !open && finish()} title="Setoran rutin" description={item ? `${formatRupiah(item.amount)} · ${FREQUENCIES[item.frequency].toLowerCase()}` : undefined}>
                {item ? (
                    <div className="space-y-2 pb-2">
                        <p className="text-sm text-muted">
                            Sudah {item.total_deposits}× setor, total {formatRupiah(item.total_deposited_amount)}.
                            {item.end_date ? ` Berakhir ${formatDate(item.end_date)}.` : ''}
                        </p>
                        <Button block variant="secondary" loading={save.isPending} onClick={() => update({ status: paused ? 'active' : 'paused' }, paused ? 'Setoran rutin dilanjutkan.' : 'Setoran rutin dijeda.')}>
                            {paused ? 'Lanjutkan' : 'Jeda dulu'}
                        </Button>
                        {paused ? null : (
                            <Button block variant="ghost" disabled={save.isPending} onClick={() => update({ skip: true }, 'Jadwal berikutnya dilewati.')}>
                                Lewati jadwal berikutnya
                            </Button>
                        )}
                        <Button block variant="ghost" onClick={() => setMode('edit')}>
                            Ubah
                        </Button>
                        <Button block variant="ghost" onClick={() => setMode('delete')}>
                            Hapus
                        </Button>
                    </div>
                ) : null}
            </Sheet>
            <RecurringFormSheet open={item !== null && mode === 'edit'} onOpenChange={(open) => !open && finish()} initial={item} savingId={savingId} />
            <ConfirmSheet
                open={item !== null && mode === 'delete'}
                onOpenChange={(open) => !open && finish()}
                title="Hapus setoran rutin?"
                description="Setoran yang sudah tercatat tetap ada."
                loading={remove.isPending}
                onConfirm={() =>
                    item &&
                    remove.mutate(item.id, {
                        onSuccess: () => {
                            toast.success('Setoran rutin dihapus.');
                            finish();
                        },
                        onError: () => toast.error('Gagal menghapus.'),
                    })
                }
            />
        </>
    );
}

/* ---------- Riwayat ---------- */

function TransactionsSection({ saving }: { saving: Saving }) {
    const transactions = useTransactions(saving.id);
    const { user } = useSession();
    const partnerName = usePartnerName();
    const zone = user?.timezone ?? 'Asia/Jakarta';

    const actor = (tx: SavingTransaction) => (tx.actor_user_id === null ? 'Otomatis' : tx.actor_user_id === user?.id ? 'Aku' : partnerName);
    const when = (iso: string | null) => (iso ? new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: zone }).format(new Date(iso)) : '');

    return (
        <section aria-labelledby="saving-history">
            <h2 id="saving-history" className="mb-2 px-1 text-sm font-semibold text-muted">
                Riwayat
            </h2>
            <Card className="p-1.5">
                {transactions.isPending ? (
                    <Skeleton className="m-2 h-10 rounded-xl" />
                ) : !transactions.data?.length ? (
                    <p className="px-3 py-2 text-sm text-muted">Belum ada transaksi.</p>
                ) : (
                    <ul>
                        {transactions.data.map((tx) => {
                            const out = tx.type === 'withdrawal' || (tx.type === 'transfer' && tx.note?.startsWith('Transfer ke'));
                            const Icon = tx.type === 'transfer' ? ArrowLeftRight : out ? ArrowUpRight : ArrowDownLeft;

                            return (
                                <li key={tx.id} className="flex min-h-14 items-center gap-3 px-3 py-2">
                                    <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-2">
                                        <Icon aria-hidden className="size-4" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-[15px]">{tx.note || (tx.type === 'deposit' ? 'Setoran' : tx.type === 'withdrawal' ? 'Penarikan' : 'Transfer')}</span>
                                        <span className="block text-sm text-muted">
                                            {actor(tx)} · {when(tx.created_at)}
                                        </span>
                                    </span>
                                    <span className={`shrink-0 font-semibold tabular ${out ? '' : 'text-primary-strong'}`}>
                                        <span className="sr-only">{out ? 'keluar' : 'masuk'} </span>
                                        {out ? '−' : '+'}
                                        {formatRupiah(tx.amount)}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </Card>
        </section>
    );
}
