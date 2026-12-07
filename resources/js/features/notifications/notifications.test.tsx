import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { AppNotification } from '@/lib/types';
import { couple, home, me, moment, partner } from '@/test/fixtures';
import { mockApi, renderApp } from '@/test/utils';

const session = { 'GET /me': { body: { data: me } }, 'GET /couple': { body: { data: couple() } } };

function notification(overrides: Partial<AppNotification>): AppNotification {
    return { id: 1, type: 'missing_you', message: 'Bima lagi kangen kamu 💗', moment_id: null, path: '/', actor: partner, is_read: false, read_at: null, created_at: new Date().toISOString(), ...overrides };
}

describe('notifications', () => {
    it('marks a notification read when tapped and opens what it points to', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /notifications': {
                body: {
                    data: [notification({ id: 7, type: 'comment', message: 'Bima berkomentar: "Lucu"', moment_id: 31, path: '/moments/31' }), notification({ id: 6, is_read: true })],
                    meta: { next_cursor: null, prev_cursor: null, per_page: 30 },
                },
            },
            'POST /notifications/read': { body: { data: { updated: 1 } } },
            'GET /moments/31': { body: { data: moment() } },
            'GET /moments/31/comments': { body: { data: [] } },
        });
        const user = userEvent.setup();
        const { router } = renderApp('/notifications');

        expect(await screen.findByText('Bima lagi kangen kamu 💗')).toBeInTheDocument();
        expect(screen.getAllByText('Belum dibaca')).toHaveLength(1);

        await user.click(screen.getByRole('button', { name: /Bima berkomentar/ }));

        await waitFor(() => expect(router.state.location.pathname).toBe('/moments/31'));
        expect(calls.find((call) => call.path === '/notifications/read')?.body).toEqual({ ids: [7] });
    });

    it('marks everything read at once', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /home': { body: { data: home() } },
            'GET /notifications': { body: { data: [notification({ id: 1 }), notification({ id: 2 })], meta: { next_cursor: null, prev_cursor: null, per_page: 30 } } },
            'POST /notifications/read': { body: { data: { updated: 2 } } },
        });
        const user = userEvent.setup();
        renderApp('/notifications');

        await user.click(await screen.findByRole('button', { name: 'Baca semua' }));

        await waitFor(() => expect(screen.queryByText('Belum dibaca')).not.toBeInTheDocument());
        expect(screen.queryByRole('button', { name: 'Baca semua' })).not.toBeInTheDocument();
        expect(calls.find((call) => call.path === '/notifications/read')?.body).toEqual({ all: true });
    });
});
