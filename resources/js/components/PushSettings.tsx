import { useMutation, useQueryClient } from '@tanstack/react-query';
import { BellRing, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button, Card, TextField, toast } from '@/components/ui';
import { ApiError, apiData } from '@/lib/api';
import { haptic } from '@/lib/haptics';
import { usePush, type PushState } from '@/lib/push';
import { sessionKeys, useSession } from '@/lib/session';
import type { User } from '@/lib/types';

const DISMISS_KEY = 'our-plan:push-prompt-dismissed';

const STATE_TEXT: Record<PushState, string> = {
    unsupported: 'Browser ini belum mendukung notifikasi. Pakai Chrome (Android) atau Safari (iPhone).',
    'needs-install': 'Di iPhone, notifikasi hanya bisa setelah Our Plan dipasang ke layar utama lewat Safari.',
    'server-off': 'Notifikasi belum diaktifkan di server.',
    denied: 'Izin notifikasi ditolak. Izinkan lagi dari pengaturan browser/HP untuk situs ini.',
    off: 'Notifikasi belum aktif di HP ini.',
    on: 'Notifikasi aktif di HP ini.',
};

function usePushState() {
    const push = usePush();

    useEffect(() => {
        if (push.state === null) void push.refresh();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return push;
}

async function turnOn(enable: () => Promise<PushState>) {
    haptic(10);
    try {
        const state = await enable();
        if (state === 'on') toast.success('Notifikasi aktif 🎉');
        else toast.info(STATE_TEXT[state]);
    } catch (error) {
        toast.error(error instanceof ApiError ? error.message : 'Gagal mengaktifkan notifikasi.');
    }
}

/** Kartu ajakan di beranda: muncul hanya bila push bisa diaktifkan dan belum ditutup. */
export function PushPrompt() {
    const push = usePushState();
    const { couple } = useSession();
    const [dismissed, setDismissed] = useState(() => typeof localStorage !== 'undefined' && localStorage.getItem(DISMISS_KEY) === '1');

    if (dismissed || push.state !== 'off') {
        return null;
    }

    const partner = couple?.partner?.name ?? 'pasanganmu';

    return (
        <Card className="flex items-start gap-3 bg-primary-soft p-4 text-on-primary-soft">
            <BellRing aria-hidden className="mt-0.5 size-5 shrink-0" />
            <div className="min-w-0 flex-1">
                <p className="font-semibold">Biar tahu saat {partner} kangen</p>
                <p className="text-sm">Aktifkan notifikasi di HP ini. Bisa diatur jam tenangnya.</p>
                <Button size="md" className="mt-3" loading={push.busy} onClick={() => void turnOn(push.enable)}>
                    Aktifkan notifikasi
                </Button>
            </div>
            <button
                type="button"
                aria-label="Tutup ajakan notifikasi"
                className="-mt-1 -mr-1 inline-flex size-9 shrink-0 items-center justify-center rounded-full hover:bg-[color-mix(in_srgb,currentColor_10%,transparent)]"
                onClick={() => {
                    localStorage.setItem(DISMISS_KEY, '1');
                    setDismissed(true);
                }}
            >
                <X aria-hidden className="size-4" />
            </button>
        </Card>
    );
}

/** Isi sheet "Notifikasi" di tab Kita: status di HP ini, tes, dan jam tenang. */
export function PushSettingsPanel({ user }: { user: User }) {
    const push = usePushState();
    const test = useMutation({
        mutationFn: () => apiData('/push/test', { method: 'POST', body: {} }),
        onSuccess: () => toast.success('Terkirim. Notifikasinya muncul sebentar lagi.'),
        onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal mengirim tes.'),
    });

    return (
        <div className="space-y-5 pb-2">
            <section className="space-y-3">
                <p className="rounded-2xl bg-surface-2 p-3 text-[15px]">{push.state ? STATE_TEXT[push.state] : 'Memeriksa…'}</p>
                {push.state === 'off' ? (
                    <Button block loading={push.busy} onClick={() => void turnOn(push.enable)}>
                        Aktifkan di HP ini
                    </Button>
                ) : null}
                {push.state === 'on' ? (
                    <div className="flex gap-2">
                        <Button variant="secondary" block loading={test.isPending} onClick={() => test.mutate()}>
                            Kirim tes
                        </Button>
                        <Button variant="ghost" loading={push.busy} onClick={() => void push.disable()}>
                            Matikan
                        </Button>
                    </div>
                ) : null}
            </section>

            <QuietHoursForm user={user} />
        </div>
    );
}

function QuietHoursForm({ user }: { user: User }) {
    const queryClient = useQueryClient();
    const [start, setStart] = useState(user.quiet_hours?.start ?? '22:00');
    const [end, setEnd] = useState(user.quiet_hours?.end ?? '07:00');
    const active = Boolean(user.quiet_hours);

    const save = useMutation({
        mutationFn: (body: { quiet_hours_start: string | null; quiet_hours_end: string | null }) => apiData<User>('/me', { method: 'PATCH', body }),
        onSuccess: (updated) => {
            queryClient.setQueryData(sessionKeys.me, updated);
            toast.success(updated.quiet_hours ? `Jam tenang ${updated.quiet_hours.start}–${updated.quiet_hours.end}` : 'Jam tenang dimatikan.');
        },
        onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal menyimpan.'),
    });

    return (
        <section className="space-y-3">
            <div>
                <h3 className="font-semibold">Jam tenang</h3>
                <p className="text-sm text-muted">
                    Notifikasi tetap masuk ke app, tapi HP tidak berbunyi sampai jam tenang selesai. Status “Tidur” juga begitu.
                </p>
            </div>
            <div className="grid grid-cols-2 gap-3">
                <TextField label="Mulai" type="time" value={start} onChange={(event) => setStart(event.target.value)} />
                <TextField label="Selesai" type="time" value={end} onChange={(event) => setEnd(event.target.value)} />
            </div>
            <div className="flex gap-2">
                <Button block variant={active ? 'secondary' : 'primary'} loading={save.isPending} disabled={!start || !end} onClick={() => save.mutate({ quiet_hours_start: start, quiet_hours_end: end })}>
                    {active ? 'Simpan jam tenang' : 'Aktifkan jam tenang'}
                </Button>
                {active ? (
                    <Button variant="ghost" disabled={save.isPending} onClick={() => save.mutate({ quiet_hours_start: null, quiet_hours_end: null })}>
                        Matikan
                    </Button>
                ) : null}
            </div>
        </section>
    );
}
