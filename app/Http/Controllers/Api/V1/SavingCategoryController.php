<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SavingCategoryResource;
use App\Models\SavingCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Kategori tabungan: bawaan (terkunci) + buatan couple sendiri.
 */
class SavingCategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $categories = SavingCategory::query()
            ->withCount('savings')
            ->orderByDesc('is_default')
            ->ordered()
            ->paginate($this->perPage($request, 50));

        return SavingCategoryResource::collection($categories);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', SavingCategory::class);

        $category = SavingCategory::create([...$this->validated($request), 'is_default' => false]);

        return (new SavingCategoryResource($category->fresh()))->response()->setStatusCode(201);
    }

    public function show(SavingCategory $savingCategory): SavingCategoryResource
    {
        $this->authorize('view', $savingCategory);

        return new SavingCategoryResource($savingCategory->loadCount('savings'));
    }

    public function update(Request $request, SavingCategory $savingCategory): SavingCategoryResource
    {
        $this->authorize('update', $savingCategory);

        $savingCategory->update($this->validated($request, partial: true));

        return new SavingCategoryResource($savingCategory->fresh());
    }

    /**
     * Tabungan yang memakai kategori ini menjadi tanpa kategori.
     */
    public function destroy(SavingCategory $savingCategory): Response
    {
        $this->authorize('delete', $savingCategory);

        $savingCategory->savings()->update(['category_id' => null]);
        $savingCategory->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:50'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:16'],
            'color' => ['sometimes', 'nullable', 'hex_color'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
    }
}
