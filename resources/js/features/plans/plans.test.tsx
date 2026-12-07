import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { GalleryItem, MeetingDetail, MeetingStories, MeetingStory, Task } from '@/lib/types';
import { couple, me, partner } from '@/test/fixtures';
import { mockApi, renderApp } from '@/test/utils';

const session = { 'GET /me': { body: { data: me } }, 'GET /couple': { body: { data: couple() } } };

function meeting(overrides: Partial<MeetingDetail> = {}): MeetingDetail {
    return {
        id: 3,
        location: 'Bandung',
        start_date: '2026-12-01',
        end_date: '2026-12-04',
        status: 'done',
        days_until: 0,
        note: null,
        travelling_user_id: 2,
        checklist_ready: 0,
        checklist_total: 3,
        checklist: { departure_transport: false, return_transport: false, rest_place: false },
        created_at: null,
        updated_at: null,
        ...overrides,
    };
}

function story(overrides: Partial<MeetingStory> = {}): MeetingStory {
    return { id: 1, meeting_id: 3, highlight: 'Makan batagor', author: me, is_mine: true, photos: [], created_at: null, updated_at: null, ...overrides };
}

function task(overrides: Partial<Task> = {}): Task {
    return {
        id: 5,
        goal_id: null,
        title: 'Beli tiket kereta',
        description: null,
        priority: 'medium',
        due_date: null,
        assignee: 'me',
        is_completed: false,
        completed_by: null,
        completed_at: null,
        reminder_enabled: false,
        created_by: 1,
        created_at: null,
        updated_at: null,
        ...overrides,
    };
}

describe('plans', () => {
    it('ticks a checklist item right away and saves it', async () => {
        const upcoming = { status: 'upcoming', start_date: '2026-12-20', end_date: '2026-12-22', days_until: 13 } as const;
        const { calls } = mockApi({
            ...session,
            'GET /meetings/3': { body: { data: meeting(upcoming) } },
            'GET /meetings/3/stories': { body: { data: { can_write: false, mine: null, partner: { written: false, story: null } } } },
            'GET /trips': { body: { data: [] } },
            'PATCH /meetings/3': { body: { data: meeting({ ...upcoming, checklist: { departure_transport: true, return_transport: false, rest_place: false }, checklist_ready: 1 }) } },
            'GET /meetings': { body: { data: [] } },
            'GET /home': { body: { data: {} } },
        });
        const user = userEvent.setup();
        renderApp('/plans/meetings/3');

        const ticket = await screen.findByRole('checkbox', { name: 'Tiket berangkat' });
        expect(ticket).toHaveAttribute('aria-checked', 'false');
        await user.click(ticket);

        expect(screen.getByRole('checkbox', { name: 'Tiket berangkat' })).toHaveAttribute('aria-checked', 'true');
        expect(screen.getByText('Persiapan · 1/3')).toBeInTheDocument();
        await waitFor(() => expect(calls.find((call) => call.method === 'PATCH')?.body).toEqual({ is_departure_transport_ready: true }));
        expect(screen.getByText(/Setelah ketemuan dimulai/)).toBeInTheDocument();
    });

    it("keeps the partner's story locked until I write mine", async () => {
        const locked: MeetingStories = { can_write: true, mine: null, partner: { written: true, story: null } };
        const unlocked: MeetingStories = {
            can_write: true,
            mine: story(),
            partner: { written: true, story: story({ id: 2, highlight: 'Hujan-hujanan di Dago', author: partner, is_mine: false }) },
        };
        const { calls } = mockApi({
            ...session,
            'GET /meetings/3': { body: { data: meeting() } },
            'GET /meetings/3/stories': { body: { data: locked } },
            'GET /trips': { body: { data: [] } },
            'PUT /meetings/3/stories/mine': { body: { data: unlocked } },
            'GET /gallery': { body: { data: [], meta: { current_page: 1, has_more: false, per_page: 60 } } },
        });
        const user = userEvent.setup();
        renderApp('/plans/meetings/3');

        expect(await screen.findByText(/Bima sudah menulis\. Tulis ceritamu untuk membukanya\./)).toBeInTheDocument();
        expect(screen.queryByText('Hujan-hujanan di Dago')).not.toBeInTheDocument();

        await user.type(screen.getByRole('textbox', { name: 'Ceritaku' }), 'Makan batagor');
        await user.click(screen.getByRole('button', { name: 'Simpan cerita' }));

        expect(await screen.findByText('Hujan-hujanan di Dago')).toBeInTheDocument();
        expect(screen.getByText('Makan batagor')).toBeInTheDocument();
        expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({ highlight: 'Makan batagor' });
    });

    it('completes a task from the goals tab', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /tasks': { body: { data: [task()] } },
            'GET /goals': { body: { data: [] } },
            'PATCH /tasks/5': { body: { data: task({ is_completed: true }) } },
            'GET /home': { body: { data: {} } },
        });
        const user = userEvent.setup();
        renderApp('/plans?tab=goals');

        const box = await screen.findByRole('checkbox', { name: 'Selesai: Beli tiket kereta' });
        await user.click(box);

        expect(box).toHaveAttribute('aria-checked', 'true');
        await waitFor(() => expect(calls.find((call) => call.method === 'PATCH')?.body).toEqual({ is_completed: true }));
    });

    it('groups gallery photos per month and links back to the source', async () => {
        const item = (overrides: Partial<GalleryItem>): GalleryItem => ({
            key: 'moment-1',
            id: 1,
            source: 'moment',
            parent_id: 31,
            parent_title: null,
            meeting_id: null,
            caption: 'Senja',
            url: '/photo.webp',
            thumb_url: '/thumb.webp',
            width: 800,
            height: 600,
            taken_at: '2026-12-05T10:00:00Z',
            ...overrides,
        });
        mockApi({
            ...session,
            'GET /gallery': {
                body: {
                    data: [item({}), item({ key: 'trip-2', id: 2, source: 'trip', parent_id: 7, parent_title: 'Kawah Putih', caption: null, taken_at: '2026-11-20T03:00:00Z' })],
                    meta: { current_page: 1, has_more: false, per_page: 60 },
                },
            },
        });
        const user = userEvent.setup();
        renderApp('/gallery');

        const december = await screen.findByRole('region', { name: 'Desember 2026' });
        expect(within(december).getAllByRole('img')).toHaveLength(1);
        expect(screen.getByRole('region', { name: 'November 2026' })).toBeInTheDocument();

        await user.click(screen.getByRole('img', { name: 'Kawah Putih' }));
        const dialog = await screen.findByRole('dialog', { name: 'Kawah Putih' });
        expect(within(dialog).getByRole('link', { name: /Buka Kawah Putih/ })).toHaveAttribute('href', '/plans/trips/7');
    });
});
