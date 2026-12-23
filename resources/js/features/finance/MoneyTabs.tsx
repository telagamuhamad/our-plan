import { NavLink } from 'react-router';
import { cn } from '@/lib/cn';

const TABS = [
    { to: '/savings', label: 'Tabungan' },
    { to: '/finance', label: 'Harian' },
];

/** Pindah antara tabungan bersama dan keuangan harian masing-masing. */
export function MoneyTabs() {
    return (
        <nav aria-label="Bagian keuangan" className="mb-4 grid grid-cols-2 gap-1 rounded-full bg-surface-2 p-1">
            {TABS.map((tab) => (
                <NavLink
                    key={tab.to}
                    to={tab.to}
                    replace
                    className={({ isActive }) =>
                        cn(
                            'inline-flex min-h-10 items-center justify-center rounded-full text-sm font-semibold transition-colors',
                            isActive ? 'bg-surface text-text shadow-[0_1px_4px_rgb(28_25_23/0.12)]' : 'text-muted',
                        )
                    }
                >
                    {tab.label}
                </NavLink>
            ))}
        </nav>
    );
}
