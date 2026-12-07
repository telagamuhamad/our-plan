/** Bentuk data dari API v1 (app/Http/Resources/V1). */

export interface User {
    id: number;
    name: string;
    username: string;
    email?: string;
    avatar_url: string | null;
    timezone: string;
    /** Hanya ada untuk akun sendiri. */
    has_couple?: boolean;
    has_active_couple?: boolean;
    /** Jam tenang (jam lokal), hanya untuk akun sendiri. */
    quiet_hours?: { start: string; end: string } | null;
    created_at: string | null;
}

export type MoodKey = 'happy' | 'loved' | 'excited' | 'tired' | 'anxious' | 'sad' | 'angry';

export interface Mood {
    id: number;
    user_id: number;
    is_mine: boolean;
    date: string;
    mood: MoodKey;
    emoji: string;
    label: string;
    note: string | null;
    updated: boolean;
    created_at: string | null;
    updated_at: string | null;
}

export type StatusKey = 'work' | 'commute' | 'sleep' | 'free' | 'missing';

export interface UserStatus {
    user_id: number;
    status: StatusKey;
    emoji: string;
    label: string;
    note: string | null;
    expires_at: string;
    updated_at: string | null;
}

export interface StatusOption {
    status: StatusKey;
    emoji: string;
    label: string;
    default_minutes: number;
}

export interface Question {
    id: number;
    date: string;
    question: string;
    category: string | null;
    my_answer: string | null;
    my_answer_mode: 'app' | 'call';
    my_answered_at: string | null;
    partner_answered: boolean;
    partner_answer_mode: 'app' | 'call';
    /** Null sampai aku menjawab (disembunyikan di API). */
    partner_answer: string | null;
    partner_answered_at: string | null;
    both_answered: boolean;
}

export interface Meeting {
    id: number;
    location: string | null;
    start_date: string | null;
    end_date: string | null;
    status: 'unscheduled' | 'upcoming' | 'ongoing' | 'done';
    days_until: number;
    note: string | null;
    travelling_user_id: number | null;
    checklist_ready: number;
    checklist_total: number;
}

export type ReactionKey = 'heart' | 'laugh' | 'wow' | 'sad' | 'angry';

export interface Moment {
    id: number;
    type: 'text' | 'photo' | 'voice';
    content: string | null;
    media: {
        url: string;
        thumb_url: string | null;
        mime_type: string | null;
        size_bytes: number | null;
        width: number | null;
        height: number | null;
        duration_ms: number | null;
    } | null;
    author: User;
    is_mine: boolean;
    reactions: { summary: Partial<Record<ReactionKey, number>>; mine: ReactionKey | null };
    comments_count: number;
    posted_at: string | null;
    updated_at: string | null;
}

export interface Comment {
    id: number;
    moment_id: number;
    content: string;
    author: User;
    is_mine: boolean;
    created_at: string | null;
}

export interface AppNotification {
    id: number;
    type: string;
    message: string;
    moment_id: number | null;
    /** Rute PWA yang dibuka saat diketuk. */
    path: string;
    actor: User | null;
    is_read: boolean;
    read_at: string | null;
    created_at: string | null;
}

export interface HomePerson {
    user: User;
    local_time: string;
    utc_offset: string;
    is_daytime: boolean;
    mood_today: Mood | null;
}

export interface HomeData {
    greeting: 'pagi' | 'siang' | 'sore' | 'malam';
    me: HomePerson;
    partner: HomePerson | null;
    couple: { id: number; name: string | null; together_since: string | null; days_together: number | null };
    next_meeting: Meeting | null;
    question_today: Question;
    latest_moments: Moment[];
    savings: {
        total_saved: number;
        total_target: number;
        highlights: { id: number; name: string; current_amount: number; target_amount: number; progress: number }[];
    };
    unread_notifications: number;
    my_status: UserStatus | null;
    partner_status: UserStatus | null;
}

/** Halaman cursor pagination Laravel. */
export interface CursorPage<T> {
    data: T[];
    meta: { next_cursor: string | null; prev_cursor: string | null; per_page: number };
}

export type CoupleStatus = 'pending' | 'active';

export interface Couple {
    id: number;
    status: CoupleStatus;
    name: string | null;
    together_since: string | null;
    days_together: number | null;
    /** Hanya selama pairing belum aktif. */
    invite_code?: string;
    confirmed_by_me: boolean;
    confirmed_by_partner: boolean;
    partner: User | null;
    created_at: string | null;
}
