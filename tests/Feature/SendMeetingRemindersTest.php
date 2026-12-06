<?php

use App\Mail\MeetingReminderMail;
use App\Models\Couple;
use App\Models\Meeting;
use Illuminate\Support\Facades\Mail;

it('sends meeting reminders only to the members of the meeting\'s couple', function () {
    Mail::fake();

    $a = Couple::factory()->create();
    $b = Couple::factory()->create();

    $meetingA = Meeting::factory()->create([
        'travelling_user_id' => $a->user_one_id,
        'start_date' => today()->addDays(3)->toDateString(),
    ]);
    Meeting::factory()->create([
        'travelling_user_id' => $b->user_one_id,
        'start_date' => today()->addDays(30)->toDateString(), // bukan H-3 / H-1
    ]);

    $this->artisan('app:send-meeting-reminders')->assertSuccessful();

    Mail::assertSentCount(2);
    foreach ([$a->userOne, $a->userTwo] as $member) {
        Mail::assertSent(MeetingReminderMail::class, fn ($mail) => $mail->hasTo($member->email) && $mail->meeting->is($meetingA));
    }
    foreach ([$b->userOne, $b->userTwo] as $outsider) {
        Mail::assertNotSent(MeetingReminderMail::class, fn ($mail) => $mail->hasTo($outsider->email));
    }
});
