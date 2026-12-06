<?php

namespace Database\Seeders;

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
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DemoSeeder extends Seeder
{
    /**
     * Seed a small, safe demo dataset for local development.
     *
     * All accounts use the documented fake password "password" and the
     * reserved example.com domain — no real personal credentials.
     */
    public function run(): void
    {
        if (User::where('email', 'telaga@example.com')->exists()) {
            $this->command?->warn('Demo data already seeded — skipping DemoSeeder.');

            return;
        }

        // 1 active, confirmed couple with both users attached.
        $telaga = User::factory()->create([
            'name' => 'Telaga',
            'username' => 'telaga',
            'email' => 'telaga@example.com',
            'timezone' => 'Asia/Jakarta',
        ]);

        $tarizma = User::factory()->create([
            'name' => 'Tarizma',
            'username' => 'tarizma',
            'email' => 'tarizma@example.com',
            'timezone' => 'Asia/Tokyo',
        ]);

        $couple = Couple::factory()->create([
            'user_one_id' => $telaga->id,
            'user_two_id' => $tarizma->id,
        ]);

        $telaga->update(['couple_id' => $couple->id]);
        $tarizma->update(['couple_id' => $couple->id]);

        // 1 upcoming meeting in Bandung (1 of 3 preparation flags ready).
        $meeting = Meeting::factory()->create([
            'travelling_user_id' => $telaga->id,
            'location' => 'Bandung',
            'is_departure_transport_ready' => true,
        ]);

        // 1 travel linked to the meeting.
        Travel::factory()->create([
            'meeting_id' => $meeting->id,
            'destination' => 'Kawah Putih',
            'visit_date' => Carbon::parse($meeting->start_date)->addDay()->toDateString(),
        ]);

        // 1 saving with a deposit and a monthly recurring top-up.
        $vacation = SavingCategory::where('name', 'Vacation')->firstOrFail();

        $saving = Saving::factory()->create([
            'user_id' => $telaga->id,
            'category_id' => $vacation->id,
            'name' => 'Dana Jalan-Jalan',
            'target_amount' => 5000000,
            'current_amount' => 2000000,
            'target_date' => now()->addMonths(2)->toDateString(),
        ]);

        SavingTransaction::factory()->create([
            'saving_id' => $saving->id,
            'type' => 'deposit',
            'amount' => 500000,
            'actor_user_id' => $telaga->id,
            'note' => 'Setoran awal dana jalan-jalan',
        ]);

        RecurringSaving::factory()->create([
            'saving_id' => $saving->id,
            'user_id' => $telaga->id,
            'name' => 'Menabung rutin bulanan',
            'frequency' => 'monthly',
            'amount' => 200000,
        ]);

        // 1 goal in progress.
        CoupleGoal::factory()->inProgress()->create([
            'couple_id' => $couple->id,
            'created_by' => $telaga->id,
            'title' => 'Liburan ke Bandung',
        ]);

        // 2 tasks: one pending for both, one completed.
        CoupleTask::factory()->create([
            'couple_id' => $couple->id,
            'created_by' => $telaga->id,
            'title' => 'Cari tiket kereta ke Bandung',
            'assigned_to' => 'both',
        ]);

        CoupleTask::factory()->completed()->create([
            'couple_id' => $couple->id,
            'created_by' => $telaga->id,
            'completed_by' => $tarizma->id,
            'title' => 'Booking hotel di Bandung',
        ]);

        // 2 timeline posts, one per user, posted today.
        TimelinePost::factory()->create([
            'couple_id' => $couple->id,
            'user_id' => $telaga->id,
            'content' => 'Hitung mundur ketemu lagi di Bandung! ❤️',
        ]);

        TimelinePost::factory()->create([
            'couple_id' => $couple->id,
            'user_id' => $tarizma->id,
            'content' => 'Semangat menabung buat tiket kereta kita 🚆',
        ]);

        // 2 mood check-ins today with distinct moods.
        DailyMoodCheckIn::factory()->create([
            'couple_id' => $couple->id,
            'user_id' => $telaga->id,
            'mood' => 'excited',
            'note' => 'Nggak sabar ketemu kamu!',
        ]);

        DailyMoodCheckIn::factory()->create([
            'couple_id' => $couple->id,
            'user_id' => $tarizma->id,
            'mood' => 'loved',
            'note' => 'Kangen tapi bahagia',
        ]);

        // 1 daily question for today, answered by Telaga.
        DailyQuestion::factory()->answeredByFirstUser()->create([
            'couple_id' => $couple->id,
            'question' => 'Kalau kita ketemu minggu ini, aktivitas pertama apa yang mau kamu lakukan?',
        ]);

        // 1 unread missing-you notification for Telaga.
        Notification::factory()->missingYou()->create([
            'user_id' => $telaga->id,
            'couple_id' => $couple->id,
            'actor_id' => $tarizma->id,
            'message' => 'Tarizma merindukanmu ❤️',
        ]);

        // 1 unread comment notification for Tarizma.
        Notification::factory()->create([
            'user_id' => $tarizma->id,
            'couple_id' => $couple->id,
            'actor_id' => $telaga->id,
            'type' => 'comment',
            'message' => 'Telaga mengomentari postinganmu',
        ]);
    }
}
