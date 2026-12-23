import { ChevronRight, Images, Luggage, Mic, PiggyBank, Wallet } from 'lucide-react';
import { Link } from 'react-router';
import { Avatar, Card } from '@/components/ui';
import { formatDate, formatRupiah, timeAgo } from '@/lib/format';
import type { HomeData, Meeting, Moment } from '@/lib/types';

/** Hitung mundur ketemuan berikutnya (warna madu). */
export function MeetingCard({ meeting }: { meeting: Meeting | null }) {
    if (!meeting || meeting.status === 'unscheduled') {
        return (
            <Card className="flex items-center gap-3 p-4">
                <Luggage aria-hidden className="size-6 shrink-0 text-accent-2" />
                <p className="min-w-0 flex-1 text-[15px] text-muted">Belum ada rencana ketemu. Yuk, tentukan tanggalnya.</p>
            </Card>
        );
    }

    const ongoing = meeting.status === 'ongoing';

    return (
        <Card className="overflow-hidden p-0">
            <div className="flex items-center gap-4 bg-[color-mix(in_srgb,var(--accent-2)_18%,transparent)] p-4">
                <div className="text-center">
                    {ongoing ? (
                        <p className="text-3xl" aria-hidden>
                            💞
                        </p>
                    ) : (
                        <>
                            <p className="font-display text-hero font-semibold tabular">{meeting.days_until}</p>
                            <p className="text-xs font-semibold text-muted">hari lagi</p>
                        </>
                    )}
                </div>
                <div className="min-w-0 flex-1">
                    <p className="font-semibold">{ongoing ? 'Sedang bersama, nikmati ya!' : meeting.days_until === 1 ? 'Besok ketemu! 🧳' : 'Menuju ketemu 🧳'}</p>
                    <p className="truncate text-[15px] text-muted">
                        {[meeting.location, meeting.start_date ? formatDate(meeting.start_date) : null].filter(Boolean).join(' · ')}
                    </p>
                    {!ongoing ? (
                        <p className="mt-1 text-sm text-muted">
                            {meeting.checklist_ready} dari {meeting.checklist_total} persiapan siap
                        </p>
                    ) : null}
                </div>
            </div>
        </Card>
    );
}

/** Tiga momen terbaru, digeser horizontal. */
export function LatestMoments({ moments }: { moments: Moment[] }) {
    return (
        <section aria-labelledby="latest-moments">
            <div className="mb-2 flex items-center justify-between px-1">
                <h2 id="latest-moments" className="text-sm font-semibold text-muted">
                    Momen terbaru
                </h2>
                <Link to="/moments" className="flex min-h-9 items-center text-sm font-semibold text-primary-strong">
                    Semua <ChevronRight aria-hidden className="size-4" />
                </Link>
            </div>

            {moments.length === 0 ? (
                <Link to="/moments?compose=1" className="block">
                    <Card className="flex items-center gap-3 p-4">
                        <Images aria-hidden className="size-6 shrink-0 text-primary" />
                        <p className="text-[15px] text-muted">Belum ada momen. Kirim satu foto kecil, dia pasti senang.</p>
                    </Card>
                </Link>
            ) : (
                <ul className="-mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-1 sm:-mx-5 sm:px-5 [scrollbar-width:none]">
                    {moments.map((moment) => (
                        <li key={moment.id} className="w-[42%] max-w-48 shrink-0 snap-start">
                            <Link to={`/moments/${moment.id}`} className="block">
                                <MomentThumb moment={moment} />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function MomentThumb({ moment }: { moment: Moment }) {
    return (
        <Card className="relative aspect-[4/5] overflow-hidden p-0">
            {moment.type === 'photo' && moment.media ? (
                <img src={moment.media.thumb_url ?? moment.media.url} alt={moment.content ?? `Foto dari ${moment.author.name}`} loading="lazy" className="size-full object-cover" />
            ) : (
                <div className="flex size-full items-center justify-center bg-primary-soft p-3 text-on-primary-soft">
                    {moment.type === 'voice' ? (
                        <Mic aria-label="Pesan suara" className="size-8" />
                    ) : (
                        <p className="line-clamp-6 text-center text-sm font-medium">{moment.content}</p>
                    )}
                </div>
            )}
            <div className="absolute inset-x-0 bottom-0 flex items-center gap-1.5 bg-gradient-to-t from-[rgb(28_25_23/0.6)] to-transparent p-2 pt-6 text-xs font-semibold text-white">
                <Avatar name={moment.author.name} src={moment.author.avatar_url} size="sm" />
                <span className="truncate">{timeAgo(moment.posted_at)}</span>
            </div>
        </Card>
    );
}

/** Jalan pintas ke pencatatan keuangan harian. */
export function FinanceLinkCard() {
    return (
        <Link to="/finance" className="block">
            <Card className="flex items-center gap-3 p-4">
                <Wallet aria-hidden className="size-6 shrink-0 text-accent-2" />
                <span className="min-w-0 flex-1">
                    <span className="block font-semibold">Keuangan harian</span>
                    <span className="block text-sm text-muted">Catat uang masuk dan keluar hari ini</span>
                </span>
                <ChevronRight aria-hidden className="size-5 shrink-0 text-muted" />
            </Card>
        </Link>
    );
}

/** Ringkasan tabungan: target yang paling dekat selesai. */
export function SavingsCard({ savings }: { savings: HomeData['savings'] }) {
    const top = savings.highlights[0];

    if (!top && savings.total_saved === 0) {
        return null;
    }

    return (
        <Link to="/savings" className="block">
            <Card className="p-4">
                <div className="flex items-center gap-3">
                    <PiggyBank aria-hidden className="size-6 shrink-0 text-accent" />
                    <div className="min-w-0 flex-1">
                        <p className="truncate font-semibold">{top ? top.name : 'Tabungan berdua'}</p>
                        <p className="text-sm text-muted tabular">
                            {top ? `${formatRupiah(top.current_amount)} dari ${formatRupiah(top.target_amount)}` : formatRupiah(savings.total_saved)}
                        </p>
                    </div>
                    {top ? <p className="font-display text-xl font-semibold tabular">{Math.floor(top.progress)}%</p> : null}
                </div>
                {top ? (
                    <div className="mt-3 h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow={Math.floor(top.progress)} aria-valuemin={0} aria-valuemax={100} aria-label={`Progres ${top.name}`}>
                        <div className="h-full rounded-full bg-accent" style={{ width: `${Math.min(100, top.progress)}%` }} />
                    </div>
                ) : null}
            </Card>
        </Link>
    );
}
