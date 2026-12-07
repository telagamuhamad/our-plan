import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Letter } from '@/lib/types';
import { couple, me } from '@/test/fixtures';
import { mockApi, renderApp } from '@/test/utils';
import { formatInZone, utcToZonedInput, zonedToUtc } from './time';

const session = { 'GET /me': { body: { data: me } }, 'GET /couple': { body: { data: couple() } } };

function letter(overrides: Partial<Letter> = {}): Letter {
    return {
        id: 8,
        title: 'Buka saat kangen',
        content: null,
        unlock_type: 'mood',
        unlock_at: null,
        is_mine: false,
        sender: { id: 2, name: 'Bima' },
        opened_at: null,
        can_open: false,
        created_at: null,
        ...overrides,
    };
}

describe('ldr', () => {
    it('converts schedule times between zones', () => {
        expect(zonedToUtc('2026-12-07T20:00', 'Asia/Jakarta')).toBe('2026-12-07T13:00:00.000Z');
        expect(zonedToUtc('2026-12-07T20:00', 'Asia/Tokyo')).toBe('2026-12-07T11:00:00.000Z');
        expect(utcToZonedInput('2026-12-07T13:00:00Z', 'Asia/Tokyo')).toBe('2026-12-07T22:00');
        expect(formatInZone('2026-12-07T13:00:00Z', 'Asia/Tokyo', false)).toBe('22.00');
    });

    it('shows a locked letter without content, then opens it when allowed', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /letters/8': { body: { data: letter({ can_open: true }) } },
            'POST /letters/8/open': { body: { data: letter({ content: 'Aku di sini ❤️', opened_at: '2026-12-07T03:00:00Z' }) } },
            'GET /home': { body: { data: {} } },
            'GET /letters': { body: { data: [] } },
        });
        const user = userEvent.setup();
        renderApp('/letters/8');

        expect(await screen.findByText('Bisa dibuka sekarang 💌')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Buka surat' }));

        expect(await screen.findByText('Aku di sini ❤️')).toBeInTheDocument();
        expect(calls.some((call) => call.method === 'POST' && call.path === '/letters/8/open')).toBe(true);
    });

    it('schedules a call in my timezone and shows the partner time', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /date-plans': { body: { data: [] } },
            'POST /date-plans': { status: 201, body: { data: {} } },
            'GET /home': { body: { data: {} } },
        });
        const user = userEvent.setup();
        renderApp('/plans?tab=dates');

        await user.click(await screen.findByRole('button', { name: 'Tambah jadwal' }));
        const dialog = await screen.findByRole('dialog', { name: 'Jadwal baru' });
        await user.type(within(dialog).getByLabelText('Mau ngapain?'), 'Video call');
        await user.type(within(dialog).getByLabelText('Kapan (waktumu)'), '2026-12-07T20:00');
        expect(within(dialog).getByText(/Di tempat dia: .*22\.00/)).toBeInTheDocument();

        await user.click(within(dialog).getByRole('button', { name: 'Simpan' }));
        await waitFor(() =>
            expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ title: 'Video call', kind: 'call', starts_at: '2026-12-07T13:00:00.000Z', note: null }),
        );
    });
});
