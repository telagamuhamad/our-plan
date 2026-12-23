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
    upcoming_special_date?: SpecialDate | null;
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

/* ---------- Fase 4: rencana & tabungan ---------- */

export interface MeetingDetail extends Meeting {
    checklist: { departure_transport: boolean; return_transport: boolean; rest_place: boolean };
    trips_count?: number;
    created_at: string | null;
    updated_at: string | null;
}

export interface StoryPhoto {
    id: number;
    url: string;
    thumb_url: string;
    width: number | null;
    height: number | null;
}

export interface MeetingStory {
    id: number;
    meeting_id: number;
    highlight: string;
    author?: User;
    is_mine: boolean;
    photos: StoryPhoto[];
    created_at: string | null;
    updated_at: string | null;
}

export interface MeetingStories {
    can_write: boolean;
    mine: MeetingStory | null;
    /** Isi cerita pasangan null sampai aku menulis ceritaku. */
    partner: { written: boolean; story: MeetingStory | null };
}

export interface Trip {
    id: number;
    destination: string;
    visit_date: string | null;
    completed: boolean;
    meeting_id: number | null;
    meeting?: { id: number; location: string | null; start_date: string | null } | null;
    photos_count?: number;
    journals_count?: number;
    cover_thumb_url?: string | null;
    created_at: string | null;
    updated_at: string | null;
}

export interface TripPhoto {
    id: number;
    trip_id: number;
    caption: string | null;
    order: number;
    url: string;
    thumb_url: string;
    width: number | null;
    height: number | null;
    uploaded_by: number | null;
    created_at: string | null;
}

export type JournalMood = 'happy' | 'excited' | 'love' | 'sad' | 'tired' | 'adventurous' | 'relaxed' | 'surprised';

export interface Journal {
    id: number;
    trip_id: number | null;
    title: string;
    content: string;
    journal_date: string | null;
    mood: JournalMood | null;
    mood_emoji: string | null;
    weather: string | null;
    location: string | null;
    is_favorite: boolean;
    author?: User;
    is_mine: boolean;
    created_at: string | null;
    updated_at: string | null;
}

export type GoalStatus = 'pending' | 'in_progress' | 'completed' | 'cancelled';
export type GoalCategory = 'travel' | 'financial' | 'relationship' | 'personal' | 'health' | 'career' | 'other';

export interface Goal {
    id: number;
    title: string;
    description: string | null;
    category: GoalCategory | null;
    status: GoalStatus;
    target_date: string | null;
    progress: { total_tasks: number; completed_tasks: number; percentage: number };
    created_by: number | null;
    completed_at: string | null;
    created_at: string | null;
    updated_at: string | null;
}

export type Assignee = 'me' | 'partner' | 'both';

export interface Task {
    id: number;
    goal_id: number | null;
    title: string;
    description: string | null;
    priority: 'low' | 'medium' | 'high';
    due_date: string | null;
    assignee: Assignee;
    is_completed: boolean;
    completed_by: number | null;
    completed_at: string | null;
    reminder_enabled: boolean;
    created_by: number | null;
    created_at: string | null;
    updated_at: string | null;
}

export interface GalleryItem {
    key: string;
    id: number;
    source: 'trip' | 'moment' | 'story';
    parent_id: number;
    parent_title: string | null;
    meeting_id: number | null;
    caption: string | null;
    url: string;
    thumb_url: string;
    width: number | null;
    height: number | null;
    taken_at: string | null;
}

export interface SavingCategory {
    id: number;
    name: string;
    icon: string | null;
    color: string | null;
    description: string | null;
    is_default: boolean;
    is_editable: boolean;
    savings_count?: number;
}

export interface Saving {
    id: number;
    name: string;
    category_id: number | null;
    category?: SavingCategory | null;
    owner_id: number | null;
    is_shared: boolean;
    target_amount: number | null;
    current_amount: number;
    remaining_amount: number | null;
    progress: number;
    target_date: string | null;
    days_remaining: number | null;
    suggested_monthly_amount: number | null;
    status: string | null;
    is_completed: boolean;
    completed_at: string | null;
    created_at: string | null;
    updated_at: string | null;
}

export interface SavingTransaction {
    id: number;
    saving_id: number;
    type: 'deposit' | 'withdrawal' | 'transfer';
    amount: number;
    note: string | null;
    actor_user_id: number | null;
    created_at: string | null;
}

export type Frequency = 'daily' | 'weekly' | 'biweekly' | 'monthly';

export interface RecurringSaving {
    id: number;
    saving_id: number;
    name: string | null;
    amount: number;
    frequency: Frequency;
    status: 'active' | 'paused' | 'ended';
    start_date: string | null;
    next_run_date: string | null;
    last_run_date: string | null;
    end_date: string | null;
    total_deposits: number;
    total_deposited_amount: number;
    skip_count: number;
    user_id: number | null;
    created_at: string | null;
}

export interface SavingsSummary {
    total_saved: number;
    total_target: number;
    counts: { active: number; completed: number; overdue: number };
    by_category: { category_id: number | null; name: string | null; total_saved: number }[];
    contributions: { me: number; partner: number };
}

export interface SavingsInsights {
    months: { month: string; deposits: number; withdrawals: number; net: number; by_person: { me: number; partner: number } }[];
    totals: { deposits: number; withdrawals: number; net: number; me: number; partner: number };
    average_monthly_deposit: number;
    best_month: string | null;
}

/* ---------- Keuangan harian ---------- */

export type FinancePerson = 'me' | 'partner';
export type FinanceType = 'income' | 'expense';
export type FinanceCategory =
    | 'food'
    | 'groceries'
    | 'transport'
    | 'bills'
    | 'shopping'
    | 'health'
    | 'entertainment'
    | 'date'
    | 'gift'
    | 'savings'
    | 'salary'
    | 'bonus'
    | 'business'
    | 'other';

export interface FinancePocket {
    id: number;
    name: string;
    icon: string | null;
    opening_balance: number;
    income_total: number;
    expense_total: number;
    /** Saldo awal + pemasukan − pengeluaran, dihitung server. */
    balance: number;
    is_mine: boolean;
}

export interface FinanceTransaction {
    id: number;
    type: FinanceType;
    category: FinanceCategory;
    name: string;
    amount: number;
    transaction_date: string;
    pocket_id: number;
    pocket: { id: number; name: string | null; icon: string | null };
    /** Hanya untuk jenis "savings": tabungan yang menerima setoran. */
    saving_id: number | null;
    saving: { id: number; name: string } | null;
    is_mine: boolean;
    created_at: string | null;
}

export interface FinanceSummary {
    month: string;
    /** Saldo semua pocket saat ini (bukan per bulan). */
    balance: number;
    income: number;
    /** Tidak termasuk uang yang ditabung. */
    expense: number;
    saved: number;
    net: number;
    by_category: { category: FinanceCategory; total: number }[];
    by_day: { date: string; income: number; outgoing: number }[];
}

export type SpecialDateKind = 'anniversary' | 'birthday' | 'other';

export interface SpecialDate {
    id: number;
    title: string;
    kind: SpecialDateKind;
    date: string;
    repeats_yearly: boolean;
    next_date: string | null;
    days_until: number | null;
    years: number | null;
}

export type LetterUnlock = 'date' | 'mood' | 'manual';

export interface Letter {
    id: number;
    title: string;
    /** null sampai surat dibuka penerima (dijaga API). */
    content: string | null;
    unlock_type: LetterUnlock;
    unlock_at: string | null;
    is_mine: boolean;
    sender: { id: number | null; name: string | null };
    opened_at: string | null;
    can_open: boolean;
    created_at: string | null;
}

export type DatePlanKind = 'call' | 'online_date' | 'offline';

export interface DatePlan {
    id: number;
    title: string;
    kind: DatePlanKind;
    starts_at: string;
    duration_minutes: number | null;
    note: string | null;
    meeting_id: number | null;
    created_by: number | null;
}

export interface DateIdea {
    id: number;
    title: string;
    category: string | null;
    is_custom: boolean;
}
