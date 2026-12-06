import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation } from '@tanstack/react-query';
import { MailCheck } from 'lucide-react';
import { useForm } from 'react-hook-form';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { z } from 'zod';
import { Button, EmptyState, TextField, toast } from '@/components/ui';
import { api } from '@/lib/api';
import { handleFormError } from '@/lib/forms';
import { AuthHeading } from './AuthLayout';

const forgotSchema = z.object({ email: z.string().trim().email('Format email belum benar.') });
type ForgotValues = z.infer<typeof forgotSchema>;

export function ForgotPasswordPage() {
    const form = useForm<ForgotValues>({ resolver: zodResolver(forgotSchema), defaultValues: { email: '' } });

    // Server selalu menjawab sama (tidak membocorkan email mana yang terdaftar).
    const send = useMutation({
        mutationFn: (values: ForgotValues) => api<{ message: string }>('/auth/forgot-password', { method: 'POST', body: values }),
        onError: (error) => handleFormError(error, form.setError, ['email']),
    });

    if (send.isSuccess) {
        return (
            <EmptyState
                icon={<MailCheck />}
                title="Cek email kamu"
                description="Kalau email itu terdaftar, link untuk mengatur ulang kata sandi sudah dikirim. Link berlaku 60 menit."
                action={
                    <Link to="/login" className="font-semibold text-primary-strong">
                        Kembali ke halaman masuk
                    </Link>
                }
            />
        );
    }

    return (
        <>
            <AuthHeading title="Lupa kata sandi?" subtitle="Tulis email akunmu, kami kirim link untuk membuat kata sandi baru." />
            <form noValidate className="space-y-4" onSubmit={form.handleSubmit((values) => send.mutate(values))}>
                <TextField label="Email" type="email" autoComplete="email" inputMode="email" error={form.formState.errors.email?.message} {...form.register('email')} />
                <Button type="submit" size="lg" block loading={send.isPending}>
                    Kirim link
                </Button>
            </form>
            <p className="mt-auto pt-8 text-center">
                <Link to="/login" className="text-[15px] font-semibold text-primary-strong">
                    Kembali ke halaman masuk
                </Link>
            </p>
        </>
    );
}

const resetSchema = z
    .object({
        password: z.string().min(8, 'Minimal 8 karakter.'),
        password_confirmation: z.string(),
    })
    .refine((values) => values.password === values.password_confirmation, {
        path: ['password_confirmation'],
        message: 'Kata sandi belum sama.',
    });
type ResetValues = z.infer<typeof resetSchema>;

/** Dibuka dari link email: /app/reset-password?token=…&email=… */
export function ResetPasswordPage() {
    const [params] = useSearchParams();
    const navigate = useNavigate();
    const token = params.get('token') ?? '';
    const email = params.get('email') ?? '';
    const form = useForm<ResetValues>({ resolver: zodResolver(resetSchema), defaultValues: { password: '', password_confirmation: '' } });

    const reset = useMutation({
        mutationFn: (values: ResetValues) => api<{ message: string }>('/auth/reset-password', { method: 'POST', body: { ...values, token, email } }),
        onSuccess: (response) => {
            toast.success(response.message);
            navigate('/login', { replace: true });
        },
        onError: (error) => handleFormError(error, form.setError, ['password', 'password_confirmation']),
    });

    if (!token || !email) {
        return (
            <EmptyState
                icon={<MailCheck />}
                title="Link tidak lengkap"
                description="Buka lagi link dari email, atau minta link baru."
                action={
                    <Link to="/forgot-password" className="font-semibold text-primary-strong">
                        Minta link baru
                    </Link>
                }
            />
        );
    }

    return (
        <>
            <AuthHeading title="Kata sandi baru" subtitle={`Untuk akun ${email}.`} />
            <form noValidate className="space-y-4" onSubmit={form.handleSubmit((values) => reset.mutate(values))}>
                <TextField
                    label="Kata sandi baru"
                    type="password"
                    autoComplete="new-password"
                    hint="Minimal 8 karakter."
                    error={form.formState.errors.password?.message}
                    {...form.register('password')}
                />
                <TextField
                    label="Ulangi kata sandi"
                    type="password"
                    autoComplete="new-password"
                    error={form.formState.errors.password_confirmation?.message}
                    {...form.register('password_confirmation')}
                />
                <Button type="submit" size="lg" block loading={reset.isPending}>
                    Simpan kata sandi
                </Button>
            </form>
        </>
    );
}
