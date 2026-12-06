import * as Dialog from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { AnimatePresence, motion, useDragControls } from 'motion/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

export interface SheetProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: ReactNode;
    children: ReactNode;
    footer?: ReactNode;
    className?: string;
}

/**
 * Bottom sheet untuk form dan detail. Tutup dengan tombol ×, ketuk latar,
 * tombol Escape, atau geser ke bawah dari bagian atas sheet.
 */
export function Sheet({ open, onOpenChange, title, description, children, footer, className }: SheetProps) {
    const drag = useDragControls();

    return (
        <Dialog.Root open={open} onOpenChange={onOpenChange}>
            <AnimatePresence>
                {open ? (
                    <Dialog.Portal forceMount>
                        <Dialog.Overlay asChild forceMount>
                            <motion.div
                                className="fixed inset-0 z-40 bg-[rgb(28_25_23/0.4)]"
                                initial={{ opacity: 0 }}
                                animate={{ opacity: 1 }}
                                exit={{ opacity: 0 }}
                                transition={{ duration: 0.2 }}
                            />
                        </Dialog.Overlay>
                        {/* Tanpa deskripsi: aria-describedby={undefined} memberi tahu Radix bahwa itu disengaja. */}
                        <Dialog.Content asChild forceMount {...(description ? {} : { 'aria-describedby': undefined })}>
                            <motion.div
                                className={cn(
                                    'fixed inset-x-0 bottom-0 z-50 mx-auto flex max-h-[92dvh] w-full max-w-[560px] flex-col',
                                    'rounded-t-[24px] bg-surface text-text shadow-[0_-8px_32px_rgb(28_25_23/0.18)] outline-none',
                                    className,
                                )}
                                initial={{ y: '100%' }}
                                animate={{ y: 0 }}
                                exit={{ y: '100%' }}
                                transition={{ type: 'tween', ease: [0.22, 1, 0.36, 1], duration: 0.25 }}
                                drag="y"
                                dragControls={drag}
                                dragListener={false}
                                dragConstraints={{ top: 0, bottom: 0 }}
                                dragElastic={{ top: 0, bottom: 0.7 }}
                                onDragEnd={(_, info) => {
                                    if (info.offset.y > 110 || info.velocity.y > 600) {
                                        onOpenChange(false);
                                    }
                                }}
                            >
                                <div className="cursor-grab touch-none px-5 pt-2.5 pb-2" onPointerDown={(event) => drag.start(event)}>
                                    <div aria-hidden className="mx-auto mb-3 h-1.5 w-10 rounded-full bg-border" />
                                    <div className="flex items-start gap-3">
                                        <div className="min-w-0 flex-1">
                                            <Dialog.Title className="font-display text-xl font-semibold">{title}</Dialog.Title>
                                            {description ? (
                                                <Dialog.Description className="mt-1 text-[15px] text-muted">{description}</Dialog.Description>
                                            ) : null}
                                        </div>
                                        <Dialog.Close
                                            className="-mr-2 inline-flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-surface-2"
                                            aria-label="Tutup"
                                        >
                                            <X className="size-5" aria-hidden />
                                        </Dialog.Close>
                                    </div>
                                </div>
                                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-4">{children}</div>
                                {footer ? <div className="border-t border-border px-5 pt-3 pb-[max(env(safe-area-inset-bottom),1rem)]">{footer}</div> : <div className="pb-safe" />}
                            </motion.div>
                        </Dialog.Content>
                    </Dialog.Portal>
                ) : null}
            </AnimatePresence>
        </Dialog.Root>
    );
}
