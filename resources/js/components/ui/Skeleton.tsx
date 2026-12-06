import { cn } from '@/lib/cn';

/** Placeholder saat memuat. Tersembunyi dari pembaca layar; bungkus dengan aria-busy di induknya. */
export function Skeleton({ className }: { className?: string }) {
    return (
        <span
            aria-hidden
            className={cn(
                'block rounded-xl bg-[linear-gradient(90deg,var(--surface-2)_25%,var(--border)_50%,var(--surface-2)_75%)] bg-[length:200%_100%]',
                'animate-[shimmer_1.6s_ease-in-out_infinite]',
                className,
            )}
        />
    );
}
