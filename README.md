# Our Plan

App privat untuk pasangan LDR: kabar harian, momen, rencana ketemuan, tabungan bersama, surat "Buka Saat…", dan jadwal teleponan.

- **Backend:** Laravel 13 · PHP 8.4.27 · MySQL 8.4 · Sanctum (cookie SPA) · queue `database` · Web Push (VAPID)
- **Frontend:** PWA React 19 + TypeScript + Vite + Tailwind 4, dilayani di `/app`
- **API:** `/api/v1` (dokumentasi otomatis di `/docs/api`, hanya lokal)

Rencana dan riwayat revamp: [REVAMP_PLAN.md](REVAMP_PLAN.md).

## Menjalankan lokal

Versi dikunci: PHP 8.4.27 (phpenv), Node 22.23.4 (`.nvmrc`).

```bash
composer install
npm ci
cp .env.example .env && php artisan key:generate
php artisan migrate --seed        # akun demo memakai password palsu dari seeder
php artisan push:vapid            # sekali, untuk push notification
php artisan serve & php artisan queue:work & npm run dev
```

Buka `http://localhost:8000/app`.

Job terjadwal (`php artisan schedule:work` di lokal, cron `schedule:run` di server): pertanyaan harian, setoran rutin, pengingat ketemuan, jadwal call (15 menit sebelum), surat yang sudah bisa dibuka, dan tanggal spesial (08:00 waktu lokal).

## Tes

```bash
php artisan test     # backend (Pest)
npm test             # frontend (Vitest)
npm run typecheck
```

Tes unggah foto membutuhkan PHP GD dengan dukungan WebP.

## Struktur

| Bagian | Lokasi |
|---|---|
| API v1 | `routes/api_v1.php`, `routes/api_v1_features.php`, `app/Http/Controllers/Api/V1` |
| PWA | `resources/js` (fitur per folder di `features/`) |
| Shell PWA | `resources/views/app.blade.php` (satu-satunya view, plus template email) |
| Media privat | disk `media`, diakses lewat URL bertanda tangan `/media/...` |
