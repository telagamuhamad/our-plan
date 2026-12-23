import { ChevronLeft, ChevronRight, Plus, ReceiptText, Wallet } from 'lucide-react';
import { useState } from 'react';
import { useSearchParams } from 'react-router';
import { PageHeader } from '@/app/AppShell';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { Fab } from '@/components/Fab';
import { Button, Card, EmptyState, Skeleton, toast } from '@/components/ui';
import { usePartnerName } from '@/features/savings/SavingsPage';
import { ApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { formatDate, formatRupiah, todayIn } from '@/lib/format';
import { monthLabel } from '@/lib/plans';
import { useSession } from '@/lib/session';
import type { FinancePerson, FinancePocket, FinanceSummary, FinanceTransaction } from '@/lib/types';
import { useDeleteFinanceTransaction, useDeletePocket, useFinanceSummary, useFinanceTransactions, usePockets } from './api';
import { CATEGORY_LABELS } from './categories';
import { FinanceTransactionSheet, PocketFormSheet, pocketLabel } from './forms';
import { MoneyTabs } from './MoneyTabs';

export function shiftMonth(month: string, by: number): string {
    const [year, mon] = month.split('-').map(Number);

    return new Date(Date.UTC(year, mon - 1 + by, 1)).toISOString().slice(0, 7);
}

type SheetState = { kind: 'pocket' | 'delete-pocket'; item: FinancePocket | null } | { kind: 'transaction' | 'delete-transaction'; item: FinanceTransaction | null };

/** Keuangan harian: pocket, ringkasan sebulan, dan catatan per hari. ?person= dan ?month= bisa dibuka dari notifikasi. */
export function FinancePage() {
    const { user } = useSession();
    const partnerName = usePartnerName();
    const [params, setParams] = useSearchParams();
    const [sheet, setSheet] = useState<SheetState | null>(null);
    // Isi sheet terakhir dipertahankan selama animasi menutup, supaya judulnya tidak berkedip.
    const [lastItem, setLastItem] = useState<{ pocket: FinancePocket | null; transaction: FinanceTransaction | null }>({ pocket: null, transaction: null });

    const today = todayIn(user?.timezone ?? 'Asia/Jakarta');
    const thisMonth = today.slice(0, 7);
    const requested = params.get('month') ?? '';
    const month = /^\d{4}-(0[1-9]|1[0-2])$/.test(requested) ? requested : thisMonth;
    const person: FinancePerson = params.get('person') === 'partner' ? 'partner' : 'me';
    const mine = person === 'me';

    const summary = useFinanceSummary(person, month);
    const pockets = usePockets(person);
    const removePocket = useDeletePocket();
    const removeTransaction = useDeleteFinanceTransaction();

    const show = (next: { person?: FinancePerson; month?: string }) => setParams({ person: next.person ?? person, month: next.month ?? month }, { replace: true });
    const openPocket = (item: FinancePocket | null) => {
        setLastItem((last) => ({ ...last, pocket: item }));
        setSheet({ kind: 'pocket', item });
    };
    const openTransaction = (item: FinanceTransaction | null) => {
        setLastItem((last) => ({ ...last, transaction: item }));
        setSheet({ kind: 'transaction', item });
    };
    const close = (open: boolean) => !open && setSheet(null);
    const removeOptions = (message: string) => ({
        onSuccess: () => {
            toast.success(message);
            setSheet(null);
        },
        onError: (error: unknown) => toast.error(error instanceof ApiError ? (error.field('amount') ?? error.message) : 'Gagal menghapus.'),
    });

    return (
        <>
            <PageHeader title="Keuangan harian" subtitle={mine ? 'Uang masuk dan keluar kamu' : `Uang masuk dan keluar ${partnerName}`} />
            <MoneyTabs />

            <div className="mb-4 flex items-center justify-between gap-2">
                <div role="group" aria-label="Keuangan siapa" className="flex gap-1.5">
                    {(['me', 'partner'] as const).map((key) => (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={person === key}
                            onClick={() => show({ person: key })}
                            className={cn('min-h-10 max-w-28 truncate rounded-full px-4 text-sm font-semibold', person === key ? 'bg-primary-soft text-on-primary-soft ring-1 ring-primary ring-inset' : 'bg-surface-2')}
                        >
                            {key === 'me' ? 'Aku' : partnerName}
                        </button>
                    ))}
                </div>
                <div className="flex items-center">
                    <Button variant="ghost" size="icon" aria-label="Bulan sebelumnya" onClick={() => show({ month: shiftMonth(month, -1) })}>
                        <ChevronLeft aria-hidden className="size-5" />
                    </Button>
                    <p aria-live="polite" className="min-w-18 text-center text-sm font-semibold">
                        {monthLabel(month)}
                    </p>
                    <Button variant="ghost" size="icon" aria-label="Bulan berikutnya" disabled={month >= thisMonth} onClick={() => show({ month: shiftMonth(month, 1) })}>
                        <ChevronRight aria-hidden className="size-5" />
                    </Button>
                </div>
            </div>

            <div className="space-y-4 pb-16">
                {summary.data ? (
                    <SummaryCard summary={summary.data} />
                ) : summary.isError ? (
                    <Card>
                        <EmptyState icon={<Wallet />} title="Ringkasan belum bisa dimuat" action={<Button onClick={() => void summary.refetch()}>Coba lagi</Button>} />
                    </Card>
                ) : (
                    <Skeleton className="h-52 rounded-[var(--radius-card)]" aria-label="Memuat ringkasan" />
                )}

                <PocketsSection pockets={pockets.data} failed={pockets.isError} mine={mine} partnerName={partnerName} onOpen={openPocket} />
                <TransactionsSection person={person} month={month} today={today} summary={summary.data} onOpen={openTransaction} />
            </div>

            {mine && pockets.data ? <Fab label={pockets.data.length ? 'Catat keuangan' : 'Buat pocket'} onClick={() => (pockets.data.length ? openTransaction(null) : openPocket(null))} /> : null}

            <PocketFormSheet open={sheet?.kind === 'pocket'} onOpenChange={close} initial={lastItem.pocket} onDelete={() => setSheet({ kind: 'delete-pocket', item: lastItem.pocket })} />
            <FinanceTransactionSheet
                open={sheet?.kind === 'transaction'}
                onOpenChange={close}
                initial={lastItem.transaction}
                pockets={(mine ? pockets.data : null) ?? []}
                onDelete={() => setSheet({ kind: 'delete-transaction', item: lastItem.transaction })}
            />
            <ConfirmSheet
                open={sheet?.kind === 'delete-pocket'}
                onOpenChange={close}
                title={`Hapus pocket ${lastItem.pocket?.name ?? ''}?`}
                description="Saldonya tidak dihitung lagi. Catatan transaksinya tetap ada di riwayat."
                loading={removePocket.isPending}
                onConfirm={() => sheet?.item && removePocket.mutate(sheet.item.id, removeOptions('Pocket dihapus.'))}
            />
            <ConfirmSheet
                open={sheet?.kind === 'delete-transaction'}
                onOpenChange={close}
                title="Hapus catatan ini?"
                description={lastItem.transaction?.saving ? `Saldo tabungan ${lastItem.transaction.saving.name} ikut berkurang ${formatRupiah(lastItem.transaction.amount)}.` : 'Saldo pocket akan dihitung ulang.'}
                loading={removeTransaction.isPending}
                onConfirm={() => sheet?.item && removeTransaction.mutate(sheet.item.id, removeOptions('Catatan dihapus.'))}
            />
        </>
    );
}

function SummaryCard({ summary }: { summary: FinanceSummary }) {
    const outgoing = summary.expense + summary.saved;
    const figures: { label: string; value: number; hint?: string }[] = [
        { label: 'Pemasukan', value: summary.income },
        { label: 'Pengeluaran', value: summary.expense },
        { label: 'Ditabung', value: summary.saved },
        // Selisih arus uang, bukan saldo: minus itu wajar (mis. belum gajian), jadi tidak diberi warna bahaya.
        { label: 'Selisih bulan ini', value: summary.net, hint: 'masuk − keluar − ditabung' },
    ];

    return (
        <Card className="p-5">
            <p className="text-sm text-muted">Total saldo pocket saat ini</p>
            <p className={cn('mt-0.5 font-display text-[34px] leading-tight font-semibold tabular', summary.balance < 0 && 'text-danger')}>{formatRupiah(summary.balance)}</p>

            <dl className="mt-4 grid grid-cols-2 gap-3 text-sm" aria-label={`Ringkasan ${monthLabel(summary.month, 'long')}`}>
                {figures.map((figure) => (
                    <div key={figure.label}>
                        <dt className="text-muted">{figure.label}</dt>
                        <dd className="text-base font-semibold tabular">{formatRupiah(figure.value)}</dd>
                        {figure.hint ? <dd className="text-xs text-muted">{figure.hint}</dd> : null}
                    </div>
                ))}
            </dl>

            {outgoing > 0 ? (
                <div className="mt-5">
                    <h2 className="mb-2 text-sm font-semibold">Uang keluar per jenis</h2>
                    <ul className="space-y-2.5">
                        {summary.by_category.map(({ category, total }) => (
                            <li key={category} className="text-sm">
                                <div className="flex justify-between gap-3">
                                    <span className="min-w-0 truncate">
                                        <span aria-hidden>{CATEGORY_LABELS[category].emoji}</span> {CATEGORY_LABELS[category].label}
                                    </span>
                                    <span className="shrink-0 tabular">
                                        <span className="font-semibold">{formatRupiah(total)}</span> <span className="text-muted">{Math.round((total / outgoing) * 100)}%</span>
                                    </span>
                                </div>
                                <div aria-hidden className="mt-1 h-2 overflow-hidden rounded-full bg-surface-2">
                                    <div className="h-full rounded-full bg-accent" style={{ width: `${(total / outgoing) * 100}%` }} />
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            ) : null}
        </Card>
    );
}

function PocketsSection({ pockets, failed, mine, partnerName, onOpen }: { pockets?: FinancePocket[]; failed: boolean; mine: boolean; partnerName: string; onOpen: (pocket: FinancePocket | null) => void }) {
    const content = (pocket: FinancePocket) => (
        <>
            <span className="block truncate text-sm text-muted">{pocketLabel(pocket)}</span>
            <span className={cn('mt-1 block truncate font-semibold tabular', pocket.balance < 0 && 'text-danger')}>{formatRupiah(pocket.balance)}</span>
        </>
    );
    const box = 'card-ring block w-full rounded-[var(--radius-card)] bg-surface p-4 text-left';

    return (
        <section aria-labelledby="finance-pockets">
            <h2 id="finance-pockets" className="mb-2 px-1 text-sm font-semibold text-muted">
                Pocket
            </h2>
            {failed ? (
                <p className="px-1 text-sm text-muted">Pocket belum bisa dimuat.</p>
            ) : !pockets ? (
                <Skeleton className="h-20 rounded-[var(--radius-card)]" aria-label="Memuat pocket" />
            ) : !mine && pockets.length === 0 ? (
                <p className="px-1 text-sm text-muted">{partnerName} belum punya pocket.</p>
            ) : (
                <ul className="grid grid-cols-2 gap-3">
                    {pockets.map((pocket) => (
                        <li key={pocket.id} className="min-w-0">
                            {mine ? (
                                <button type="button" onClick={() => onOpen(pocket)} className={box}>
                                    {content(pocket)}
                                </button>
                            ) : (
                                <div className={box}>{content(pocket)}</div>
                            )}
                        </li>
                    ))}
                    {mine ? (
                        <li>
                            <button type="button" onClick={() => onOpen(null)} className="flex size-full min-h-20 items-center justify-center gap-1.5 rounded-[var(--radius-card)] border border-dashed border-border text-sm font-semibold text-primary-strong hover:bg-surface-2">
                                <Plus aria-hidden className="size-4" /> Tambah pocket
                            </button>
                        </li>
                    ) : null}
                </ul>
            )}
        </section>
    );
}

function TransactionsSection({ person, month, today, summary, onOpen }: { person: FinancePerson; month: string; today: string; summary?: FinanceSummary; onOpen: (transaction: FinanceTransaction) => void }) {
    const list = useFinanceTransactions(person, month);
    const days = new Map<string, FinanceTransaction[]>();
    for (const item of list.data?.pages.flatMap((page) => page.data) ?? []) {
        days.set(item.transaction_date, [...(days.get(item.transaction_date) ?? []), item]);
    }

    if (list.isPending) return <Skeleton className="h-40 rounded-[var(--radius-card)]" aria-label="Memuat catatan" />;

    if (list.isError || days.size === 0) {
        return (
            <Card>
                {list.isError ? (
                    <EmptyState icon={<ReceiptText />} title="Catatan belum bisa dimuat" action={<Button onClick={() => void list.refetch()}>Coba lagi</Button>} />
                ) : (
                    <EmptyState icon={<ReceiptText />} title="Belum ada catatan" description={`Belum ada pemasukan atau pengeluaran di ${monthLabel(month, 'long')}.`} />
                )}
            </Card>
        );
    }

    return (
        <>
            {[...days].map(([date, items]) => {
                // Total harian dari server, jadi tetap benar walau daftar belum dimuat semua.
                const total = summary?.by_day.find((day) => day.date === date);

                return (
                    <section key={date} aria-label={formatDate(date)}>
                        <div className="mb-2 flex items-baseline justify-between gap-3 px-1 text-sm text-muted">
                            <h2 className="font-semibold">{date === today ? 'Hari ini' : formatDate(date)}</h2>
                            {total ? (
                                <p className="flex gap-2 tabular">
                                    {total.income ? <span>+{formatRupiah(total.income)}</span> : null}
                                    {total.outgoing ? <span>−{formatRupiah(total.outgoing)}</span> : null}
                                </p>
                            ) : null}
                        </div>
                        <Card className="p-1.5">
                            <ul>
                                {items.map((item) => (
                                    <li key={item.id}>
                                        {item.is_mine ? (
                                            <button type="button" onClick={() => onOpen(item)} className="flex min-h-14 w-full items-center gap-3 rounded-2xl px-3 py-2 text-left hover:bg-surface-2">
                                                <TransactionRow item={item} />
                                            </button>
                                        ) : (
                                            <div className="flex min-h-14 items-center gap-3 px-3 py-2">
                                                <TransactionRow item={item} />
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    </section>
                );
            })}
            {list.hasNextPage ? (
                <div className="flex justify-center">
                    <Button variant="ghost" loading={list.isFetchingNextPage} onClick={() => void list.fetchNextPage()}>
                        Muat lebih banyak
                    </Button>
                </div>
            ) : null}
        </>
    );
}

function TransactionRow({ item }: { item: FinanceTransaction }) {
    const category = CATEGORY_LABELS[item.category];
    const income = item.type === 'income';

    return (
        <>
            <span aria-hidden className="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-2">
                {category.emoji}
            </span>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-[15px]">{item.name}</span>
                <span className="block truncate text-sm text-muted">
                    {item.saving ? `Tabungan ${item.saving.name}` : category.label} · {item.pocket.name}
                </span>
            </span>
            <span className={cn('shrink-0 font-semibold tabular', income && 'text-primary-strong')}>
                <span className="sr-only">{income ? 'masuk' : 'keluar'} </span>
                {income ? '+' : '−'}
                {formatRupiah(item.amount)}
            </span>
        </>
    );
}
