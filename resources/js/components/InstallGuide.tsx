import { CircleCheck, Download, EllipsisVertical, Share, SquarePlus } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui';
import { detectPlatform, useInstall } from '@/lib/install';

/**
 * Panduan memasang PWA ke layar utama.
 * Android/Chrome memakai prompt bawaan; iOS hanya bisa lewat Safari → Share → Tambah ke Layar Utama.
 */
export function InstallGuide() {
    const { installed, promptEvent, install } = useInstall();
    const platform = detectPlatform(navigator.userAgent, navigator.maxTouchPoints ?? 0);

    if (installed) {
        return (
            <p className="flex items-center gap-2 text-[15px] text-text">
                <CircleCheck aria-hidden className="size-5 text-accent" />
                Our Plan sudah terpasang di perangkat ini.
            </p>
        );
    }

    if (promptEvent) {
        return (
            <div className="space-y-3">
                <p className="text-[15px] text-muted">Pasang supaya Our Plan terbuka seperti aplikasi biasa, langsung dari layar utama.</p>
                <Button block icon={<Download className="size-4" aria-hidden />} onClick={() => void install()}>
                    Pasang aplikasi
                </Button>
            </div>
        );
    }

    if (platform === 'ios-other-browser') {
        return <p className="text-[15px] text-muted">Di iPhone, buka halaman ini lewat <strong className="text-text">Safari</strong> dulu, lalu ikuti panduan pemasangan di sana.</p>;
    }

    if (platform === 'ios') {
        return (
            <Steps
                steps={[
                    <>
                        Ketuk tombol <strong>Bagikan</strong> <Share aria-label="Bagikan" className="inline size-4 align-[-2px]" /> di bawah layar Safari.
                    </>,
                    <>
                        Pilih <strong>Tambah ke Layar Utama</strong> <SquarePlus aria-label="Tambah" className="inline size-4 align-[-2px]" />.
                    </>,
                    <>
                        Ketuk <strong>Tambah</strong>, lalu buka Our Plan dari ikonnya di layar utama.
                    </>,
                ]}
            />
        );
    }

    return (
        <Steps
            steps={[
                <>
                    Buka menu browser <EllipsisVertical aria-label="menu" className="inline size-4 align-[-2px]" />.
                </>,
                <>
                    Pilih <strong>Instal aplikasi</strong> atau <strong>Tambahkan ke layar utama</strong>.
                </>,
                <>Buka Our Plan dari ikonnya.</>,
            ]}
        />
    );
}

function Steps({ steps }: { steps: ReactNode[] }) {
    return (
        <ol className="space-y-3">
            {steps.map((step, index) => (
                <li key={index} className="flex gap-3 text-[15px]">
                    <span aria-hidden className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary-soft text-sm font-semibold text-on-primary-soft">
                        {index + 1}
                    </span>
                    <span className="pt-0.5">{step}</span>
                </li>
            ))}
        </ol>
    );
}
