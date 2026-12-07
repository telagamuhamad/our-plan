import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Saving, SavingsInsights, SavingsSummary } from '@/lib/types';
import { couple, me } from '@/test/fixtures';
import { mockApi, renderApp } from '@/test/utils';
import { niceMax } from './InsightsChart';

const session = { 'GET /me': { body: { data: me } }, 'GET /couple': { body: { data: couple() } } };

function saving(overrides: Partial<Saving> = {}): Saving {
    return {
        id: 4,
        name: 'Tiket ke Bali',
        category_id: null,
        category: null,
        owner_id: 1,
        is_shared: false,
        target_amount: 2_000_000,
        current_amount: 500_000,
        remaining_amount: 1_500_000,
        progress: 25,
        target_date: null,
        days_remaining: null,
        suggested_monthly_amount: null,
        status: 'on_track',
        is_completed: false,
        completed_at: null,
        created_at: null,
        updated_at: null,
        ...overrides,
    };
}

const summary: SavingsSummary = {
    total_saved: 500_000,
    total_target: 2_000_000,
    counts: { active: 1, completed: 0, overdue: 0 },
    by_category: [],
    contributions: { me: 300_000, partner: 200_000 },
};

const insights: SavingsInsights = {
    months: [
        { month: '2026-11', deposits: 300_000, withdrawals: 0, net: 300_000, by_person: { me: 300_000, partner: 0 } },
        { month: '2026-12', deposits: 200_000, withdrawals: 50_000, net: 150_000, by_person: { me: 0, partner: 200_000 } },
    ],
    totals: { deposits: 500_000, withdrawals: 50_000, net: 450_000, me: 300_000, partner: 200_000 },
    average_monthly_deposit: 250_000,
    best_month: '2026-11',
};

const listApi = {
    ...session,
    'GET /savings/summary': { body: { data: summary } },
    'GET /savings/insights': { body: { data: insights } },
    'GET /savings': { body: { data: [saving()] } },
};

afterEach(() => vi.restoreAllMocks());

describe('savings', () => {
    it('shows totals, both contributions, and the chart with a table view', async () => {
        const user = userEvent.setup();
        mockApi(listApi);
        renderApp('/savings');

        expect(await screen.findByText('Rp 500.000', { selector: 'p' })).toBeInTheDocument();
        expect(screen.getByText('Rp 300.000', { selector: 'dd' })).toBeInTheDocument();
        expect(await screen.findByText('November 2026')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Desember 2026: aku Rp 0, Bima Rp 200.000' })).toBeInTheDocument();

        await user.click(screen.getByText('Lihat sebagai tabel'));
        const table = screen.getByRole('table');
        const december = within(table).getByRole('row', { name: /Des 2026/ });
        expect(within(december).getAllByRole('cell').map((cell) => cell.textContent)).toEqual(['0', '200 rb', '50 rb']);

        expect(screen.getByRole('link', { name: /Tiket ke Bali/ })).toHaveAttribute('href', '/savings/4');
    });

    it('records a deposit with a formatted amount field', async () => {
        const { calls } = mockApi({
            ...session,
            'GET /savings/4': { body: { data: saving() } },
            'GET /savings/4/transactions': { body: { data: [] } },
            'GET /recurring-savings': { body: { data: [] } },
            'POST /savings/4/transactions': { status: 201, body: { data: { transaction: {}, saving: saving({ current_amount: 650_000 }) } } },
            'GET /home': { body: { data: {} } },
        });
        const user = userEvent.setup();
        renderApp('/savings/4');

        await user.click(await screen.findByRole('button', { name: 'Setor' }));
        const dialog = await screen.findByRole('dialog', { name: 'Setor' });
        const amount = within(dialog).getByLabelText('Jumlah');
        await user.type(amount, '150000');
        expect(amount).toHaveValue('Rp 150.000');

        await user.click(within(dialog).getByRole('button', { name: 'Setor' }));
        await waitFor(() => expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ type: 'deposit', amount: 150_000, note: null }));
    });

    it('downloads the CSV export', async () => {
        const createUrl = vi.fn(() => 'blob:csv');
        Object.assign(URL, { createObjectURL: createUrl, revokeObjectURL: vi.fn() });
        const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
        const { calls } = mockApi({ ...listApi, 'GET /savings/export': { body: {} } });
        const user = userEvent.setup();
        renderApp('/savings');

        await user.click(await screen.findByRole('button', { name: 'Unduh CSV' }));

        await waitFor(() => expect(click).toHaveBeenCalled());
        expect(calls.some((call) => call.path === '/savings/export')).toBe(true);
        expect(createUrl).toHaveBeenCalled();
    });

    it('rounds the chart axis to a friendly number', () => {
        expect(niceMax(0)).toBe(100_000);
        expect(niceMax(130_000)).toBe(200_000);
        expect(niceMax(2_100_000)).toBe(2_500_000);
        expect(niceMax(4_000_000)).toBe(5_000_000);
    });
});
