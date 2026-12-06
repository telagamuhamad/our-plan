import { create } from 'zustand';

export type ThemePreference = 'system' | 'light' | 'dark';

const KEY = 'our-plan:theme';
const THEME_COLORS = { light: '#FBF7F2', dark: '#1C1917' } as const;

function readPreference(): ThemePreference {
    try {
        const value = localStorage.getItem(KEY);
        return value === 'light' || value === 'dark' ? value : 'system';
    } catch {
        return 'system';
    }
}

export function resolveTheme(preference: ThemePreference, prefersDark: boolean): 'light' | 'dark' {
    return preference === 'system' ? (prefersDark ? 'dark' : 'light') : preference;
}

function apply(preference: ThemePreference): void {
    const dark = typeof matchMedia === 'function' && matchMedia('(prefers-color-scheme: dark)').matches;
    const theme = resolveTheme(preference, dark);

    document.documentElement.dataset.theme = theme;
    // Warna status bar mengikuti tema yang dipilih, bukan hanya tema sistem.
    document.querySelectorAll<HTMLMetaElement>('meta[name="theme-color"]').forEach((meta) => {
        meta.content = THEME_COLORS[theme];
    });
}

interface ThemeState {
    preference: ThemePreference;
    setPreference: (preference: ThemePreference) => void;
}

export const useTheme = create<ThemeState>((set) => ({
    preference: readPreference(),
    setPreference: (preference) => {
        try {
            localStorage.setItem(KEY, preference);
        } catch {
            // abaikan
        }
        apply(preference);
        set({ preference });
    },
}));

/** Dipanggil sekali saat start: ikuti perubahan tema sistem bila preferensi "system". */
export function watchSystemTheme(): void {
    apply(useTheme.getState().preference);

    if (typeof matchMedia !== 'function') {
        return;
    }

    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
        if (useTheme.getState().preference === 'system') {
            apply('system');
        }
    });
}
