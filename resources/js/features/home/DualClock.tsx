import { Moon, Pencil, Sun } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button, Card, Chip, Sheet, Textarea, toast } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { cn } from '@/lib/cn';
import { STATUSES } from '@/lib/daily';
import { formatTime, hourDifference, hourIn, weekdayIn } from '@/lib/format';
import { haptic } from '@/lib/haptics';
import type { HomePerson, StatusKey, UserStatus } from '@/lib/types';
import { useNow } from '@/lib/useNow';
import { useClearStatus, useSetStatus } from './api';

/**
 * Jam lokal berdua berdampingan + status kesibukan (REVAMP_PLAN 3.3 #1).
 * Jam dihitung di browser dari timezone masing-masing, jadi tetap berjalan tanpa request.
 */
export function DualClock({ me, partner, myStatus, partnerStatus }: { me: HomePerson; partner: HomePerson; myStatus: UserStatus | null; partnerStatus: UserStatus | null }) {
    const now = useNow();
    const [editing, setEditing] = useState(false);
    const diff = hourDifference(me.user.timezone, partner.user.timezone, now);

    return (
        <Card className="p-4">
            <div className="grid grid-cols-2 gap-3">
                <Clock label="Kamu" zone={me.user.timezone} now={now} />
                <Clock label={partner.user.name} zone={partner.user.timezone} now={now} otherZone={me.user.timezone} />
            </div>
            <p className="mt-2 text-center text-xs text-muted">
                {diff === 0 ? 'Jam kalian sama' : `${partner.user.name} ${Math.abs(diff)} jam lebih ${diff > 0 ? 'cepat' : 'lambat'}`}
            </p>

            <div className="mt-3 space-y-2 border-t border-border pt-3">
                <StatusLine who={partner.user.name} status={partnerStatus} viewerZone={me.user.timezone} />
                <button
                    type="button"
                    onClick={() => setEditing(true)}
                    className="flex min-h-11 w-full items-center gap-2 rounded-[var(--radius-control)] px-1 text-left text-[15px] hover:bg-surface-2"
                >
                    <span className="w-[4.5rem] shrink-0 text-sm text-muted">Kamu</span>
                    {myStatus ? (
                        <span className="min-w-0 flex-1 truncate">
                            {myStatus.emoji} {myStatus.label}
                            {myStatus.note ? <span className="text-muted"> · {myStatus.note}</span> : null}
                        </span>
                    ) : (
                        <span className="min-w-0 flex-1 text-muted">Pasang status supaya dia tahu kabarmu</span>
                    )}
                    <Pencil aria-hidden className="size-4 shrink-0 text-muted" />
                    <span className="sr-only">Ubah statusmu</span>
                </button>
            </div>

            <StatusSheet open={editing} onClose={() => setEditing(false)} current={myStatus} />
        </Card>
    );
}

function Clock({ label, zone, now, otherZone }: { label: string; zone: string; now: Date; otherZone?: string }) {
    const hour = hourIn(zone, now);
    const day = hour >= 6 && hour < 18;
    const Icon = day ? Sun : Moon;
    // Tampilkan nama hari bila tanggalnya beda dengan tanggal di sisi kita.
    const otherDay = otherZone && weekdayIn(zone, now) !== weekdayIn(otherZone, now) ? weekdayIn(zone, now) : null;

    return (
        <div className={cn('rounded-2xl px-3 py-3 text-center', day ? 'bg-[color-mix(in_srgb,var(--accent-2)_16%,transparent)]' : 'bg-surface-2')}>
            <p className="truncate text-sm font-semibold text-muted">{label}</p>
            <p className="mt-1 flex items-center justify-center gap-1.5 font-display text-[32px] leading-none font-semibold tabular">
                {formatTime(zone, now)}
                <Icon aria-label={day ? 'siang' : 'malam'} className={cn('size-5', day ? 'text-accent-2' : 'text-muted')} />
            </p>
            {otherDay ? <p className="mt-1 text-xs text-muted">{otherDay}</p> : null}
        </div>
    );
}

function StatusLine({ who, status, viewerZone }: { who: string; status: UserStatus | null; viewerZone: string }) {
    return (
        <p className="flex min-h-9 items-center gap-2 px-1 text-[15px]">
            <span className="w-[4.5rem] shrink-0 truncate text-sm text-muted">{who.split(' ')[0]}</span>
            {status ? (
                <span className="min-w-0 flex-1">
                    <span className="font-semibold">
                        {status.emoji} {status.label}
                    </span>
                    {status.note ? <span className="text-muted"> · {status.note}</span> : null}
                    <span className="text-muted"> · s/d {formatTime(viewerZone, new Date(status.expires_at))}</span>
                </span>
            ) : (
                <span className="text-muted">Belum pasang status</span>
            )}
        </p>
    );
}

const DURATIONS: { label: string; minutes: number | null }[] = [
    { label: 'Otomatis', minutes: null },
    { label: '1 jam', minutes: 60 },
    { label: '3 jam', minutes: 180 },
    { label: '8 jam', minutes: 480 },
];

function StatusSheet({ open, onClose, current }: { open: boolean; onClose: () => void; current: UserStatus | null }) {
    const setStatus = useSetStatus();
    const clear = useClearStatus();
    const [selected, setSelected] = useState<StatusKey | null>(current?.status ?? null);
    const [note, setNote] = useState(current?.note ?? '');
    const [minutes, setMinutes] = useState<number | null>(null);

    // Isi ulang form setiap kali sheet dibuka (status bisa berubah di HP lain).
    useEffect(() => {
        if (open) {
            setSelected(current?.status ?? null);
            setNote(current?.note ?? '');
            setMinutes(null);
        }
        // Sengaja hanya saat dibuka: refetch beranda tiap menit tidak boleh menimpa isian.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const save = () => {
        if (!selected) return;
        haptic(12);
        setStatus.mutate(
            { status: selected, note: note.trim() || null, minutes },
            {
                onSuccess: () => {
                    toast.success(selected === 'free' ? 'Status dipasang, dia dikabari 📞' : 'Status dipasang.');
                    onClose();
                },
                onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal menyimpan status.'),
            },
        );
    };

    return (
        <Sheet
            open={open}
            onOpenChange={(value) => !value && onClose()}
            title="Statusmu"
            description="Hilang sendiri setelah waktunya habis."
            footer={
                <div className="flex gap-2">
                    {current ? (
                        <Button variant="ghost" loading={clear.isPending} onClick={() => clear.mutate(undefined, { onSuccess: onClose })}>
                            Hapus
                        </Button>
                    ) : null}
                    <Button block disabled={!selected} loading={setStatus.isPending} onClick={save}>
                        Pasang status
                    </Button>
                </div>
            }
        >
            <div className="space-y-4 pb-2">
                <div className="grid gap-2" role="radiogroup" aria-label="Status">
                    {STATUSES.map((item) => (
                        <button
                            key={item.key}
                            type="button"
                            role="radio"
                            aria-checked={selected === item.key}
                            onClick={() => setSelected(item.key)}
                            className={cn(
                                'flex min-h-13 items-center gap-3 rounded-[var(--radius-control)] px-3 text-left transition-colors',
                                selected === item.key ? 'bg-primary-soft text-on-primary-soft ring-1 ring-inset ring-primary' : 'bg-surface-2',
                            )}
                        >
                            <span aria-hidden className="text-xl">
                                {item.emoji}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block font-semibold">{item.label}</span>
                                <span className="block text-xs opacity-80">{item.hint}</span>
                            </span>
                        </button>
                    ))}
                </div>

                <div>
                    <p className="mb-2 text-sm font-medium">Berapa lama?</p>
                    <div className="flex flex-wrap gap-2">
                        {DURATIONS.map((item) => (
                            <Chip key={item.label} selected={minutes === item.minutes} onClick={() => setMinutes(item.minutes)}>
                                {item.label}
                            </Chip>
                        ))}
                    </div>
                </div>

                <Textarea aria-label="Catatan (opsional)" placeholder="Catatan singkat, mis. meeting sampai sore" maxLength={80} rows={1} value={note} onChange={(event) => setNote(event.target.value)} />
            </div>
        </Sheet>
    );
}
