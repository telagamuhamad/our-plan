<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\FinancePocketResource;
use App\Models\FinancePocket;
use App\Models\Notification;
use App\Support\FinanceOwner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Pocket keuangan harian. Tiap orang punya pocket sendiri; pasangan hanya bisa melihat.
 */
class FinancePocketController extends Controller
{
    private const LINK = '/finance?person=partner';

    /**
     * ?person=me|partner
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', FinancePocket::class);

        return FinancePocketResource::collection(
            FinancePocket::withTotals()->where('user_id', FinanceOwner::from($request)->id)->orderBy('id')->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', FinancePocket::class);

        $pocket = FinancePocket::create([...$this->validated($request), 'user_id' => $request->user()->id]);

        Notification::toPartnerOf($request->user(), NotificationType::FinanceActivity, 'finance_pocket_created', ['pocket' => $pocket->name], self::LINK);

        return $this->present($pocket)->response()->setStatusCode(201);
    }

    public function update(Request $request, FinancePocket $pocket): FinancePocketResource
    {
        $this->authorize('update', $pocket);

        $pocket->update($this->validated($request, partial: true));

        if ($pocket->wasChanged()) {
            Notification::toPartnerOf($request->user(), NotificationType::FinanceActivity, 'finance_pocket_updated', ['pocket' => $pocket->name], self::LINK);
        }

        return $this->present($pocket);
    }

    /**
     * Catatan transaksinya tetap ada di riwayat dan ringkasan bulanan; setoran ke tabungan tidak berubah.
     */
    public function destroy(Request $request, FinancePocket $pocket): Response
    {
        $this->authorize('delete', $pocket);

        $pocket->delete();

        Notification::toPartnerOf($request->user(), NotificationType::FinanceActivity, 'finance_pocket_deleted', ['pocket' => $pocket->name], self::LINK);

        return response()->noContent();
    }

    private function present(FinancePocket $pocket): FinancePocketResource
    {
        return new FinancePocketResource(FinancePocket::withTotals()->findOrFail($pocket->id));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:50'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:16'],
            'opening_balance' => ['sometimes', 'integer', 'min:0', 'max:999999999999'],
        ]);
    }
}
