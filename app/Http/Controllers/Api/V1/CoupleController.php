<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CoupleResource;
use App\Models\Couple;
use App\Repositories\CoupleRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pairing: buat undangan → pasangan bergabung dengan kode → keduanya konfirmasi → aktif.
 */
class CoupleController extends Controller
{
    public function __construct(private CoupleRepository $couples) {}

    /**
     * Couple milik user login. `data: null` bila belum pairing.
     */
    public function show(Request $request): JsonResponse
    {
        $couple = $request->user()->couple;

        return response()->json(['data' => $couple ? new CoupleResource($couple) : null]);
    }

    public function invite(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->couple_id !== null, 409, __('api.couple.already_paired'));

        $couple = $this->couples->createInviteCode($user);

        return (new CoupleResource($couple->fresh()))->response()->setStatusCode(201);
    }

    public function join(Request $request): CoupleResource
    {
        $request->merge(['invite_code' => strtoupper(trim((string) $request->input('invite_code')))]);
        $request->validate(['invite_code' => ['required', 'string', 'size:6']]);

        $user = $request->user();
        abort_if($user->couple_id !== null, 409, __('api.couple.already_paired'));

        $couple = DB::transaction(function () use ($request, $user) {
            $couple = Couple::where('invite_code', $request->input('invite_code'))->lockForUpdate()->first();

            if ($couple === null || (int) $couple->user_one_id === (int) $user->id) {
                throw ValidationException::withMessages([
                    'invite_code' => $couple === null ? __('api.couple.invalid_code') : __('api.couple.own_code'),
                ]);
            }

            abort_if($couple->user_two_id !== null, 409, __('api.couple.code_used'));

            $couple->update(['user_two_id' => $user->id]);
            $user->update(['couple_id' => $couple->id]);

            return $couple;
        });

        return new CoupleResource($couple->fresh());
    }

    /**
     * Konfirmasi pairing. Couple diambil dari user login, bukan dari input.
     */
    public function confirm(Request $request): CoupleResource
    {
        $user = $request->user();
        $couple = $this->requireCouple($request);

        abort_if($couple->isActive(), 409, __('api.couple.already_active'));
        abort_if($couple->user_two_id === null, 409, __('api.couple.partner_missing'));
        abort_if($couple->hasConfirmed($user), 409, __('api.couple.already_confirmed'));

        $column = $couple->isUserOne($user) ? 'user_one_confirmed_at' : 'user_two_confirmed_at';
        $couple->update([$column => now()]);

        if ($couple->canBeActivated()) {
            $couple->update(['status' => 'active']);
        }

        return new CoupleResource($couple->fresh());
    }

    public function update(Request $request): CoupleResource
    {
        $couple = $this->requireCouple($request);

        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            // "Hari ini" menurut zona waktu user, bukan UTC server.
            'together_since' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.$request->user()->localToday()->toDateString()],
        ]);

        $couple->update($data);

        return new CoupleResource($couple->fresh());
    }

    /**
     * Putus pairing: kedua user dilepas dari couple, data couple tetap tersimpan (soft delete).
     */
    public function destroy(Request $request): Response
    {
        $this->requireCouple($request);

        $this->couples->leaveCouple($request->user());

        return response()->noContent();
    }

    private function requireCouple(Request $request): Couple
    {
        $couple = $request->user()->couple;
        abort_if($couple === null, 404, __('api.couple.not_paired'));

        return $couple;
    }
}
