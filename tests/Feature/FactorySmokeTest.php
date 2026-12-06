<?php

use App\Models\Couple;
use App\Models\CoupleGoal;
use App\Models\CoupleTask;
use App\Models\DailyMoodCheckIn;
use App\Models\DailyQuestion;
use App\Models\Meeting;
use App\Models\Notification;
use App\Models\RecurringSaving;
use App\Models\Saving;
use App\Models\SavingCategory;
use App\Models\SavingTransaction;
use App\Models\TimelinePost;
use App\Models\Travel;
use App\Models\User;

it('creates one valid row per factory', function () {
    $user = User::factory()->create();
    expect($user->username)->not->toBeNull();

    $couple = Couple::factory()->create();
    expect($couple->user_one_id)->not->toBeNull()
        ->and($couple->user_two_id)->not->toBeNull();

    $meeting = Meeting::factory()->create();
    expect($meeting->start_date)->not->toBeNull();

    $travel = Travel::factory()->create();
    expect($travel->destination)->not->toBeNull();

    $category = SavingCategory::factory()->create();
    $saving = Saving::factory()->create();
    expect($saving->current_amount)->toBeLessThanOrEqual($saving->target_amount);

    $overdue = Saving::factory()->overdue()->create();
    $completed = Saving::factory()->completed()->create();
    $shared = Saving::factory()->shared()->create();
    expect($overdue->target_date)->toBeLessThan(today()->toDateString())
        ->and($completed->completed_at)->not->toBeNull()
        ->and($shared->is_shared)->toBeTrue();

    $transaction = SavingTransaction::factory()->create();
    expect($transaction->type)->toBe('deposit');

    $recurring = RecurringSaving::factory()->create();
    expect($recurring->next_run_date)->not->toBeNull();

    $goal = CoupleGoal::factory()->inProgress()->create();
    expect($goal->created_by)->not->toBeNull();

    $task = CoupleTask::factory()->create();
    expect($task->created_by)->not->toBeNull();

    $post = TimelinePost::factory()->create();
    expect($post->user_id)->not->toBeNull();

    $mood = DailyMoodCheckIn::factory()->create();
    expect($mood->user_id)->not->toBeNull();

    $question = DailyQuestion::factory()->create();
    expect($question->question_date->toDateString())->toBe(today()->toDateString());

    $notification = Notification::factory()->create();
    expect($notification->user_id)->not->toBeNull()
        ->and($notification->actor_id)->not->toBeNull();

    $missingYou = Notification::factory()->missingYou()->create();
    expect($missingYou->type)->toBe('missing_you');
});
