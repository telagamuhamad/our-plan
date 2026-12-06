import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router';
import { z } from 'zod';
import { Button, TextField } from '@/components/ui';
import { apiData } from '@/lib/api';
import { handleFormError } from '@/lib/forms';
import { useSetSession } from '@/lib/session';
import type { User } from '@/lib/types';
import { AuthHeading } from './AuthLayout';

const schema = z.object({
    login: z.string().trim().min(1, 'Isi email atau username.'),
    password: z.string().min(1, 'Isi kata sandi.'),
});

type Values = z.infer<typeof schema>;

export function LoginPage() {
    const setSession = useSetSession();
    const form = useForm<Values>({ resolver: zodResolver(schema), defaultValues: { login: '', password: '' } });

    // Setelah sesi tersimpan, StageGate yang mengarahkan ke tujuan (?next=, pairing, atau beranda).
    const login = useMutation({
        mutationFn: (values: Values) => apiData<{ user: User }>('/auth/login', { method: 'POST', body: { ...values, remember: true } }),
        onSuccess: ({ user }) => setSession(user),
        onError: (error) => handleFormError(error, form.setError, ['login', 'password']),
    });

    const { errors } = form.formState;

    return (
        <>
            <AuthHeading title="Hai, selamat datang lagi" subtitle="Masuk untuk melihat kabar dia hari ini." />
            <form noValidate className="space-y-4" onSubmit={form.handleSubmit((values) => login.mutate(values))}>
                <TextField label="Email atau username" autoComplete="username" autoCapitalize="none" error={errors.login?.message} {...form.register('login')} />
                <TextField label="Kata sandi" type="password" autoComplete="current-password" error={errors.password?.message} {...form.register('password')} />
                <div className="flex justify-end">
                    <Link to="/forgot-password" className="min-h-11 content-center text-sm font-semibold text-primary-strong">
                        Lupa kata sandi?
                    </Link>
                </div>
                <Button type="submit" size="lg" block loading={login.isPending}>
                    Masuk
                </Button>
            </form>
            <p className="mt-auto pt-8 text-center text-[15px] text-muted">
                Belum punya akun?{' '}
                <Link to="/register" className="font-semibold text-primary-strong">
                    Daftar
                </Link>
            </p>
        </>
    );
}
