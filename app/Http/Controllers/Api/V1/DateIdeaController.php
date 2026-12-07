<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DateIdea;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Ide date online: bawaan + tambahan sendiri, plus pengacak.
 */
class DateIdeaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $ideas = DateIdea::visibleTo($request->user()->couple_id)->orderByRaw('couple_id IS NULL')->orderByDesc('id')->get();

        return response()->json(['data' => $ideas->map(fn (DateIdea $idea) => $this->present($idea, $request->user()->couple_id))]);
    }

    /** Satu ide acak, tidak sama dengan ?except= (ide yang sedang tampil). */
    public function random(Request $request): JsonResponse
    {
        $request->validate(['except' => ['sometimes', 'integer']]);
        $coupleId = $request->user()->couple_id;
        $query = DateIdea::visibleTo($coupleId);
        $idea = (clone $query)->when($request->filled('except'), fn ($q) => $q->whereKeyNot($request->integer('except')))->inRandomOrder()->first()
            ?? $query->inRandomOrder()->first();

        return response()->json(['data' => $idea ? $this->present($idea, $coupleId) : null]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);
        $idea = DateIdea::create([...$data, 'couple_id' => $request->user()->couple_id]);

        return response()->json(['data' => $this->present($idea, $idea->couple_id)], 201);
    }

    public function destroy(Request $request, int $id): Response
    {
        // Ide bawaan (couple_id null) dan milik couple lain tidak bisa dihapus.
        DateIdea::where('couple_id', $request->user()->couple_id)->findOrFail($id)->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function present(DateIdea $idea, ?int $coupleId): array
    {
        return ['id' => $idea->id, 'title' => $idea->title, 'category' => $idea->category, 'is_custom' => $idea->couple_id !== null && $idea->couple_id === $coupleId];
    }
}
