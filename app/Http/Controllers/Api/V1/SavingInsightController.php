<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Saving;
use App\Models\SavingTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Insight tabungan (pengganti 14 endpoint savings-analytics/comparison lama) + ekspor CSV.
 * Transfer antar-tabungan tidak dihitung: uangnya hanya berpindah tempat.
 */
class SavingInsightController extends Controller
{
    private const TYPE_LABELS = ['deposit' => 'Setoran', 'withdrawal' => 'Penarikan', 'transfer' => 'Pindah'];

    /**
     * ?months=6 (3–24): setoran & penarikan per bulan (bulan menurut zona waktu user),
     * setoran dibagi per orang ("kontribusi bersama").
     */
    public function insights(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Saving::class);
        $request->validate(['months' => ['sometimes', 'integer', 'min:3', 'max:24']]);

        $user = $request->user();
        $partnerId = $user->partner()?->id;
        $tz = $user->timezone ?: config('app.timezone');
        $count = $request->integer('months', 6);

        $firstMonth = CarbonImmutable::now($tz)->startOfMonth()->subMonths($count - 1);
        $months = collect(range(0, $count - 1))->mapWithKeys(fn (int $i) => [
            $firstMonth->addMonths($i)->format('Y-m') => ['deposits' => 0, 'withdrawals' => 0, 'me' => 0, 'partner' => 0],
        ])->all();

        SavingTransaction::query()
            ->whereIn('type', ['deposit', 'withdrawal'])
            ->where('created_at', '>=', $firstMonth->utc())
            ->get(['type', 'amount', 'actor_user_id', 'created_at'])
            ->each(function (SavingTransaction $tx) use (&$months, $tz, $user, $partnerId) {
                $key = $tx->created_at->clone()->setTimezone($tz)->format('Y-m');
                if (! isset($months[$key])) {
                    return;
                }

                if ($tx->type === 'withdrawal') {
                    $months[$key]['withdrawals'] += $tx->amount;

                    return;
                }

                $months[$key]['deposits'] += $tx->amount;
                if ((int) $tx->actor_user_id === (int) $user->id) {
                    $months[$key]['me'] += $tx->amount;
                } elseif ($partnerId !== null && (int) $tx->actor_user_id === (int) $partnerId) {
                    $months[$key]['partner'] += $tx->amount;
                }
            });

        $series = collect($months)->map(fn (array $m, string $month) => [
            'month' => $month,
            'deposits' => $m['deposits'],
            'withdrawals' => $m['withdrawals'],
            'net' => $m['deposits'] - $m['withdrawals'],
            'by_person' => ['me' => $m['me'], 'partner' => $m['partner']],
        ])->values();

        $best = $series->sortByDesc('deposits')->first();

        return response()->json(['data' => [
            'months' => $series,
            'totals' => [
                'deposits' => $series->sum('deposits'),
                'withdrawals' => $series->sum('withdrawals'),
                'net' => $series->sum('net'),
                'me' => $series->sum('by_person.me'),
                'partner' => $series->sum('by_person.partner'),
            ],
            'average_monthly_deposit' => (int) round($series->avg('deposits')),
            'best_month' => $best && $best['deposits'] > 0 ? $best['month'] : null,
        ]]);
    }

    /**
     * Semua transaksi sebagai CSV (UTF-8 + BOM supaya Excel membaca huruf dengan benar).
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Saving::class);

        $user = $request->user();
        $tz = $user->timezone ?: config('app.timezone');
        $names = collect([$user, $user->partner()])->filter()->mapWithKeys(fn ($u) => [$u->id => $u->name]);
        $filename = 'tabungan-'.CarbonImmutable::now($tz)->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($tz, $names) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Tanggal', 'Tabungan', 'Jenis', 'Jumlah', 'Oleh', 'Catatan'], escape: '');

            SavingTransaction::query()
                ->with(['savingData' => fn ($q) => $q->withTrashed()])
                ->orderBy('created_at')
                ->orderBy('id')
                ->lazy(500)
                ->each(fn (SavingTransaction $tx) => fputcsv($out, [
                    $tx->created_at?->clone()->setTimezone($tz)->format('Y-m-d H:i'),
                    self::safeCell($tx->savingData?->name),
                    self::TYPE_LABELS[$tx->type] ?? $tx->type,
                    $tx->type === 'withdrawal' ? -$tx->amount : $tx->amount,
                    $names[$tx->actor_user_id] ?? '',
                    self::safeCell($tx->note),
                ], escape: ''));

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Cegah CSV/formula injection saat dibuka di Excel/Sheets.
     */
    private static function safeCell(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
