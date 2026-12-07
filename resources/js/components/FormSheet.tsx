import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Button, Sheet, TextField } from '@/components/ui';

/** Kerangka form di dalam sheet: tombol simpan di footer, submit lewat Enter juga jalan. */
export function FormSheet({
    open,
    onOpenChange,
    title,
    description,
    submitLabel,
    loading,
    onSubmit,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    submitLabel: string;
    loading: boolean;
    onSubmit: () => void;
    children: ReactNode;
}) {
    const formId = `form-${title.replace(/\W+/g, '-').toLowerCase()}`;

    return (
        <Sheet
            open={open}
            onOpenChange={onOpenChange}
            title={title}
            description={description}
            footer={
                <Button type="submit" form={formId} block loading={loading}>
                    {submitLabel}
                </Button>
            }
        >
            <form
                id={formId}
                className="space-y-4 pb-2"
                noValidate
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    onSubmit();
                }}
            >
                {children}
            </form>
        </Sheet>
    );
}

/** Reset isi form setiap kali sheet dibuka. */
export function useResetOnOpen(open: boolean, reset: () => void) {
    useEffect(() => {
        if (open) reset();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);
}

/** "1500000" → "1.500.000" (hanya digit yang disimpan). */
function groupDigits(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/** Input rupiah: keyboard angka, titik ribuan otomatis. Nilai yang dikembalikan berupa angka (atau null bila kosong). */
export function MoneyField({
    label,
    value,
    onChange,
    error,
    hint,
    autoFocus,
}: {
    label: string;
    value: number | null;
    onChange: (value: number | null) => void;
    error?: string;
    hint?: ReactNode;
    autoFocus?: boolean;
}) {
    const [text, setText] = useState(value ? groupDigits(String(value)) : '');

    useEffect(() => {
        const current = Number(text.replace(/\D/g, '')) || null;
        if (current !== value) setText(value ? groupDigits(String(value)) : '');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [value]);

    return (
        <TextField
            label={label}
            hint={hint}
            error={error}
            inputMode="numeric"
            autoComplete="off"
            placeholder="0"
            autoFocus={autoFocus}
            value={text ? `Rp ${text}` : ''}
            onChange={(event) => {
                const digits = event.target.value.replace(/\D/g, '').replace(/^0+/, '').slice(0, 12);
                setText(groupDigits(digits));
                onChange(digits ? Number(digits) : null);
            }}
        />
    );
}
