import { AlertCircle, ArrowLeftRight, ChevronRight, Download, PiggyBank, Tags } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { PageHeader } from '@/app/AppShell';
import { Fab } from '@/components/Fab';
import { Button, Card, Chip, EmptyState, Skeleton, toast } from '@/components/ui';
import { MoneyTabs } from '@/features/finance/MoneyTabs';
import { ApiError } from '@/lib/api';
import { formatDate, formatRupiah } from '@/lib/format';
import { monthLabel } from '@/lib/plans';
import { useSession } from '@/lib/session';
import type { Saving, SavingsSummary } from '@/lib/types';
import { downloadSavingsCsv, useSavings, useSavingsInsights, useSavingsSummary } from './api';
import { CategoriesSheet, SavingFormSheet, TransferSheet, categoryLabel } from './forms';
import { InsightsChart, Swatch } from './InsightsChart';

export function usePartnerName(): string {
    const { couple } = useSession();

    return couple?.partner?.name.split(' ')[0] ?? 'Dia';
}

/** Tab Tabungan: total, kontribusi berdua, grafik setoran, daftar tabungan. */
export function SavingsPage() {
    const summary = useSavingsSummary();
    const savings = useSavings();
    const [sheet, setSheet] = useState<'create' | 'transfer' | 'categories' | null>(null);
    const [exporting, setExporting] = useState(false);
    const active = savings.data?.filter((item) => !item.is_completed) ?? [];
    const completed = savings.data?.filter((item) => item.is_completed) ?? [];

    const exportCsv = async () => {
        setExporting(true);
        try {
            await downloadSavingsCsv();
        } catch (error) {
            toast.error(error instanceof ApiError ? error.message : 'Gagal mengunduh.');
        } finally {
            setExporting(false);
        }
    };

    return (
        <>
            <PageHeader
                title="Tabungan"
                subtitle="Impian yang dikumpulkan berdua"
                action={
                    <button type="button" onClick={() => setSheet('categories')} className="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-full bg-surface-2 px-4 text-sm font-semibold">
                        <Tags aria-hidden className="size-4" /> Kategori
                    </button>
                }
            />

            <MoneyTabs />

            <div className="space-y-4 pb-16">
                {summary.data ? (
                    <SummaryCard summary={summary.data} onTransfer={() => setSheet('transfer')} onExport={() => void exportCsv()} exporting={exporting} />
                ) : summary.isPending ? (
                    <Skeleton className="h-44 rounded-[var(--radius-card)]" aria-label="Memuat ringkasan" />
                ) : null}

                <InsightsCard />

                {savings.isPending ? (
                    <div className="space-y-3" aria-busy="true" aria-label="Memuat tabungan">
                        <Skeleton className="h-24 rounded-[var(--radius-card)]" />
                        <Skeleton className="h-24 rounded-[var(--radius-card)]" />
                    </div>
                ) : savings.isError ? (
                    <Card>
                        <EmptyState icon={<PiggyBank />} title="Tabungan belum bisa dimuat" action={<Button onClick={() => void savings.refetch()}>Coba lagi</Button>} />
                    </Card>
                ) : savings.data.length === 0 ? (
                    <Card>
                        <EmptyState
                            icon={<PiggyBank />}
                            title="Belum ada tabungan"
                            description="Mulai dari impian kecil: tiket ketemuan berikutnya, misalnya."
                            action={<Button onClick={() => setSheet('create')}>Buat tabungan</Button>}
                        />
                    </Card>
                ) : (
                    <>
                        {active.length ? <SavingList title="Sedang dikumpulkan" savings={active} /> : null}
                        {completed.length ? <SavingList title="Tercapai 🎉" savings={completed} /> : null}
                    </>
                )}
            </div>

            <Fab label="Buat tabungan" onClick={() => setSheet('create')} />
            <SavingFormSheet open={sheet === 'create'} onOpenChange={(open) => !open && setSheet(null)} />
            <TransferSheet open={sheet === 'transfer'} onOpenChange={(open) => !open && setSheet(null)} />
            <CategoriesSheet open={sheet === 'categories'} onOpenChange={(open) => !open && setSheet(null)} />
        </>
    );
}

function SummaryCard({ summary, onTransfer, onExport, exporting }: { summary: SavingsSummary; onTransfer: () => void; onExport: () => void; exporting: boolean }) {
    const partnerName = usePartnerName();
    const { me, partner } = summary.contributions;
    const total = me + partner;

    return (
        <Card className="p-5">
            <p className="text-sm text-muted">Total terkumpul</p>
            <p className="mt-0.5 font-display text-[34px] leading-tight font-semibold tabular">{formatRupiah(summary.total_saved)}</p>
            {summary.total_target > 0 ? <p className="text-sm text-muted tabular">dari target {formatRupiah(summary.total_target)}</p> : null}

            {total > 0 ? (
                <div className="mt-4">
                    <p className="mb-1.5 text-sm font-semibold">Setoran kalian</p>
                    {/* Satu batang proporsi: celah 2px antar segmen, ujung membulat. */}
                    <div className="flex h-2 gap-[2px] overflow-hidden rounded-full" aria-hidden>
                        {me > 0 ? <span style={{ flexGrow: me, background: 'var(--series-me)' }} /> : null}
                        {partner > 0 ? <span style={{ flexGrow: partner, background: 'var(--series-partner)' }} /> : null}
                    </div>
                    <dl className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm">
                        <div className="flex items-center gap-1.5">
                            <Swatch series="me" />
                            <dt className="text-muted">Aku</dt>
                            <dd className="font-semibold tabular">{formatRupiah(me)}</dd>
                        </div>
                        <div className="flex items-center gap-1.5">
                            <Swatch series="partner" />
                            <dt className="text-muted">{partnerName}</dt>
                            <dd className="font-semibold tabular">{formatRupiah(partner)}</dd>
                        </div>
                    </dl>
                </div>
            ) : null}

            {summary.counts.overdue > 0 ? (
                <p className="mt-3 flex items-center gap-1.5 text-sm font-semibold text-danger">
                    <AlertCircle aria-hidden className="size-4" /> {summary.counts.overdue} tabungan lewat tanggal target
                </p>
            ) : null}

            <div className="mt-4 flex flex-wrap gap-2">
                <Button variant="secondary" icon={<ArrowLeftRight aria-hidden className="size-4" />} onClick={onTransfer}>
                    Pindah saldo
                </Button>
                <Button variant="ghost" icon={<Download aria-hidden className="size-4" />} loading={exporting} onClick={onExport}>
                    Unduh CSV
                </Button>
            </div>
        </Card>
    );
}

const RANGES = [6, 12] as const;

function InsightsCard() {
    const partnerName = usePartnerName();
    const [months, setMonths] = useState<(typeof RANGES)[number]>(6);
    const insights = useSavingsInsights(months);
    const data = insights.data;
    const hasDeposits = data ? data.totals.deposits > 0 : false;

    return (
        <Card className="p-5">
            <div className="mb-3 flex items-center justify-between gap-2">
                <h2 className="font-semibold">Setoran per bulan</h2>
                <div className="flex gap-1.5" role="group" aria-label="Rentang waktu">
                    {RANGES.map((range) => (
                        <Chip key={range} selected={months === range} onClick={() => setMonths(range)}>
                            {range} bln
                        </Chip>
                    ))}
                </div>
            </div>

            {!data ? (
                insights.isError ? (
                    <p className="py-6 text-center text-sm text-muted">Grafik belum bisa dimuat.</p>
                ) : (
                    <Skeleton className="h-44 rounded-xl" aria-label="Memuat grafik" />
                )
            ) : !hasDeposits ? (
                <p className="py-6 text-center text-sm text-muted">Belum ada setoran di {months} bulan terakhir.</p>
            ) : (
                <>
                    <dl className="mb-4 grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt className="text-muted">Rata-rata per bulan</dt>
                            <dd className="font-semibold tabular">{formatRupiah(data.average_monthly_deposit)}</dd>
                        </div>
                        <div>
                            <dt className="text-muted">Bulan paling rajin</dt>
                            <dd className="font-semibold">{data.best_month ? monthLabel(data.best_month, 'long') : '–'}</dd>
                        </div>
                    </dl>
                    <InsightsChart months={data.months} partnerName={partnerName} />
                </>
            )}
        </Card>
    );
}

function SavingList({ title, savings }: { title: string; savings: Saving[] }) {
    return (
        <section aria-label={title}>
            <h2 className="mb-2 px-1 text-sm font-semibold text-muted">{title}</h2>
            <ul className="space-y-3">
                {savings.map((saving) => (
                    <li key={saving.id}>
                        <SavingCard saving={saving} />
                    </li>
                ))}
            </ul>
        </section>
    );
}

export function SavingProgress({ saving, className }: { saving: Saving; className?: string }) {
    const percent = Math.min(100, Math.round(saving.progress));

    return (
        <div className={`h-2 overflow-hidden rounded-full bg-surface-2 ${className ?? ''}`} role="progressbar" aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100} aria-label={`Progres ${saving.name}`}>
            <div className="h-full rounded-full bg-accent" style={{ width: `${percent}%` }} />
        </div>
    );
}

/** Keterangan status singkat; warna danger hanya untuk "lewat target" dan selalu ditemani teks. */
export function savingStatusText(saving: Saving): { text: string; danger?: boolean } | null {
    switch (saving.status) {
        case 'overdue':
            return { text: 'Lewat tanggal target', danger: true };
        case 'ready_to_complete':
            return { text: 'Target terkumpul, tandai tercapai?' };
        case 'urgent':
            return { text: saving.days_remaining === 0 ? 'Target hari ini' : `Tinggal ${saving.days_remaining} hari` };
        case 'on_track':
            return saving.target_date ? { text: `Target ${formatDate(saving.target_date)}` } : null;
        case 'completed':
            return saving.completed_at ? { text: `Tercapai ${formatDate(saving.completed_at.slice(0, 10))}` } : { text: 'Tercapai' };
        default:
            return null;
    }
}

function SavingCard({ saving }: { saving: Saving }) {
    const status = savingStatusText(saving);

    return (
        <Link to={`/savings/${saving.id}`} className="block">
            <Card className="p-4">
                <div className="flex items-center gap-3">
                    <span className="min-w-0 flex-1">
                        <span className="block text-sm text-muted">{saving.is_shared ? 'Tabungan umum' : categoryLabel(saving.category)}</span>
                        <span className="block truncate font-semibold">{saving.name}</span>
                    </span>
                    <ChevronRight aria-hidden className="size-5 shrink-0 text-muted" />
                </div>
                <p className="mt-2 text-sm tabular">
                    <span className="font-semibold">{formatRupiah(saving.current_amount)}</span>
                    {saving.target_amount ? <span className="text-muted"> dari {formatRupiah(saving.target_amount)}</span> : null}
                </p>
                {saving.target_amount ? <SavingProgress saving={saving} className="mt-2" /> : null}
                {status ? (
                    <p className={`mt-2 flex items-center gap-1 text-sm ${status.danger ? 'font-semibold text-danger' : 'text-muted'}`}>
                        {status.danger ? <AlertCircle aria-hidden className="size-4" /> : null}
                        {status.text}
                    </p>
                ) : null}
            </Card>
        </Link>
    );
}
