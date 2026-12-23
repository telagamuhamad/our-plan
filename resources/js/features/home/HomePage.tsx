import { Bell, CloudOff, Moon, Sun, Sunrise, Sunset } from 'lucide-react';
import { Link } from 'react-router';
import { Button, Card, EmptyState, Skeleton } from '@/components/ui';
import { PushPrompt } from '@/components/PushSettings';
import { ApiError } from '@/lib/api';
import { formatDate, greetingFor, hourIn, type Greeting } from '@/lib/format';
import { useSession } from '@/lib/session';
import type { HomeData } from '@/lib/types';
import { useNow } from '@/lib/useNow';
import { useHome } from './api';
import { DualClock } from './DualClock';
import { SpecialDateCard } from '@/features/ldr/SpecialDateCard';
import { FinanceLinkCard, LatestMoments, MeetingCard, SavingsCard } from './HomeCards';
import { MissingYouButton } from './MissingYouButton';
import { MoodCard } from './MoodCard';
import { QuestionCard } from './QuestionCard';

const GREETING_ICON: Record<Greeting, typeof Sun> = { pagi: Sunrise, siang: Sun, sore: Sunset, malam: Moon };

/**
 * Beranda (REVAMP_PLAN 5.5): semua dari satu request GET /v1/home.
 * Urutan: sapaan → hari bersama → jam berdua + status → ketemuan → mood → pertanyaan → momen → tabungan.
 */
export function HomePage() {
    const home = useHome();

    if (home.isPending) {
        return <HomeSkeleton />;
    }

    if (home.isError) {
        const offline = home.error instanceof ApiError && home.error.status === 0;

        return (
            <EmptyState
                icon={<CloudOff />}
                title={offline ? 'Sedang offline' : 'Beranda gagal dimuat'}
                description={offline ? 'Sambungkan ke internet, lalu coba lagi.' : 'Coba lagi sebentar lagi.'}
                action={<Button onClick={() => void home.refetch()}>Coba lagi</Button>}
                className="pt-24"
            />
        );
    }

    return <HomeContent data={home.data} />;
}

function HomeContent({ data }: { data: HomeData }) {
    const partner = data.partner;

    return (
        <>
            {/* pb-16: kartu terakhir bisa digeser ke atas tombol Kangen. */}
            <div className="space-y-4 pb-16">
                <Header data={data} />
                <TogetherCard data={data} />
                {partner ? <DualClock me={data.me} partner={partner} myStatus={data.my_status} partnerStatus={data.partner_status} /> : null}
                <PushPrompt />
                <MeetingCard meeting={data.next_meeting} />
                {data.upcoming_special_date ? <SpecialDateCard date={data.upcoming_special_date} /> : null}
                {partner ? <MoodCard me={data.me} partner={partner} /> : null}
                <QuestionCard question={data.question_today} partnerName={partner?.user.name ?? 'Pasanganmu'} />
                <LatestMoments moments={data.latest_moments} />
                <SavingsCard savings={data.savings} />
                <FinanceLinkCard />
            </div>
            {partner ? <MissingYouButton partnerName={partner.user.name} /> : null}
        </>
    );
}

function Header({ data }: { data: HomeData }) {
    const { user } = useSession();
    const now = useNow();
    const zone = user?.timezone ?? data.me.user.timezone;
    const greeting = greetingFor(hourIn(zone, now));
    const GreetingIcon = GREETING_ICON[greeting];
    const unread = data.unread_notifications;

    return (
        <header className="flex items-start justify-between gap-3 pt-2">
            <div className="min-w-0">
                <p className="flex items-center gap-2 text-[15px] text-muted">
                    <GreetingIcon aria-hidden className="size-4 text-accent-2" />
                    Selamat {greeting}
                </p>
                <h1 className="mt-1 truncate font-display text-[28px] leading-tight font-semibold">{data.me.user.name}</h1>
            </div>
            <Link
                to="/notifications"
                className="relative inline-flex size-11 shrink-0 items-center justify-center rounded-full text-text hover:bg-surface-2"
                aria-label={unread > 0 ? `Notifikasi, ${unread} belum dibaca` : 'Notifikasi'}
            >
                <Bell aria-hidden className="size-6" />
                {unread > 0 ? (
                    <span className="absolute top-1 right-1 flex min-w-5 items-center justify-center rounded-full bg-primary-strong px-1 text-[11px] leading-5 font-bold text-on-primary tabular">
                        {unread > 99 ? '99+' : unread}
                    </span>
                ) : null}
            </Link>
        </header>
    );
}

function TogetherCard({ data }: { data: HomeData }) {
    const { couple } = data;

    if (!couple.days_together || !couple.together_since) {
        return (
            <Card className="p-4">
                <p className="font-semibold">{couple.name ?? `Kamu & ${data.partner?.user.name ?? 'dia'}`}</p>
                <Link to="/us" className="text-sm font-semibold text-primary-strong">
                    Isi tanggal jadian untuk menghitung hari bersama
                </Link>
            </Card>
        );
    }

    return (
        <p className="px-1 text-[15px] text-muted">
            <span className="font-display text-2xl font-semibold text-primary-strong tabular">{couple.days_together.toLocaleString('id-ID')}</span> hari bersama ·
            sejak {formatDate(couple.together_since)}
        </p>
    );
}

function HomeSkeleton() {
    return (
        <div className="space-y-4 pt-2" aria-busy="true" aria-label="Memuat beranda">
            <Skeleton className="h-5 w-32" />
            <Skeleton className="h-8 w-48" />
            <Skeleton className="h-40 w-full rounded-[var(--radius-card)]" />
            <Skeleton className="h-24 w-full rounded-[var(--radius-card)]" />
            <Skeleton className="h-36 w-full rounded-[var(--radius-card)]" />
        </div>
    );
}
