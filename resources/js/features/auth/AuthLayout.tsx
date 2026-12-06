import type { ReactNode } from 'react';
import { Outlet } from 'react-router';
import { LogoMark } from '@/components/Logo';

/** Tata letak layar sebelum masuk app: logo, judul hangat, lalu kartu form. */
export function AuthLayout() {
    return (
        <main className="mx-auto flex min-h-dvh w-full max-w-[440px] flex-col px-5 pt-[max(env(safe-area-inset-top),2.5rem)] pb-[max(env(safe-area-inset-bottom),1.5rem)]">
            <div className="mb-8 flex items-center gap-3">
                <LogoMark className="size-11" />
                <span className="font-display text-xl font-semibold">Our Plan</span>
            </div>
            <Outlet />
        </main>
    );
}

export function AuthHeading({ title, subtitle }: { title: string; subtitle?: ReactNode }) {
    return (
        <div className="mb-6">
            <h1 className="font-display text-[28px] leading-tight font-semibold">{title}</h1>
            {subtitle ? <p className="mt-2 text-[15px] text-muted">{subtitle}</p> : null}
        </div>
    );
}
