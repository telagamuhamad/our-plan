import { useState } from 'react';
import { cn } from '@/lib/cn';
import { formatRupiah } from '@/lib/format';
import { monthLabel, shortRupiah } from '@/lib/plans';
import type { SavingsInsights } from '@/lib/types';

const CHART_HEIGHT = 140;

/** Batas atas sumbu yang "bulat": 1, 2, 2,5, 5 × 10^n. */
export function niceMax(value: number): number {
    if (value <= 0) return 100_000;
    const magnitude = 10 ** Math.floor(Math.log10(value));
    for (const step of [1, 2, 2.5, 5, 10]) {
        if (step * magnitude >= value) return step * magnitude;
    }

    return 10 * magnitude;
}

function shortMonth(month: string): string {
    const [year, mon] = month.split('-').map(Number);

    return new Intl.DateTimeFormat('id-ID', { month: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(year, mon - 1, 1)));
}

export function Swatch({ series }: { series: 'me' | 'partner' }) {
    return <span aria-hidden className="inline-block size-2.5 shrink-0 rounded-[3px]" style={{ background: series === 'me' ? 'var(--series-me)' : 'var(--series-partner)' }} />;
}

/**
 * Setoran per bulan, ditumpuk aku (bawah) + dia (atas).
 * Batang tipis ≤24px, ujung data membulat 4px, celah 2px sewarna permukaan antar segmen.
 * Hover/fokus/tap pada kolom memunculkan tooltip; tabel tersedia untuk pembaca layar & yang lebih suka angka.
 */
export function InsightsChart({ months, partnerName }: { months: SavingsInsights['months']; partnerName: string }) {
    const [active, setActive] = useState<number | null>(null);
    const max = niceMax(Math.max(0, ...months.map((m) => m.by_person.me + m.by_person.partner)));
    const ticks = [max, max / 2, 0];
    const current = active !== null ? months[active] : null;

    return (
        <div>
            <div className="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted" aria-hidden>
                <span className="inline-flex items-center gap-1.5">
                    <Swatch series="me" /> Aku
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <Swatch series="partner" /> {partnerName}
                </span>
            </div>

            <div className="flex gap-2">
                {/* Sumbu y: label di kiri, garis bantu tipis di area plot. */}
                <div className="relative w-10 shrink-0 text-right text-[11px] text-muted tabular" style={{ height: CHART_HEIGHT }} aria-hidden>
                    {ticks.map((tick, index) => (
                        <span key={tick} className="absolute right-0 -translate-y-1/2 leading-none" style={{ top: `${(index / (ticks.length - 1)) * 100}%` }}>
                            {tick === 0 ? '0' : shortRupiah(tick)}
                        </span>
                    ))}
                </div>

                <div className="relative min-w-0 flex-1">
                    <div className="relative" style={{ height: CHART_HEIGHT }}>
                        {ticks.map((tick, index) => (
                            <div key={tick} aria-hidden className="absolute inset-x-0 border-t" style={{ top: `${(index / (ticks.length - 1)) * 100}%`, borderColor: 'var(--chart-grid)' }} />
                        ))}

                        <div className="absolute inset-0 flex items-end" role="list" aria-label="Setoran per bulan" onPointerLeave={() => setActive(null)}>
                            {months.map((month, index) => {
                                const me = month.by_person.me;
                                const partner = month.by_person.partner;
                                const total = me + partner;
                                const segments = [
                                    { key: 'partner' as const, value: partner },
                                    { key: 'me' as const, value: me },
                                ].filter((segment) => segment.value > 0);

                                return (
                                    <div key={month.month} role="listitem" className="flex h-full flex-1 justify-center">
                                        {/* Area sentuh selebar kolom, lebih besar dari batangnya. */}
                                        <button
                                            type="button"
                                            aria-label={`${monthLabel(month.month, 'long')}: aku ${formatRupiah(me)}, ${partnerName} ${formatRupiah(partner)}`}
                                            onPointerEnter={() => setActive(index)}
                                            onFocus={() => setActive(index)}
                                            onBlur={() => setActive(null)}
                                            onClick={() => setActive(index)}
                                            className={cn('flex h-full w-full flex-col items-center justify-end rounded-lg outline-offset-0', active === index && 'bg-surface-2')}
                                        >
                                            <span className="flex w-[min(24px,60%)] flex-col gap-[2px]" style={{ height: `${(total / max) * 100}%` }}>
                                                {segments.map((segment, segmentIndex) => (
                                                    <span
                                                        key={segment.key}
                                                        className={cn('block w-full', segmentIndex === 0 && 'rounded-t-[4px]')}
                                                        style={{ flexGrow: segment.value, minHeight: 2, background: segment.key === 'me' ? 'var(--series-me)' : 'var(--series-partner)' }}
                                                    />
                                                ))}
                                            </span>
                                        </button>
                                    </div>
                                );
                            })}
                        </div>

                        {current && active !== null ? (
                            <div
                                role="status"
                                className={cn(
                                    'pointer-events-none absolute top-0 z-10 w-max max-w-[14rem] rounded-xl bg-surface px-3 py-2 text-sm shadow-[0_4px_16px_rgb(28_25_23/0.18)] ring-1 ring-border',
                                    active < months.length / 2 ? '' : '-translate-x-full',
                                )}
                                style={{ left: `${((active + (active < months.length / 2 ? 0.75 : 0.25)) / months.length) * 100}%` }}
                            >
                                <p className="font-semibold">{monthLabel(current.month, 'long')}</p>
                                <p className="mt-1 flex items-center gap-1.5 tabular">
                                    <Swatch series="me" /> Aku <span className="ml-auto pl-3 font-semibold">{formatRupiah(current.by_person.me)}</span>
                                </p>
                                <p className="flex items-center gap-1.5 tabular">
                                    <Swatch series="partner" /> {partnerName} <span className="ml-auto pl-3 font-semibold">{formatRupiah(current.by_person.partner)}</span>
                                </p>
                                {current.withdrawals > 0 ? <p className="mt-1 text-muted tabular">Ditarik {formatRupiah(current.withdrawals)}</p> : null}
                            </div>
                        ) : null}
                    </div>

                    <div className="mt-1.5 flex" aria-hidden>
                        {months.map((month, index) => (
                            <span key={month.month} className={cn('flex-1 text-center text-[11px] text-muted', months.length > 8 && index % 2 === 1 && 'invisible')}>
                                {shortMonth(month.month)}
                            </span>
                        ))}
                    </div>
                </div>
            </div>

            <details className="mt-3 text-sm">
                <summary className="inline-flex min-h-11 cursor-pointer items-center font-semibold text-primary-strong">Lihat sebagai tabel</summary>
                <div className="overflow-x-auto">
                    <table className="w-full text-left tabular">
                        <caption className="sr-only">Setoran dan penarikan per bulan</caption>
                        <thead className="text-muted">
                            <tr>
                                <th scope="col" className="py-1.5 pr-2 font-medium">
                                    Bulan
                                </th>
                                <th scope="col" className="py-1.5 pr-2 text-right font-medium">
                                    Aku
                                </th>
                                <th scope="col" className="py-1.5 pr-2 text-right font-medium">
                                    {partnerName}
                                </th>
                                <th scope="col" className="py-1.5 text-right font-medium">
                                    Ditarik
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {months.map((month) => (
                                <tr key={month.month}>
                                    <th scope="row" className="py-1.5 pr-2 font-normal">
                                        {monthLabel(month.month)}
                                    </th>
                                    <td className="py-1.5 pr-2 text-right">{shortRupiah(month.by_person.me)}</td>
                                    <td className="py-1.5 pr-2 text-right">{shortRupiah(month.by_person.partner)}</td>
                                    <td className="py-1.5 text-right">{shortRupiah(month.withdrawals)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    );
}
