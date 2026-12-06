import { cn } from '@/lib/cn';

/** Ikon app (sama dengan public/icons/icon.svg). */
export function LogoMark({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 512 512" aria-hidden className={cn('size-12', className)}>
            <rect width="512" height="512" rx="120" fill="#D9776A" />
            <path
                d="M256 396c-6 0-150-82-150-184 0-52 38-90 86-90 28 0 50 14 64 36 14-22 36-36 64-36 48 0 86 38 86 90 0 102-144 184-150 184Z"
                fill="#FBF7F2"
            />
            <circle cx="206" cy="224" r="20" fill="#D9776A" />
            <circle cx="306" cy="224" r="20" fill="#D9776A" />
            <path d="M226 224h60" stroke="#D9776A" strokeWidth="10" strokeLinecap="round" strokeDasharray="2 16" />
        </svg>
    );
}

export function FullScreenLoader({ label = 'Memuat…' }: { label?: string }) {
    return (
        <div role="status" aria-live="polite" className="flex min-h-dvh flex-col items-center justify-center gap-4">
            <LogoMark className="size-16 animate-pulse" />
            <span className="sr-only">{label}</span>
        </div>
    );
}
