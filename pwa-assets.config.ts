import { defineConfig, minimal2023Preset } from '@vite-pwa/assets-generator/config';

/**
 * Membuat ikon PWA dari public/icons/icon.svg (jalankan: npm run icons).
 * Hasilnya di-commit, jadi tidak perlu dijalankan saat build/deploy.
 * SVG sudah full-bleed dengan isi di zona aman, jadi tanpa padding tambahan.
 */
export default defineConfig({
    headLinkOptions: { preset: '2023' },
    preset: {
        ...minimal2023Preset,
        transparent: { ...minimal2023Preset.transparent, padding: 0 },
        maskable: { ...minimal2023Preset.maskable, padding: 0 },
        apple: { ...minimal2023Preset.apple, padding: 0 },
    },
    images: ['public/icons/icon.svg'],
});
