import type { Comment, Couple, HomeData, Moment, Question, User } from '@/lib/types';

/** Data contoh untuk test UI (bentuknya sama dengan app/Http/Resources/V1). */
export const me: User = { id: 1, name: 'Ayu', username: 'ayu', email: 'ayu@example.test', avatar_url: null, timezone: 'Asia/Jakarta', quiet_hours: null, created_at: null };
export const partner: User = { id: 2, name: 'Bima', username: 'bima', avatar_url: null, timezone: 'Asia/Tokyo', created_at: null };

export function couple(overrides: Partial<Couple> = {}): Couple {
    return {
        id: 9,
        status: 'active',
        name: null,
        together_since: '2024-02-14',
        days_together: 1027,
        confirmed_by_me: true,
        confirmed_by_partner: true,
        partner,
        created_at: null,
        ...overrides,
    };
}

export function question(overrides: Partial<Question> = {}): Question {
    return {
        id: 5,
        date: '2026-12-07',
        question: 'Lagu apa yang mengingatkanmu padaku?',
        category: null,
        my_answer: null,
        my_answer_mode: 'app',
        my_answered_at: null,
        partner_answered: false,
        partner_answer_mode: 'app',
        partner_answer: null,
        partner_answered_at: null,
        both_answered: false,
        ...overrides,
    };
}

export function moment(overrides: Partial<Moment> = {}): Moment {
    return {
        id: 31,
        type: 'text',
        content: 'Hujan di sini, kangen ngopi bareng.',
        media: null,
        author: partner,
        is_mine: false,
        reactions: { summary: {}, mine: null },
        comments_count: 0,
        posted_at: new Date(Date.now() - 5 * 60_000).toISOString(),
        updated_at: null,
        ...overrides,
    };
}

export function comment(overrides: Partial<Comment> = {}): Comment {
    return { id: 70, moment_id: 31, content: 'Aku juga 🥺', author: me, is_mine: true, created_at: new Date().toISOString(), ...overrides };
}

export function home(overrides: Partial<HomeData> = {}): HomeData {
    return {
        greeting: 'pagi',
        me: { user: me, local_time: '2026-12-07T08:00:00+07:00', utc_offset: '+07:00', is_daytime: true, mood_today: null },
        partner: { user: partner, local_time: '2026-12-07T10:00:00+09:00', utc_offset: '+09:00', is_daytime: true, mood_today: null },
        couple: { id: 9, name: null, together_since: '2024-02-14', days_together: 1027 },
        next_meeting: null,
        question_today: question(),
        latest_moments: [],
        savings: { total_saved: 0, total_target: 0, highlights: [] },
        unread_notifications: 0,
        my_status: null,
        partner_status: null,
        ...overrides,
    };
}
