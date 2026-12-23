<?php

use App\Http\Controllers\Api\V1\DateIdeaController;
use App\Http\Controllers\Api\V1\DatePlanController;
use App\Http\Controllers\Api\V1\FinancePocketController;
use App\Http\Controllers\Api\V1\FinanceSummaryController;
use App\Http\Controllers\Api\V1\FinanceTransactionController;
use App\Http\Controllers\Api\V1\GalleryController;
use App\Http\Controllers\Api\V1\GoalController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\JournalController;
use App\Http\Controllers\Api\V1\LetterController;
use App\Http\Controllers\Api\V1\MeetingController;
use App\Http\Controllers\Api\V1\MeetingStoryController;
use App\Http\Controllers\Api\V1\MissingYouController;
use App\Http\Controllers\Api\V1\MomentCommentController;
use App\Http\Controllers\Api\V1\MomentController;
use App\Http\Controllers\Api\V1\MomentReactionController;
use App\Http\Controllers\Api\V1\MoodController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\QuestionController;
use App\Http\Controllers\Api\V1\RecurringSavingController;
use App\Http\Controllers\Api\V1\SavingCategoryController;
use App\Http\Controllers\Api\V1\SavingController;
use App\Http\Controllers\Api\V1\SavingInsightController;
use App\Http\Controllers\Api\V1\SavingTransactionController;
use App\Http\Controllers\Api\V1\SpecialDateController;
use App\Http\Controllers\Api\V1\StatusController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\TripPhotoController;
use App\Models\CoupleGoal;
use App\Models\CoupleTask;
use App\Models\DailyQuestion;
use App\Models\TimelinePost;
use App\Models\Travel;
use App\Models\TravelJournal;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Endpoint fitur API v1
|--------------------------------------------------------------------------
|
| Dimuat dari routes/api_v1.php di dalam grup auth:sanctum + couple.active.
| Route model binding memakai model yang punya global scope couple, jadi ID
| milik couple lain otomatis 404. Policy (app/Policies) menambah aturan
| seperti "hanya penulis yang boleh mengubah".
|
*/

// Nama parameter API → model (nama tabel lama dipertahankan di database).
// {photo} dan {comment} sengaja TIDAK didaftarkan di sini: binding eksplisit
// melewati ->scoped(), sehingga foto/komentar milik induk lain bisa lolos.
Route::model('trip', Travel::class);
Route::model('journal', TravelJournal::class);
Route::model('moment', TimelinePost::class);
Route::model('goal', CoupleGoal::class);
Route::model('task', CoupleTask::class);
Route::model('question', DailyQuestion::class);

Route::get('home', HomeController::class)->name('home');

// Ketemuan & perjalanan
Route::get('meetings/next', [MeetingController::class, 'next'])->name('meetings.next');
Route::apiResource('meetings', MeetingController::class);
Route::get('meetings/{meeting}/stories', [MeetingStoryController::class, 'index'])->name('meetings.stories.index');
Route::put('meetings/{meeting}/stories/mine', [MeetingStoryController::class, 'upsert'])->name('meetings.stories.upsert');
Route::delete('meetings/{meeting}/stories/mine', [MeetingStoryController::class, 'destroy'])->name('meetings.stories.destroy');
Route::post('meetings/{meeting}/stories/mine/photos', [MeetingStoryController::class, 'storePhoto'])->name('meetings.stories.photos.store');
Route::delete('meetings/{meeting}/stories/mine/photos/{photo}', [MeetingStoryController::class, 'destroyPhoto'])->name('meetings.stories.photos.destroy');
Route::apiResource('trips', TripController::class);
Route::patch('trips/{trip}/photos/order', [TripPhotoController::class, 'reorder'])->name('trips.photos.order');
Route::apiResource('trips.photos', TripPhotoController::class)->except(['show'])->scoped();
Route::post('journals/{journal}/favorite', [JournalController::class, 'favorite'])->name('journals.favorite');
Route::apiResource('journals', JournalController::class);

// Momen
Route::get('gallery', GalleryController::class)->name('gallery');

// Fitur LDR (Fase 5): tanggal spesial, surat "Buka Saat…", jadwal call/date, ide date
Route::apiResource('special-dates', SpecialDateController::class)->except('show');
Route::post('letters/{letter}/open', [LetterController::class, 'open'])->name('letters.open');
Route::apiResource('letters', LetterController::class);
Route::apiResource('date-plans', DatePlanController::class)->except('show');
Route::get('date-ideas/random', [DateIdeaController::class, 'random'])->name('date-ideas.random');
Route::get('date-ideas', [DateIdeaController::class, 'index'])->name('date-ideas.index');
Route::post('date-ideas', [DateIdeaController::class, 'store'])->name('date-ideas.store');
Route::delete('date-ideas/{id}', [DateIdeaController::class, 'destroy'])->whereNumber('id')->name('date-ideas.destroy');
Route::apiResource('moments', MomentController::class);
Route::put('moments/{moment}/reaction', [MomentReactionController::class, 'update'])->name('moments.reaction.update');
Route::delete('moments/{moment}/reaction', [MomentReactionController::class, 'destroy'])->name('moments.reaction.destroy');
Route::apiResource('moments.comments', MomentCommentController::class)->only(['index', 'store', 'destroy'])->scoped();

// Harian
Route::get('moods', [MoodController::class, 'index'])->name('moods.index');
Route::put('moods/today', [MoodController::class, 'upsertToday'])->name('moods.today');
Route::get('moods/insights', [MoodController::class, 'insights'])->name('moods.insights');
Route::get('questions/today', [QuestionController::class, 'today'])->name('questions.today');
Route::get('questions', [QuestionController::class, 'index'])->name('questions.index');
Route::put('questions/{question}/answer', [QuestionController::class, 'answer'])->name('questions.answer');
Route::post('missing-you', [MissingYouController::class, 'store'])->name('missing-you.store');
Route::get('status', [StatusController::class, 'show'])->name('status.show');
Route::put('status', [StatusController::class, 'update'])->name('status.update');
Route::delete('status', [StatusController::class, 'destroy'])->name('status.destroy');

// Rencana
Route::apiResource('goals', GoalController::class);
Route::apiResource('tasks', TaskController::class);

// Tabungan
Route::get('savings/summary', [SavingController::class, 'summary'])->name('savings.summary');
Route::get('savings/insights', [SavingInsightController::class, 'insights'])->name('savings.insights');
Route::get('savings/export', [SavingInsightController::class, 'export'])->name('savings.export');
Route::post('savings/transfers', [SavingTransactionController::class, 'transfer'])->name('savings.transfers.store');
Route::apiResource('savings', SavingController::class);
Route::get('savings/{saving}/transactions', [SavingTransactionController::class, 'index'])->name('savings.transactions.index');
Route::post('savings/{saving}/transactions', [SavingTransactionController::class, 'store'])->name('savings.transactions.store');
Route::apiResource('saving-categories', SavingCategoryController::class);
Route::apiResource('recurring-savings', RecurringSavingController::class);

// Keuangan harian (per orang; pasangan hanya bisa melihat)
Route::prefix('finance')->name('finance.')->group(function () {
    Route::get('summary', FinanceSummaryController::class)->name('summary');
    Route::apiResource('pockets', FinancePocketController::class)->except('show');
    Route::apiResource('transactions', FinanceTransactionController::class)->except('show');
});

// Notifikasi
Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
Route::post('notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');
Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
