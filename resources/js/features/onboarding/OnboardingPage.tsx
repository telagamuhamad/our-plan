import { useMutation, useQueryClient } from '@tanstack/react-query';
import { AnimatePresence, motion } from 'motion/react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { InstallGuide } from '@/components/InstallGuide';
import { TimezoneSelect } from '@/components/TimezoneSelect';
import { Button, Card, TextField } from '@/components/ui';
import { ApiError, apiData } from '@/lib/api';
import { handleFormError } from '@/lib/forms';
import { todayIn } from '@/lib/format';
import { sessionKeys, useSession } from '@/lib/session';
import { markOnboardingDone } from '@/lib/stage';
import { detectTimezone, timezoneLabel } from '@/lib/timezone';
import type { Couple, User } from '@/lib/types';

const STEPS = ['timezone', 'together', 'install'] as const;
type Step = (typeof STEPS)[number];

/** Setelah pasangan aktif: zona waktu → tanggal jadian & nama → pasang app. Semua bisa dilewati. */
export function OnboardingPage() {
    const session = useSession();
    const navigate = useNavigate();
    const [step, setStep] = useState<Step>('timezone');
    const index = STEPS.indexOf(step);

    if (!session.user || !session.couple) {
        return null;
    }

    const next = () => {
        if (index < STEPS.length - 1) {
            setStep(STEPS[index + 1]);
            return;
        }
        markOnboardingDone(session.couple!.id);
        navigate('/', { replace: true });
    };

    return (
        <main className="mx-auto flex min-h-dvh w-full max-w-[440px] flex-col px-5 pt-[max(env(safe-area-inset-top),2rem)] pb-[max(env(safe-area-inset-bottom),1.5rem)]">
            <div className="mb-8 flex gap-1.5" aria-label={`Langkah ${index + 1} dari ${STEPS.length}`} role="progressbar" aria-valuenow={index + 1} aria-valuemin={1} aria-valuemax={STEPS.length}>
                {STEPS.map((item, i) => (
                    <span key={item} className={`h-1.5 flex-1 rounded-full transition-colors ${i <= index ? 'bg-primary' : 'bg-border'}`} />
                ))}
            </div>

            <AnimatePresence mode="wait" initial={false}>
                <motion.section
                    key={step}
                    className="flex flex-1 flex-col"
                    initial={{ opacity: 0, x: 24 }}
                    animate={{ opacity: 1, x: 0 }}
                    exit={{ opacity: 0, x: -24 }}
                    transition={{ duration: 0.2, ease: [0.22, 1, 0.36, 1] }}
                >
                    {step === 'timezone' ? <TimezoneStep user={session.user} onDone={next} /> : null}
                    {step === 'together' ? <TogetherStep user={session.user} couple={session.couple} onDone={next} /> : null}
                    {step === 'install' ? <InstallStep onDone={next} /> : null}
                </motion.section>
            </AnimatePresence>
        </main>
    );
}

function StepHeading({ title, subtitle }: { title: string; subtitle: string }) {
    return (
        <div className="mb-6">
            <h1 className="font-display text-[28px] leading-tight font-semibold">{title}</h1>
            <p className="mt-2 text-[15px] text-muted">{subtitle}</p>
        </div>
    );
}

function TimezoneStep({ user, onDone }: { user: User; onDone: () => void }) {
    const queryClient = useQueryClient();
    const detected = detectTimezone();
    const [zone, setZone] = useState(user.timezone === detected ? user.timezone : detected);

    const save = useMutation({
        mutationFn: () => apiData<User>('/me', { method: 'PATCH', body: { timezone: zone } }),
        onSuccess: (updated) => {
            queryClient.setQueryData(sessionKeys.me, updated);
            onDone();
        },
        onError: (error) => handleFormError(error, () => undefined, []),
    });

    return (
        <>
            <StepHeading title="Kamu di zona waktu mana?" subtitle="Dipakai untuk jam di beranda, “hari ini” untuk mood dan pertanyaan, serta hitungan hari ketemu." />
            <TimezoneSelect value={zone} onChange={setZone} hint={zone === detected ? 'Terdeteksi otomatis dari perangkat ini.' : `Perangkat ini: ${timezoneLabel(detected)}`} />
            <div className="mt-auto space-y-2 pt-8">
                <Button size="lg" block loading={save.isPending} onClick={() => (zone === user.timezone ? onDone() : save.mutate())}>
                    Lanjut
                </Button>
            </div>
        </>
    );
}

function TogetherStep({ user, couple, onDone }: { user: User; couple: Couple; onDone: () => void }) {
    const queryClient = useQueryClient();
    const [since, setSince] = useState(couple.together_since ?? '');
    const [name, setName] = useState(couple.name ?? '');
    const [errors, setErrors] = useState<{ together_since?: string; name?: string }>({});
    const today = todayIn(user.timezone);

    const save = useMutation({
        mutationFn: () => apiData<Couple>('/couple', { method: 'PATCH', body: { together_since: since || null, name: name.trim() || null } }),
        onSuccess: (updated) => {
            queryClient.setQueryData(sessionKeys.couple, updated);
            onDone();
        },
        onError: (error) => {
            if (error instanceof ApiError && (error.field('together_since') || error.field('name'))) {
                setErrors({ together_since: error.field('together_since'), name: error.field('name') });
                return;
            }
            handleFormError(error, () => undefined, []);
        },
    });

    return (
        <>
            <StepHeading title="Sejak kapan bersama?" subtitle="Kami akan menghitung hari-hari kalian. Pasanganmu juga melihat tanggal yang sama." />
            <Card className="space-y-4 p-5">
                <TextField
                    label="Tanggal jadian"
                    type="date"
                    max={today}
                    value={since}
                    onChange={(event) => setSince(event.target.value)}
                    error={errors.together_since}
                />
                <TextField
                    label="Nama untuk kalian berdua (opsional)"
                    placeholder="mis. Kita Berdua"
                    maxLength={100}
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                    error={errors.name}
                />
            </Card>
            <div className="mt-auto space-y-2 pt-8">
                <Button size="lg" block loading={save.isPending} disabled={!since && !name.trim()} onClick={() => save.mutate()}>
                    Simpan
                </Button>
                <Button variant="ghost" block onClick={onDone}>
                    Nanti saja
                </Button>
            </div>
        </>
    );
}

function InstallStep({ onDone }: { onDone: () => void }) {
    return (
        <>
            <StepHeading title="Pasang di layar utama" subtitle="Supaya Our Plan selalu satu ketukan jauhnya, dan nanti bisa mengirim notifikasi “kangen” dari dia." />
            <Card className="p-5">
                <InstallGuide />
            </Card>
            <div className="mt-auto pt-8">
                <Button size="lg" block onClick={onDone}>
                    Mulai
                </Button>
            </div>
        </>
    );
}
