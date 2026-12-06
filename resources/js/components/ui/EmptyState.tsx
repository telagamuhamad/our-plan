import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

export interface EmptyStateProps {
    icon: ReactNode;
    title: string;
    description?: ReactNode;
    action?: ReactNode;
    className?: string;
}

export function EmptyState({ icon, title, description, action, className }: EmptyStateProps) {
    return (
        <div className={cn('flex flex-col items-center px-6 py-10 text-center', className)}>
            <div aria-hidden className="mb-4 flex size-16 items-center justify-center rounded-full bg-primary-soft text-3xl text-primary">
                {icon}
            </div>
            <h2 className="font-display text-xl font-semibold text-text">{title}</h2>
            {description ? <p className="mt-2 max-w-72 text-[15px] text-muted">{description}</p> : null}
            {action ? <div className="mt-5">{action}</div> : null}
        </div>
    );
}
