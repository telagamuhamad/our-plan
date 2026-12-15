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
    // Disimpan per URL: foto baru (mis. setelah ganti foto profil) dicoba lagi walau yang lama gagal.
    const [failedSrc, setFailedSrc] = useState<string | null>(null);
    const showImage = Boolean(src) && failedSrc !== src;

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-primary-soft font-semibold text-on-primary-soft',
                SIZES[size],
                className,
            )}
        >
            {showImage ? (
                <img src={src!} alt={name} className="size-full object-cover" onError={() => setFailedSrc(src ?? null)} />
            ) : (
                <span aria-label={name} role="img">
                    {initials(name)}
                </span>
            )}
        </span>
    );
}
