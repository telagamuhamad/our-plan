<?php

namespace App\Http\Resources\V1;

use App\Models\DailyQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pertanyaan harian dari sudut pandang user login.
 * Jawaban pasangan baru dikirim setelah user ini sendiri menjawab.
 *
 * @mixin DailyQuestion
 */
class QuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $couple = $user->couple;
        $iAmOne = $couple->isUserOne($user);

        $mine = $iAmOne ? 'one' : 'two';
        $theirs = $iAmOne ? 'two' : 'one';
        $iAnswered = $this->{"answer_{$mine}"} !== null;

        return [
            'id' => $this->id,
            'date' => $this->question_date?->toDateString(),
            'question' => $this->question,
            'category' => $this->category,
            'my_answer' => $this->{"answer_{$mine}"},
            'my_answer_mode' => $this->{"answer_mode_{$mine}"} ?? DailyQuestion::ANSWER_MODE_APP,
            'my_answered_at' => $this->{"answered_{$mine}_at"}?->toIso8601String(),
            'partner_answered' => $this->{"answer_{$theirs}"} !== null,
            'partner_answer_mode' => $this->{"answer_mode_{$theirs}"} ?? DailyQuestion::ANSWER_MODE_APP,
            // Disembunyikan di API (bukan hanya di UI) sampai user ini menjawab.
            'partner_answer' => $iAnswered ? $this->{"answer_{$theirs}"} : null,
            'partner_answered_at' => $iAnswered ? $this->{"answered_{$theirs}_at"}?->toIso8601String() : null,
            'both_answered' => $this->bothAnswered(),
        ];
    }
}
