import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { couple, me } from '@/test/fixtures';
import { mockApi, renderApp } from '@/test/utils';

const session = { 'GET /me': { body: { data: me } }, 'GET /couple': { body: { data: couple() } } };

describe('profile', () => {
    it('edits name and username, sending only what changed', async () => {
        const { calls } = mockApi({
            ...session,
            'PATCH /me': ({ body }) => ({ body: { data: { ...me, ...(body as object) } } }),
        });
        const user = userEvent.setup();
        renderApp('/us');

        await user.click(await screen.findByRole('button', { name: /Profil kamu/ }));
        const dialog = await screen.findByRole('dialog', { name: 'Profil kamu' });

        const save = within(dialog).getByRole('button', { name: 'Simpan' });
        expect(save).toBeDisabled();

        const name = within(dialog).getByLabelText('Nama');
        await user.clear(name);
        await user.type(name, 'Ayu Lestari');
        const username = within(dialog).getByLabelText('Username');
        await user.clear(username);
        await user.type(username, 'ayu_l');
        await user.click(save);

        expect(await screen.findByText('Profil tersimpan.')).toBeInTheDocument();
        expect(calls.find((call) => call.method === 'PATCH' && call.path === '/me')?.body).toEqual({ name: 'Ayu Lestari', username: 'ayu_l' });
        await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
        expect(screen.getByRole('button', { name: 'Ubah profil Ayu Lestari' })).toBeInTheDocument();
    });

    it('shows a taken username next to the field', async () => {
        mockApi({
            ...session,
            'PATCH /me': { status: 422, body: { message: 'Validasi gagal.', errors: { username: ['Username sudah dipakai.'] } } },
        });
        const user = userEvent.setup();
        renderApp('/us');

        await user.click(await screen.findByRole('button', { name: 'Ubah profil Ayu' }));
        const dialog = await screen.findByRole('dialog', { name: 'Profil kamu' });
        const username = within(dialog).getByLabelText('Username');
        await user.clear(username);
        await user.type(username, 'bima');
        await user.click(within(dialog).getByRole('button', { name: 'Simpan' }));

        expect(await within(dialog).findByText('Username sudah dipakai.')).toBeInTheDocument();
    });

    it('uploads and removes the profile photo', async () => {
        const withPhoto = { ...me, avatar_url: '/media/avatars/ayu.webp?signature=x' };
        const { calls } = mockApi({
            ...session,
            'POST /me/avatar': { body: { data: withPhoto } },
            'DELETE /me/avatar': { body: { data: me } },
        });
        const user = userEvent.setup();
        renderApp('/us');

        await user.click(await screen.findByRole('button', { name: /Profil kamu/ }));
        const dialog = await screen.findByRole('dialog', { name: 'Profil kamu' });

        await user.upload(within(dialog).getByLabelText('Pilih foto profil'), new File(['x'], 'aku.png', { type: 'image/png' }));

        expect(await screen.findByText('Foto profil diperbarui.')).toBeInTheDocument();
        const body = calls.find((call) => call.method === 'POST' && call.path === '/me/avatar')?.body as FormData;
        expect((body.get('avatar') as File).name).toBe('aku.png');
        expect(within(dialog).getByRole('img', { name: 'Ayu' })).toHaveAttribute('src', withPhoto.avatar_url);

        await user.click(within(dialog).getByRole('button', { name: 'Hapus' }));
        expect(await screen.findByText('Foto profil dihapus.')).toBeInTheDocument();
        expect(within(dialog).queryByRole('button', { name: 'Hapus' })).not.toBeInTheDocument();
    });

    it('changes the password and shows a wrong current password', async () => {
        let attempt = 0;
        const { calls } = mockApi({
            ...session,
            'PUT /me/password': () =>
                ++attempt === 1
                    ? { status: 422, body: { message: 'Validasi gagal.', errors: { current_password: ['Password saat ini salah.'] } } }
                    : { body: { message: 'Kata sandi diperbarui.' } },
        });
        const user = userEvent.setup();
        renderApp('/us');

        await user.click(await screen.findByRole('button', { name: /Kata sandi/ }));
        const dialog = await screen.findByRole('dialog', { name: 'Ganti kata sandi' });
        await user.type(within(dialog).getByLabelText('Kata sandi sekarang'), 'salah123');
        await user.type(within(dialog).getByLabelText('Kata sandi baru'), 'rahasiabaru1');
        await user.type(within(dialog).getByLabelText('Ulangi kata sandi baru'), 'rahasiabaru1');
        await user.click(within(dialog).getByRole('button', { name: 'Ganti kata sandi' }));

        expect(await within(dialog).findByText('Password saat ini salah.')).toBeInTheDocument();

        await user.click(within(dialog).getByRole('button', { name: 'Ganti kata sandi' }));
        expect(await screen.findByText('Kata sandi diperbarui.')).toBeInTheDocument();
        expect(calls.filter((call) => call.path === '/me/password').at(-1)?.body).toEqual({
            current_password: 'salah123',
            password: 'rahasiabaru1',
            password_confirmation: 'rahasiabaru1',
        });
    });
});
