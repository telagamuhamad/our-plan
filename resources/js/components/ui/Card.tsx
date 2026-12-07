import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/cn';

/** Padding bawaan p-4; className dengan p-* sendiri (mis. p-0) menggantikannya (cn tidak menggabungkan kelas Tailwind). */
export function Card({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
    const ownPadding = /(^|\s)p-/.test(className ?? '');

    return <div className={cn('card-ring rounded-[var(--radius-card)] bg-surface', !ownPadding && 'p-4', className)} {...props} />;
}

export function CardTitle({ className, ...props }: HTMLAttributes<HTMLHeadingElement>) {
    return <h2 className={cn('text-[15px] font-semibold text-text', className)} {...props} />;
}
