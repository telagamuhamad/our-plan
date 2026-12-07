import type { MoodKey, ReactionKey, StatusKey } from './types';

/** Status kesibukan (UserStatus::STATUSES). */
export const STATUSES: { key: StatusKey; emoji: string; label: string; hint: string }[] = [
    { key: 'work', emoji: '💼', label: 'Kerja', hint: '8 jam' },
    { key: 'commute', emoji: '🚗', label: 'Di jalan', hint: '1 jam' },
    { key: 'sleep', emoji: '😴', label: 'Tidur', hint: 'sampai pagi · notifikasi ditahan' },
    { key: 'free', emoji: '📞', label: 'Free, telepon yuk', hint: '1 jam · dia dikabari' },
    { key: 'missing', emoji: '🥺', label: 'Lagi kangen', hint: '3 jam' },
];

/** 7 mood (sama dengan MoodController::MOODS), urutan tampil dari yang paling cerah. */
export const MOODS: { key: MoodKey; emoji: string; label: string; color: string }[] = [
    { key: 'happy', emoji: '😊', label: 'Senang', color: 'var(--color-mood-happy)' },
    { key: 'loved', emoji: '❤️', label: 'Sayang', color: 'var(--color-mood-miss)' },
    { key: 'excited', emoji: '🤩', label: 'Semangat', color: 'var(--color-accent-2)' },
    { key: 'tired', emoji: '😴', label: 'Capek', color: 'var(--color-mood-tired)' },
    { key: 'anxious', emoji: '😰', label: 'Cemas', color: 'var(--color-mood-calm)' },
    { key: 'sad', emoji: '😢', label: 'Sedih', color: 'var(--color-mood-sad)' },
    { key: 'angry', emoji: '😡', label: 'Kesal', color: 'var(--color-mood-upset)' },
];

export function moodInfo(key: MoodKey) {
    return MOODS.find((mood) => mood.key === key) ?? MOODS[0];
}

/** Reaksi momen (PostReaction::EMOJI_MAP). */
export const REACTIONS: { key: ReactionKey; emoji: string; label: string }[] = [
    { key: 'heart', emoji: '❤️', label: 'Suka' },
    { key: 'laugh', emoji: '😂', label: 'Lucu' },
    { key: 'wow', emoji: '😮', label: 'Wow' },
    { key: 'sad', emoji: '😢', label: 'Sedih' },
    { key: 'angry', emoji: '😡', label: 'Kesal' },
];
