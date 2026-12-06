import { describe, expect, it } from 'vitest';
import { safeNext, stageOf } from './stage';
import type { Couple, User } from './types';

const user: User = { id: 1, name: 'A', username: 'a', avatar_url: null, timezone: 'Asia/Jakarta', created_at: null };

function couple(overrides: Partial<Couple> = {}): Couple {
    return {
        id: 7,
        status: 'active',
        name: null,
        together_since: '2024-02-14',
        days_together: 100,
        confirmed_by_me: true,
        confirmed_by_partner: true,
        partner: { ...user, id: 2, name: 'B' },
        created_at: null,
        ...overrides,
    };
}

describe('stageOf', () => {
    it('sends guests to login and users without an active couple to pairing', () => {
        expect(stageOf(null, null)).toBe('guest');
        expect(stageOf(user, null)).toBe('pairing');
        expect(stageOf(user, couple({ status: 'pending' }))).toBe('pairing');
    });

    it('asks for onboarding until together_since is set or onboarding is skipped', () => {
        const fresh = couple({ together_since: null });

        expect(stageOf(user, fresh, () => false)).toBe('onboarding');
        expect(stageOf(user, fresh, () => true)).toBe('app');
        expect(stageOf(user, couple(), () => false)).toBe('app');
    });
});

describe('safeNext', () => {
    it.each([
        ['/us', '/us'],
        ['/plans?tab=trips', '/plans?tab=trips'],
        [null, null],
        ['https://evil.test', null],
        ['//evil.test', null],
        ['/\\evil.test', null],
        ['us', null],
    ])('%s → %s', (input, expected) => {
        expect(safeNext(input)).toBe(expected);
    });
});
