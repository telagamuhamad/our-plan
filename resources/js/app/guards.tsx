import { CloudOff } from 'lucide-react';
import { Navigate, Outlet, useLocation, useSearchParams } from 'react-router';
import { FullScreenLoader } from '@/components/Logo';
import { Button, EmptyState } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { useSession, wasLoggedOutOnPurpose } from '@/lib/session';
import { STAGE_HOME, safeNext, type Stage } from '@/lib/stage';

/**
 * Hanya menampilkan rute anak bila tahap user termasuk `allow`;
 * selain itu diarahkan ke halaman tahapnya (login, pairing, onboarding, beranda).
 */
export function StageGate({ allow }: { allow: Stage[] }) {
    const session = useSession();
    const location = useLocation();
    const [params] = useSearchParams();

    if (session.error && !session.user) {
        return <ConnectionError error={session.error} onRetry={() => void session.refetch()} />;
    }

    if (session.stage === null) {
        return <FullScreenLoader />;
    }

    if (allow.includes(session.stage)) {
        return <Outlet />;
    }

    if (session.stage === 'guest') {
        // Simpan tujuan supaya setelah login kembali ke halaman ini (kecuali habis menekan Keluar).
        const next = location.pathname + location.search;
        const query = next !== '/' && !wasLoggedOutOnPurpose() ? `?next=${encodeURIComponent(next)}` : '';

        return <Navigate to={`/login${query}`} replace />;
    }

    const target = session.stage === 'app' ? (safeNext(params.get('next')) ?? STAGE_HOME.app) : STAGE_HOME[session.stage];

    return <Navigate to={target} replace />;
}

function ConnectionError({ error, onRetry }: { error: Error; onRetry: () => void }) {
    const offline = error instanceof ApiError && error.status === 0;

    return (
        <div className="flex min-h-dvh items-center justify-center">
            <EmptyState
                icon={<CloudOff />}
                title={offline ? 'Sedang offline' : 'Gagal memuat'}
                description={offline ? 'Sambungkan ke internet dulu, lalu coba lagi.' : 'Server sedang bermasalah. Coba lagi sebentar lagi.'}
                action={<Button onClick={onRetry}>Coba lagi</Button>}
            />
        </div>
    );
}
