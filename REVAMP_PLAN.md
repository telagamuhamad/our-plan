# Our Plan — Revamp Plan (API v1 + PWA)

> Branch: `revamp-new` · Dibuat: 6 Desember 2026
> Tujuan: aplikasi pribadi untuk berdua (LDR) yang **dibuka setiap hari**, nyaman dilihat, dan jalan di Android + iOS sebagai PWA, tanpa App Store.

## Status progres

_Terakhir diperbarui: 6 Desember 2026_

| Bagian | Status | Keterangan |
|---|---|---|
| Runtime & framework | ✅ Selesai | Laravel 13.45, PHP 8.4.27 (phpenv), Node 22.23.4 (nvm), MySQL 8.4.13 (WSL), Sanctum 4, PHPUnit 12, Vite 8. Commit `d293dd2` di `revamp-new` |
| Fase 0: Fondasi | ✅ Selesai | Pest + factory + seeder demo, 3 bug lama, env queue/locale/UTC, test isolasi couple (19 kebocoran tercatat untuk Fase 1), Scramble `/docs/api`, CI, Pint seluruh repo. Tersisa hanya persiapan server sebelum merge ke `main` |
| Fase 1: API v1 inti | ✅ Selesai | 1a isolasi data, 1b notifikasi string + uang integer, 1c media privat + WebP, 1d fondasi v1 (auth/me/couple, Sanctum SPA), 1e 89 endpoint fitur + Policy, 1f `GET /v1/home`. 229 test hijau. `/api` lama tetap hidup |
| Fase 2: Kerangka PWA | ✅ Selesai | React 19 + TS + Vite 8 + Tailwind 4 di `/app`, design token terang/gelap (kontras diuji), 9 komponen dasar, bottom nav + side rail, auth/pairing/onboarding, manifest + ikon + service worker. 243 test backend + 63 test frontend hijau. Dicek di browser: daftar → pairing dua akun → onboarding → beranda |
| Fase 3: Fitur harian | ✅ Dibangun (uji pakai 1 minggu menunggu deploy HTTPS) | Beranda lengkap, status kesibukan, Momen (feed, foto/teks, reaksi, komentar), Kangen + Web Push (queue, jam tenang, status Tidur), halaman notifikasi. 274 test backend (9 test foto gagal hanya di PHP lokal tanpa WebP; hijau di CI) + 75 test frontend. Dicek di browser ukuran HP |
| Fase 4: Fitur perencanaan | ✅ Dibangun | Rencana (ketemuan + checklist, perjalanan + foto + jurnal, Cerita Ketemuan pengganti rating), goals & tugas, Tabungan (transaksi, transfer, kategori, setoran rutin, grafik aku/dia, ekspor CSV), Galeri bersama. 284 test backend (10 test foto gagal hanya di PHP lokal tanpa WebP; hijau di CI) + 83 test frontend. Dicek di browser ukuran HP. Perlu `php artisan migrate` |
| Fase 5: Fitur LDR + pembersihan | ✅ Dibangun | Tanggal spesial (+ kartu beranda, pengingat H-7/H-1/hari-H), surat "Buka Saat…" (isi dijaga API), jadwal call/date dua zona waktu + pengacak ide date, rekam voice note. Blade, controller web, `/api` lama, Bootstrap, dan dokumen lama dihapus; `route:cache` berhasil. 228 test backend (8 test foto gagal hanya di PHP lokal tanpa WebP) + 86 test frontend. Perlu `php artisan migrate` |
| Fase 6 | ⬜ Belum mulai | |

---

## 0. Ringkasan

| Area | Awal revamp | Setelah revamp |
|---|---|---|
| Frontend | Blade + Bootstrap CDN (63 view), plus repo Expo terpisah | **React + TypeScript SPA sebagai PWA**, satu repo dengan Laravel |
| API | `/api/...`, URL bergaya `index/store/show`, format response beda-beda | **`/api/v1`**, RESTful, satu format response, terdokumentasi otomatis |
| Auth | Sanctum token | Sanctum **cookie (SPA)** untuk PWA; token tetap untuk native nanti |
| Data | Meetings, travels, savings **tidak punya `couple_id`** | Semua data di-scope ke couple |
| Notifikasi | Hanya tabel DB, tidak ada push | **Web Push** ke HP (Android + iOS 16.4+) via queue |
| Framework | Laravel 10 (sudah EOL) · PHP 8.3.28 · Node 18 (EOL) | **Laravel 13 · PHP 8.4.27 · Node 22.23.4** ✅ |

**Prinsip produk** (dari blueprint, tetap berlaku): sedikit fitur yang dipakai tiap hari lebih baik daripada banyak fitur yang jarang disentuh. Buka app → 5 detik sudah tahu *"dia lagi apa, kapan kita ketemu, hari ini ngobrolin apa."*

---

## 1. Temuan dari kode saat ini

Ini alasan beberapa langkah di bawah wajib dikerjakan, bukan sekadar kosmetik.

1. **Kebocoran data antar-couple (paling penting).**
   Tabel `meetings`, `travel`, `savings` dibuat sebelum ada konsep couple dan **tidak punya `couple_id`**. `MeetingRepository::getAllMeetings()` dan `findMeetingById()` tidak memfilter per couple. Begitu ada couple kedua yang mendaftar, mereka bisa melihat atau mengubah data Anda (IDOR).
2. **117 nama route duplikat** antara `routes/web.php` dan `routes/api.php` (misalnya `goals.index`, `meetings.show`). `php artisan route:cache` akan gagal di production, dan `route('...')` bisa mengarah ke URL yang salah.
3. **Kolom `notifications.type` berupa ENUM.** Setiap tipe baru butuh migration `ALTER` (sudah ada 4 migration seperti ini). Ganti dengan `string` + PHP backed enum.
4. **Logika ganda:** controller web dan controller API untuk fitur yang sama (sekitar 20 pasang). Setelah PWA jadi, seluruh lapisan web/Blade bisa dihapus.
5. **Hal lain:**
   - Tidak ada test sama sekali (hanya `ExampleTest`).
   - Ada file `SavingsComparisonService_broken.php`.
   - `QUEUE_CONNECTION=sync`, sehingga notifikasi atau push yang lambat ikut memperlambat request.
   - Foto disimpan di disk `public`, jadi URL-nya bisa ditebak dan dibuka siapa saja.
   - "Hari ini" (mood, pertanyaan) perlu dihitung sesuai **timezone masing-masing**. Ini penting untuk LDR beda zona waktu.

---

## 2. Arsitektur target

```
our-plan/  (satu repo, satu deploy)
├── .nvmrc                  22.23.4 (Node hanya untuk build)
├── bootstrap/app.php       Laravel 13: middleware, route, exception terpusat
├── app/                    Laravel 13 (PHP 8.4): API v1, services, notifications, jobs
├── routes/
│   ├── api.php             /api/v1/* (satu-satunya API)
│   └── web.php             hanya: catch-all → SPA shell, auth cookie (Sanctum)
├── resources/
│   ├── views/app.blade.php shell HTML untuk SPA (satu-satunya Blade)
│   └── js/                 React + TS PWA
└── public/
    ├── manifest.webmanifest
    ├── sw.js               (dibuat oleh vite-plugin-pwa)
    └── icons/
```

**Kenapa SPA + API, bukan Inertia?**
- Anda minta API yang rapi. Dengan SPA, API v1 adalah satu-satunya sumber data, tanpa duplikasi controller.
- Kalau nanti PWA ingin dibungkus Capacitor jadi aplikasi native, API dan kodenya bisa dipakai ulang 100%.
- Tetap satu repo dan satu domain, sehingga cookie auth tanpa CORS.

### Versi runtime (dikunci demi keamanan)

| Runtime | Versi (dikunci) | Alasan | Dikunci di |
|---|---|---|---|
| **PHP** | **8.4.27** | Security release 21 Okt 2026 yang menutup 2 celah RCE kritis tanpa autentikasi (CVE-2026-109618, CVE-2026-109619). Semua 8.4 di bawahnya rentan | `composer.json` → `"php": "^8.4.27"` dan `config.platform.php: "8.4.27"`; image Docker `php:8.4.27-fpm`; CI |
| **Laravel** | **13.x** | Major terbaru dengan masa security fix terpanjang; mendukung PHP 8.3–8.5 | `composer.json` → `"laravel/framework": "^13.0"` |
| **Node.js** | **22.23.4** (LTS "Jod") | Security release dengan fix TLS (CVE-2026-106069, CVE-2026-106072) dan OpenSSL 3.5.9 | `.nvmrc` = `22.23.4`; `package.json` → `"engines": { "node": "22.23.4" }` + `engine-strict=true` di `.npmrc`; CI |
| **MySQL** | 8.4 LTS | Versi LTS yang masih didukung | `docker-compose.yml`, server |

Aturan versi:
- PHP dan Node **dikunci tepat** di 8.4.27 dan 22.23.4: di WSL, Docker, CI, dan server. Semua lingkungan harus memakai versi yang sama persis.
- Saat plan ini ditulis sudah ada **PHP 8.4.28** (19 Nov 2026) dan **Node 22.23.5** (fix HTTP/2). Keduanya **sengaja belum diambil**. Naik ke patch berikutnya dilakukan sebagai keputusan sadar: baca changelog dan advisory-nya, lalu ubah versi di semua tempat penguncian di atas dalam satu commit.
- Node **hanya dibutuhkan saat build** (Vite) dan di CI. Server production cukup menjalankan PHP, karena aset hasil `npm run build` sudah statis. Ini juga mengurangi permukaan serangan di server.
- PPA `ondrej/php` dan paket distro selalu memasang patch terbaru, jadi tidak bisa dipakai untuk mengunci 8.4.27. PHP dijalankan lewat **Docker image `php:8.4.27-*`** (paling mudah dan sama persis di semua lingkungan), atau dibangun dari source dengan `phpenv`. Node dipasang lewat `nvm install` yang membaca `.nvmrc`.
- `composer audit` dan `npm audit --omit=dev` dijalankan di CI dan menggagalkan build bila ada advisory tingkat high/critical.

### Stack

| Layer | Pilihan | Catatan |
|---|---|---|
| Backend | Laravel 13, PHP 8.4, MySQL 8.4 | Lihat 4.5 untuk strategi upgrade |
| Auth | Sanctum 4.x (stateful SPA cookie) | Token ability tetap untuk klien native nanti |
| Queue | `database` driver + Supervisor | Cukup untuk 2 user; tanpa Redis |
| Push | `laravel-notification-channels/webpush` (VAPID) | Tanpa Firebase |
| Gambar | `intervention/image` | Resize + WebP + thumbnail |
| API docs | `dedoc/scramble` | OpenAPI otomatis di `/docs/api` |
| Test | Pest | Feature test per endpoint |
| Frontend | React 19 + TypeScript + Vite | |
| Routing | React Router (data router) | |
| Data fetching | TanStack Query | Cache, refetch saat app dibuka lagi, optimistic update |
| State UI | Zustand (kecil, seperlunya) | |
| Form | react-hook-form + zod | |
| Styling | Tailwind CSS v4 + design token (CSS variables) | Lihat bagian 5 |
| Komponen | Radix UI primitives (dialog, sheet, popover) | Aksesibel, tanpa gaya bawaan |
| Ikon | Lucide | |
| Animasi | Motion (framer-motion), ringan | Menghormati `prefers-reduced-motion` |
| Tanggal | date-fns + `date-fns-tz` | Locale `id` |
| PWA | `vite-plugin-pwa` (Workbox) | |
| Chart | HTML/CSS sendiri (hanya di halaman tabungan) | Cukup untuk satu grafik batang; tanpa dependensi tambahan |

---

## 3. Struktur fitur (yang dipertahankan, digabung, ditambah)

### 3.1 Dipertahankan dan dirapikan
- Auth, profil, pairing
- Meetings → diberi nama di UI **"Ketemuan"**, dengan checklist persiapan (transport pergi/pulang, penginapan)
- Travels → **"Rencana Jalan"**, termasuk foto dan jurnal
- Savings → **"Tabungan"**, termasuk kategori, transaksi, dan setoran rutin
- Timeline → **"Momen"**, termasuk reaksi dan komentar
- Mood check-in, Missing You, Question of the Day, Goals, Tasks, Notifications

### 3.2 Digabung atau disederhanakan
| Sekarang | Jadi |
|---|---|
| `savings-analytics/*` (8 endpoint) + `savings-comparison/*` (6 endpoint) | `GET /savings/summary` + `GET /savings/insights?range=` (2 endpoint) |
| `savings/upcoming-deadlines` + `savings-analytics/upcoming` | satu: `GET /savings?due_within=30` |
| `/user` + `/profile` | satu: `GET /me` |
| `/pairing` + `/pairing/status` | satu: `GET /couple` |
| Meeting feedback (rating bintang) | **"Cerita Ketemuan"**: setelah ketemuan selesai, masing-masing menulis highlight + 1–3 foto favorit. Lebih hangat daripada rating |
| Travel photos + timeline images | **Galeri bersama**: satu tampilan, dikelompokkan per bulan atau per ketemuan |
| Savings comparison "siapa nabung lebih banyak" | Dibingkai ulang jadi **"kontribusi bersama"**: kerja sama, bukan kompetisi |

### 3.3 Fitur baru (khusus LDR), diurutkan dari dampak terbesar

1. **Dua jam (Dual Clock) + status kesibukan** ⭐
   - Di beranda tampil jam lokal Anda dan pasangan berdampingan, dengan penanda siang/malam.
   - Status singkat yang hilang otomatis: *Kerja · Di jalan · Tidur · Free, telepon yuk · Lagi kangen*.
   - Saat status *Tidur*, app memberi tanda halus dan Missing You tidak memicu push berbunyi (mode senyap).
   - Backend: tabel `user_statuses` (`status`, `emoji`, `expires_at`). Timezone sudah ada di `users`.

2. **Hari bersama dan tanggal spesial**
   - Field `couples.together_since`, ditambah tabel `special_dates` (anniversary, ulang tahun, dan lainnya, bisa berulang tiap tahun).
   - Beranda menampilkan *"812 hari bersama"* dan pengingat H-7 / H-1 lewat push.

3. **Surat "Buka Saat…" (Time Capsule)** (dari blueprint, belum diimplementasi)
   - Tulis surat yang baru bisa dibuka pada tanggal tertentu atau saat kondisi tertentu: *"buka saat kamu sedih"*, *"buka saat ketemuan berikutnya"*.
   - Tabel `letters` (`sender_id`, `title`, `content`, `unlock_type: date|mood|manual`, `unlock_at`, `opened_at`), memakai soft delete.
   - Sebelum terbuka, isi surat **tidak** dikirim ke klien (diproteksi di API, bukan hanya disembunyikan di UI).

4. **Jadwal teleponan / Date Night**
   - Jadwalkan video call atau date online dengan waktu yang otomatis dikonversi ke kedua timezone, ditambah pengingat push 15 menit sebelumnya.
   - Fitur *"Ide date online"*: pengacak aktivitas (nonton bareng, masak menu sama, main game, dan lainnya). Daftarnya disimpan di seeder dan bisa ditambah sendiri.
   - Tabel `date_plans` (`title`, `starts_at` UTC, `kind: call|online_date|offline`, `meeting_id` nullable).

5. **Voice note di Momen**
   - Rekam suara langsung dari PWA (MediaRecorder, didukung iOS Safari 14.5+).
   - Durasi maksimal 2 menit, disimpan sebagai `audio/mp4` atau `audio/webm`.

6. **Rekap mingguan** (fase terakhir, opsional)
   - Setiap Minggu malam: ringkasan mood seminggu, momen terpopuler, progres tabungan, hitung mundur ketemuan.
   - Dikirim sebagai notifikasi dan muncul sebagai kartu di beranda. Versi awal cukup berbasis template, AI bisa ditambahkan nanti.

> Tidak masuk scope: widget homescreen (PWA tidak bisa), chat real-time (sudah ada WhatsApp; app ini **pelengkap**, bukan pengganti).

---

## 4. Rencana API v1

### 4.1 Konvensi
- Prefix **`/api/v1`**. Semua route memakai `Route::apiResource()` dan route model binding yang **di-scope ke couple**.
- **Format response tunggal**, dibentuk lewat API Resources:
  ```json
  { "data": { ... } }
  { "data": [ ... ], "meta": { "current_page": 1, "per_page": 20, "total": 75, "last_page": 4 } }
  { "message": "Validasi gagal.", "errors": { "field": ["..."] } }
  ```
  Status sukses atau gagal cukup dilihat dari HTTP status, jadi field `success` dihapus.
- **Kode status:** 200 / 201 / 204 (delete) / 401 / 403 / 404 / 409 (konflik, mis. sudah check-in) / 422 (validasi) / 429.
- **Uang:** integer rupiah (`amount: 150000`), tanpa desimal. Kolom `decimal(28,2)` dimigrasikan ke `bigInteger`.
- **Waktu:** disimpan dalam UTC, dikirim dalam ISO 8601 dengan offset. Tanggal tanpa jam memakai `YYYY-MM-DD`. Logika "hari ini" memakai `users.timezone`.
- **Semua list dipaginasi** (default 20). Timeline dan galeri memakai *cursor pagination* untuk infinite scroll.
- **Pesan dalam Bahasa Indonesia** lewat `lang/id/*.php` (set `APP_LOCALE=id`).
- **Validasi** selalu lewat FormRequest. **Otorisasi** lewat Policy (`CouplePolicy` dasar: resource milik couple user).
- File media dilayani lewat **signed URL** dari disk privat, bukan `/storage/...` publik.

### 4.2 Peta endpoint

```
Auth & akun
POST   /v1/auth/register
POST   /v1/auth/login                 (cookie untuk SPA; ?device_name= → token untuk native)
POST   /v1/auth/logout
POST   /v1/auth/forgot-password
POST   /v1/auth/reset-password
GET    /v1/me
PATCH  /v1/me                         (nama, username, email, timezone)
PUT    /v1/me/password
POST   /v1/me/avatar
DELETE /v1/me/avatar
PUT    /v1/me/status                  (status singkat + expires_at)     [BARU]
POST   /v1/push-subscriptions         (Web Push)                        [BARU]
DELETE /v1/push-subscriptions
PATCH  /v1/me/notification-settings   (jenis notif & jam tenang)        [BARU]

Couple
GET    /v1/couple                     (status, partner, together_since)
POST   /v1/couple/invite
POST   /v1/couple/join
POST   /v1/couple/confirm             (couple diambil dari user login, tanpa couple_id)
PATCH  /v1/couple                     (together_since, nama couple, tema)
DELETE /v1/couple                     (leave / unpair)

Beranda
GET    /v1/home                       (agregasi 1 request: partner + status + jam,
                                       mood hari ini berdua, ketemuan berikutnya,
                                       pertanyaan hari ini, tanggal spesial terdekat,
                                       3 momen terbaru, ringkasan tabungan)  [BARU]

Ketemuan & perjalanan
apiResource /v1/meetings
GET    /v1/meetings/next              (countdown)
GET    /v1/meetings/{meeting}/stories       [BARU, pengganti feedback]
POST   /v1/meetings/{meeting}/stories
apiResource /v1/trips                 (dulu: travels)
PATCH  /v1/trips/{trip}               (meeting_id, visit_date, completed: semuanya lewat update biasa)
apiResource /v1/trips/{trip}/photos   (+ POST batch, PATCH /order)
apiResource /v1/journals              (+ POST /{journal}/favorite)

Momen & galeri
apiResource /v1/moments               (dulu: timeline; text | photo | voice)
PUT    /v1/moments/{moment}/reaction  (emoji; DELETE untuk menghapus)
apiResource /v1/moments/{moment}/comments (index, store, destroy)
GET    /v1/gallery?group=month|meeting                                    [BARU]

Harian
GET    /v1/moods?from=&to=
PUT    /v1/moods/today                (upsert check-in hari ini, sesuai timezone user)
GET    /v1/moods/insights
GET    /v1/questions/today
GET    /v1/questions?page=            (arsip)
PUT    /v1/questions/{question}/answer
POST   /v1/missing-you                (cooldown, menghormati status Tidur)

Surat & tanggal spesial                                                   [BARU]
apiResource /v1/letters               (isi disembunyikan sampai unlock)
POST   /v1/letters/{letter}/open
apiResource /v1/special-dates

Rencana
apiResource /v1/goals                 (status lewat PATCH)
apiResource /v1/tasks                 (?assignee=me|partner|all&status=)
apiResource /v1/date-plans            [BARU]
GET    /v1/date-ideas/random          [BARU]

Tabungan
apiResource /v1/savings
POST   /v1/savings/{saving}/transactions
POST   /v1/savings/transfers
apiResource /v1/saving-categories
apiResource /v1/recurring-savings     (pause/resume/skip lewat PATCH status)
GET    /v1/savings/summary
GET    /v1/savings/insights?range=6m
GET    /v1/savings/export             (CSV)

Notifikasi
GET    /v1/notifications              (cursor)
GET    /v1/notifications/unread-count
POST   /v1/notifications/read         (body: ids[] atau all=true)
DELETE /v1/notifications/{notification}
```

### 4.3 Perubahan database

| Migration | Isi |
|---|---|
| `add_couple_id_to_legacy_tables` | `couple_id` (FK, index) di `meetings`, `travel`, `savings`, `saving_categories`, `recurring_savings`, `saving_transactions` (opsional). **Backfill:** isi dengan ID couple yang aktif (data lama hanya milik Anda berdua), lalu jadikan `NOT NULL` |
| `rename_travel_to_trips` | Opsional, demi konsistensi nama |
| `change_notifications_type_to_string` | ENUM → `string(50)`, divalidasi oleh `App\Enums\NotificationType` |
| `convert_money_columns_to_integer` | `decimal(28,2)` → `bigInteger` |
| `add_together_since_to_couples` | `together_since date null` |
| `create_user_statuses_table` | `user_id`, `status`, `emoji`, `message`, `expires_at` |
| `create_special_dates_table` | `couple_id`, `title`, `date`, `repeats_yearly`, `remind_days_before` |
| `create_letters_table` | lihat 3.3 |
| `create_date_plans_table` + `date_ideas` | lihat 3.3 |
| `create_meeting_stories_table` | menggantikan `meeting_feedbacks` (data lama dimigrasikan) |
| `create_push_subscriptions_table` | bawaan paket webpush |
| `add_notification_prefs_to_users` | `json notification_settings`, `quiet_hours_start/end` |
| `add_media_fields` | `width`, `height`, `thumb_path`, `mime`, `duration_ms` (untuk voice) |

Scoping: trait `BelongsToCouple` dengan global scope `where couple_id = auth()->user()->couple_id`, ditambah `creating` hook yang mengisi `couple_id` otomatis. Dengan ini **semua query aman secara default**.

### 4.4 Notifikasi dan push

- Pakai sistem **Laravel Notifications** standar (channel `database` + `WebPush`), menggantikan `Notification::create()` manual di 4 service. Tabel `notifications` custom diganti tabel standar Laravel; data lama dimigrasikan.
  > Diubah saat Fase 3: tabel custom dipertahankan selama versi Blade masih ada; push dikirim dari event `created` model (lihat catatan Fase 3).
- Semua notifikasi `ShouldQueue`, dengan `QUEUE_CONNECTION=database` + worker di Supervisor.
- Notifikasi menghormati **jam tenang** dan status *Tidur* penerima. Saat itu notifikasi tetap tersimpan di DB, tapi push-nya ditunda sampai jam tenang selesai.
- Daftar notifikasi:

| Pemicu | Isi push | Waktu |
|---|---|---|
| Missing You | "💗 {nama} lagi kangen kamu" | langsung |
| Pasangan check-in mood | "{nama} merasa 😊 hari ini" | langsung |
| Momen baru / komentar / reaksi | ringkas | langsung |
| Pertanyaan hari ini | "Pertanyaan hari ini sudah ada" | 07:00 waktu lokal masing-masing |
| Pasangan sudah menjawab | "{nama} sudah menjawab, giliranmu" | langsung |
| Pengingat ketemuan | H-30, H-7, H-1 + checklist yang belum siap | 08:00 lokal |
| Jadwal call / date | 15 menit sebelum | sesuai jadwal |
| Tanggal spesial | H-7, H-1, hari-H | 08:00 lokal |
| Surat bisa dibuka | "💌 Ada surat yang bisa kamu buka" | saat unlock |
| Milestone tabungan | 25 / 50 / 75 / 100% | langsung |

- Scheduler: command yang ada dipertahankan, tapi dijalankan **per jam** dan memproses user yang jam lokalnya sesuai. Dengan begitu "07:00 lokal" benar untuk dua timezone berbeda.

### 4.5 Upgrade ke Laravel 13 + PHP 8.4

Loncatan dari 10 ke 13 adalah **tiga major version**. Ada dua cara:

| | A. Upgrade bertahap di tempat | B. Skeleton Laravel 13 baru, kode dipindahkan (**direkomendasikan**) |
|---|---|---|
| Langkah | 10 → 11 → 12 → 13, masing-masing mengikuti upgrade guide | `laravel new` (13.x) di folder sementara, lalu struktur barunya disalin ke repo ini di branch `revamp-new`. `app/Models`, `app/Services`, migration, command, dan config custom dipindahkan |
| Struktur hasil | Struktur lama (`Http/Kernel.php`, `Console/Kernel.php`, `RouteServiceProvider`) tetap ada | Struktur baru yang ramping: middleware, route, schedule, dan exception di `bootstrap/app.php` dan `routes/console.php` |
| Risiko | Banyak langkah perantara yang akhirnya dibuang | Harus teliti memindahkan config custom (Sentry, Sanctum, filesystem) |
| Cocok karena | — | Seluruh layer web/Blade dan route `/api` lama memang akan dihapus. Yang perlu dibawa hanya model, service, dan migration |

Langkah opsi B:
1. Pasang PHP 8.4.27 (dengan ekstensi `intl`, `gd`/`imagick`, `pdo_mysql`, `mbstring`, `bcmath`, `zip`) dan Node 22.23.4 di WSL. Karena PPA `ondrej/php` selalu memasang patch terbaru, PHP 8.4.27 yang tepat dipasang lewat **Docker (`php:8.4.27-fpm`/`-cli`) atau build dari source / `phpenv`**. Tambahkan `.nvmrc`.
2. Buat skeleton Laravel 13 dan salin ke repo: `bootstrap/`, `config/` (lalu gabungkan dengan config lama), `routes/`, `composer.json`, `package.json`, `vite.config.*`.
3. Pindahkan `app/Models`, `app/Services`, `app/Repositories`, `app/Console/Commands`, `database/migrations`, dan `app/Http/Middleware/EnsureUserBelongsToCouple.php` serta `PairingThrottle.php` (didaftarkan ulang di `bootstrap/app.php`). Pindahkan jadwal dari `Console/Kernel.php` ke `routes/console.php`.
4. Sementara itu, route `/api` lama ikut dipindahkan **apa adanya** supaya bisa dibandingkan dengan v1. Blade dan controller web **tidak** dibawa. Versi lama tetap aman di branch `main` bila sewaktu-waktu perlu dirujuk.
5. Paket pendamping dinaikkan ke versi yang mendukung Laravel 13: `laravel/sanctum` 4.x, `sentry/sentry-laravel`, Pest (versi terbaru), `dedoc/scramble`. Cek dengan `composer why-not laravel/framework 13.*` sebelum menulis constraint.
6. Jalankan `php artisan migrate:fresh --seed` di database lokal dan test suite. Lalu uji `migrate` di **salinan** database production (bila ada).
7. Perubahan perilaku yang perlu diperiksa: cara hashing password, cast tanggal/`Carbon` 3, nama kolom `personal_access_tokens`, dan default `APP_TIMEZONE`. Ikuti bagian *High/Medium impact* di upgrade guide 11, 12, dan 13.

---

## 5. Desain visual

Target rasa: **hangat, lembut, intim, tidak kaku**, seperti buku catatan berdua, bukan dashboard kantor.

### 5.1 Warna (design token)

Mode terang memakai krem hangat, bukan putih murni. Mode gelap memakai cokelat-arang hangat, bukan hitam pekat.

| Token | Light | Dark | Dipakai untuk |
|---|---|---|---|
| `--bg` | `#FBF7F2` krem | `#1C1917` | latar halaman |
| `--surface` | `#FFFFFF` | `#262220` | kartu |
| `--surface-2` | `#F4EDE5` | `#2F2A27` | input, chip, latar sekunder |
| `--border` | `#EAE1D7` | `#3A3431` | garis tipis |
| `--text` | `#2B2523` | `#F3EDE7` | teks utama |
| `--text-muted` | `#6F645E` | `#A89E97` | teks sekunder |
| `--primary` | `#C8645A` terracotta-rose | `#E8907F` | ikon, aksen cinta, teks besar |
| `--primary-strong` | `#AD4F45` | `#E8907F` | latar tombol utama, teks berwarna primary |
| `--on-primary` | `#FFFFFF` | `#2B2523` | teks di atas tombol utama |
| `--primary-soft` | `#F8E3DE` | `#4A2E29` | latar tombol sekunder, highlight |
| `--on-primary-soft` | `#8F3F36` | `#F6C9BF` | teks di atas `primary-soft` |
| `--accent` | `#7FA38A` sage | `#93B89E` | progres, sukses, tabungan |
| `--accent-2` | `#E9B872` madu | `#E2B66F` | countdown, tanggal spesial |
| `--danger` | `#B8472F` | `#E06C52` | hapus, error |

> Diubah saat Fase 2: `#D9776A` di atas krem hanya 2,9:1, jadi primary light digelapkan dan ditambah `primary-strong` / `on-primary` / `on-primary-soft`. `text-muted` dan `danger` light ikut digelapkan. Semua pasangan teks diuji otomatis (`resources/js/styles/tokens.test.ts`, ≥ 4.5:1; ikon dan teks besar ≥ 3:1). Aturan: teks berwarna primary memakai `text-primary-strong`.

- Warna mood (lembut, tidak neon): senang `#F2C14E` · tenang `#8FBFB0` · biasa `#B8ADA4` · capek `#A3A0C8` · sedih `#7FA0C8` · kesal `#D98068` · kangen `#E89AAE`.
- Kontras teks memenuhi WCAG AA (≥ 4.5:1), divalidasi saat token difinalkan.
- Opsional: setiap user memilih **warna diri sendiri** (rose / sage / lavender / ocean), dipakai untuk menandai "punyaku vs punyanya" di timeline, tasks, dan chart.

### 5.2 Tipografi
- **Teks UI:** *Plus Jakarta Sans* (400 / 500 / 600 / 700). Ramah, sangat terbaca di layar kecil, dan dibuat desainer Indonesia.
- **Aksen emosional:** *Fraunces* (serif lembut, 500–600), **hanya** untuk sapaan, angka countdown besar, judul surat, dan judul halaman besar. Jangan dipakai untuk teks panjang.
- Skala ukuran (mobile): 12 · 14 · **16 (body)** · 18 · 22 · 28 · 40 (angka hero). Line-height body 1.55.
- `font-variant-numeric: tabular-nums` untuk nominal uang dan jam.
- Font di-self-host (`@fontsource`) supaya tetap jalan offline dan tidak bergantung pada Google Fonts.

### 5.3 Bentuk, ruang, dan gerak
- Radius: kartu 20px, tombol/input 14px, chip/avatar penuh. Sudut membulat membuat kesan lembut.
- Spasi berbasis 4px. Padding halaman 16–20px, jarak antar-kartu 12–16px. Beri ruang napas, jangan terlalu padat.
- Shadow sangat tipis (`0 1px 2px rgb(43 37 35 / .04), 0 4px 16px rgb(43 37 35 / .06)`). Di mode gelap, ganti shadow dengan border halus.
- Animasi 150–250ms dengan ease-out: kartu muncul halus, tombol Missing You "berdenyut" saat ditekan, angka countdown berganti dengan transisi. Semua dimatikan bila user memilih `prefers-reduced-motion`.
- Target sentuh minimal 44×44px. Aksi utama berada di zona jempol (bagian bawah layar).
- Ilustrasi kosong (*empty state*) dengan micro-copy hangat, contoh: *"Belum ada momen hari ini. Kirim satu foto kecil, dia pasti senang."*

### 5.4 Tata letak dan navigasi

Bottom navigation (5 tab), menghormati *safe area* iPhone:

| Tab | Isi |
|---|---|
| 🏠 **Beranda** | ringkasan harian (lihat 5.5) |
| 📸 **Momen** | timeline · galeri · surat |
| 📅 **Rencana** | ketemuan · perjalanan · jadwal call · goals · tasks |
| 🐷 **Tabungan** | target, transaksi, setoran rutin, insight |
| 👤 **Kita** | profil berdua, tanggal spesial, arsip pertanyaan, statistik mood, pengaturan |

- Form dan detail dibuka sebagai **bottom sheet** (geser untuk menutup), bukan pindah halaman, supaya terasa seperti aplikasi native.
- Tombol **"+" kontekstual** di kanan bawah setiap tab (tambah momen / rencana / transaksi).
- Desktop atau tablet: konten di tengah (max-width 560px), bottom nav berubah jadi side rail. Tetap nyaman dibuka di laptop.

### 5.5 Beranda (urutan dari atas)

```
┌─────────────────────────────────────┐
│ Selamat pagi, Telaga ☀️              │  ← Fraunces, sapaan sesuai jam lokal
│ 812 hari bersama                    │
├─────────────────────────────────────┤
│ [Kamu 07:12 ☀️]   [Dia 08:12 ☀️]     │  ← Dual clock
│ Dia: 💼 Kerja · sampai 17:00        │  ← status pasangan
├─────────────────────────────────────┤
│  23 hari lagi ketemu 🧳              │  ← countdown, warna madu
│  Bandung · 2 dari 3 persiapan siap  │
├─────────────────────────────────────┤
│ Mood hari ini                       │
│ Kamu: (pilih mood ⟶ 7 emoji)        │  ← check-in 1 tap
│ Dia:  😊 "semangat meeting!"        │
├─────────────────────────────────────┤
│ 💬 Pertanyaan hari ini              │
│ "Hal kecil apa yang bikin kamu..."  │
│ [Jawab]  · Dia sudah menjawab 🔒     │  ← jawaban terbuka setelah kamu jawab
├─────────────────────────────────────┤
│ Momen terbaru (3 kartu horizontal)  │
├─────────────────────────────────────┤
│ 🐷 Dana Nikah ████████░░ 72%         │
└─────────────────────────────────────┘
              [ 💗 Kangen ]              ← tombol Missing You melayang
```

Semua data ini diambil dalam **satu request** (`GET /v1/home`), sehingga beranda terbuka cepat bahkan di sinyal lemah.

---

## 6. PWA

- **Manifest:** `name: "Our Plan"`, `display: standalone`, `theme_color` mengikuti `--bg`, ikon 192/512 + **maskable** + `apple-touch-icon` 180px, serta splash screen iOS (`apple-touch-startup-image`).
- **Service worker (Workbox):**
  - App shell + font + ikon: *precache*.
  - `GET /api/v1/*`: *network-first* dengan fallback cache, supaya data terakhir tetap bisa dilihat saat offline.
  - Gambar media: *cache-first* dengan batas 200 file / 30 hari.
  - Aksi tulis saat offline (mood, momen teks): masuk antrean *Background Sync* di Android. Di iOS, antrean disimpan di IndexedDB dan dikirim ulang saat app dibuka lagi.
- **Update:** muncul toast *"Versi baru tersedia, muat ulang"* (`registerType: 'prompt'`).
- **Onboarding instalasi:**
  - Android: tombol "Pasang aplikasi" lewat event `beforeinstallprompt`.
  - iOS: layar panduan bergambar (*Share → Add to Home Screen*). Tampil hanya jika bukan mode standalone.
  - Izin push **hanya diminta setelah app terpasang dan user menekan tombol**. Di iOS, push hanya bisa dari PWA yang terpasang dan harus dipicu oleh interaksi user.
- **Rasa native:**
  - `viewport-fit=cover` + padding `env(safe-area-inset-*)`.
  - Matikan overscroll bounce di body.
  - `-webkit-tap-highlight-color: transparent`.
  - Haptic lewat `navigator.vibrate` (Android saja; di iOS dilewati tanpa error).
- **Kamera dan foto:** `<input type="file" accept="image/*" capture>`. Kompres di klien (maks. 2048px, WebP/JPEG 0.82) sebelum upload, supaya hemat kuota pasangan.

---

## 7. Kualitas

- **Backend (Pest):**
  - Feature test untuk setiap endpoint v1.
  - **Test isolasi couple:** user couple A tidak bisa membaca, mengubah, atau menghapus resource couple B. Ini wajib untuk semua resource.
  - Test logika "hari ini" lintas timezone (mis. Asia/Jakarta vs Asia/Tokyo).
  - Factory untuk semua model, dan seeder demo (2 user, 1 couple, data contoh) untuk development.
- **Frontend:** Vitest untuk util (format uang, timezone), Playwright untuk alur kritis (login → pairing → check-in mood → posting momen).
- **Lighthouse:** PWA installable, Performance ≥ 90 di mobile, Accessibility ≥ 95.
- **CI** (GitHub Actions) memakai container `php:8.4.27-cli` (bukan `setup-php`, yang mengambil patch terbaru) dan Node dari `.nvmrc` (22.23.4). Isinya: Pint + Pest + `composer audit` + `tsc --noEmit` + Vitest + `npm audit --omit=dev` + build.

---

## 8. Deploy dan operasional

- **Server:** VPS kecil (1 vCPU / 1–2 GB RAM sudah cukup) dengan Nginx + **PHP-FPM 8.4.27** (via Docker image `php:8.4.27-fpm`, supaya versinya tidak berubah sendiri) + MySQL 8.4. Node **tidak dipasang** di server; aset di-build di CI atau lokal lalu ikut dikirim saat deploy.
- **Patch keamanan:** aktifkan `unattended-upgrades` untuk paket OS saja. PHP dan Node tidak ikut auto-update karena versinya dikunci. Pantau advisory PHP, Laravel, dan Node (cukup *watch releases* di GitHub atau berlangganan milis security). Bila ada advisory critical yang mengenai 8.4.27 atau 22.23.4, putuskan kenaikan versi dalam 7 hari.
- **HTTPS:** Let's Encrypt (wajib untuk PWA dan push).
- **Proses yang harus selalu jalan:**
  - cron `* * * * * php artisan schedule:run`
  - Supervisor untuk `php artisan queue:work --tries=3`
- **Backup (penting, berisi kenangan berdua):**
  - `mysqldump` harian + folder `storage/app/private` disinkron ke object storage (mis. Cloudflare R2 / Backblaze B2), simpan 30 hari.
  - **Uji restore** minimal sekali sebelum go-live.
- **Monitoring:** Sentry sudah terpasang; pakai juga di frontend (`@sentry/react`).
- **Deploy:** GitHub Actions: build aset (`npm ci && npm run build` di runner, Node 22.23.4) → kirim ke server via SSH/rsync → `composer install --no-dev --optimize-autoloader` → `php artisan migrate --force` → `optimize` → `queue:restart`.

---

## 9. Fase pengerjaan

Setiap fase menghasilkan sesuatu yang bisa dipakai. Jangan lanjut sebelum checklist fase sebelumnya selesai.

### Fase 0: Fondasi
- [x] Pasang PHP 8.4.27 (via phpenv, `.php-version`) dan Node 22.23.4 (via nvm) di WSL. Tambahkan `.nvmrc`, `.npmrc` (`engine-strict`), `engines`, dan `config.platform.php` di `composer.json`
- [x] MySQL 8.4 LTS (8.4.13) terpasang langsung di WSL dari repo APT resmi MySQL, hanya listen di `127.0.0.1`. Semua 35 migration lolos di MySQL 8.4. `docker-compose.yml` (mysql:8) tidak dipakai lagi untuk development
- [x] Hapus `SavingsComparisonService_broken.php` dan file eksperimen lain yang tidak dipakai
- [x] Migrasi ke struktur Laravel 13 (opsi B di 4.5) + Sanctum 4 + Tinker 3 + PHPUnit 12 + Vite 8. **Catatan:** layer Blade/web **sementara tetap dibawa** supaya app lama tetap jalan sampai PWA siap; dihapus di Fase 5
- [x] Perbaiki bug lama yang ditemukan saat smoke test upgrade (sudah ada sebelum upgrade): `GET /api/tasks` 500 (named argument `assignedTo` tidak ada di `TaskService::getTasks`), `GET /api/savings/upcoming-deadlines` 500 (method `getUpcomingDeadlines` tidak ada di `Api\SavingService`), `POST /api/meetings/store` gagal bila field boolean tidak dikirim. Semua ada feature test-nya
- [x] Pasang Pest + factory + seeder demo (`DemoSeeder`, tidak jalan di production; `UserSeeder` berisi email asli dihapus)
- [x] Tulis test isolasi couple untuk endpoint yang ada sekarang (sebagian akan *gagal* dan membuktikan temuan 1.1)
  - [x] Tabungan: `upcoming-deadlines`, `overdue`, `mark-completed` (sekarang dibatasi ke user + pasangan + tabungan bersama `user_id NULL`; couple lain dapat 404)
  - [x] `tests/Feature/CoupleIsolationTest.php`: 46 kasus (daftar, detail, dan endpoint yang mengubah data). **27 aman**: timeline, goals, tasks, mood, pertanyaan, notifikasi, recurring savings. **19 bocor** (dapat 200 untuk data couple lain): semua endpoint Meeting, Travel (+ foto, jurnal, feedback), dan Tabungan (index, show, update, destroy, transaksi, transfer). Daftarnya ada di `KNOWN_LEAKS`, ditandai group `isolation-leak`, dan dikecualikan dari run default di `phpunit.xml`. Lihat dengan `php artisan test --group=isolation-leak`
  - [x] Bug yang ikut ketemu dan sudah diperbaiki: `GET /api/recurring-savings` selalu 500 (view Blade tidak ada + `Collection::active()` tidak ada); recurring savings milik orang lain dijawab redirect 302, sekarang 404 JSON; `config/cache.php` dan `config/broadcasting.php` sekarang membaca `CACHE_STORE` / `BROADCAST_CONNECTION` (nama env L11+) dengan fallback ke nama lama, sehingga test benar-benar memakai cache array
- [x] `QUEUE_CONNECTION=database` (+ migration `jobs`), `APP_LOCALE=id`, timezone app `UTC`. Jadwal scheduler dikunci ke `Asia/Jakarta` supaya jamnya tidak bergeser. **Catatan:** logika "hari ini" (`today()`) sekarang berganti hari pukul 07:00 WIB; diperbaiki di Fase 1 (timezone per user)
- [x] Pasang Scramble (`dedoc/scramble` 0.13): `/docs/api` (UI) dan `/docs/api.json`, 141 route `api/*`, skema keamanan Bearer (Sanctum). Terbuka otomatis hanya di `APP_ENV=local`; di environment lain tertutup (403) karena gate `viewApiDocs` tidak didefinisikan. Ada test `ApiDocsTest`
- [x] CI dasar: `.github/workflows/ci.yml` menjalankan Pint + Pest + `composer audit` di container `php:8.4.27-cli` (Composer diunduh dengan verifikasi checksum), untuk setiap push selain ke `main` dan PR ke `main`. Pint sudah dijalankan untuk seluruh repo (225 file lolos). `phpunit.xml`: Sentry dimatikan saat test dan `memory_limit` 512M
- [ ] Sebelum merge ke `main` (di luar cakupan sesi ini): `deploy.yml` langsung deploy ke production, jadi pastikan server sudah PHP 8.4.27, `.env` server diperbarui (`APP_TIMEZONE`, `QUEUE_CONNECTION`), dan queue worker jalan

**Selesai bila:** `php -v` = 8.4.27, `node -v` = v22.23.4, `php artisan --version` menunjukkan 13.x, test hijau, `composer audit` bersih, dan dokumentasi API tampil di `/docs/api`. ✅ Terpenuhi (50 test hijau; 19 kebocoran isolasi dicatat di group `isolation-leak` untuk Fase 1)

### Fase 1: API v1 inti dan keamanan data

Dikerjakan per bagian, masing-masing satu commit dan bisa di-review sendiri:
**1a** isolasi data (couple_id) → **1b** notifikasi string + uang integer → **1c** media privat → **1d** fondasi v1 (format response, `lang/id`, auth/me/couple, Sanctum SPA cookie) → **1e** endpoint fitur v1 per modul → **1f** `GET /v1/home`.

- [x] **1a** Migration `couple_id` + backfill + trait `BelongsToCouple`
  - `2026_12_07_000000_add_couple_id_to_legacy_tables`: `couple_id` NOT NULL + FK di `meetings`, `travels`, `savings`, `recurring_savings`, `saving_transactions`, `travel_journals`, `travel_photos`, `meeting_feedbacks`. Backfill dari pemilik data (user → meeting → travel → saving); baris tanpa pemilik masuk ke satu-satunya couple, dan bila couple lebih dari satu migration berhenti dengan pesan (tidak menebak). Bisa diulang. Diuji di SQLite (test) dan MySQL 8.4 (migrate, rollback, migrate)
  - `App\Models\Concerns\BelongsToCouple` + `App\Models\Scopes\CoupleScope`: semua query otomatis dibatasi ke couple user yang login; `couple_id` diisi otomatis (dari user login, atau dari pemilik data saat di console/seeder); tanpa user login (console/queue) tidak dibatasi
  - Middleware `couple.legacy-resources` untuk route lama (API + web): ID di URL/body yang bukan milik couple → 404
  - 19 kebocoran Fase 0 tertutup; `KNOWN_LEAKS` dan group `isolation-leak` sudah dihapus. Ditambah test scope, backfill, dan FK lintas couple di body
  - `SendMeetingReminders` dulu mengirim email pengingat setiap meeting ke **semua user**; sekarang hanya ke anggota couple pemilik meeting
  - **Sebelum deploy:** backup database production dulu (keputusan 10.1), lalu jalankan migrate. Bila migration berhenti karena data tanpa pemilik, isi `couple_id` baris itu manual lalu migrate lagi
- [x] **1b** Notifikasi string + uang integer
  - `notifications.type`: ENUM → `string(50)`; daftar jenis resmi di `App\Enums\NotificationType`, divalidasi model `Notification` (jenis tak dikenal → exception). Jenis baru tidak butuh migration lagi. Nilai tersimpan tidak berubah
  - Uang `decimal` → `bigInteger` (rupiah utuh): `savings.target_amount/current_amount`, `saving_transactions.amount`, `recurring_savings.amount/total_deposited_amount`. Bila ada nilai berpecahan, migration berhenti dan menyebut id barisnya (tidak dibulatkan diam-diam). Cast model `integer`, validasi input uang `integer`. `couple_goals.progress_percentage` tetap decimal (persentase, bukan uang)
  - Diuji di SQLite (test) dan MySQL 8.4 (migrate, rollback, migrate). **Catatan untuk klien `/api` lama:** angka uang sekarang dikirim sebagai integer (`5000000`), bukan string (`"5000000.00"`)
- [x] **1c** Media → disk privat + signed URL + thumbnail WebP
  - Disk `media` di `storage/app/private/media` (tidak bisa diakses langsung). File dilayani lewat `GET /media/{path}` dengan signed URL relatif; masa berlaku sampai awal hari UTC + 2 hari, jadi URL sama sepanjang hari dan bisa di-cache browser
  - Gambar diubah ke WebP (maks 2048 px) + thumbnail `_thumb.webp` (480 px), EXIF (termasuk lokasi GPS) dibuang. GIF disimpan apa adanya + thumbnail WebP. Audio disimpan apa adanya
  - Migration `2026_12_07_000300_move_media_to_private_disk` menambah kolom ukuran/thumbnail (`travel_photos`, `timeline_posts`, `users.avatar_path`) lalu **memindahkan file** dari `storage/app/public` ke disk privat (bisa diulang; `down()` memindahkan balik). Service lama (`/api` + web) ikut memakai disk privat
- [x] **1d** Fondasi v1: `routes/api_v1.php` (prefix `/api/v1`, nama `v1.*`, rate limit 120/menit, auth 10/menit per IP + 5/menit per login), format `{data}` / `{message, errors}`, pesan `lang/id`, `couple.active` (403 bila belum punya pasangan aktif)
  - Auth: register, login (email/username), logout, forgot/reset password (link ke `FRONTEND_URL`). SPA memakai cookie Sanctum (domain di `SANCTUM_STATEFUL_DOMAINS`); klien lain kirim `device_name` untuk token
  - Me (profil, password, avatar) dan Couple (invite, join, confirm, ubah `name`/`together_since`, keluar). Kode undangan sekarang memakai `random_int`. Konfigurasi guard Sanctum yang salah sudah dibetulkan
- [x] **1e** Endpoint fitur v1 per modul (89 route): Ketemuan (+ `next`, status & hitung hari menurut timezone user), Perjalanan + foto (unggah banyak, urutkan) + jurnal, Momen (cursor pagination, teks/foto/voice) + reaksi + komentar, Mood (`PUT moods/today`, rentang, insight), Pertanyaan harian (jawaban pasangan disembunyikan sampai menjawab, mode "jawab saat telepon"), Missing You (3x/jam, 429 + `Retry-After`), Goals & Tasks (assignee `me/partner/both`, progress otomatis), Tabungan (transaksi + transfer dengan kunci baris dan cek saldo, summary + kontribusi), kategori, setoran rutin (jeda/lanjut/lewati), Notifikasi
  - Policy per resource di `app/Policies` (contoh: jurnal/momen/komentar hanya bisa diubah penulisnya, kategori bawaan terkunci, notifikasi hanya penerimanya). FK di body divalidasi ke couple sendiri (`App\Support\CoupleRules`)
  - `saving_categories.couple_id` (migration `000500`): kategori bawaan tetap global, kategori buatan sendiri hanya terlihat couple pemiliknya (juga di `/api` lama). Backfill dari tabungan yang memakainya; bila pemilik tidak bisa ditentukan dan couple lebih dari satu, migration berhenti
  - Bug yang ikut diperbaiki: `daily_questions.question_date` dulu UNIQUE global (couple kedua tidak pernah dapat pertanyaan pada tanggal yang sama); transfer tabungan lama tanpa cek saldo; error `abort(403)` dkk. dulu dirender 500
- [x] **1f** `GET /api/v1/home`: sapaan, jam lokal + mood hari ini berdua, hari bersama, ketemuan berikutnya, pertanyaan hari ini, 3 momen terbaru, ringkasan tabungan, jumlah notifikasi belum dibaca. `partner_status` dan `upcoming_special_date` masih `null` (diisi Fase 3 & 5)
- [x] `/api` lama tetap hidup sementara (nanti dihapus di Fase 5)
- Fitur baru yang **sengaja belum** ada di v1 (menyusul di fase masing-masing): Web Push, status kesibukan, tanggal spesial, surat "Buka Saat…", galeri bersama, insight/ekspor tabungan
- **Sebelum deploy Fase 1:** backup database **dan** folder `storage/app/public`; migrate memindahkan file media ke `storage/app/private/media`. Isi `FRONTEND_URL` dan `SANCTUM_STATEFUL_DOMAINS` di `.env` server. Server wajib punya ekstensi PHP **GD dengan dukungan JPEG + WebP** (cek: `php -r 'var_dump(function_exists("imagewebp"));'`); tanpa itu unggah foto/avatar gagal. CI sudah memasang GD sendiri karena image `php:*-cli` tidak membawanya. Semua migration Fase 1 sudah diuji migrate → rollback → migrate di MySQL 8.4

**Selesai bila:** semua test isolasi couple hijau (termasuk 19 kasus di group `isolation-leak`; `KNOWN_LEAKS` kosong dan group exclude di `phpunit.xml` dihapus) dan setiap endpoint v1 punya feature test. ✅ Terpenuhi (229 test hijau; `tests/Feature/V1`: 119 test, termasuk 56 kasus isolasi v1)

### Fase 2: Kerangka PWA dan design system
- [x] Setup React + TS + Vite + Tailwind v4 di `resources/js`, satu Blade shell, route catch-all
  - PWA dilayani di **`/app`** (`resources/views/app.blade.php`, route `spa` di `routes/web.php`), karena Blade lama masih memakai `/` sampai Fase 5. Setelah Blade lama dihapus, PWA bisa dipindah ke `/`
  - React 19, React Router 8 (lazy per halaman), TanStack Query 5, Zustand, React Hook Form + Zod 4, Radix Dialog, Motion, lucide, date-fns. Bundle dipecah: login ± 190 KB gzip (react, ui, data, main)
  - `npm run typecheck`, `npm test` (Vitest + Testing Library), `npm run build`. CI punya job `frontend` (Node dari `.nvmrc`, typecheck, test, build, `npm audit --omit=dev`)
  - Asset Blade lama (`resources/js/app.js`, `bootstrap.js`, `resources/css/app.css`) dihapus; layout lama memakai Bootstrap CDN, bukan Vite
- [x] Design token (light/dark), font, komponen dasar: Button, Card, Sheet, Input, Chip, Avatar, EmptyState, Skeleton, Toast
  - Token di `resources/js/styles/app.css` (CSS variable + `@theme` Tailwind), tema dipilih di tab Kita (otomatis / terang / gelap) dan diterapkan sebelum render (tanpa kedip). Font self-hosted: Plus Jakarta Sans + Fraunces (subset latin)
  - Sheet bisa ditarik ke bawah untuk menutup; Toast memakai store global (`toast.success/error/info`); semua animasi menghormati "reduce motion"
- [x] Bottom nav + safe area + transisi halaman
  - 5 tab (Beranda, Momen, Rencana, Tabungan, Kita), side rail di layar ≥ md, `viewport-fit=cover` + padding `env(safe-area-inset-*)`. Momen/Rencana/Tabungan masih placeholder dengan link ke versi lama (`/dashboard`)
- [x] Layar auth, pairing, dan onboarding (termasuk set `together_since` dan timezone)
  - Login (email/username), daftar (timezone terdeteksi otomatis), lupa/reset password (`FRONTEND_URL` default `APP_URL/app`). Alur dikendalikan tahap: guest → pairing → onboarding → app; `?next=` dijaga dari open redirect, dan tidak dipakai setelah Keluar
  - Pairing: buat kode (salin/bagikan), masukkan kode, konfirmasi dua sisi; layar menunggu memperbarui diri tiap 5 detik
  - Onboarding: zona waktu (WIB/WITA/WIT + lainnya), tanggal jadian + nama berdua (bisa dilewati), panduan pasang. Bisa diubah lagi di tab Kita
  - Backend: `together_since` sekarang divalidasi terhadap "hari ini" menurut timezone user (dulu memakai tanggal server UTC)
- [x] Manifest, ikon, service worker, panduan instalasi iOS/Android
  - `public/manifest.webmanifest` (scope `/app/`), ikon dari `public/icons/icon.svg` lewat `npm run icons` (termasuk maskable + apple-touch-icon)
  - Service worker (`vite-plugin-pwa`, Workbox) di `/sw.js` dengan scope `/app/`: precache asset build, shell `/app` network-first dengan cadangan offline, `GET /api/v1/*` network-first, `/media/*` cache-first. Cache data pribadi dihapus saat Keluar. Versi baru → toast "Muat ulang"
  - Panduan pasang per platform: tombol instal di Android/Chrome, langkah Safari di iOS, catatan untuk browser lain di iOS

**Selesai bila:** app bisa dipasang di HP kalian berdua, login, dan pairing. ✅ Terpenuhi di lingkungan lokal (alur daftar → pairing → onboarding → beranda dicek di browser). Pemasangan di HP butuh HTTPS, jadi baru bisa dicoba setelah deploy (lihat catatan di bawah)

Catatan dan sisa pekerjaan:
- **Sebelum merge ke `main`:** `deploy.yml` belum menjalankan `npm ci && npm run build`, jadi `/app` akan error 500 di production (manifest Vite tidak ada). Tambahkan langkah build (atau build di CI lalu kirim `public/build` + `public/sw.js`) di Fase 6 atau sebelum merge. Isi juga `SANCTUM_STATEFUL_DOMAINS` dengan domain production
- Service worker belum bisa diverifikasi di browser pane dev (pane menolak semua registrasi SW); konfigurasinya diuji lewat build. Cek ulang di Chrome Android / Safari iOS setelah deploy HTTPS
- Ditunda: E2E Playwright, splash screen iOS, optimasi ukuran `motion` (LazyMotion), semuanya di Fase 6

### Fase 3: Fitur harian (paling sering dibuka)
- [x] Beranda lengkap (dual clock, countdown, mood 1-tap, pertanyaan hari ini, momen terbaru)
  - Urutan: sapaan + lonceng (angka belum dibaca) → hari bersama → dua jam (siang/malam, beda hari, selisih jam) + status berdua → ajakan aktifkan notifikasi → hitung mundur ketemu + persiapan → mood 7 emoji 1 ketukan (+ catatan) → pertanyaan hari ini → 3 momen terbaru → tabungan. Tombol **Kangen** melayang di zona jempol
  - Pertanyaan hari ini dibuka lewat sheet (`?sheet=question`, juga dari push); jawaban pasangan baru terbuka setelah aku menjawab, atau pilih "Jawab saat telepon"
  - Angka belum dibaca juga dipasang di ikon app (`navigator.setAppBadge`)
- [x] Status kesibukan (API + UI)
  - `GET/PUT/DELETE /api/v1/status`, tabel `user_statuses` (satu per user, hilang otomatis lewat `expires_at`). Durasi otomatis: Kerja 8 jam, Di jalan 1 jam, Tidur sampai 07:00 lokal (malam) atau 2 jam (siang), Free 1 jam, Lagi kangen 3 jam; bisa dipilih 1/3/8 jam + catatan 80 karakter
  - Pertama kali status jadi **Free, telepon yuk** → pasangan dapat notifikasi. Status **Tidur** menunda push seperti jam tenang
- [x] Momen: feed, posting foto/teks, reaksi, komentar
  - Feed infinite scroll (cursor), posting teks/foto (foto dikompres di HP: maks 2048px, WebP 0.82), reaksi 5 emoji optimistis (ketuk lagi = batal), detail + komentar, hapus milik sendiri. Voice note diputar, tapi **merekam voice note belum ada** (Fase 5)
- [x] Missing You + Web Push (subscriptions, notifikasi ber-queue, jam tenang)
  - `minishlink/web-push`, tabel `push_subscriptions` (endpoint di-hash unik, pindah ke akun yang sedang login), endpoint dibatasi ke layanan push resmi (FCM, Mozilla, Apple, Windows) untuk mencegah SSRF. API: `GET push/config`, `POST/DELETE push/subscriptions`, `POST push/test`
  - **Setiap** baris di tabel `notifications` (dari API v1 maupun Blade lama) otomatis dikirim sebagai push lewat job `SendPushNotification` (queue, 3 percobaan). Push ditunda sampai jam tenang / status Tidur selesai; notifikasi yang sudah dibaca tidak dikirim; langganan kedaluwarsa (404/410) dihapus. Mood update tidak di-push
  - Jam tenang per user (`PATCH /me` `quiet_hours_start/end`, boleh melewati tengah malam), diatur di tab Kita → Notifikasi bersama tombol aktifkan/tes/matikan
  - Pertanyaan hari ini: push "sudah ada" jam 07:00 lokal (`questions:remind`, scheduler per jam) dan "pasangan sudah menjawab, giliranmu"
  - Service worker: `public/sw-push.js` (diimpor Workbox) menampilkan notifikasi + badge; ketuk → membuka/memfokuskan `/app` di halaman yang dituju. Keluar = push untuk akun itu di HP tersebut dimatikan
- [x] Notifikasi di dalam app
  - `/notifications`: daftar (cursor), titik belum dibaca, ketuk = tandai dibaca + buka halaman terkait (`path` dari API), "Baca semua"

**Selesai bila:** dipakai berdua selama 1 minggu penuh tanpa membuka versi Blade lama. ⏳ Belum bisa dinilai: butuh deploy HTTPS (push dan pemasangan PWA hanya jalan di HTTPS)

Catatan dan sisa pekerjaan:
- **Menyimpang dari 4.4:** tabel `notifications` custom **dipertahankan** (versi Blade lama masih memakainya); push dipasang lewat event `created` model, jadi semua sumber ikut. Pindah ke Laravel Notifications dipertimbangkan lagi saat Blade dihapus (Fase 5)
- **Setup server untuk push:** `php artisan push:vapid` → salin `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` (opsional `VAPID_SUBJECT`) ke `.env`; worker queue (`QUEUE_CONNECTION=database` + Supervisor) dan scheduler (`schedule:run` tiap menit) harus jalan. Tanpa kunci VAPID, app tetap jalan dan menampilkan "Notifikasi belum diaktifkan di server"
- Tabel baru: `push_subscriptions`, `user_statuses`, kolom `users.quiet_hours_start/end` → jalankan `php artisan migrate`
- Push belum bisa diuji di browser pane (SW ditolak, izin notifikasi ditolak); logika server diuji lewat `FakePushGateway`. Cek di HP setelah deploy HTTPS: iPhone wajib dipasang ke layar utama dulu (iOS 16.4+)
- Ditunda: merekam voice note dan edit momen dari UI (Fase 5), pengingat ketemuan / tanggal spesial / milestone tabungan (Fase 4–5)

### Fase 4: Fitur perencanaan
- [x] Rencana: ketemuan (checklist persiapan), perjalanan, foto, jurnal, cerita ketemuan
  - Tab Rencana (`/plans?tab=meetings|trips|goals`), detail ketemuan/perjalanan/goal. Checklist persiapan dicentang langsung (optimistic).
  - **Cerita Ketemuan menggantikan rating bintang**: tiap orang menulis momen favorit + maks. 3 foto setelah ketemuan dimulai; cerita pasangan baru terbuka setelah menulis ceritamu sendiri. Tabel `meeting_stories` + `meeting_story_photos` (migrasi `2026_12_09_000000`); komentar `meeting_feedbacks` lama di-backfill jadi cerita. Tabel lama dibiarkan sampai Fase 5. Notifikasi `meeting_story` ke pasangan saat cerita pertama ditulis.
- [x] Goals & tasks: daftar tugas dengan filter Semua/Tugasku/Tugas dia, centang cepat, goal dengan progres tugas.
- [x] Tabungan: target, transaksi, kategori, setoran rutin, summary + insight (chart)
  - Setor/tarik, pindah saldo, tandai tercapai, kategori (bawaan + buatan sendiri), setoran rutin (jeda/lanjut/lewati sekali).
  - 14 endpoint analitik lama diganti 2: `GET /v1/savings/insights?months=` (setoran per bulan aku vs dia, rata-rata, bulan terbaik; transfer tidak dihitung) dan `GET /v1/savings/export` (CSV, aman dari formula injection).
  - Grafik batang bertumpuk aku/dia dibuat dengan HTML/CSS (tanpa Recharts): legenda, tooltip hover/tap, tampilan tabel, warna seri tervalidasi CVD/kontras untuk tema terang & gelap (`--series-me`, `--series-partner`).
- [x] Galeri bersama: `GET /v1/gallery?source=all|moment|trip|story` (gabungan foto momen, perjalanan, cerita ketemuan), dikelompokkan per bulan di PWA.

**Setelah pull:** jalankan `php artisan migrate` (tabel cerita ketemuan).

**Selesai bila:** semua fitur versi lama tersedia di PWA (feature parity).

### Fase 5: Fitur baru LDR dan pembersihan
- [x] Tanggal spesial + hari bersama + pengingat: `apiResource /v1/special-dates` (berulang tiap tahun, "ke-N"), kartu beranda ≤ 30 hari (`upcoming_special_date`), push H-7/H-1/hari-H pukul 08:00 lokal (`app:send-ldr-reminders --special-dates`, tiap jam). Halaman `/us/dates`
- [x] Surat "Buka Saat…": `apiResource /v1/letters` + `POST letters/{id}/open`; jenis `date|mood|manual` (mood = penerima hari ini mengisi sedih/marah/capek/cemas). Isi tidak pernah dikirim ke penerima sebelum dibuka; surat yang sudah dibuka tidak bisa diubah. Push saat surat baru, saat bisa dibuka, dan saat dibuka. Halaman `/letters`
- [x] Jadwal call / date night + pengacak ide date: `apiResource /v1/date-plans` (UTC, PWA menampilkan waktumu + waktu dia), push 15 menit sebelumnya (`app:send-ldr-reminders`, tiap 5 menit). `date-ideas` (12 ide bawaan dari migrasi + ide sendiri) dan `GET date-ideas/random`. Tab "Jadwal" di Rencana
- [x] Voice note: rekam di form Momen (MediaRecorder, `audio/mp4` di iOS / `audio/webm`, maks. 2 menit)
- Migrasi `2026_12_10_000000_create_ldr_features_tables` → jalankan `php artisan migrate`
- [x] **Hapus** Blade views, controller web, `/api` lama, Bootstrap. Update `README.md`, lalu hapus `API_DOCUMENTATION.md` (diganti Scramble) serta dokumen rencana lama (`MOBILE_APP_REVAMP_PROMPT.md`, `ionic_capacitor_laravel_detailed.md`, `full_laravel_blade_detailed.md`)
  - Dihapus: semua controller web & `/api` lama, `routes/api.php`, 60+ Blade view, Mail/Service/Request/Repository yang hanya dipakai kode lama, middleware `belongs.to.couple` / `couple.legacy-resources` / `pairing.throttle`, test endpoint lama (perilakunya sudah diuji di `tests/Feature/V1`). Bootstrap hilang bersama layout Blade (dulu lewat CDN).
  - Dipertahankan: `MediaController` (URL media bertanda tangan) dan email pengingat ketemuan. Alamat lama (`/`, `/login`, `/dashboard`, `/meetings/...`) dialihkan ke `/app`.
  - Tabel lama (`meeting_feedbacks`, dsb.) belum di-drop: tunggu data produksi aman di tabel baru setelah deploy Fase 6.

**Selesai bila:** `php artisan route:cache` berhasil dan repo hanya berisi API v1 + PWA.

### Fase 6: Rilis dan polish
- [ ] Deploy ke VPS + HTTPS + cron + Supervisor + backup (dan uji restore)
- [ ] Lighthouse dan aksesibilitas, uji di iPhone (Safari, standalone) dan Android (Chrome)
- [ ] Rekap mingguan (opsional)
- [ ] Archive repo `our-plan-app` di GitHub

---

## 10. Keputusan yang perlu dikonfirmasi

1. **Apakah sudah ada data production** yang harus dipertahankan? Jika ya, semua migration (backfill `couple_id`, konversi uang, notifikasi) wajib diuji pada salinan database dulu.
2. **Nama app** dan ikon: tetap "Our Plan"?
3. **Pilihan warna diri sendiri** per user (5.1): mau dipakai?
4. **Zona waktu** kalian berdua saat ini, untuk data uji dual clock.
5. Tempat **hosting** (VPS yang sudah ada / beli baru) dan domain.
