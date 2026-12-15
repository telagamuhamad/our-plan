import type { ReactNode } from 'react';
import { Button, Sheet } from '@/components/ui';

/** Konfirmasi aksi penting yang tidak bisa dibatalkan (hapus, keluar). */
export function ConfirmSheet({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel = 'Hapus',
    loading,
    onConfirm,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: ReactNode;
    confirmLabel?: string;
    loading?: boolean;
    onConfirm: () => void;
}) {
    return (
        <Sheet
            open={open}
            onOpenChange={onOpenChange}
            title={title}
            description={description}
            footer={
                <div className="flex gap-2">
                    <Button variant="secondary" block onClick={() => onOpenChange(false)}>
                        Batal
                    </Button>
                    <Button variant="danger" block loading={loading} onClick={onConfirm}>
                        {confirmLabel}
                    </Button>
                </div>
            }
        >
            <span />
        </Sheet>
    );
}
