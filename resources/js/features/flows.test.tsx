import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Couple } from '@/lib/types';
import { couple, home, me } from '@/test/fixtures';
import { mockApi, renderApp } from '@/test/utils';

describe('sign in', () => {
    it('redirects guests to login, shows server errors, then returns to the page they wanted', async () => {
        let attempts = 0;
        let loggedIn = false;
        const { calls } = mockApi({
            'GET /me': () => (loggedIn ? { body: { data: me } } : { status: 401, body: { message: 'Silakan masuk.' } }),
            'GET /couple': { body: { data: couple() } },
            'POST /auth/login': () => {
                attempts++;
                if (attempts === 1) {
                    return { status: 422, body: { message: 'Validasi gagal.', errors: { login: ['Email/username atau kata sandi salah.'] } } };
                }
                loggedIn = true;
                return { body: { data: { user: me } } };
            },
        });
        const user = userEvent.setup();
        const { router } = renderApp('/us');

        await screen.findByRole('heading', { name: 'Hai, selamat datang lagi' });
        expect(router.state.location.pathname).toBe('/login');
        expect(router.state.location.search).toBe('?next=%2Fus');

        await user.type(screen.getByLabelText('Email atau username'), 'ayu');
        await user.type(screen.getByLabelText('Kata sandi'), 'salah123');
        await user.click(screen.getByRole('button', { name: 'Masuk' }));
        expect(await screen.findByText('Email/username atau kata sandi salah.')).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Masuk' }));
        await screen.findByRole('heading', { name: 'Kita' });
        expect(router.state.location.pathname).toBe('/us');
        expect(calls.find((call) => call.path === '/auth/login')?.body).toMatchObject({ login: 'ayu', remember: true });
    });

    it('validates the form on the client before calling the API', async () => {
        const { calls } = mockApi({ 'GET /me': { status: 401, body: {} } });
        const user = userEvent.setup();
        renderApp('/login');

        await user.click(await screen.findByRole('button', { name: 'Masuk' }));

        expect(await screen.findByText('Isi email atau username.')).toBeInTheDocument();
        expect(calls.some((call) => call.path === '/auth/login')).toBe(false);
    });
});

describe('pairing', () => {
    it('sends users without a couple to pairing and shows the new invite code', async () => {
        let current: Couple | null = null;
        mockApi({
            'GET /me': { body: { data: me } },
            'GET /couple': () => ({ body: { data: current } }),
            'POST /couple/invite': () => {
                current = couple({ status: 'pending', partner: null, invite_code: 'K7Q2ZP', confirmed_by_me: false, confirmed_by_partner: false });
                return { status: 201, body: { data: current } };
            },
        });
        const user = userEvent.setup();
        const { router } = renderApp('/');

        await user.click(await screen.findByRole('button', { name: 'Buat kode undangan' }));

        expect(await screen.findByText('K7Q2ZP')).toBeInTheDocument();
        expect(router.state.location.pathname).toBe('/pairing');
    });

    it('shows invite code errors on the field', async () => {
        mockApi({
            'GET /me': { body: { data: me } },
            'GET /couple': { body: { data: null } },
            'POST /couple/join': { status: 422, body: { message: 'Validasi gagal.', errors: { invite_code: ['Kode undangan tidak valid.'] } } },
        });
        const user = userEvent.setup();
        renderApp('/pairing');

        await user.click(await screen.findByRole('button', { name: 'Masukkan kode' }));
        await user.type(screen.getByLabelText('Kode undangan'), 'abc123');
        await user.click(screen.getByRole('button', { name: 'Gabung' }));

        expect(await screen.findByText('Kode undangan tidak valid.')).toBeInTheDocument();
    });

    it('confirms the partner and continues to onboarding, which can be skipped to home', async () => {
        let current = couple({ status: 'pending', together_since: null, days_together: null, confirmed_by_me: false });
        mockApi({
            'GET /me': { body: { data: me } },
            'GET /couple': () => ({ body: { data: current } }),
            'GET /home': { body: { data: home() } },
            'POST /couple/confirm': () => {
                current = { ...current, status: 'active', confirmed_by_me: true };
                return { body: { data: current } };
            },
        });
        const user = userEvent.setup();
        const { router } = renderApp('/pairing');

        expect(await screen.findByText('Bima')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Ya, konfirmasi' }));

        await screen.findByRole('heading', { name: 'Kamu di zona waktu mana?' });
        expect(router.state.location.pathname).toBe('/onboarding');

        // Zona waktu jsdom = UTC (berbeda dari Asia/Jakarta) → tetap lewati tanpa menyimpan dengan memilih zona yang sama.
        await user.selectOptions(screen.getByLabelText('Zona waktu'), 'Asia/Jakarta');
        await user.click(screen.getByRole('button', { name: 'Lanjut' }));
        await user.click(await screen.findByRole('button', { name: 'Nanti saja' }));
        await user.click(await screen.findByRole('button', { name: 'Mulai' }));

        await screen.findByRole('heading', { name: 'Ayu' });
        expect(router.state.location.pathname).toBe('/');
        expect(localStorage.getItem('our-plan:onboarding-done:9')).toBe('1');
    });
});

describe('app shell', () => {
    it('shows days together and the five tabs', async () => {
        mockApi({ 'GET /me': { body: { data: me } }, 'GET /couple': { body: { data: couple() } }, 'GET /home': { body: { data: home() } } });
        renderApp('/');

        expect(await screen.findByText('1.027')).toBeInTheDocument();
        const nav = screen.getAllByRole('navigation', { name: 'Navigasi utama' })[0];
        for (const tab of ['Beranda', 'Momen', 'Rencana', 'Tabungan', 'Kita']) {
            expect(nav).toHaveTextContent(tab);
        }
    });

    it('asks before logging out, and Batal keeps the user signed in', async () => {
        const { calls } = mockApi({ 'GET /me': { body: { data: me } }, 'GET /couple': { body: { data: couple() } } });
        const user = userEvent.setup();
        const { router } = renderApp('/us');

        await user.click(await screen.findByRole('button', { name: 'Keluar' }));
        const dialog = await screen.findByRole('dialog', { name: 'Keluar dari Our Plan?' });
        await user.click(within(dialog).getByRole('button', { name: 'Batal' }));

        await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
        expect(router.state.location.pathname).toBe('/us');
        expect(calls.some((call) => call.path === '/auth/logout')).toBe(false);
    });

    it('logs out after confirming and returns to login', async () => {
        let loggedIn = true;
        const { calls } = mockApi({
            'GET /me': () => (loggedIn ? { body: { data: me } } : { status: 401, body: {} }),
            'GET /couple': { body: { data: couple() } },
            'POST /auth/logout': () => {
                loggedIn = false;
                return { status: 204 };
            },
        });
        const user = userEvent.setup();
        const { router } = renderApp('/us');

        await user.click(await screen.findByRole('button', { name: 'Keluar' }));
        expect(calls.some((call) => call.path === '/auth/logout')).toBe(false);
        const dialog = await screen.findByRole('dialog', { name: 'Keluar dari Our Plan?' });
        await user.click(within(dialog).getByRole('button', { name: 'Keluar' }));

        await waitFor(() => expect(router.state.location.pathname).toBe('/login'));
        expect(router.state.location.search).toBe('');
        expect(calls.some((call) => call.path === '/auth/logout')).toBe(true);
    });
});
