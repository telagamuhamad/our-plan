import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Camera, Trash2 } from 'lucide-react';
import { useRef, useState, type ChangeEvent } from 'react';
import { Avatar, Button, TextField, toast } from '@/components/ui';
import { ApiError, api, apiData } from '@/lib/api';
import { compressImage } from '@/lib/image';
import { sessionKeys } from '@/lib/session';
import type { User } from '@/lib/types';
import { useFormErrors } from '@/lib/useFormErrors';

/**
 * Nama & foto tampil di momen, komentar, dan notifikasi pasangan:
 * setelah berubah, data lain di cache ikut dimuat ulang.
 */
function useApplyUser() {
    const queryClient = useQueryClient();

    return async (updated: User) => {
        queryClient.setQueryData(sessionKeys.me, updated);
        await queryClient.invalidateQueries({ predicate: (query) => query.queryKey[0] !== sessionKeys.me[0] });
    };
}

/** Foto profil: langsung diunggah begitu dipilih (dikecilkan dulu di HP). */
export function AvatarEditor({ user }: { user: User }) {
    const applyUser = useApplyUser();
    const fileInput = useRef<HTMLInputElement>(null);
    const [preparing, setPreparing] = useState(false);

    const upload = useMutation({
        mutationFn: (file: File) => {
            const form = new FormData();
            form.append('avatar', file);
            return apiData<User>('/me/avatar', { method: 'POST', body: form });
        },
        onSuccess: async (updated) => {
            await applyUser(updated);
            toast.success('Foto profil diperbarui.');
        },
        onError: (error) => toast.error(error instanceof ApiError ? (error.field('avatar') ?? error.message) : 'Gagal mengunggah foto.'),
    });

    const remove = useMutation({
        mutationFn: () => apiData<User>('/me/avatar', { method: 'DELETE' }),
        onSuccess: async (updated) => {
            await applyUser(updated);
            toast.success('Foto profil dihapus.');
        },
        onError: (error) => toast.error(error instanceof ApiError ? error.message : 'Gagal menghapus foto.'),
    });

    const onPick = async (file: File | null) => {
        if (!file) return;
        if (!file.type.startsWith('image/')) {
            toast.error('Pilih file gambar ya.');
            return;
        }
        setPreparing(true);
        // Avatar disimpan server sebagai thumbnail kecil; 1024 px sudah lebih dari cukup.
        const compressed = await compressImage(file, 1024);
        setPreparing(false);
        upload.mutate(compressed);
    };

    const busy = preparing || upload.isPending || remove.isPending;

    return (
        <div className="flex flex-col items-center gap-3">
            <Avatar name={user.name} src={user.avatar_url} className="size-24 text-2xl" />
            <div className="flex gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    icon={<Camera aria-hidden className="size-4" />}
                    loading={preparing || upload.isPending}
                    disabled={busy}
                    onClick={() => fileInput.current?.click()}
                >
                    {user.avatar_url ? 'Ganti foto' : 'Pasang foto'}
                </Button>
                {user.avatar_url ? (
                    <Button type="button" variant="ghost" icon={<Trash2 aria-hidden className="size-4" />} loading={remove.isPending} disabled={busy} onClick={() => remove.mutate()}>
                        Hapus
                    </Button>
                ) : null}
            </div>
            <input
                ref={fileInput}
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif"
                className="sr-only"
                tabIndex={-1}
                aria-label="Pilih foto profil"
                onChange={(event) => {
                    const file = event.target.files?.[0] ?? null;
                    event.target.value = '';
                    void onPick(file);
                }}
            />
        </div>
    );
}

const PROFILE_FIELDS = ['name', 'username', 'email'] as const;

/** Foto, nama, username, dan email. Hanya field yang berubah yang dikirim. */
export function ProfileForm({ user, onSaved }: { user: User; onSaved: () => void }) {
    const applyUser = useApplyUser();
    const form = useFormErrors(PROFILE_FIELDS);
    const original = { name: user.name, username: user.username, email: user.email ?? '' };
    const [values, setValues] = useState(original);

    const changes = Object.fromEntries(PROFILE_FIELDS.filter((field) => values[field].trim() !== original[field]).map((field) => [field, values[field].trim()]));
    const dirty = Object.keys(changes).length > 0;

    const save = useMutation({
        mutationFn: () => apiData<User>('/me', { method: 'PATCH', body: changes }),
        onSuccess: async (updated) => {
            await applyUser(updated);
            toast.success('Profil tersimpan.');
            onSaved();
        },
        onError: (error) => form.handle(error),
    });

    const set = (field: (typeof PROFILE_FIELDS)[number]) => (event: ChangeEvent<HTMLInputElement>) => setValues((current) => ({ ...current, [field]: event.target.value }));

    return (
        <div className="space-y-5 pb-2">
            <AvatarEditor user={user} />
            <form
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.clear();
                    if (dirty) save.mutate();
                }}
            >
                <TextField label="Nama" autoComplete="name" maxLength={100} required value={values.name} onChange={set('name')} error={form.errors.name} />
                <TextField
                    label="Username"
                    autoComplete="username"
                    autoCapitalize="none"
                    minLength={3}
                    maxLength={30}
                    pattern="[A-Za-z0-9_]+"
                    required
                    hint="Huruf, angka, atau garis bawah (_). Bisa dipakai untuk masuk."
                    value={values.username}
                    onChange={set('username')}
                    error={form.errors.username}
                />
                <TextField label="Email" type="email" autoComplete="email" maxLength={255} required value={values.email} onChange={set('email')} error={form.errors.email} />
                <Button type="submit" block loading={save.isPending} disabled={!dirty}>
                    Simpan
                </Button>
            </form>
        </div>
    );
}

const PASSWORD_FIELDS = ['current_password', 'password', 'password_confirmation'] as const;

export function PasswordForm({ onSaved }: { onSaved: () => void }) {
    const form = useFormErrors(PASSWORD_FIELDS);
    const [values, setValues] = useState({ current_password: '', password: '', password_confirmation: '' });

    const save = useMutation({
        mutationFn: () => api<{ message: string }>('/me/password', { method: 'PUT', body: values }),
        onSuccess: (result) => {
            toast.success(result.message || 'Kata sandi diperbarui.');
            onSaved();
        },
        onError: (error) => form.handle(error),
    });

    const set = (field: (typeof PASSWORD_FIELDS)[number]) => (event: ChangeEvent<HTMLInputElement>) => setValues((current) => ({ ...current, [field]: event.target.value }));

    return (
        <form
            className="space-y-4 pb-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.clear();
                save.mutate();
            }}
        >
            <TextField label="Kata sandi sekarang" type="password" autoComplete="current-password" required value={values.current_password} onChange={set('current_password')} error={form.errors.current_password} />
            <TextField label="Kata sandi baru" type="password" autoComplete="new-password" minLength={8} required hint="Minimal 8 karakter." value={values.password} onChange={set('password')} error={form.errors.password} />
            <TextField
                label="Ulangi kata sandi baru"
                type="password"
                autoComplete="new-password"
                minLength={8}
                required
                value={values.password_confirmation}
                onChange={set('password_confirmation')}
                error={form.errors.password_confirmation}
            />
            <Button type="submit" block loading={save.isPending}>
                Ganti kata sandi
            </Button>
        </form>
    );
}
