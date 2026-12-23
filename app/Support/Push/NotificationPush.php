<?php

namespace App\Support\Push;

use App\Enums\NotificationType;
use App\Models\Notification;

/**
 * Menerjemahkan baris notifikasi menjadi push dan rute PWA-nya.
 */
class NotificationPush
{
    /**
     * Rute PWA untuk notifikasi ini (tanpa awalan /app).
     */
    public static function path(Notification $notification): string
    {
        return match ($notification->typeEnum()) {
            NotificationType::Reaction, NotificationType::Comment, NotificationType::Mention => $notification->post_id ? "/moments/{$notification->post_id}" : '/moments',
            NotificationType::QuestionAnswered => '/?sheet=question',
            NotificationType::MeetingStory => str_starts_with((string) $notification->link, '/plans/') ? $notification->link : '/plans',
            NotificationType::Letter, NotificationType::LetterUnlocked, NotificationType::LetterOpened => str_starts_with((string) $notification->link, '/letters/') ? $notification->link : '/letters',
            NotificationType::DatePlan, NotificationType::DatePlanReminder => '/plans?tab=dates',
            NotificationType::SpecialDate => '/us/dates',
            NotificationType::SavingMilestone25, NotificationType::SavingMilestone50, NotificationType::SavingMilestone75,
            NotificationType::SavingMilestone100, NotificationType::SavingOverdue => '/savings',
            NotificationType::MoodCheckIn, NotificationType::MoodUpdate, NotificationType::MissingYou,
            NotificationType::PartnerFree, NotificationType::StatusUpdate => '/',
            // Jenis lain menyimpan rute PWA-nya sendiri di kolom link.
            default => str_starts_with((string) $notification->link, '/') ? (string) $notification->link : '/',
        };
    }

    /**
     * Push untuk notifikasi ini, atau null bila jenisnya cukup tersimpan di app.
     */
    public static function message(Notification $notification): ?PushMessage
    {
        $actor = $notification->actor?->name ?? 'Pasanganmu';
        $type = $notification->typeEnum();

        $title = match ($type) {
            NotificationType::MoodUpdate => "Mood {$actor} berubah",
            NotificationType::StatusUpdate => "Status {$actor}",
            NotificationType::Moment => "📸 Momen baru dari {$actor}",
            NotificationType::Meeting => '🗓️ Rencana ketemuan baru',
            NotificationType::Trip => '🧳 Perjalanan baru',
            NotificationType::Journal => "📔 Jurnal dari {$actor}",
            NotificationType::Goal => '🎯 Goal baru',
            NotificationType::Task => '📝 Tugas baru',
            NotificationType::TaskCompleted => '✅ Tugas selesai',
            NotificationType::SavingActivity => '💰 Tabungan',
            NotificationType::FinanceActivity => "👛 Keuangan {$actor}",
            NotificationType::MissingYou => "💗 {$actor} lagi kangen kamu",
            NotificationType::MoodCheckIn => "Mood {$actor} hari ini",
            NotificationType::QuestionAnswered => "💬 {$actor} sudah menjawab",
            NotificationType::PartnerFree => "📞 {$actor} lagi free",
            NotificationType::MeetingStory => "📖 Cerita ketemuan dari {$actor}",
            NotificationType::Letter => "💌 Surat dari {$actor}",
            NotificationType::LetterUnlocked => '💌 Ada surat yang bisa kamu buka',
            NotificationType::LetterOpened => "💌 {$actor} membuka suratmu",
            NotificationType::DatePlan => "📅 {$actor} bikin jadwal",
            NotificationType::DatePlanReminder => '📞 15 menit lagi',
            NotificationType::SpecialDate => '🎉 Tanggal spesial',
            NotificationType::Reaction, NotificationType::Comment, NotificationType::Mention => $actor,
            default => 'Tabungan',
        };

        if ($title === null) {
            return null;
        }

        $tag = match ($type) {
            NotificationType::Reaction, NotificationType::Comment, NotificationType::Mention => "moment-{$notification->post_id}",
            // Mood & status terbaru menggantikan notifikasi sebelumnya di HP, bukan menumpuk.
            NotificationType::MoodCheckIn, NotificationType::MoodUpdate => 'mood',
            NotificationType::StatusUpdate, NotificationType::PartnerFree => 'status',
            default => $type->value,
        };

        return new PushMessage(
            title: $title,
            body: (string) $notification->message,
            path: self::path($notification),
            tag: $tag,
            notificationId: $notification->id,
        );
    }
}
