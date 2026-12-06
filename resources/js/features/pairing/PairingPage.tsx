import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Copy, HeartHandshake, LogOut, Share2, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { LogoMark } from '@/components/Logo';
import { Avatar, Button, Card, TextField, toast } from '@/components/ui';
import { apiData } from '@/lib/api';
import { handleFormError } from '@/lib/forms';
import { haptic } from '@/lib/haptics';
import { sessionKeys, useCouple, useLogout, useMe } from '@/lib/session';
import type { Couple } from '@/lib/types';

/**
 * Menghubungkan dua akun:
 *  1. A membuat kode undangan, B memasukkan kode itu.
 *  2. Keduanya menekan "Konfirmasi" → pasangan aktif.
 * Data couple di-poll tiap 5 detik supaya perubahan dari HP pasangan langsung terlihat.
 */
export function PairingPage() {
    const me = useMe();
    const couple = useCouple(true, { poll: true });
    const logout = useLogout();
    const current = couple.data ?? null;

    return (
        <main className="mx-auto flex min-h-dvh w-full max-w-[440px] flex-col px-5 pt-[max(env(safe-area-inset-top),2.5rem)] pb-[max(env(safe-area-inset-bottom),1.5rem)]">
            <div className="mb-8 flex items-center gap-3">
                <LogoMark className="size-11" />
                <span className="font-display text-xl font-semibold">Our Plan</span>
            </div>

            {current === null ? <StartPairing name={me.data?.name ?? ''} /> : current.partner === null ? <WaitingForPartner couple={current} /> : <ConfirmPartner couple={current} />}

            <div className="mt-auto pt-10 text-center">
                <Button variant="ghost" icon={<LogOut className="size-4" aria-hidden />} loading={logout.isPending} onClick={() => logout.mutate()}>
                    Keluar
                </Button>
            </div>
        </main>
    );
}

function useCoupleUpdater() {
    const queryClient = useQueryClient();

    return (couple: Couple | null) => queryClient.setQueryData(sessionKeys.couple, couple);
}

const joinSchema = z.object({
    invite_code: z
        .string()
        .trim()
        .transform((value) => value.toUpperCase())
        .pipe(z.string().length(6, 'Kode terdiri dari 6 karakter.')),
});
type JoinInput = z.input<typeof joinSchema>;
type JoinValues = z.output<typeof joinSchema>;

function StartPairing({ name }: { name: string }) {
    const setCouple = useCoupleUpdater();
    const [mode, setMode] = useState<'choose' | 'join'>('choose');
    const form = useForm<JoinInput, unknown, JoinValues>({ resolver: zodResolver(joinSchema), defaultValues: { invite_code: '' } });

    const invite = useMutation({
        mutationFn: () => apiData<Couple>('/couple/invite', { method: 'POST' }),
        onSuccess: setCouple,
        onError: (error) => handleFormError(error, form.setError, []),
    });

    const join = useMutation({
        mutationFn: (values: JoinValues) => apiData<Couple>('/couple/join', { method: 'POST', body: values }),
        onSuccess: (couple) => {
            haptic([10, 40, 10]);
            setCouple(couple);
        },
        onError: (error) => handleFormError(error, form.setError, ['invite_code']),
    });

    return (
        <>
            <h1 className="font-display text-[28px] leading-tight font-semibold">Hai {name}, ayo terhubung</h1>
            <p className="mt-2 mb-6 text-[15px] text-muted">Satu orang membuat kode, pasangannya memasukkan kode itu dari HP-nya sendiri.</p>

            {mode === 'choose' ? (
                <div className="space-y-3">
                    <Card className="p-5">
                        <Sparkles aria-hidden className="mb-2 size-6 text-accent-2" />
                        <h2 className="font-semibold">Aku yang membuat kode</h2>
                        <p className="mt-1 mb-4 text-sm text-muted">Kirim kodenya ke pasanganmu lewat chat.</p>
                        <Button block loading={invite.isPending} onClick={() => invite.mutate()}>
                            Buat kode undangan
                        </Button>
                    </Card>
                    <Card className="p-5">
                        <HeartHandshake aria-hidden className="mb-2 size-6 text-primary" />
                        <h2 className="font-semibold">Aku punya kode</h2>
                        <p className="mt-1 mb-4 text-sm text-muted">Masukkan kode 6 karakter dari pasanganmu.</p>
                        <Button variant="secondary" block onClick={() => setMode('join')}>
                            Masukkan kode
                        </Button>
                    </Card>
                </div>
            ) : (
                <form noValidate className="space-y-4" onSubmit={form.handleSubmit((values) => join.mutate(values))}>
                    <TextField
                        label="Kode undangan"
                        autoFocus
                        autoComplete="one-time-code"
                        autoCapitalize="characters"
                        spellCheck={false}
                        maxLength={6}
                        className="text-center font-mono text-2xl tracking-[0.4em] uppercase"
                        error={form.formState.errors.invite_code?.message}
                        {...form.register('invite_code')}
                    />
                    <Button type="submit" size="lg" block loading={join.isPending}>
                        Gabung
                    </Button>
                    <Button variant="ghost" block onClick={() => setMode('choose')}>
                        Kembali
                    </Button>
                </form>
            )}
        </>
    );
}

function WaitingForPartner({ couple }: { couple: Couple }) {
    const code = couple.invite_code ?? '';
    const cancel = useCancelPairing();
    const canShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function';

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(code);
            haptic();
            toast.success('Kode disalin.');
        } catch {
            toast.info(`Kodenya: ${code}`);
        }
    };

    const share = async () => {
        try {
            await navigator.share({ title: 'Our Plan', text: `Yuk terhubung di Our Plan! Kode undanganku: ${code}` });
        } catch {
            // dibatalkan user
        }
    };

    return (
        <>
            <h1 className="font-display text-[28px] leading-tight font-semibold">Kode undanganmu</h1>
            <p className="mt-2 mb-6 text-[15px] text-muted">Kirim kode ini ke pasanganmu. Halaman ini otomatis berganti saat dia bergabung.</p>
            <Card className="p-6 text-center">
                <p aria-label={`Kode undangan ${code.split('').join(' ')}`} className="font-mono text-[40px] font-semibold tracking-[0.3em] text-primary tabular">
                    {code}
                </p>
                <div className="mt-5 grid grid-cols-2 gap-2">
                    <Button variant="secondary" icon={<Copy className="size-4" aria-hidden />} onClick={copy}>
                        Salin
                    </Button>
                    <Button variant="secondary" icon={<Share2 className="size-4" aria-hidden />} onClick={share} disabled={!canShare}>
                        Bagikan
                    </Button>
                </div>
            </Card>
            <p role="status" className="mt-5 flex items-center justify-center gap-2 text-sm text-muted">
                <span aria-hidden className="size-2 animate-pulse rounded-full bg-accent" />
                Menunggu pasanganmu bergabung…
            </p>
            <Button variant="ghost" className="mt-4 self-center" loading={cancel.isPending} onClick={() => cancel.mutate()}>
                Batalkan kode
            </Button>
        </>
    );
}

function ConfirmPartner({ couple }: { couple: Couple }) {
    const setCouple = useCoupleUpdater();
    const queryClient = useQueryClient();
    const cancel = useCancelPairing();
    const partner = couple.partner!;

    const confirm = useMutation({
        mutationFn: () => apiData<Couple>('/couple/confirm', { method: 'POST' }),
        onSuccess: async (updated) => {
            haptic([10, 40, 10]);
            setCouple(updated);
            if (updated.status === 'active') {
                toast.success(`Kamu dan ${partner.name} sudah terhubung 💞`);
                // has_active_couple di /me ikut berubah.
                await queryClient.invalidateQueries({ queryKey: sessionKeys.me });
            }
        },
        onError: (error) => handleFormError(error, () => undefined, []),
    });

    return (
        <>
            <h1 className="font-display text-[28px] leading-tight font-semibold">Ini pasanganmu?</h1>
            <p className="mt-2 mb-6 text-[15px] text-muted">Pastikan ini benar dia. Kalian berdua perlu menekan konfirmasi.</p>
            <Card className="flex items-center gap-4 p-5">
                <Avatar name={partner.name} src={partner.avatar_url} size="lg" />
                <div className="min-w-0">
                    <p className="truncate text-lg font-semibold">{partner.name}</p>
                    <p className="truncate text-sm text-muted">@{partner.username}</p>
                    <p className="mt-1 text-sm text-muted">{couple.confirmed_by_partner ? 'Sudah mengonfirmasi ✓' : 'Belum mengonfirmasi'}</p>
                </div>
            </Card>

            {couple.confirmed_by_me ? (
                <p role="status" className="mt-6 flex items-center justify-center gap-2 text-sm text-muted">
                    <span aria-hidden className="size-2 animate-pulse rounded-full bg-accent" />
                    Menunggu {partner.name} mengonfirmasi…
                </p>
            ) : (
                <Button size="lg" block className="mt-6" loading={confirm.isPending} onClick={() => confirm.mutate()}>
                    Ya, konfirmasi
                </Button>
            )}
            <Button variant="ghost" className="mt-3 self-center" loading={cancel.isPending} onClick={() => cancel.mutate()}>
                Bukan dia, batalkan
            </Button>
        </>
    );
}

function useCancelPairing() {
    const setCouple = useCoupleUpdater();

    return useMutation({
        mutationFn: () => apiData<void>('/couple', { method: 'DELETE' }),
        onSuccess: () => setCouple(null),
        onError: (error) => handleFormError(error, () => undefined, []),
    });
}
