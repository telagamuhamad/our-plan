<?php

namespace App\Http\Resources\V1;

use App\Models\FinanceTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FinanceTransaction
 */
class FinanceTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'category' => $this->category,
            'name' => $this->name,
            'amount' => $this->amount,
            'transaction_date' => $this->transaction_date->toDateString(),
            'pocket_id' => $this->pocket_id,
            'pocket' => ['id' => $this->pocket_id, 'name' => $this->pocket?->name, 'icon' => $this->pocket?->icon],
            'saving_id' => $this->saving_id,
            'saving' => $this->targetSaving ? ['id' => $this->targetSaving->id, 'name' => $this->targetSaving->name] : null,
            'is_mine' => (int) $this->user_id === (int) $request->user()->id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
