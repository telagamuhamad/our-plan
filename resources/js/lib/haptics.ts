/** Getaran singkat (Android). iOS Safari tidak mendukung: dilewati tanpa error. */
export function haptic(pattern: number | number[] = 10): void {
    try {
        if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
            navigator.vibrate(pattern);
        }
    } catch {
        // abaikan
    }
}
