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
    created_at: string | null;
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
