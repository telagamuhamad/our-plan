<?php

use App\Models\FinancePocket;
use App\Models\FinanceTransaction;
use App\Models\Notification;
use App\Models\Saving;
use App\Models\SavingTransaction;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->couple, $this->me, $this->partner] = pairedCouple();
    Sanctum::actingAs($this->me);

    $this->today = $this->me->localToday()->toDateString();
    $this->pocket = FinancePocket::factory()->create(['user_id' => $this->me->id, 'name' => 'Harian', 'opening_balance' => 100000]);
    $this->saving = Saving::factory()->create(['user_id' => $this->me->id, 'category_id' => null, 'name' => 'Bali', 'target_amount' => 1000000, 'current_amount' => 0]);
});

function entry(array $attributes = []): array
{
    return [
        'type' => 'expense', 'category' => 'food', 'name' => 'Makan siang', 'amount' => 25000,
        'pocket_id' => test()->pocket->id, 'transaction_date' => test()->today, ...$attributes,
    ];
}

function partnerMessages(): array
{
    return Notification::where('user_id', test()->partner->id)->where('type', 'finance_activity')->orderBy('id')->pluck('message')->all();
}

describe('pockets', function () {
    it('creates, updates and deletes a pocket and tells the partner each time', function () {
        $id = $this->postJson('/api/v1/finance/pockets', ['name' => 'Jajan', 'icon' => '🧋', 'opening_balance' => 50000])
            ->assertCreated()
            ->assertJsonPath('data.balance', 50000)
            ->assertJsonPath('data.is_mine', true)
            ->json('data.id');
        $this->patchJson("/api/v1/finance/pockets/{$id}", ['name' => 'Kopi'])->assertOk()->assertJsonPath('data.name', 'Kopi');
        $this->patchJson("/api/v1/finance/pockets/{$id}", ['name' => 'Kopi'])->assertOk(); // tidak berubah → tanpa notifikasi
        $this->deleteJson("/api/v1/finance/pockets/{$id}")->assertNoContent();

        expect(partnerMessages())->toBe([
            "{$this->me->name} membuat pocket baru \"Jajan\".",
            "{$this->me->name} mengubah pocket \"Kopi\".",
            "{$this->me->name} menghapus pocket \"Kopi\".",
        ]);
    });

    it('lets the partner look but not touch', function () {
        $txId = $this->postJson('/api/v1/finance/transactions', entry())->assertCreated()->json('data.id');

        Sanctum::actingAs($this->partner);
        expect($this->getJson('/api/v1/finance/pockets')->json('data'))->toBe([]);
        $this->getJson('/api/v1/finance/pockets?person=partner')->assertJsonPath('data.0.balance', 75000)->assertJsonPath('data.0.is_mine', false);
        $this->getJson('/api/v1/finance/transactions?person=partner')->assertJsonPath('data.0.id', $txId);

        $this->patchJson("/api/v1/finance/pockets/{$this->pocket->id}", ['name' => 'x'])->assertForbidden();
        $this->deleteJson("/api/v1/finance/pockets/{$this->pocket->id}")->assertForbidden();
        $this->patchJson("/api/v1/finance/transactions/{$txId}", ['name' => 'x'])->assertForbidden();
        $this->deleteJson("/api/v1/finance/transactions/{$txId}")->assertForbidden();
        $this->postJson('/api/v1/finance/transactions', entry())->assertJsonValidationErrors('pocket_id');
    });

    it('keeps the history of a deleted pocket and still allows editing it', function () {
        $txId = $this->postJson('/api/v1/finance/transactions', entry())->json('data.id');
        $this->deleteJson("/api/v1/finance/pockets/{$this->pocket->id}")->assertNoContent();

        $this->getJson('/api/v1/finance/transactions')->assertJsonPath('data.0.pocket.name', 'Harian');
        $this->patchJson("/api/v1/finance/transactions/{$txId}", ['amount' => 30000])->assertOk()->assertJsonPath('data.amount', 30000);
        $this->postJson('/api/v1/finance/transactions', entry())->assertJsonValidationErrors('pocket_id');
        $this->getJson('/api/v1/finance/summary')->assertJsonPath('data.balance', 0)->assertJsonPath('data.expense', 30000);
    });
});

describe('transactions', function () {
    it('validates type, category, date and saving together', function () {
        $url = '/api/v1/finance/transactions';
        $tomorrow = $this->me->localToday()->addDay()->toDateString();

        $this->postJson($url, [])->assertJsonValidationErrors(['type', 'pocket_id', 'category', 'name', 'amount', 'transaction_date']);
        $this->postJson($url, entry(['type' => 'income', 'category' => 'food']))->assertJsonValidationErrors('category');
        $this->postJson($url, entry(['type' => 'income', 'category' => 'savings', 'saving_id' => $this->saving->id]))->assertJsonValidationErrors('category');
        $this->postJson($url, entry(['transaction_date' => $tomorrow]))->assertJsonValidationErrors('transaction_date');
        $this->postJson($url, entry(['amount' => 0]))->assertJsonValidationErrors('amount');
        $this->postJson($url, entry(['category' => 'savings']))->assertJsonValidationErrors('saving_id');

        expect(FinanceTransaction::count())->toBe(0)->and($this->saving->fresh()->current_amount)->toBe(0);
    });

    it('notifies the partner about income, expense, edits and deletion', function () {
        $this->postJson('/api/v1/finance/transactions', entry(['type' => 'income', 'category' => 'salary', 'name' => 'Gaji', 'amount' => 5000000]))->assertCreated();
        $id = $this->postJson('/api/v1/finance/transactions', entry())->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/finance/transactions/{$id}", ['amount' => 30000])->assertOk();
        $this->patchJson("/api/v1/finance/transactions/{$id}", ['amount' => 30000])->assertOk();
        $this->deleteJson("/api/v1/finance/transactions/{$id}")->assertNoContent();

        $name = $this->me->name;
        expect(partnerMessages())->toBe([
            "{$name} mencatat pemasukan Rp5.000.000 (Gaji) ke pocket \"Harian\".",
            "{$name} mencatat pengeluaran Rp25.000 (Makan siang) dari pocket \"Harian\".",
            "{$name} mengubah catatan keuangan \"Makan siang\" (Rp30.000).",
            "{$name} menghapus catatan keuangan \"Makan siang\" (Rp30.000).",
        ])->and(Notification::where('user_id', $this->me->id)->count())->toBe(0);
    });

    it('summarises one month per person, with savings apart from spending', function () {
        $lastMonth = $this->me->localToday()->startOfMonth()->subDay()->toDateString();
        foreach ([
            entry(['type' => 'income', 'category' => 'salary', 'amount' => 1000000]),
            entry(['amount' => 25000]),
            entry(['amount' => 15000]),
            entry(['category' => 'transport', 'amount' => 10000]),
            entry(['category' => 'savings', 'amount' => 200000, 'saving_id' => $this->saving->id]),
            entry(['amount' => 5000, 'transaction_date' => $lastMonth]),
        ] as $body) {
            $this->postJson('/api/v1/finance/transactions', $body)->assertCreated();
        }

        $this->getJson('/api/v1/finance/summary')
            ->assertOk()
            ->assertJsonPath('data.balance', 100000 + 1000000 - 50000 - 200000 - 5000)
            ->assertJsonPath('data.income', 1000000)
            ->assertJsonPath('data.expense', 50000)
            ->assertJsonPath('data.saved', 200000)
            ->assertJsonPath('data.net', 750000)
            ->assertJsonPath('data.by_category', [
                ['category' => 'savings', 'total' => 200000],
                ['category' => 'food', 'total' => 40000],
                ['category' => 'transport', 'total' => 10000],
            ])
            ->assertJsonPath('data.by_day', [['date' => $this->today, 'income' => 1000000, 'outgoing' => 250000]]);
        $this->getJson('/api/v1/finance/summary?month='.substr($lastMonth, 0, 7))->assertJsonPath('data.expense', 5000)->assertJsonPath('data.income', 0);
        $this->getJson('/api/v1/finance/summary?person=partner')->assertJsonPath('data.balance', 0)->assertJsonPath('data.expense', 0);
        expect($this->getJson('/api/v1/finance/transactions?month='.substr($lastMonth, 0, 7))->json('data'))->toHaveCount(1);
    });
});

describe('savings integration', function () {
    it('deposits into the chosen saving on the chosen date', function () {
        $date = $this->me->localToday()->subDays(40)->toDateString();
        $this->postJson('/api/v1/finance/transactions', entry(['category' => 'savings', 'name' => 'Nabung', 'amount' => 300000, 'saving_id' => $this->saving->id, 'transaction_date' => $date]))
            ->assertCreated()
            ->assertJsonPath('data.saving.name', 'Bali');

        $deposit = SavingTransaction::sole();
        expect($this->saving->fresh()->current_amount)->toBe(300000)
            ->and($deposit->only(['saving_id', 'type', 'amount', 'note', 'actor_user_id']))
            ->toBe(['saving_id' => $this->saving->id, 'type' => 'deposit', 'amount' => 300000, 'note' => 'Nabung', 'actor_user_id' => $this->me->id])
            ->and($deposit->created_at->timezone('Asia/Jakarta')->toDateString())->toBe($date)
            ->and(partnerMessages())->toBe(["{$this->me->name} menabung Rp300.000 ke \"Bali\" dari pocket \"Harian\"."])
            ->and(Notification::where('type', 'saving_milestone_25')->exists())->toBeTrue();
    });

    it('keeps saving balances right when the entry is edited, moved or deleted', function () {
        $other = Saving::factory()->create(['user_id' => $this->me->id, 'category_id' => null, 'current_amount' => 0]);
        $id = $this->postJson('/api/v1/finance/transactions', entry(['category' => 'savings', 'amount' => 100000, 'saving_id' => $this->saving->id]))->json('data.id');

        $this->patchJson("/api/v1/finance/transactions/{$id}", ['amount' => 150000])->assertOk();
        expect($this->saving->fresh()->current_amount)->toBe(150000)->and(SavingTransaction::sole()->amount)->toBe(150000);

        $this->patchJson("/api/v1/finance/transactions/{$id}", ['saving_id' => $other->id])->assertOk();
        expect($this->saving->fresh()->current_amount)->toBe(0)->and($other->fresh()->current_amount)->toBe(150000)
            ->and(SavingTransaction::sole()->saving_id)->toBe($other->id);

        $this->patchJson("/api/v1/finance/transactions/{$id}", ['category' => 'food'])->assertOk()->assertJsonPath('data.saving', null);
        expect($other->fresh()->current_amount)->toBe(0)->and(SavingTransaction::count())->toBe(0);

        $this->patchJson("/api/v1/finance/transactions/{$id}", ['category' => 'savings', 'saving_id' => $other->id])->assertOk();
        expect($other->fresh()->current_amount)->toBe(150000);

        $this->deleteJson("/api/v1/finance/transactions/{$id}")->assertNoContent();
        expect($other->fresh()->current_amount)->toBe(0)->and(SavingTransaction::count())->toBe(0)->and(FinanceTransaction::count())->toBe(0);
    });

    it('refuses to take back money that already left the saving', function () {
        $id = $this->postJson('/api/v1/finance/transactions', entry(['category' => 'savings', 'amount' => 100000, 'saving_id' => $this->saving->id]))->json('data.id');
        $this->postJson("/api/v1/savings/{$this->saving->id}/transactions", ['type' => 'withdrawal', 'amount' => 80000])->assertCreated();

        $this->deleteJson("/api/v1/finance/transactions/{$id}")->assertJsonValidationErrors('amount');
        $this->patchJson("/api/v1/finance/transactions/{$id}", ['amount' => 10000])->assertJsonValidationErrors('amount');

        expect($this->saving->fresh()->current_amount)->toBe(20000)->and(FinanceTransaction::sole()->amount)->toBe(100000);
    });

    it('completes the saving at its target and reopens it when the entry is corrected', function () {
        $id = $this->postJson('/api/v1/finance/transactions', entry(['category' => 'savings', 'amount' => 1000000, 'saving_id' => $this->saving->id]))->json('data.id');
        expect($this->saving->fresh()->completed_at)->not->toBeNull();

        $this->patchJson("/api/v1/finance/transactions/{$id}", ['amount' => 100000])->assertOk();
        expect($this->saving->fresh()->completed_at)->toBeNull();
    });
});
