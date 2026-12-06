import { CircleAlert, CircleCheck, Info, X } from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { create } from 'zustand';
import { cn } from '@/lib/cn';

type Variant = 'success' | 'error' | 'info';

export interface ToastItem {
    id: number;
    message: string;
    variant: Variant;
    action?: { label: string; onClick: () => void };
    /** ms; 0 = tetap tampil sampai ditutup. */
    duration: number;
}

interface ToastState {
    items: ToastItem[];
    push: (item: Omit<ToastItem, 'id'>) => number;
    dismiss: (id: number) => void;
}

let nextId = 1;

export const useToasts = create<ToastState>((set, get) => ({
    items: [],
    push: (item) => {
        const id = nextId++;
        // Maksimal 3 sekaligus; yang paling lama dibuang.
        set({ items: [...get().items, { ...item, id }].slice(-3) });

        if (item.duration > 0) {
            setTimeout(() => get().dismiss(id), item.duration);
        }

        return id;
    },
    dismiss: (id) => set({ items: get().items.filter((toast) => toast.id !== id) }),
}));

type Options = Partial<Pick<ToastItem, 'action' | 'duration'>>;

function show(variant: Variant, message: string, options: Options = {}): number {
    return useToasts.getState().push({ message, variant, duration: options.duration ?? 4000, action: options.action });
}

export const toast = {
    success: (message: string, options?: Options) => show('success', message, options),
    error: (message: string, options?: Options) => show('error', message, options),
    info: (message: string, options?: Options) => show('info', message, options),
    dismiss: (id: number) => useToasts.getState().dismiss(id),
};

const ICONS = { success: CircleCheck, error: CircleAlert, info: Info } as const;

/** Dipasang sekali di root. Posisi di atas bottom nav. */
export function Toaster() {
    const { items, dismiss } = useToasts();

    return (
        <div
            aria-live="polite"
            className="pointer-events-none fixed inset-x-0 bottom-[calc(env(safe-area-inset-bottom)+5rem)] z-[60] flex flex-col items-center gap-2 px-4 md:bottom-6"
        >
            <AnimatePresence initial={false}>
                {items.map((item) => {
                    const Icon = ICONS[item.variant];

                    return (
                        <motion.div
                            key={item.id}
                            layout
                            role={item.variant === 'error' ? 'alert' : 'status'}
                            initial={{ opacity: 0, y: 16, scale: 0.98 }}
                            animate={{ opacity: 1, y: 0, scale: 1 }}
                            exit={{ opacity: 0, y: 8, transition: { duration: 0.15 } }}
                            transition={{ duration: 0.2, ease: [0.22, 1, 0.36, 1] }}
                            className={cn(
                                'pointer-events-auto flex w-full max-w-[420px] items-center gap-3 rounded-2xl bg-text px-4 py-3 text-[15px] text-bg',
                                'shadow-[0_8px_24px_rgb(28_25_23/0.25)]',
                            )}
                        >
                            <Icon aria-hidden className="size-5 shrink-0" />
                            <p className="min-w-0 flex-1">{item.message}</p>
                            {item.action ? (
                                <button
                                    type="button"
                                    className="min-h-10 shrink-0 rounded-lg px-2 font-semibold underline underline-offset-4"
                                    onClick={() => {
                                        item.action?.onClick();
                                        dismiss(item.id);
                                    }}
                                >
                                    {item.action.label}
                                </button>
                            ) : null}
                            <button
                                type="button"
                                aria-label="Tutup notifikasi"
                                className="-mr-1 inline-flex size-9 shrink-0 items-center justify-center rounded-full opacity-70 hover:opacity-100"
                                onClick={() => dismiss(item.id)}
                            >
                                <X aria-hidden className="size-4" />
                            </button>
                        </motion.div>
                    );
                })}
            </AnimatePresence>
        </div>
    );
}
