<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\QuestionResource;
use App\Models\DailyQuestion;
use App\Models\DailyQuestionTemplate;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Pertanyaan harian. Satu pertanyaan per couple per tanggal (tanggal lokal user yang membuka).
 */
class QuestionController extends Controller
{
    public function today(Request $request): JsonResponse
    {
        // Selalu 200, walaupun pertanyaannya baru dibuat di request ini.
        return (new QuestionResource(self::todayFor($request->user())))->response()->setStatusCode(200);
    }

    /**
     * Arsip, terbaru dulu.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DailyQuestion::class);

        $questions = DailyQuestion::query()
            ->whereDate('question_date', '<=', $request->user()->localToday()->toDateString())
            ->orderByDesc('question_date')
            ->paginate($this->perPage($request));

        return QuestionResource::collection($questions);
    }

    /**
     * Jawab (atau ubah jawaban), atau pilih menjawab saat telepon (answer_mode=call).
     * Pertanyaan yang sudah lewat lebih dari sehari tidak bisa dijawab lagi.
     */
    public function answer(Request $request, DailyQuestion $question): QuestionResource
    {
        $this->authorize('update', $question);

        $data = $request->validate([
            'answer_mode' => ['sometimes', Rule::in([DailyQuestion::ANSWER_MODE_APP, DailyQuestion::ANSWER_MODE_CALL])],
            'answer' => ['required_unless:answer_mode,call', 'nullable', 'string', 'max:2000'],
        ]);

        $user = $request->user();
        $oldest = $user->localToday()->subDay();
        abort_if(CarbonImmutable::parse($question->question_date->toDateString(), $user->timezone)->lt($oldest), 409, __('api.question.not_today'));

        $slot = $user->couple->isUserOne($user) ? 'one' : 'two';
        $mode = $data['answer_mode'] ?? DailyQuestion::ANSWER_MODE_APP;

        if ($mode === DailyQuestion::ANSWER_MODE_CALL) {
            $question->update([
                "answer_mode_{$slot}" => $mode,
                "answer_{$slot}" => null,
                "answered_by_{$slot}" => null,
                "answered_{$slot}_at" => null,
            ]);
        } else {
            $firstAnswer = $question->{"answer_{$slot}"} === null;

            $question->update([
                "answer_mode_{$slot}" => $mode,
                "answer_{$slot}" => trim($data['answer']),
                "answered_by_{$slot}" => $user->id,
                "answered_{$slot}_at" => now(),
            ]);

            // Kabari pasangan sekali saat pertama menjawab (bukan saat mengedit),
            // dan hanya bila dia belum menjawab: kalau sudah, jawabannya kini terbuka.
            $theirSlot = $slot === 'one' ? 'two' : 'one';
            $partner = $user->partner();

            if ($firstAnswer && $partner && $question->{"answer_{$theirSlot}"} === null) {
                Notification::create([
                    'user_id' => $partner->id,
                    'couple_id' => $user->couple_id,
                    'type' => NotificationType::QuestionAnswered,
                    'actor_id' => $user->id,
                    'message' => __('api.question_answered', ['name' => $user->name]),
                    'link' => '/questions',
                ]);
            }
        }

        return new QuestionResource($question->fresh());
    }

    /**
     * Pertanyaan hari ini untuk couple user, dibuat bila belum ada.
     */
    public static function todayFor(User $user): DailyQuestion
    {
        $date = $user->localToday()->toDateString();

        $existing = DailyQuestion::whereDate('question_date', $date)->first();

        if ($existing) {
            return $existing;
        }

        $template = DailyQuestionTemplate::getOrCreateForDate($date);

        try {
            return DailyQuestion::create([
                'couple_id' => $user->couple_id,
                'question_date' => $date,
                'question' => $template->question,
                'category' => $template->category,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Pasangan membuka di saat yang sama dan sudah membuatnya.
            return DailyQuestion::whereDate('question_date', $date)->firstOrFail();
        }
    }
}
