<?php

namespace App\Http\Resources\V1;

use App\Models\FinancePocket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Muat dengan FinancePocket::withTotals() supaya saldonya benar.
 *
 * @mixin FinancePocket
 */
class FinancePocketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'icon' => $this->icon,
            'opening_balance' => $this->opening_balance,
            'income_total' => (int) $this->income_total,
            'expense_total' => (int) $this->expense_total,
            'balance' => $this->balance,
            'is_mine' => (int) $this->user_id === (int) $request->user()->id,
        ];
    }
}
