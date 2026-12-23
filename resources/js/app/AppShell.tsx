import { CalendarHeart, House, Images, PiggyBank, Users, type LucideIcon } from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { NavLink, useLocation, useOutlet } from 'react-router';
import { LogoMark } from '@/components/Logo';
import { cn } from '@/lib/cn';
import { haptic } from '@/lib/haptics';

interface NavItem {
    to: string;
    label: string;
    icon: LucideIcon;
    /** Rute lain yang termasuk tab ini. */
    also?: string;
}

export const NAV_ITEMS: NavItem[] = [
    { to: '/', label: 'Beranda', icon: House },
    { to: '/moments', label: 'Momen', icon: Images },
    { to: '/plans', label: 'Rencana', icon: CalendarHeart },
    { to: '/savings', label: 'Tabungan', icon: PiggyBank, also: '/finance' },
    { to: '/us', label: 'Kita', icon: Users },
];

/** Kerangka app setelah login: konten di tengah (maks 560px), bottom nav di HP, side rail di layar lebar. */
export function AppShell() {
    return (
        <div className="min-h-dvh md:pl-24">
            <SideRail />
            <main id="main" className="mx-auto w-full max-w-[560px] px-4 pt-safe pb-[calc(env(safe-area-inset-bottom)+6.5rem)] sm:px-5 md:pt-8 md:pb-12">
                <AnimatedOutlet />
            </main>
            <BottomNav />
        </div>
    );
}

/** Transisi halus antar halaman (dimatikan otomatis bila prefers-reduced-motion). */
function AnimatedOutlet() {
    const location = useLocation();
    const outlet = useOutlet();

    return (
        <AnimatePresence mode="wait" initial={false}>
            <motion.div
                key={location.pathname}
                initial={{ opacity: 0, y: 8 }}
                animate={{ opacity: 1, y: 0 }}
                exit={{ opacity: 0, y: -4 }}
                transition={{ duration: 0.18, ease: [0.22, 1, 0.36, 1] }}
            >
                {outlet}
            </motion.div>
        </AnimatePresence>
    );
}

function BottomNav() {
    const { pathname } = useLocation();

    return (
        <nav
            aria-label="Navigasi utama"
            className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-[color-mix(in_srgb,var(--surface)_88%,transparent)] pb-safe backdrop-blur-xl md:hidden"
        >
            <ul className="mx-auto grid max-w-[560px] grid-cols-5">
                {NAV_ITEMS.map((item) => (
                    <li key={item.to}>
                        <NavLink
                            to={item.to}
                            end={item.to === '/'}
                            onClick={() => haptic(8)}
                            className={({ isActive }) =>
                                cn(
                                    'flex min-h-16 flex-col items-center justify-center gap-1 text-[11px] font-semibold transition-colors',
                                    isActive || pathname === item.also ? 'text-primary-strong' : 'text-muted',
                                )
                            }
                        >
                            {({ isActive }) => (
                                <>
                                    <span className={cn('flex h-8 w-14 items-center justify-center rounded-full transition-colors', (isActive || pathname === item.also) && 'bg-primary-soft')}>
                                        <item.icon aria-hidden className="size-[22px]" strokeWidth={isActive || pathname === item.also ? 2.4 : 2} />
                                    </span>
                                    {item.label}
                                </>
                            )}
                        </NavLink>
                    </li>
                ))}
            </ul>
        </nav>
    );
}

function SideRail() {
    const { pathname } = useLocation();

    return (
        <nav aria-label="Navigasi utama" className="fixed inset-y-0 left-0 z-30 hidden w-24 flex-col items-center gap-2 border-r border-border bg-surface py-6 md:flex">
            <LogoMark className="mb-6 size-11" />
            {NAV_ITEMS.map((item) => (
                <NavLink
                    key={item.to}
                    to={item.to}
                    end={item.to === '/'}
                    className={({ isActive }) =>
                        cn(
                            'flex w-20 flex-col items-center gap-1 rounded-2xl py-2.5 text-xs font-semibold transition-colors',
                            isActive || pathname === item.also ? 'bg-primary-soft text-on-primary-soft' : 'text-muted hover:bg-surface-2',
                        )
                    }
                >
                    <item.icon aria-hidden className="size-6" />
                    {item.label}
                </NavLink>
            ))}
        </nav>
    );
}

export function PageHeader({ title, subtitle, action }: { title: string; subtitle?: string; action?: React.ReactNode }) {
    return (
        <header className="mb-5 flex items-end justify-between gap-3 pt-2">
            <div className="min-w-0">
                <h1 className="font-display text-[28px] leading-tight font-semibold text-text">{title}</h1>
                {subtitle ? <p className="mt-1 text-[15px] text-muted">{subtitle}</p> : null}
            </div>
            {action}
        </header>
    );
}
