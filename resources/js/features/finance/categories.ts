import type { FinanceCategory, FinanceType } from '@/lib/types';

/** Urutan dan isinya sama dengan FinanceTransaction::CATEGORIES di backend. */
export const FINANCE_CATEGORIES: Record<FinanceType, FinanceCategory[]> = {
    expense: ['food', 'groceries', 'transport', 'bills', 'shopping', 'health', 'entertainment', 'date', 'gift', 'savings', 'other'],
    income: ['salary', 'bonus', 'business', 'gift', 'other'],
};

export const CATEGORY_LABELS: Record<FinanceCategory, { emoji: string; label: string }> = {
    food: { emoji: '🍜', label: 'Makan & minum' },
    groceries: { emoji: '🛒', label: 'Belanja harian' },
    transport: { emoji: '🛵', label: 'Transportasi' },
    bills: { emoji: '🧾', label: 'Tagihan' },
    shopping: { emoji: '🛍️', label: 'Belanja' },
    health: { emoji: '💊', label: 'Kesehatan' },
    entertainment: { emoji: '🎬', label: 'Hiburan' },
    date: { emoji: '💕', label: 'Kencan' },
    gift: { emoji: '🎁', label: 'Hadiah' },
    savings: { emoji: '🐷', label: 'Tabungan' },
    salary: { emoji: '💼', label: 'Gaji' },
    bonus: { emoji: '✨', label: 'Bonus' },
    business: { emoji: '🏪', label: 'Usaha' },
    other: { emoji: '📌', label: 'Lainnya' },
};
