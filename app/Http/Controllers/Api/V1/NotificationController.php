<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\NotificationResource;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Notifikasi milik user login (bukan seluruh couple).
 */
class NotificationController extends Controller
{
    /**
     * Cursor pagination, terbaru dulu. ?unread=1 untuk yang belum dibaca saja.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['unread' => ['sometimes', 'boolean']]);

        $notifications = $this->mine($request)
            ->with('actor')
            ->when($request->boolean('unread'), fn ($q) => $q->where('is_read', false))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($this->perPage($request));

        return NotificationResource::collection($notifications);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['count' => $this->mine($request)->where('is_read', false)->count()]]);
    }

    /**
     * Tandai dibaca: { "ids": [1, 2] } atau { "all": true }.
     */
    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required_without:all', 'array', 'max:200'],
            'ids.*' => ['integer'],
            'all' => ['exclude_with:ids', 'required_without:ids', 'accepted'],
        ]);

        $updated = $this->mine($request)
            ->where('is_read', false)
            ->when(! isset($data['all']), fn ($q) => $q->whereKey($data['ids']))
            ->update(['is_read' => true, 'read_at' => now()]);

        return response()->json(['data' => ['updated' => $updated]]);
    }

    public function destroy(Notification $notification): Response
    {
        $this->authorize('delete', $notification);

        $notification->delete();

        return response()->noContent();
    }

    private function mine(Request $request)
    {
        return Notification::query()->where('user_id', $request->user()->id);
    }
}
