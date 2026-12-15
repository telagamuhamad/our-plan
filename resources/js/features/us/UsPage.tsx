import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Bell, CalendarHeart, PartyPopper, ChevronRight, Clock, Download, KeyRound, LogOut, Mail, Monitor, Moon, Pencil, Sun, UserRound, type LucideIcon } from 'lucide-react';
import { useNavigate } from 'react-router';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/app/AppShell';
import { ConfirmSheet } from '@/components/ConfirmSheet';
import { InstallGuide } from '@/components/InstallGuide';
import { PushSettingsPanel } from '@/components/PushSettings';
import { TimezoneSelect } from '@/components/TimezoneSelect';
import { Avatar, Button, Card, Chip, Sheet, TextField, toast } from '@/components/ui';
import { ApiError, apiData } from '@/lib/api';
import { formatDate, todayIn } from '@/lib/format';
import { handleFormError } from '@/lib/forms';
import { sessionKeys, useLogout, useSession } from '@/lib/session';
import { useTheme, type ThemePreference } from '@/lib/theme';
import { timezoneLabel } from '@/lib/timezone';
import type { Couple, User } from '@/lib/types';
import { PasswordForm, ProfileForm } from './ProfileForms';

type OpenSheet = 'profile' | 'password' | 'together' | 'timezone' | 'notifications' | 'install' | 'logout' | null;

const THEMES: { value: ThemePreference; label: string; icon: LucideIcon }[] = [
    { value: 'system', label: 'Otomatis', icon: Monitor },
    { value: 'light', label: 'Terang', icon: Sun },
    { value: 'dark', label: 'Gelap', icon: Moon },
];

/** Tab "Kita": profil berdua dan pengaturan. Tanggal spesial, arsip pertanyaan, dan statistik menyusul. */
export function UsPage() {
    const { user, couple } = useSession();
    const logout = useLogout();
    const theme = useTheme();
    const navigate = useNavigate();
    const [sheet, setSheet] = useState<OpenSheet>(null);

    if (!user || !couple) {
        return null;
    }

    const partner = couple.partner;
    const close = () => setSheet(null);

    return (
        <>
            <PageHeader title="Kita" subtitle={couple.name ?? undefined} />

            <Card className="mb-4 flex items-center justify-around gap-2 p-5 text-center">
                <Person user={user} label="Kamu" onEdit={() => setSheet('profile')} />
                <span aria-hidden className="text-2xl text-primary">
                    ♥
                </span>
                {partner ? <Person user={partner} label="Pasangan" /> : null}
            </Card>

            <Card className="mb-4 p-1.5">
                <Row icon={UserRound} title="Profil kamu" value={`${user.name} · @${user.username}`} onClick={() => setSheet('profile')} />
                <Row icon={KeyRound} title="Kata sandi" value="Ganti kata sandi akunmu" onClick={() => setSheet('password')} />
            </Card>

            <Card className="mb-4 p-1.5">
                <Row
                    icon={CalendarHeart}
                    title="Tanggal jadian"
                    value={couple.together_since ? `${formatDate(couple.together_since)} · ${couple.days_together} hari` : 'Belum diisi'}
                    onClick={() => setSheet('together')}
                />
                <Row icon={PartyPopper} title="Tanggal spesial" value="Anniversary, ulang tahun, pengingat" onClick={() => void navigate("/us/dates")} />
                <Row icon={Mail} title="Surat" value="Tulis sekarang, dibuka nanti" onClick={() => void navigate("/letters")} />
                <Row icon={Clock} title="Zona waktumu" value={timezoneLabel(user.timezone)} onClick={() => setSheet('timezone')} />
                <Row icon={Bell} title="Notifikasi" value={user.quiet_hours ? `Jam tenang ${user.quiet_hours.start}–${user.quiet_hours.end}` : 'Kangen, reaksi, komentar'} onClick={() => setSheet('notifications')} />
                <Row icon={Download} title="Pasang aplikasi" value="Buka dari layar utama HP" onClick={() => setSheet('install')} />
            </Card>

            <Card className="mb-6 p-4">
                <h2 className="mb-3 text-sm font-semibold text-muted">Tampilan</h2>
                <div className="grid grid-cols-3 gap-2" role="group" aria-label="Tema">
                    {THEMES.map((item) => (
                        <Chip key={item.value} className="justify-center whitespace-nowrap px-2" selected={theme.preference === item.value} onClick={() => theme.setPreference(item.value)}>
                            <item.icon aria-hidden className="size-4 shrink-0" />
                            {item.label}
                        </Chip>
                    ))}
                </div>
            </Card>

            <Button variant="danger" block icon={<LogOut aria-hidden className="size-4" />} loading={logout.isPending} onClick={() => setSheet('logout')}>
                Keluar
            </Button>

            <ConfirmSheet
                open={sheet === 'logout'}
                onOpenChange={(open) => !open && !logout.isPending && close()}
                title="Keluar dari Our Plan?"
                description="Notifikasi dari pasanganmu berhenti di HP ini sampai kamu masuk lagi."
                confirmLabel="Keluar"
                loading={logout.isPending}
                onConfirm={() => logout.mutate()}
            />

            <Sheet open={sheet === 'profile'} onOpenChange={(open) => !open && close()} title="Profil kamu" description="Nama dan foto ini yang dilihat pasanganmu.">
                <ProfileForm user={user} onSaved={close} />
            </Sheet>
            <Sheet open={sheet === 'password'} onOpenChange={(open) => !open && close()} title="Ganti kata sandi" description="Perangkat lain yang masuk dengan akunmu akan keluar.">
                <PasswordForm onSaved={close} />
            </Sheet>
            <Sheet open={sheet === 'together'} onOpenChange={(open) => !open && close()} title="Tanggal jadian" description="Pasanganmu ikut melihat perubahan ini.">
                <TogetherForm user={user} couple={couple} onSaved={close} />
            </Sheet>
            <Sheet open={sheet === 'timezone'} onOpenChange={(open) => !open && close()} title="Zona waktumu" description="Ubah saat kamu pindah kota atau negara.">
                <TimezoneForm user={user} onSaved={close} />
            </Sheet>
            <Sheet open={sheet === 'notifications'} onOpenChange={(open) => !open && close()} title="Notifikasi" description="Diatur per HP. Pasanganmu mengatur miliknya sendiri.">
                <PushSettingsPanel user={user} />
            </Sheet>
            <Sheet open={sheet === 'install'} onOpenChange={(open) => !open && close()} title="Pasang Our Plan">
                <div className="pb-2">
                    <InstallGuide />
                </div>
            </Sheet>
        </>
    );
}

function Person({ user, label, onEdit }: { user: User; label: string; onEdit?: () => void }) {
    const content = (
        <>
            <span className="relative">
                <Avatar name={user.name} src={user.avatar_url} size="lg" />
                {onEdit ? (
                    <span aria-hidden className="absolute -right-1 -bottom-1 inline-flex size-6 items-center justify-center rounded-full bg-primary-strong text-on-primary ring-2 ring-surface">
                        <Pencil className="size-3" />
                    </span>
                ) : null}
            </span>
            <span className="block min-w-0">
                <span className="block truncate font-semibold">{user.name}</span>
                <span className="block text-xs text-muted">{label}</span>
            </span>
        </>
    );

    return onEdit ? (
        <button type="button" onClick={onEdit} aria-label={`Ubah profil ${user.name}`} className="flex min-w-0 flex-col items-center gap-2 rounded-2xl p-1">
            {content}
        </button>
    ) : (
        <div className="flex min-w-0 flex-col items-center gap-2">{content}</div>
    );
}

function Row({ icon: Icon, title, value, onClick }: { icon: LucideIcon; title: string; value: ReactNode; onClick: () => void }) {
    return (
        <button type="button" onClick={onClick} className="flex min-h-14 w-full items-center gap-3 rounded-2xl px-3 py-2.5 text-left hover:bg-surface-2">
            <Icon aria-hidden className="size-5 shrink-0 text-primary" />
            <span className="min-w-0 flex-1">
                <span className="block text-[15px] font-semibold">{title}</span>
                <span className="block truncate text-sm text-muted">{value}</span>
            </span>
            <ChevronRight aria-hidden className="size-5 shrink-0 text-muted" />
        </button>
    );
}

function TogetherForm({ user, couple, onSaved }: { user: User; couple: Couple; onSaved: () => void }) {
    const queryClient = useQueryClient();
    const [since, setSince] = useState(couple.together_since ?? '');
    const [name, setName] = useState(couple.name ?? '');
    const [error, setError] = useState<string>();

    const save = useMutation({
        mutationFn: () => apiData<Couple>('/couple', { method: 'PATCH', body: { together_since: since || null, name: name.trim() || null } }),
        onSuccess: (updated) => {
            queryClient.setQueryData(sessionKeys.couple, updated);
            toast.success('Tersimpan.');
            onSaved();
        },
        onError: (err) => (err instanceof ApiError && err.field('together_since') ? setError(err.field('together_since')) : handleFormError(err, () => undefined, [])),
    });

    return (
        <form
            className="space-y-4 pb-2"
            onSubmit={(event) => {
                event.preventDefault();
                save.mutate();
            }}
        >
            <TextField label="Tanggal jadian" type="date" max={todayIn(user.timezone)} value={since} onChange={(event) => setSince(event.target.value)} error={error} />
            <TextField label="Nama untuk kalian berdua (opsional)" maxLength={100} value={name} onChange={(event) => setName(event.target.value)} />
            <Button type="submit" block loading={save.isPending}>
                Simpan
            </Button>
        </form>
    );
}

function TimezoneForm({ user, onSaved }: { user: User; onSaved: () => void }) {
    const queryClient = useQueryClient();
    const [zone, setZone] = useState(user.timezone);

    const save = useMutation({
        mutationFn: () => apiData<User>('/me', { method: 'PATCH', body: { timezone: zone } }),
        onSuccess: async (updated) => {
            queryClient.setQueryData(sessionKeys.me, updated);
            // Hitungan hari & "hari ini" di data couple ikut berubah.
            await queryClient.invalidateQueries({ queryKey: sessionKeys.couple });
            toast.success('Zona waktu diperbarui.');
            onSaved();
        },
        onError: (error) => handleFormError(error, () => undefined, []),
    });

    return (
        <div className="space-y-4 pb-2">
            <TimezoneSelect value={zone} onChange={setZone} />
            <Button block loading={save.isPending} disabled={zone === user.timezone} onClick={() => save.mutate()}>
                Simpan
            </Button>
        </div>
    );
}
