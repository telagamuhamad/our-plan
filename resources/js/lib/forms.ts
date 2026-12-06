import type { FieldValues, Path, UseFormSetError } from 'react-hook-form';
import { toast } from '@/components/ui/Toast';
import { ApiError } from './api';

/**
 * Tampilkan error dari server: error validasi (422) ke field form yang cocok,
 * selebihnya sebagai toast.
 */
export function handleFormError<T extends FieldValues>(error: unknown, setError: UseFormSetError<T>, fields: readonly Path<T>[]): void {
    if (error instanceof ApiError) {
        let matched = false;

        for (const field of fields) {
            const message = error.field(field);
            if (message) {
                setError(field, { type: 'server', message });
                matched = true;
            }
        }

        if (!matched) {
            toast.error(error.message);
        }

        return;
    }

    toast.error('Terjadi kesalahan. Coba lagi.');
}
