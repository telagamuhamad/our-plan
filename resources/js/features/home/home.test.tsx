import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Mood, UserStatus } from '@/lib/types';
import { couple, home, me, question } from '@/test/fixtures';
import { mockApi, renderApp } from '@/test/utils';

const session = { 'GET /me': { body: { data: me } }, 'GET /couple': { body: { data: couple() } } };

function mood(overrides: Partial<Mood> = {}): Mood {
    return { id: 1, user_id: 1, is_mine: true, date: '2026-12-07', mood: 'loved', emoji: '❤️', label: 'Sayang', note: null, updated: false, created_at: null, updated_at: null, ...overrides };
}

describe('home', () => {
    it('shows both clocks, the partner status, and the unread badge', async () => {
        const partnerStatus: UserStatus = { user_id: 2, status: 'work', emoji: '💼', label: 'Kerja', note: 'Meeting', expires_at: '2026-12-07T10:00:00Z', updated_at: null };
        mockApi({ ...session, 'GET /home': { body: { data: home({ partner_status: partnerStatus, unread_notifications: 3 }) } } });
        renderApp('/');

        expect(await screen.findByRole('heading', { name: 'Ayu' })).toBeInTheDocument();
        expect(screen.getByText('1.027')).toBeInTheDocument();
        expect(screen.getByText(/Kerja/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Notifikasi.*3/ })).toHaveAttribute('href', '/notifications');
    });

    it('checks in a mood with one tap', async () => {
        const { calls } = mockApi({ ...session, 'GET /home': { body: { data: home() } }, 'PUT /moods/today': { body: { data: mood() } } });
        const user = userEvent.setup();
        renderApp('/');

        const moods = await screen.findByRole('radiogroup', { name: 'Mood kamu hari ini' });
        await user.click(within(moods).getByRole('radio', { name: 'Sayang' }));

        await waitFor(() => expect(within(moods).getByRole('radio', { name: 'Sayang' })).toHaveAttribute('aria-checked', 'true'));
        expect(calls.find((call) => call.path === '/moods/today')?.body).toMatchObject({ mood: 'loved' });
        expect(await screen.findByText('Tersimpan. Bima akan melihatnya.')).toBeInTheDocument();
    });

    it('opens today’s question from ?sheet=question and reveals the partner answer after answering', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /home': { body: { data: home({ question_today: question({ partner_answered: true }) }) } },
            'PUT /questions/5/answer': {
                body: { data: question({ my_answer: 'Sempurna', my_answered_at: 'x', partner_answered: true, partner_answer: 'Kangen kamu', both_answered: true }) },
            },
        });
        const user = userEvent.setup();
        const { router } = renderApp('/?sheet=question');

        const dialog = await screen.findByRole('dialog');
        expect(within(dialog).queryByText('Kangen kamu')).not.toBeInTheDocument();

        await user.type(within(dialog).getByLabelText('Jawabanmu'), 'Sempurna');
        await user.click(within(dialog).getByRole('button', { name: 'Kirim jawaban' }));

        expect(await within(dialog).findByText('Kangen kamu')).toBeInTheDocument();
        expect(calls.find((call) => call.path === '/questions/5/answer')?.body).toMatchObject({ answer: 'Sempurna', answer_mode: 'app' });
        expect(router.state.location.search).toBe('?sheet=question');
    });

    it('sends “Kangen” and explains the hourly limit', async () => {
        let sent = 0;
        mockApi({
            ...session,
            'GET /home': { body: { data: home() } },
            'POST /missing-you': () =>
                ++sent === 1
                    ? { status: 201, body: { data: { id: 1, message: 'x', sent_at: null, remaining_quota: 9 } } }
                    : { status: 429, body: { message: 'Sudah 10 kali dalam satu jam. Coba lagi nanti ya.' } },
        });
        const user = userEvent.setup();
        renderApp('/');

        const button = await screen.findByRole('button', { name: /Kangen/ });
        await user.click(button);
        expect(await screen.findByText('Terkirim! Bima pasti senang 💗')).toBeInTheDocument();

        await waitFor(() => expect(button).toBeEnabled());
        await user.click(button);
        expect(await screen.findByText('Sudah 10 kali dalam satu jam. Coba lagi nanti ya.')).toBeInTheDocument();
    });
});
