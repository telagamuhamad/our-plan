<?php

namespace App\Http\Resources\V1;

use App\Models\SavingCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SavingCategory
 */
class SavingCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'icon' => $this->icon,
            'color' => $this->color,
            'description' => $this->description,
            'is_default' => (bool) $this->is_default,
            'is_editable' => $this->isEditableBy($request->user()),
            'savings_count' => $this->whenCounted('savings'),
        ];
    }
}
