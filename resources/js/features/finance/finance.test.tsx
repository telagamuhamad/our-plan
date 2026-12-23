import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { todayIn } from '@/lib/format';
import type { FinancePocket, FinanceSummary, FinanceTransaction } from '@/lib/types';
import { couple, me } from '@/test/fixtures';
import { mockApi, renderApp } from '@/test/utils';
import { shiftMonth } from './FinancePage';

const today = todayIn('Asia/Jakarta');
const pocket: FinancePocket = { id: 3, name: 'Jajan', icon: '🧋', opening_balance: 100_000, income_total: 0, expense_total: 25_000, balance: 75_000, is_mine: true };

function transaction(overrides: Partial<FinanceTransaction> = {}): FinanceTransaction {
    return {
        id: 8,
        type: 'expense',
        category: 'food',
        name: 'Makan siang',
        amount: 25_000,
        transaction_date: today,
        pocket_id: 3,
        pocket: { id: 3, name: 'Jajan', icon: '🧋' },
        saving_id: null,
        saving: null,
        is_mine: true,
        created_at: null,
        ...overrides,
    };
}

const summary: FinanceSummary = {
    month: today.slice(0, 7),
    balance: 75_000,
    income: 500_000,
    expense: 25_000,
    saved: 300_000,
    net: 175_000,
    by_category: [
        { category: 'savings', total: 300_000 },
        { category: 'food', total: 25_000 },
    ],
    by_day: [{ date: today, income: 500_000, outgoing: 325_000 }],
};

const page = (data: FinanceTransaction[]) => ({ body: { data, meta: { current_page: 1, last_page: 1 } } });
const financeApi = {
    'GET /me': { body: { data: me } },
    'GET /couple': { body: { data: couple() } },
    'GET /finance/summary': { body: { data: summary } },
    'GET /finance/pockets': { body: { data: [pocket] } },
    'GET /finance/transactions': page([transaction()]),
};

afterEach(() => vi.restoreAllMocks());

describe('finance', () => {
    it('shows the balance, monthly figures, categories, pockets and daily totals', async () => {
        mockApi(financeApi);
        renderApp('/finance');

        expect(await screen.findByText('Rp 175.000', { selector: 'dd' })).toBeInTheDocument();
        expect(screen.getByText('Rp 300.000', { selector: 'dd' })).toBeInTheDocument();
        expect(screen.getByText('Selisih bulan ini')).toBeInTheDocument();
        expect(screen.getByText('masuk − keluar − ditabung')).toBeInTheDocument();
        expect(screen.getByText('92%')).toBeInTheDocument();
        expect(await screen.findByRole('button', { name: /Jajan\s*Rp 75\.000/ })).toBeInTheDocument();
        expect(await screen.findByRole('button', { name: /Makan siang/ })).toBeInTheDocument();
        expect(screen.getByText('−Rp 325.000')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Bulan berikutnya' })).toBeDisabled();
    });

    it('records an expense into a chosen saving', async () => {
        const saving = { id: 4, name: 'Tiket ke Bali', current_amount: 500_000, is_completed: false };
        const { calls } = mockApi({
            ...financeApi,
            'GET /savings': { body: { data: [saving, { ...saving, id: 5, name: 'Sudah tercapai', is_completed: true }] } },
            'POST /finance/transactions': { status: 201, body: { data: transaction() } },
        });
        const user = userEvent.setup();
        renderApp('/finance');

        await user.click(await screen.findByRole('button', { name: 'Catat keuangan' }));
        const dialog = within(await screen.findByRole('dialog', { name: 'Catat keuangan' }));
        await user.type(dialog.getByLabelText('Jumlah'), '300000');
        expect(dialog.queryByLabelText('Untuk tabungan apa?')).not.toBeInTheDocument();
        await user.click(dialog.getByRole('radio', { name: /Tabungan/ }));
        await dialog.findByRole('option', { name: 'Tiket ke Bali' });
        expect(dialog.queryByRole('option', { name: 'Sudah tercapai' })).not.toBeInTheDocument();
        await user.selectOptions(dialog.getByLabelText('Untuk tabungan apa?'), '4');
        await user.click(dialog.getByRole('button', { name: 'Simpan' }));

        await waitFor(() =>
            expect(calls.find((call) => call.method === 'POST')?.body).toEqual({
                type: 'expense',
                category: 'savings',
                name: 'Nabung',
                amount: 300_000,
                pocket_id: 3,
                transaction_date: today,
                saving_id: 4,
            }),
        );
    });

    it('drops a category that does not fit when switching to income, and shows server errors', async () => {
        const { calls } = mockApi({ ...financeApi, 'POST /finance/transactions': { status: 422, body: { message: 'Validasi gagal.', errors: { category: ['jenis wajib diisi.'] } } } });
        const user = userEvent.setup();
        renderApp('/finance');

        await user.click(await screen.findByRole('button', { name: 'Catat keuangan' }));
        const dialog = within(await screen.findByRole('dialog', { name: 'Catat keuangan' }));
        await user.click(dialog.getByRole('radio', { name: /Transportasi/ }));
        await user.click(dialog.getByRole('radio', { name: 'Pemasukan' }));
        await user.click(dialog.getByRole('button', { name: 'Simpan' }));

        expect(await dialog.findByText('jenis wajib diisi.')).toBeInTheDocument();
        expect(calls.find((call) => call.method === 'POST')?.body).toMatchObject({ type: 'income', category: null });
    });

    it('creates the first pocket from the empty state', async () => {
        const { calls } = mockApi({
            ...financeApi,
            'GET /finance/pockets': { body: { data: [] } },
            'GET /finance/transactions': page([]),
            'POST /finance/pockets': { status: 201, body: { data: pocket } },
        });
        const user = userEvent.setup();
        renderApp('/finance');

        await user.click(await screen.findByRole('button', { name: 'Buat pocket' }));
        const dialog = within(await screen.findByRole('dialog', { name: 'Pocket baru' }));
        await user.type(dialog.getByLabelText('Nama pocket'), 'Jajan');
        await user.type(dialog.getByLabelText('Saldo awal'), '100000');
        await user.click(dialog.getByRole('button', { name: 'Simpan' }));

        await waitFor(() => expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ name: 'Jajan', icon: null, opening_balance: 100_000 }));
    });

    it('explains why a used savings deposit cannot be deleted', async () => {
        const message = 'Saldo tabungan "Bali" sudah terpakai.';
        mockApi({
            ...financeApi,
            'GET /finance/transactions': page([transaction({ category: 'savings', name: 'Nabung', saving_id: 4, saving: { id: 4, name: 'Bali' } })]),
            'GET /savings': { body: { data: [] } },
            'DELETE /finance/transactions/8': { status: 422, body: { message: 'Validasi gagal.', errors: { amount: [message] } } },
        });
        const user = userEvent.setup();
        renderApp('/finance');

        await user.click(await screen.findByRole('button', { name: /Nabung/ }));
        await user.click(await screen.findByRole('button', { name: 'Hapus catatan' }));
        const confirm = within(await screen.findByRole('dialog', { name: 'Hapus catatan ini?' }));
        expect(confirm.getByText(/Saldo tabungan Bali ikut berkurang Rp 25.000/)).toBeInTheDocument();
        await user.click(confirm.getByRole('button', { name: 'Hapus' }));

        expect(await screen.findByText(message)).toBeInTheDocument();
    });

    it('is read-only for the partner view opened from a notification', async () => {
        const { fetchMock } = mockApi({
            ...financeApi,
            'GET /finance/pockets': { body: { data: [{ ...pocket, is_mine: false }] } },
            'GET /finance/transactions': page([transaction({ is_mine: false })]),
        });
        renderApp('/finance?person=partner&month=2026-11');

        expect(await screen.findByText('Makan siang')).toBeInTheDocument();
        expect(screen.getByText('Uang masuk dan keluar Bima')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Makan siang|Jajan|Tambah pocket|Catat keuangan/ })).not.toBeInTheDocument();
        expect(fetchMock.mock.calls.some(([url]) => String(url).includes('/finance/summary?person=partner&month=2026-11'))).toBe(true);
    });

    it('moves between months across years', () => {
        expect(shiftMonth('2026-01', -1)).toBe('2025-12');
        expect(shiftMonth('2026-12', 1)).toBe('2027-01');
    });
});
