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
            NotificationType::SavingMilestone25, NotificationType::SavingMilestone50, NotificationType::SavingMilestone75,
            NotificationType::SavingMilestone100, NotificationType::SavingOverdue => '/savings',
            default => '/',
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
            // Mengubah mood berkali-kali tidak perlu membunyikan HP pasangan.
            NotificationType::MoodUpdate => null,
            NotificationType::MissingYou => "💗 {$actor} lagi kangen kamu",
            NotificationType::MoodCheckIn => "Mood {$actor} hari ini",
            NotificationType::QuestionAnswered => "💬 {$actor} sudah menjawab",
            NotificationType::PartnerFree => "📞 {$actor} lagi free",
            NotificationType::MeetingStory => "📖 Cerita ketemuan dari {$actor}",
            NotificationType::Reaction, NotificationType::Comment, NotificationType::Mention => $actor,
            default => 'Tabungan',
        };

        if ($title === null) {
            return null;
        }

        $tag = match ($type) {
            NotificationType::Reaction, NotificationType::Comment, NotificationType::Mention => "moment-{$notification->post_id}",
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
