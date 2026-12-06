import type { ButtonHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';

export interface ChipProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    selected?: boolean;
}

/** Pil pilihan (filter, mood, kategori). Bila `selected` diisi, berperan sebagai toggle. */
export function Chip({ selected, className, type = 'button', ...props }: ChipProps) {
    return (
        <button
            type={type}
            aria-pressed={selected}
            className={cn(
                'inline-flex min-h-10 items-center gap-1.5 rounded-full px-4 text-sm font-medium transition-colors',
                selected ? 'bg-primary-soft text-on-primary-soft ring-1 ring-inset ring-primary' : 'bg-surface-2 text-text',
                className,
            )}
            {...props}
        />
    );
}
