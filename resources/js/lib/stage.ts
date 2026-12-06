import type { Couple, User } from './types';

/**
 * Tahap user di alur masuk app. Setiap grup rute hanya terbuka untuk tahap
 * tertentu; selain itu diarahkan ke rute tahapnya (lihat app/guards.tsx).
 *
 *  guest      → belum login
 *  pairing    → login, belum punya pasangan aktif
 *  onboarding → pasangan aktif, tanggal jadian belum diisi dan belum dilewati
 *  app        → siap memakai app
 */
export type Stage = 'guest' | 'pairing' | 'onboarding' | 'app';

export const STAGE_HOME: Record<Stage, string> = {
    guest: '/login',
    pairing: '/pairing',
    onboarding: '/onboarding',
    app: '/',
};

const ONBOARDING_KEY = 'our-plan:onboarding-done';

export function onboardingDone(coupleId: number): boolean {
    try {
        return localStorage.getItem(`${ONBOARDING_KEY}:${coupleId}`) === '1';
    } catch {
        return false;
    }
}

export function markOnboardingDone(coupleId: number): void {
    try {
        localStorage.setItem(`${ONBOARDING_KEY}:${coupleId}`, '1');
    } catch {
        // Mode privat Safari: abaikan, onboarding akan muncul lagi tanpa merusak apa pun.
    }
}

export function stageOf(user: User | null, couple: Couple | null, isOnboarded: (coupleId: number) => boolean = onboardingDone): Stage {
    if (user === null) {
        return 'guest';
    }

    if (couple === null || couple.status !== 'active') {
        return 'pairing';
    }

    if (couple.together_since === null && !isOnboarded(couple.id)) {
        return 'onboarding';
    }

    return 'app';
}

/** Hanya izinkan redirect ke path internal app (cegah open redirect lewat ?next=). */
export function safeNext(next: string | null): string | null {
    if (!next || !next.startsWith('/') || next.startsWith('//') || next.includes('\\')) {
        return null;
    }

    return next;
}
