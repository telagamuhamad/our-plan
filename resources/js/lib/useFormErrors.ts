import { useState } from 'react';
import { toast } from '@/components/ui';
import { ApiError } from './api';

/**
 * Error per field untuk form sederhana (state biasa, tanpa react-hook-form).
 * Error validasi 422 ditampilkan di field-nya; error lain jadi toast.
 */
export function useFormErrors(fields: readonly string[]) {
    const [errors, setErrors] = useState<Record<string, string | undefined>>({});

    return {
        errors,
        clear: () => setErrors({}),
        handle: (error: unknown, fallback = 'Gagal menyimpan. Coba lagi.') => {
            if (error instanceof ApiError && error.status === 422) {
                const next = Object.fromEntries(fields.map((name) => [name, error.field(name)]));
                setErrors(next);
                if (Object.values(next).some(Boolean)) return;
            }
            toast.error(error instanceof ApiError ? error.message : fallback);
        },
    };
}
