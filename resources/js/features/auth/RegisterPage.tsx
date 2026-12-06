import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router';
import { z } from 'zod';
import { Button, TextField } from '@/components/ui';
import { apiData } from '@/lib/api';
import { handleFormError } from '@/lib/forms';
import { useSetSession } from '@/lib/session';
import { detectTimezone, timezoneLabel } from '@/lib/timezone';
import type { User } from '@/lib/types';
import { AuthHeading } from './AuthLayout';

const schema = z
    .object({
        name: z.string().trim().min(1, 'Isi nama panggilanmu.').max(100),
        username: z
            .string()
            .trim()
            .min(3, 'Minimal 3 karakter.')
            .max(30, 'Maksimal 30 karakter.')
            .regex(/^[a-zA-Z0-9_]+$/, 'Hanya huruf, angka, dan garis bawah.'),
        email: z.string().trim().email('Format email belum benar.'),
        password: z.string().min(8, 'Minimal 8 karakter.'),
        password_confirmation: z.string(),
    })
    .refine((values) => values.password === values.password_confirmation, {
        path: ['password_confirmation'],
        message: 'Kata sandi belum sama.',
    });

type Values = z.infer<typeof schema>;
const FIELDS = ['name', 'username', 'email', 'password', 'password_confirmation'] as const;

export function RegisterPage() {
    const setSession = useSetSession();
    const timezone = detectTimezone();
    const form = useForm<Values>({
        resolver: zodResolver(schema),
        defaultValues: { name: '', username: '', email: '', password: '', password_confirmation: '' },
    });

    const register = useMutation({
        mutationFn: (values: Values) => apiData<{ user: User }>('/auth/register', { method: 'POST', body: { ...values, timezone } }),
        onSuccess: ({ user }) => setSession(user),
        onError: (error) => handleFormError(error, form.setError, FIELDS),
    });

    const { errors } = form.formState;

    return (
        <>
            <AuthHeading title="Buat akun" subtitle="Satu akun untukmu. Pasanganmu membuat akunnya sendiri, lalu kalian saling terhubung." />
            <form noValidate className="space-y-4" onSubmit={form.handleSubmit((values) => register.mutate(values))}>
                <TextField label="Nama panggilan" autoComplete="nickname" error={errors.name?.message} {...form.register('name')} />
                <TextField
                    label="Username"
                    autoComplete="username"
                    autoCapitalize="none"
                    hint="Dipakai untuk masuk. Huruf, angka, dan _."
                    error={errors.username?.message}
                    {...form.register('username')}
                />
                <TextField label="Email" type="email" autoComplete="email" inputMode="email" error={errors.email?.message} {...form.register('email')} />
                <TextField label="Kata sandi" type="password" autoComplete="new-password" hint="Minimal 8 karakter." error={errors.password?.message} {...form.register('password')} />
                <TextField
                    label="Ulangi kata sandi"
                    type="password"
                    autoComplete="new-password"
                    error={errors.password_confirmation?.message}
                    {...form.register('password_confirmation')}
                />
                <p className="text-sm text-muted">Zona waktu: {timezoneLabel(timezone)}. Bisa diubah nanti.</p>
                <Button type="submit" size="lg" block loading={register.isPending}>
                    Daftar
                </Button>
            </form>
            <p className="mt-auto pt-8 text-center text-[15px] text-muted">
                Sudah punya akun?{' '}
                <Link to="/login" className="font-semibold text-primary-strong">
                    Masuk
                </Link>
            </p>
        </>
    );
}
