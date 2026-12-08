<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\StatusResource;
use App\Models\Notification;
use App\Models\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Status kesibukan (Kerja, Di jalan, Tidur, Free, Kangen) yang hilang sendiri.
 * "Tidur" juga menunda push ke user ini sampai statusnya berakhir.
 */
class StatusController extends Controller
{
    /**
     * Status aktif milikku dan pasangan (null bila tidak ada / sudah lewat).
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $partner = $user->partner();

        return response()->json(['data' => [
            'me' => $this->resource($user->activeStatus()),
            'partner' => $this->resource($partner?->activeStatus()),
            'options' => collect(UserStatus::STATUSES)
                ->map(fn (array $s, string $key) => ['status' => $key, 'emoji' => $s['emoji'], 'label' => $s['label'], 'default_minutes' => $s['minutes']])
                ->values(),
        ]]);
    }

    /**
     * Pasang status. `minutes` opsional (15–1440); default per status, "Tidur" malam sampai 07:00 lokal.
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(UserStatus::STATUSES))],
            'note' => ['nullable', 'string', 'max:80'],
            'minutes' => ['nullable', 'integer', 'min:15', 'max:'.UserStatus::MAX_MINUTES],
        ]);

        $user = $request->user();
        $previous = $user->activeStatus()?->status;

        $status = UserStatus::updateOrCreate(['user_id' => $user->id], [
            'status' => $data['status'],
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
            'expires_at' => isset($data['minutes'])
                ? now()->addMinutes($data['minutes'])
                : UserStatus::defaultExpiry($data['status'], $user),
        ]);

        // Kabari pasangan saat status berganti (bukan tiap ganti catatan). "Free" punya teks ajakannya sendiri.
        if ($data['status'] !== 'free' && $data['status'] !== $previous) {
            $meta = UserStatus::STATUSES[$data['status']];
            Notification::toPartnerOf($user, NotificationType::StatusUpdate, 'status', [
                'emoji' => $meta['emoji'],
                'label' => $meta['label'].($status->note ? " · {$status->note}" : ''),
            ]);
        }

        if ($data['status'] === 'free' && $previous !== 'free' && ($partner = $user->partner())) {
            Notification::create([
                'user_id' => $partner->id,
                'couple_id' => $user->couple_id,
                'type' => NotificationType::PartnerFree,
                'actor_id' => $user->id,
                'message' => __('api.status.free_message', ['name' => $user->name]).($status->note ? " · {$status->note}" : ''),
                'link' => '/',
            ]);
        }

        // PUT selalu 200 (status menimpa yang lama), walau barisnya baru dibuat.
        return (new StatusResource($status))->response()->setStatusCode(200);
    }

    public function destroy(Request $request): Response
    {
        UserStatus::where('user_id', $request->user()->id)->delete();

        return response()->noContent();
    }

    private function resource(?UserStatus $status): ?StatusResource
    {
        return $status ? new StatusResource($status) : null;
    }
}
