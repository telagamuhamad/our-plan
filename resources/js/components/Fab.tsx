import { Plus } from 'lucide-react';
import { motion } from 'motion/react';
import { haptic } from '@/lib/haptics';

/** Tombol + melayang di zona jempol, di atas bottom nav. Halaman perlu pb-16 supaya kartu terakhir tidak tertutup. */
export function Fab({ label, onClick }: { label: string; onClick: () => void }) {
    return (
        <motion.button
            type="button"
            aria-label={label}
            whileTap={{ scale: 0.9 }}
            onClick={() => {
                haptic(10);
                onClick();
            }}
            className="fixed right-4 bottom-[calc(env(safe-area-inset-bottom)+5.5rem)] z-20 inline-flex size-14 items-center justify-center rounded-full bg-primary-strong text-on-primary shadow-[0_8px_24px_rgb(28_25_23/0.25)] md:right-[max(1.5rem,calc(50%-280px-4rem))] md:bottom-8"
        >
            <Plus aria-hidden className="size-7" />
        </motion.button>
    );
}
