<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MissingYouService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tombol "Kangen". Maksimal 10 kali per jam (MissingYouService::HOURLY_LIMIT; 429 + Retry-After bila lewat).
 */
class MissingYouController extends Controller
{
    public function store(Request $request, MissingYouService $service): JsonResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:200']]);
        $user = $request->user();

        if (! $service->canSendMissingYou($user)) {
            return response()->json(
                ['message' => __('api.missing_you.cooldown', ['limit' => MissingYouService::HOURLY_LIMIT])],
                429,
                ['Retry-After' => (string) ($service->getTimeUntilNextAvailable($user) ?? 3600)],
            );
        }

        $notification = $service->sendMissingYou($user, $data['message'] ?? null);

        return response()->json(['data' => [
            'id' => $notification->id,
            'message' => $notification->message,
            'sent_at' => $notification->created_at?->toIso8601String(),
            'remaining_quota' => $service->getRemainingQuota($user),
        ]], 201);
    }
}
