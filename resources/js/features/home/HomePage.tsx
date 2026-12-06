import { Sun, Moon, Sunrise, Sunset, Sprout } from 'lucide-react';
import { Link } from 'react-router';
import { Avatar, Card, EmptyState } from '@/components/ui';
import { formatDate, greetingFor, hourIn, type Greeting } from '@/lib/format';
import { useSession } from '@/lib/session';

const GREETING_ICON: Record<Greeting, typeof Sun> = { pagi: Sunrise, siang: Sun, sore: Sunset, malam: Moon };

/**
 * Beranda versi kerangka (Fase 2): sapaan + hari bersama.
 * Dual clock, countdown, mood, pertanyaan, dan momen menyusul di Fase 3 (GET /v1/home).
 */
export function HomePage() {
    const { user, couple } = useSession();

    if (!user || !couple) {
        return null;
    }

    const greeting = greetingFor(hourIn(user.timezone));
    const GreetingIcon = GREETING_ICON[greeting];
    const partner = couple.partner;

    return (
        <div className="space-y-4">
            <header className="pt-2">
                <p className="flex items-center gap-2 text-[15px] text-muted">
                    <GreetingIcon aria-hidden className="size-4 text-accent-2" />
                    Selamat {greeting}
                </p>
                <h1 className="mt-1 font-display text-[28px] leading-tight font-semibold">{user.name}</h1>
            </header>

            <Card className="flex items-center gap-4 p-5">
                <div className="flex -space-x-3">
                    <Avatar name={user.name} src={user.avatar_url} className="ring-2 ring-surface" />
                    {partner ? <Avatar name={partner.name} src={partner.avatar_url} className="ring-2 ring-surface" /> : null}
                </div>
                <div className="min-w-0">
                    {couple.days_together ? (
                        <>
                            <p className="font-display text-hero font-semibold text-primary tabular">{couple.days_together.toLocaleString('id-ID')}</p>
                            <p className="text-[15px] text-muted">hari bersama {partner ? partner.name : ''}</p>
                        </>
                    ) : (
                        <>
                            <p className="font-semibold">{couple.name ?? `Kamu & ${partner?.name ?? 'dia'}`}</p>
                            <Link to="/us" className="text-sm font-semibold text-primary-strong">
                                Isi tanggal jadian untuk menghitung hari bersama
                            </Link>
                        </>
                    )}
                </div>
            </Card>
            {couple.together_since ? <p className="px-1 text-sm text-muted">Sejak {formatDate(couple.together_since)}</p> : null}

            <Card>
                <EmptyState
                    icon={<Sprout />}
                    title="Beranda sedang bertumbuh"
                    description="Jam berdua, hitung mundur ketemu, mood, dan pertanyaan harian akan muncul di sini."
                    className="py-6"
                />
            </Card>
        </div>
    );
}
