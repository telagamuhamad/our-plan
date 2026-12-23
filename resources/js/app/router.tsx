import { CircleAlert, Compass } from 'lucide-react';
import { Link, Outlet, ScrollRestoration, createBrowserRouter, isRouteErrorResponse, useRouteError, type RouteObject } from 'react-router';
import { FullScreenLoader } from '@/components/Logo';
import { Button, EmptyState, Toaster } from '@/components/ui';
import { UpdatePrompt } from '@/components/UpdatePrompt';
import { AuthLayout } from '@/features/auth/AuthLayout';
import { HomePage } from '@/features/home/HomePage';
import { AppShell } from './AppShell';
import { StageGate } from './guards';

/** Basis URL PWA selama versi Blade lama masih ada di "/". */
export const BASENAME = '/app';

function Root() {
    return (
        <>
            <Outlet />
            <Toaster />
            <UpdatePrompt />
            <ScrollRestoration />
        </>
    );
}

function RouteError() {
    const error = useRouteError();
    const notFound = isRouteErrorResponse(error) && error.status === 404;

    return (
        <div className="flex min-h-dvh items-center justify-center">
            <EmptyState
                icon={<CircleAlert />}
                title={notFound ? 'Halaman tidak ditemukan' : 'Ada yang tidak beres'}
                description={notFound ? undefined : 'Coba muat ulang. Kalau masih terjadi, kabari kami.'}
                action={<Button onClick={() => window.location.assign(BASENAME)}>Kembali ke beranda</Button>}
            />
        </div>
    );
}

function NotFound() {
    return (
        <div className="flex min-h-dvh items-center justify-center">
            <EmptyState
                icon={<Compass />}
                title="Halaman tidak ditemukan"
                action={
                    <Link to="/" className="font-semibold text-primary-strong">
                        Kembali ke beranda
                    </Link>
                }
            />
        </div>
    );
}

/*
 * Beranda & kerangka app dimuat langsung (halaman yang paling sering dibuka).
 * Layar lain dimuat saat dibutuhkan, supaya form (zod, react-hook-form) dan
 * layar sekali-pakai (pairing, onboarding) tidak memperlambat pembukaan app.
 */
export const routes: RouteObject[] = [
    {
        element: <Root />,
        errorElement: <RouteError />,
        hydrateFallbackElement: <FullScreenLoader />,
        children: [
            {
                element: <StageGate allow={['guest']} />,
                children: [
                    {
                        element: <AuthLayout />,
                        children: [
                            { path: 'login', lazy: async () => ({ Component: (await import('@/features/auth/LoginPage')).LoginPage }) },
                            { path: 'register', lazy: async () => ({ Component: (await import('@/features/auth/RegisterPage')).RegisterPage }) },
                            { path: 'forgot-password', lazy: async () => ({ Component: (await import('@/features/auth/PasswordPages')).ForgotPasswordPage }) },
                        ],
                    },
                ],
            },
            // Link reset dari email: boleh dibuka dalam keadaan login maupun tidak.
            {
                element: <AuthLayout />,
                children: [{ path: 'reset-password', lazy: async () => ({ Component: (await import('@/features/auth/PasswordPages')).ResetPasswordPage }) }],
            },
            {
                element: <StageGate allow={['pairing']} />,
                children: [{ path: 'pairing', lazy: async () => ({ Component: (await import('@/features/pairing/PairingPage')).PairingPage }) }],
            },
            {
                element: <StageGate allow={['onboarding', 'app']} />,
                children: [{ path: 'onboarding', lazy: async () => ({ Component: (await import('@/features/onboarding/OnboardingPage')).OnboardingPage }) }],
            },
            {
                element: <StageGate allow={['app']} />,
                children: [
                    {
                        element: <AppShell />,
                        children: [
                            { index: true, element: <HomePage /> },
                            { path: 'moments', lazy: async () => ({ Component: (await import('@/features/moments/MomentsPage')).MomentsPage }) },
                            { path: 'moments/:id', lazy: async () => ({ Component: (await import('@/features/moments/MomentDetailPage')).MomentDetailPage }) },
                            { path: 'notifications', lazy: async () => ({ Component: (await import('@/features/notifications/NotificationsPage')).NotificationsPage }) },
                            { path: 'gallery', lazy: async () => ({ Component: (await import('@/features/plans/GalleryPage')).GalleryPage }) },
                            { path: 'plans', lazy: async () => ({ Component: (await import('@/features/plans/PlansPage')).PlansPage }) },
                            { path: 'plans/meetings/:id', lazy: async () => ({ Component: (await import('@/features/plans/MeetingDetailPage')).MeetingDetailPage }) },
                            { path: 'plans/trips/:id', lazy: async () => ({ Component: (await import('@/features/plans/TripDetailPage')).TripDetailPage }) },
                            { path: 'plans/goals/:id', lazy: async () => ({ Component: (await import('@/features/plans/GoalDetailPage')).GoalDetailPage }) },
                            { path: 'savings', lazy: async () => ({ Component: (await import('@/features/savings/SavingsPage')).SavingsPage }) },
                            { path: 'savings/:id', lazy: async () => ({ Component: (await import('@/features/savings/SavingDetailPage')).SavingDetailPage }) },
                            { path: 'finance', lazy: async () => ({ Component: (await import('@/features/finance/FinancePage')).FinancePage }) },
                            { path: 'us/dates', lazy: async () => ({ Component: (await import('@/features/ldr/SpecialDatesPage')).SpecialDatesPage }) },
                            { path: 'letters', lazy: async () => ({ Component: (await import('@/features/ldr/LettersPage')).LettersPage }) },
                            { path: 'letters/:id', lazy: async () => ({ Component: (await import('@/features/ldr/LettersPage')).LetterDetailPage }) },
                            { path: 'us', lazy: async () => ({ Component: (await import('@/features/us/UsPage')).UsPage }) },
                        ],
                    },
                ],
            },
            { path: '*', element: <NotFound /> },
        ],
    },
];

export function createAppRouter() {
    return createBrowserRouter(routes, { basename: BASENAME });
}
