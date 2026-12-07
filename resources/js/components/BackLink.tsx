import { ArrowLeft } from 'lucide-react';
import { Link, useNavigate } from 'react-router';

/**
 * Tombol kembali: pakai riwayat bila ada (posisi scroll terjaga), atau ke `to` bila
 * halaman dibuka langsung (mis. dari notifikasi), supaya tidak keluar dari app.
 */
export function BackLink({ to, label }: { to: string; label: string }) {
    const navigate = useNavigate();
    const hasHistory = typeof window !== 'undefined' && (window.history.state?.idx ?? 0) > 0;

    return (
        <Link
            to={to}
            onClick={(event) => {
                if (hasHistory) {
                    event.preventDefault();
                    void navigate(-1);
                }
            }}
            className="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-full px-2 font-semibold text-muted hover:bg-surface-2"
        >
            <ArrowLeft aria-hidden className="size-5" /> {label}
        </Link>
    );
}
