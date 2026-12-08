<?php

use App\Models\CoupleGoal;
use App\Models\CoupleTask;
use App\Models\Notification;
use App\Models\RecurringSaving;
use App\Models\Saving;
use App\Models\SavingCategory;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->couple, $this->me, $this->partner] = pairedCouple();
    Sanctum::actingAs($this->me);
});

function ownSaving(array $attributes = []): Saving
{
    return Saving::factory()->create(['user_id' => test()->me->id, 'category_id' => null, 'current_amount' => 0, ...$attributes]);
}

describe('goals and tasks', function () {
    it('tracks goal progress from its tasks and sets completed_at from status', function () {
        $goalId = $this->postJson('/api/v1/goals', ['title' => 'Liburan ke Jepang', 'category' => 'travel'])
            ->assertCreated()
            ->assertJsonPath('data.progress.total_tasks', 0)
            ->json('data.id');

        $a = $this->postJson('/api/v1/tasks', ['title' => 'Paspor', 'goal_id' => $goalId, 'assignee' => 'me'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/tasks', ['title' => 'Tiket', 'goal_id' => $goalId])->assertCreated();

        $this->patchJson("/api/v1/tasks/{$a}", ['is_completed' => true])
            ->assertOk()
            ->assertJsonPath('data.is_completed', true)
            ->assertJsonPath('data.completed_by', $this->me->id);
        $this->getJson("/api/v1/goals/{$goalId}")
            ->assertJsonPath('data.progress', ['total_tasks' => 2, 'completed_tasks' => 1, 'percentage' => 50]);

        $this->deleteJson("/api/v1/tasks/{$a}")->assertNoContent();
        $this->getJson("/api/v1/goals/{$goalId}")->assertJsonPath('data.progress.total_tasks', 1);

        $done = $this->patchJson("/api/v1/goals/{$goalId}", ['status' => 'completed'])->assertOk()->json('data.completed_at');
        expect($done)->not->toBeNull();
        $this->patchJson("/api/v1/goals/{$goalId}", ['status' => 'in_progress'])->assertJsonPath('data.completed_at', null);
        $this->patchJson("/api/v1/goals/{$goalId}", ['status' => 'unknown'])->assertJsonValidationErrors('status');

        $this->deleteJson("/api/v1/goals/{$goalId}")->assertNoContent();
        expect(CoupleTask::count())->toBe(0);
    });

    it('maps assignee relative to the viewer', function () {
        $id = $this->postJson('/api/v1/tasks', ['title' => 'Cuci mobil', 'assignee' => 'partner'])
            ->assertJsonPath('data.assignee', 'partner')
            ->json('data.id');

        expect($this->getJson('/api/v1/tasks?assignee=me')->json('data'))->toBe([]);

        Sanctum::actingAs($this->partner);
        $this->getJson("/api/v1/tasks/{$id}")->assertJsonPath('data.assignee', 'me');
        expect($this->getJson('/api/v1/tasks?assignee=me')->json('data.*.id'))->toBe([$id]);

        $this->patchJson("/api/v1/tasks/{$id}", ['is_completed' => true]);
        expect($this->getJson('/api/v1/tasks?status=pending')->json('data'))->toBe([])
            ->and(CoupleTask::find($id)->completed_by)->toBe($this->partner->id);
    });

    it('lists goals with in-progress ones first', function () {
        CoupleGoal::factory()->create(['couple_id' => $this->couple->id, 'title' => 'Selesai', 'status' => 'completed']);
        CoupleGoal::factory()->create(['couple_id' => $this->couple->id, 'title' => 'Jalan', 'status' => 'in_progress']);

        expect($this->getJson('/api/v1/goals')->json('data.*.title'))->toBe(['Jalan', 'Selesai'])
            ->and($this->getJson('/api/v1/goals?status=completed')->json('data.*.title'))->toBe(['Selesai']);
    });
});

describe('savings', function () {
    it('creates, updates, completes and deletes a saving', function () {
        $id = $this->postJson('/api/v1/savings', ['name' => 'Tiket pesawat', 'target_amount' => 3000000, 'target_date' => now()->addMonths(3)->toDateString()])
            ->assertCreated()
            ->assertJsonPath('data.current_amount', 0)
            ->assertJsonPath('data.remaining_amount', 3000000)
            ->assertJsonPath('data.owner_id', $this->me->id)
            ->json('data.id');

        $this->postJson('/api/v1/savings', ['name' => 'Tanpa target'])->assertJsonValidationErrors('target_amount');
        $this->postJson('/api/v1/savings', ['name' => 'Dana bersama', 'is_shared' => true])->assertCreated();
        $this->postJson('/api/v1/savings', ['name' => 'x', 'target_amount' => 1, 'completed' => true])->assertJsonValidationErrors('completed');

        $this->getJson("/api/v1/savings/{$id}")->assertOk()->assertJsonPath('data.name', 'Tiket pesawat');
        $this->patchJson("/api/v1/savings/{$id}", ['name' => 'Tiket PP', 'current_amount' => 999])
            ->assertOk()
            ->assertJsonPath('data.name', 'Tiket PP')
            ->assertJsonPath('data.current_amount', 0);
        $this->patchJson("/api/v1/savings/{$id}", ['completed' => true])->assertJsonPath('data.is_completed', true);

        expect($this->getJson('/api/v1/savings?status=completed')->json('data.*.id'))->toBe([$id]);

        $this->deleteJson("/api/v1/savings/{$id}")->assertNoContent();
        $this->getJson("/api/v1/savings/{$id}")->assertNotFound();
    });

    it('deposits and withdraws without going below zero', function () {
        $saving = ownSaving(['target_amount' => 1000000]);

        $this->postJson("/api/v1/savings/{$saving->id}/transactions", ['type' => 'deposit', 'amount' => 300000, 'note' => 'Gaji'])
            ->assertCreated()
            ->assertJsonPath('data.transaction.amount', 300000)
            ->assertJsonPath('data.saving.current_amount', 300000);

        Sanctum::actingAs($this->partner);
        $this->postJson("/api/v1/savings/{$saving->id}/transactions", ['type' => 'withdrawal', 'amount' => 100000])
            ->assertCreated()
            ->assertJsonPath('data.saving.current_amount', 200000);
        $this->postJson("/api/v1/savings/{$saving->id}/transactions", ['type' => 'withdrawal', 'amount' => 200001])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        expect($this->getJson("/api/v1/savings/{$saving->id}/transactions")->json('data.*.type'))->toBe(['withdrawal', 'deposit'])
            ->and($saving->fresh()->current_amount)->toEqual(200000);
    });

    it('notifies a milestone and completes the saving when the target is reached', function () {
        $saving = ownSaving(['target_amount' => 100000]);

        $this->postJson("/api/v1/savings/{$saving->id}/transactions", ['type' => 'deposit', 'amount' => 100000])
            ->assertJsonPath('data.saving.is_completed', true);

        expect(Notification::where('type', 'like', 'saving_milestone_%')->exists())->toBeTrue();
    });

    it('transfers between savings and records both sides', function () {
        $from = ownSaving(['current_amount' => 500000]);
        $to = ownSaving();

        $this->postJson('/api/v1/savings/transfers', ['source_saving_id' => $from->id, 'target_saving_id' => $to->id, 'amount' => 200000])
            ->assertCreated()
            ->assertJsonPath('data.source.current_amount', 300000)
            ->assertJsonPath('data.target.current_amount', 200000);

        $this->postJson('/api/v1/savings/transfers', ['source_saving_id' => $from->id, 'target_saving_id' => $to->id, 'amount' => 300001])
            ->assertJsonValidationErrors('amount');
        $this->postJson('/api/v1/savings/transfers', ['source_saving_id' => $from->id, 'target_saving_id' => $from->id, 'amount' => 1])
            ->assertJsonValidationErrors('target_saving_id');

        expect($from->transactions()->where('type', 'transfer')->count())->toBe(1)
            ->and($to->transactions()->where('type', 'transfer')->count())->toBe(1)
            ->and(Notification::where('user_id', $this->partner->id)->where('type', 'saving_activity')->pluck('message')->all())
            ->toBe(["{$this->me->name} memindahkan Rp200.000 dari \"{$from->name}\" ke \"{$to->name}\"."]);
    });

    it('summarises totals and each partner contribution', function () {
        $a = ownSaving(['target_amount' => 1000000]);
        $b = ownSaving(['target_amount' => 500000]);

        $this->postJson("/api/v1/savings/{$a->id}/transactions", ['type' => 'deposit', 'amount' => 100000]);
        Sanctum::actingAs($this->partner);
        $this->postJson("/api/v1/savings/{$b->id}/transactions", ['type' => 'deposit', 'amount' => 250000]);

        $this->getJson('/api/v1/savings/summary')
            ->assertOk()
            ->assertJsonPath('data.total_saved', 350000)
            ->assertJsonPath('data.total_target', 1500000)
            ->assertJsonPath('data.counts.active', 2)
            ->assertJsonPath('data.contributions', ['me' => 250000, 'partner' => 100000]);
    });
});

describe('saving categories', function () {
    it('locks default categories and manages custom ones', function () {
        $default = SavingCategory::factory()->create(['is_default' => true, 'name' => 'Darurat']);

        $this->getJson("/api/v1/saving-categories/{$default->id}")->assertOk()->assertJsonPath('data.is_editable', false);
        $this->patchJson("/api/v1/saving-categories/{$default->id}", ['name' => 'x'])->assertForbidden();
        $this->deleteJson("/api/v1/saving-categories/{$default->id}")->assertForbidden();

        $id = $this->postJson('/api/v1/saving-categories', ['name' => 'Nikah', 'color' => '#ff8800'])
            ->assertCreated()
            ->assertJsonPath('data.is_editable', true)
            ->assertJsonPath('data.is_default', false)
            ->json('data.id');
        expect(SavingCategory::find($id)->couple_id)->toBe($this->couple->id);

        $saving = ownSaving(['category_id' => $id]);
        $this->patchJson("/api/v1/saving-categories/{$id}", ['name' => 'Pernikahan'])->assertJsonPath('data.name', 'Pernikahan');
        $this->deleteJson("/api/v1/saving-categories/{$id}")->assertNoContent();

        expect($saving->fresh()->category_id)->toBeNull()
            ->and($this->getJson('/api/v1/saving-categories')->json('data.*.name'))->toBe(['Darurat']);
    });
});

describe('recurring savings', function () {
    it('creates, pauses, resumes and skips a schedule', function () {
        $saving = ownSaving();

        $this->postJson('/api/v1/recurring-savings', [
            'saving_id' => $saving->id, 'amount' => 50000, 'frequency' => 'monthly', 'start_date' => now()->subDay()->toDateString(),
        ])->assertJsonValidationErrors('start_date');

        $start = now('Asia/Jakarta')->addDays(3)->toDateString();
        $id = $this->postJson('/api/v1/recurring-savings', [
            'saving_id' => $saving->id, 'amount' => 50000, 'frequency' => 'monthly', 'start_date' => $start,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.next_run_date', $start)
            ->json('data.id');

        $this->getJson("/api/v1/recurring-savings/{$id}")->assertOk()->assertJsonPath('data.amount', 50000);
        expect($this->getJson("/api/v1/recurring-savings?saving_id={$saving->id}")->json('data.*.id'))->toBe([$id]);

        $this->patchJson("/api/v1/recurring-savings/{$id}", ['status' => 'paused'])->assertJsonPath('data.status', 'paused');
        $this->patchJson("/api/v1/recurring-savings/{$id}", ['status' => 'active'])->assertJsonPath('data.status', 'active');

        $skipped = $this->patchJson("/api/v1/recurring-savings/{$id}", ['skip' => true])
            ->assertOk()
            ->assertJsonPath('data.skip_count', 1)
            ->json('data.next_run_date');
        expect($skipped > $start)->toBeTrue();

        $this->deleteJson("/api/v1/recurring-savings/{$id}")->assertNoContent();
        expect(RecurringSaving::find($id))->toBeNull();
    });
});
