import { Heart } from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { useState } from 'react';
import { toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { haptic } from '@/lib/haptics';
import { useMissingYou } from './api';

/**
 * Tombol "Kangen" melayang di zona jempol. Satu ketukan = pasangan dapat
 * notifikasi (maks. 10x per jam, dibatasi server). Hati kecil "beterbangan" saat terkirim.
 */
export function MissingYouButton({ partnerName }: { partnerName: string }) {
    const send = useMissingYou();
    const [bursts, setBursts] = useState<number[]>([]);

    const onClick = () => {
        haptic([12, 40, 18]);
        send.mutate(undefined, {
            onSuccess: (result) => {
                const id = Date.now();
                setBursts((current) => [...current, id]);
                setTimeout(() => setBursts((current) => current.filter((item) => item !== id)), 1200);
                toast.success(
                    result.remaining_quota > 0
                        ? `Terkirim! ${partnerName} pasti senang 💗`
                        : `Terkirim! Itu yang terakhir untuk jam ini 💗`,
                );
            },
            onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal mengirim. Coba lagi.'),
        });
    };

    return (
        <div className="pointer-events-none fixed right-4 bottom-[calc(env(safe-area-inset-bottom)+5.25rem)] z-20 md:right-8 md:bottom-8">
            <div className="relative">
                <AnimatePresence>
                    {bursts.map((id) => (
                        <motion.span
                            key={id}
                            aria-hidden
                            className="absolute right-6 bottom-8 text-2xl"
                            initial={{ opacity: 1, y: 0, scale: 0.6 }}
                            animate={{ opacity: 0, y: -90, scale: 1.3 }}
                            exit={{ opacity: 0 }}
                            transition={{ duration: 1.1, ease: 'easeOut' }}
                        >
                            💗
                        </motion.span>
                    ))}
                </AnimatePresence>
                <motion.button
                    type="button"
                    onClick={onClick}
                    disabled={send.isPending}
                    whileTap={{ scale: 0.9 }}
                    animate={send.isPending ? { scale: [1, 1.08, 1] } : { scale: 1 }}
                    transition={send.isPending ? { repeat: Infinity, duration: 0.6 } : { duration: 0.15 }}
                    className="pointer-events-auto flex min-h-13 items-center gap-2 rounded-full bg-primary-strong px-5 font-semibold text-on-primary shadow-[0_8px_24px_rgb(173_79_69/0.35)] disabled:opacity-90"
                >
                    <Heart aria-hidden className="size-5 fill-current" />
                    Kangen
                </motion.button>
            </div>
        </div>
    );
}
