<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FinancePocket;
use App\Models\FinanceTransaction;
use App\Support\FinanceOwner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ringkasan keuangan harian satu orang: saldo semua pocket saat ini + arus uang sebulan.
 * Uang yang ditabung dipisah dari pengeluaran, karena uangnya tidak habis.
 */
class FinanceSummaryController extends Controller
{
    /**
     * ?person=me|partner, ?month=YYYY-MM (default bulan ini menurut zona waktu user)
     */
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', FinanceTransaction::class);
        $request->validate(['month' => ['sometimes', 'date_format:Y-m']]);

        $owner = FinanceOwner::from($request);
        $month = (string) $request->input('month', $request->user()->localToday()->format('Y-m'));

        // Satu baris per tanggal + tipe + jenis; semua angka di bawah dijumlahkan dari sini.
        $rows = FinanceTransaction::query()
            ->where('user_id', $owner->id)
            ->inMonth($month)
            ->selectRaw('transaction_date, type, category, SUM(amount) as total')
            ->groupBy('transaction_date', 'type', 'category')
            ->get()
            ->map(fn (FinanceTransaction $row) => [
                'date' => $row->transaction_date->toDateString(),
                'type' => $row->type,
                'category' => $row->category,
                'total' => (int) $row->total,
            ]);

        $income = $rows->where('type', 'income')->sum('total');
        $outgoing = $rows->where('type', 'expense');
        $saved = $outgoing->where('category', FinanceTransaction::SAVINGS)->sum('total');
        $expense = $outgoing->sum('total') - $saved;

        return response()->json(['data' => [
            'month' => $month,
            'balance' => (int) FinancePocket::withTotals()->where('user_id', $owner->id)->get()->sum('balance'),
            'income' => $income,
            'expense' => $expense,
            'saved' => $saved,
            'net' => $income - $expense - $saved,
            'by_category' => $outgoing->groupBy('category')
                ->map(fn ($group, string $category) => ['category' => $category, 'total' => $group->sum('total')])
                ->sortByDesc('total')
                ->values(),
            'by_day' => $rows->groupBy('date')
                ->map(fn ($group, string $date) => [
                    'date' => $date,
                    'income' => $group->where('type', 'income')->sum('total'),
                    'outgoing' => $group->where('type', 'expense')->sum('total'),
                ])
                ->sortByDesc('date')
                ->values(),
        ]]);
    }
}
