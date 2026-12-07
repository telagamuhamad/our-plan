import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Moment } from '@/lib/types';
import { comment, couple, me, moment } from '@/test/fixtures';
import { mockApi, renderApp } from '@/test/utils';

const session = { 'GET /me': { body: { data: me } }, 'GET /couple': { body: { data: couple() } } };
const page = (data: Moment[], next: string | null = null) => ({ body: { data, meta: { next_cursor: next, prev_cursor: null, per_page: 15 } } });

describe('moments', () => {
    it('shows the feed and reacts optimistically, tapping again removes the reaction', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /moments': page([moment({ comments_count: 2 })]),
            'PUT /moments/31/reaction': { body: { data: { summary: { heart: 1 }, mine: 'heart' } } },
            'DELETE /moments/31/reaction': { status: 204 },
        });
        const user = userEvent.setup();
        renderApp('/moments');

        const card = await screen.findByRole('article', { name: 'Momen dari Bima' });
        expect(within(card).getByText('Hujan di sini, kangen ngopi bareng.')).toBeInTheDocument();

        await user.click(within(card).getByRole('button', { name: 'Suka' }));
        expect(within(card).getByRole('button', { name: 'Suka, 1' })).toHaveAttribute('aria-pressed', 'true');
        await waitFor(() => expect(calls.some((call) => call.method === 'PUT' && call.path === '/moments/31/reaction')).toBe(true));

        await user.click(within(card).getByRole('button', { name: 'Suka, 1' }));
        expect(within(card).getByRole('button', { name: 'Suka' })).toHaveAttribute('aria-pressed', 'false');
        await waitFor(() => expect(calls.some((call) => call.method === 'DELETE')).toBe(true));
    });

    it('posts a text moment from the compose sheet (?compose=1) and puts it on top', async () => {
        const posted = moment({ id: 40, content: 'Makan siang pakai sambal 🌶️', author: me, is_mine: true });
        const { calls } = mockApi({ ...session, 'GET /moments': page([moment()]), 'POST /moments': { status: 201, body: { data: posted } } });
        const user = userEvent.setup();
        const { router } = renderApp('/moments?compose=1');

        const dialog = await screen.findByRole('dialog', { name: 'Bagikan momen' });
        const send = within(dialog).getByRole('button', { name: 'Kirim' });
        expect(send).toBeDisabled();

        await user.type(within(dialog).getByLabelText('Tulis momen'), 'Makan siang pakai sambal 🌶️');
        await user.click(send);

        const mine = await screen.findByRole('article', { name: 'Momen dari kamu' });
        expect(screen.getAllByRole('article')[0]).toBe(mine);
        await waitFor(() => expect(router.state.location.search).toBe(''));

        const body = calls.find((call) => call.method === 'POST' && call.path === '/moments')?.body as FormData;
        expect(body.get('type')).toBe('text');
        expect(body.get('content')).toBe('Makan siang pakai sambal 🌶️');
        expect(body.has('attachment')).toBe(false);
    });

    it('shows comments on the detail page and adds one', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /moments/31': { body: { data: moment({ comments_count: 1 }) } },
            'GET /moments/31/comments': { body: { data: [comment({ id: 1, content: 'Sama!', author: couple().partner!, is_mine: false })] } },
            'POST /moments/31/comments': { status: 201, body: { data: comment({ id: 2, content: 'Nanti kita ngopi bareng' }) } },
        });
        const user = userEvent.setup();
        renderApp('/moments/31');

        expect(await screen.findByText('Sama!')).toBeInTheDocument();
        await user.type(screen.getByLabelText('Tulis komentar'), 'Nanti kita ngopi bareng');
        await user.click(screen.getByRole('button', { name: 'Kirim komentar' }));

        expect(await screen.findByText('Nanti kita ngopi bareng')).toBeInTheDocument();
        expect(screen.getByLabelText('Tulis komentar')).toHaveValue('');
        expect(screen.getByRole('heading', { name: 'Komentar (2)' })).toBeInTheDocument();
        expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ content: 'Nanti kita ngopi bareng' });
    });

    it('lets the author delete their moment after confirming', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /moments/31': { body: { data: moment({ author: me, is_mine: true }) } },
            'GET /moments/31/comments': { body: { data: [] } },
            'DELETE /moments/31': { status: 204 },
            'GET /moments': page([]),
        });
        const user = userEvent.setup();
        const { router } = renderApp('/moments/31');

        await user.click(await screen.findByRole('button', { name: 'Hapus momen' }));
        await user.click(within(await screen.findByRole('dialog', { name: 'Hapus momen ini?' })).getByRole('button', { name: 'Hapus' }));

        await waitFor(() => expect(router.state.location.pathname).toBe('/moments'));
        expect(calls.some((call) => call.method === 'DELETE' && call.path === '/moments/31')).toBe(true);
    });
});
