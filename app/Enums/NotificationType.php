<?php

namespace App\Enums;

/**
 * Jenis notifikasi yang valid.
 *
 * Kolom notifications.type sekarang string(50) (dulu ENUM MySQL yang butuh
 * migration ALTER setiap ada jenis baru). Daftar resmi ada di sini; jenis
 * baru cukup ditambahkan sebagai case, tanpa migration.
 */
enum NotificationType: string
{
    case Reaction = 'reaction';
    case Comment = 'comment';
    case Mention = 'mention';
    case MoodCheckIn = 'mood_check_in';
    case MoodUpdate = 'mood_update';
    case MissingYou = 'missing_you';
    case SavingMilestone25 = 'saving_milestone_25';
    case SavingMilestone50 = 'saving_milestone_50';
    case SavingMilestone75 = 'saving_milestone_75';
    case SavingMilestone100 = 'saving_milestone_100';
    case SavingOverdue = 'saving_overdue';
    case QuestionAnswered = 'question_answered';
    case PartnerFree = 'partner_free';
    case MeetingStory = 'meeting_story';
    case Letter = 'letter';
    case LetterUnlocked = 'letter_unlocked';
    case LetterOpened = 'letter_opened';
    case DatePlan = 'date_plan';
    case DatePlanReminder = 'date_plan_reminder';
    case SpecialDate = 'special_date';
    case StatusUpdate = 'status_update';
    case Moment = 'moment';
    case Meeting = 'meeting';
    case Trip = 'trip';
    case Journal = 'journal';
    case Goal = 'goal';
    case Task = 'task';
    case TaskCompleted = 'task_completed';
    case SavingActivity = 'saving_activity';
    case FinanceActivity = 'finance_activity';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Notifikasi milestone tabungan untuk persentase 25/50/75/100.
     */
    public static function savingMilestone(int $percent): self
    {
        return self::from("saving_milestone_{$percent}");
    }
}
