import { useState } from 'react';
import { cn } from '@/lib/cn';
import { initials } from '@/lib/format';

const SIZES = { sm: 'size-8 text-xs', md: 'size-11 text-sm', lg: 'size-16 text-lg' } as const;

export interface AvatarProps {
    name: string;
    src?: string | null;
    size?: keyof typeof SIZES;
    className?: string;
}

/** Foto profil, atau inisial bila tidak ada / gagal dimuat. */
export function Avatar({ name, src, size = 'md', className }: AvatarProps) {
    const [failed, setFailed] = useState(false);
    const showImage = Boolean(src) && !failed;

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-primary-soft font-semibold text-on-primary-soft',
                SIZES[size],
                className,
            )}
        >
            {showImage ? (
                <img src={src!} alt={name} className="size-full object-cover" onError={() => setFailed(true)} />
            ) : (
                <span aria-label={name} role="img">
                    {initials(name)}
                </span>
            )}
        </span>
    );
}
