import { LoaderCircle } from 'lucide-react';
import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/cn';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger';
type Size = 'md' | 'lg' | 'icon';

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: Variant;
    size?: Size;
    loading?: boolean;
    block?: boolean;
    icon?: ReactNode;
}

const VARIANTS: Record<Variant, string> = {
    primary: 'bg-primary-strong text-on-primary hover:brightness-105 active:brightness-95',
    secondary: 'bg-primary-soft text-on-primary-soft hover:brightness-[1.02] active:brightness-95',
    ghost: 'bg-transparent text-text hover:bg-surface-2 active:bg-surface-2',
    danger: 'bg-transparent text-danger ring-1 ring-inset ring-border hover:bg-surface-2',
};

const SIZES: Record<Size, string> = {
    md: 'min-h-11 px-4 text-[15px]',
    lg: 'min-h-13 px-5 text-base',
    icon: 'size-11 p-0',
};

export function Button({
    variant = 'primary',
    size = 'md',
    loading = false,
    block = false,
    icon,
    className,
    children,
    disabled,
    type = 'button',
    ...props
}: ButtonProps) {
    return (
        <button
            type={type}
            disabled={disabled || loading}
            aria-busy={loading || undefined}
            className={cn(
                'inline-flex select-none items-center justify-center gap-2 rounded-[var(--radius-control)] font-semibold',
                'transition-[filter,transform,background-color] duration-150 ease-out active:scale-[0.98]',
                'disabled:cursor-not-allowed disabled:opacity-55 disabled:active:scale-100',
                VARIANTS[variant],
                SIZES[size],
                block && 'w-full',
                className,
            )}
            {...props}
        >
            {loading ? <LoaderCircle aria-hidden className="size-5 animate-spin" /> : icon}
            {children}
        </button>
    );
}
