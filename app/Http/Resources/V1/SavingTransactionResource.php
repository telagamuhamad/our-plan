<?php

namespace App\Http\Resources\V1;

use App\Models\SavingTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SavingTransaction
 */
class SavingTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'saving_id' => $this->saving_id,
            'type' => $this->type,
            'amount' => (int) $this->amount,
            'note' => $this->note,
            'actor_user_id' => $this->actor_user_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
