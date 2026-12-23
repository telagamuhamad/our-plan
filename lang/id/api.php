<?php

// Pesan umum API (error, status) dalam Bahasa Indonesia.

return [
    'validation_failed' => 'Validasi gagal.',
    'unauthenticated' => 'Silakan login terlebih dahulu.',
    'forbidden' => 'Anda tidak memiliki akses ke data ini.',
    'not_found' => 'Data tidak ditemukan.',
    'endpoint_not_found' => 'Endpoint tidak ditemukan.',
    'conflict' => 'Permintaan bentrok dengan data yang ada.',
    'too_many_requests' => 'Terlalu banyak permintaan. Silakan coba lagi sebentar lagi.',
    'request_failed' => 'Permintaan tidak dapat diproses.',
    'server_error' => 'Terjadi kesalahan pada server.',

    'couple_required' => 'Fitur ini bisa dipakai setelah kamu dan pasangan sama-sama mengonfirmasi pairing.',

    'auth' => [
        'failed' => 'Username/email atau password salah.',
        'device_name_required' => 'Sertakan device_name untuk login dengan token.',
        'logged_out' => 'Berhasil keluar.',
        'reset_link_sent' => 'Jika email terdaftar, link reset password sudah dikirim.',
        'password_reset' => 'Password berhasil diganti. Silakan login lagi.',
    ],

    'me' => [
        'current_password_wrong' => 'Password saat ini salah.',
        'password_updated' => 'Password berhasil diganti.',
    ],

    'couple' => [
        'already_paired' => 'Kamu sudah terhubung dengan pasangan.',
        'not_paired' => 'Kamu belum terhubung dengan pasangan.',
        'invalid_code' => 'Kode undangan tidak valid.',
        'code_used' => 'Kode undangan ini sudah dipakai.',
        'own_code' => 'Kamu tidak bisa memakai kode undanganmu sendiri.',
        'already_active' => 'Pairing sudah aktif.',
        'already_confirmed' => 'Kamu sudah mengonfirmasi. Tunggu pasanganmu.',
        'partner_missing' => 'Pasanganmu belum bergabung memakai kode undangan.',
        'left' => 'Pairing sudah diputus.',
    ],

    'saving' => [
        'insufficient_balance' => 'Saldo tabungan tidak cukup.',
        'same_saving' => 'Tabungan asal dan tujuan harus berbeda.',
        'default_category_locked' => 'Kategori bawaan tidak bisa diubah atau dihapus.',
    ],

    'finance' => [
        'saving_already_used' => 'Saldo tabungan ":saving" sudah terpakai, jadi setoran ini tidak bisa dikurangi, dipindah, atau dihapus.',
        'future_date' => 'Tanggal tidak boleh lewat dari hari ini.',
    ],

    'mood' => [
        'saved' => 'Mood hari ini tersimpan.',
    ],

    'question' => [
        'prefers_call' => 'Kamu memilih menjawab saat telepon. Ubah answer_mode ke "app" untuk menjawab di sini.',
        'not_today' => 'Pertanyaan ini sudah lewat dan tidak bisa dijawab lagi.',
    ],

    'missing_you' => [
        'cooldown' => 'Kamu sudah mengirim :limit kali dalam satu jam terakhir. Coba lagi nanti ya.',
    ],

    'push' => [
        'not_configured' => 'Notifikasi push belum diaktifkan di server.',
        'unsupported_endpoint' => 'Layanan push browser ini tidak dikenali.',
        'no_subscription' => 'Aktifkan notifikasi di HP ini dulu.',
        'test_title' => 'Notifikasi aktif 🎉',
        'test_body' => 'Begini nanti kabar dari pasanganmu muncul.',
        'question_title' => '💬 Pertanyaan hari ini sudah ada',
        'question_body' => 'Jawab dulu, nanti jawaban pasanganmu terbuka.',
    ],

    'status' => [
        'free_message' => ':name lagi free, telepon yuk 📞',
    ],

    'question_answered' => ':name sudah menjawab pertanyaan hari ini. Giliranmu!',

    'quiet_hours' => [
        'both_required' => 'Isi jam mulai dan jam selesai, atau kosongkan keduanya.',
    ],

    'moment' => [
        'attachment_required' => 'Momen foto atau voice note wajib menyertakan file.',
        'content_required' => 'Momen teks wajib berisi tulisan.',
    ],

    'task' => [
        'goal_other_couple' => 'Goal tidak ditemukan.',
    ],

    'meeting_story' => [
        'written' => ':name menulis cerita ketemuan di :location. Tulis ceritamu juga!',
        'not_started' => 'Cerita bisa ditulis setelah ketemuan dimulai.',
        'write_first' => 'Tulis ceritamu dulu, baru tambahkan foto.',
        'max_photos' => 'Maksimal :max foto per cerita.',
    ],
    'letter' => [
        'no_partner' => 'Hubungkan akun dengan pasanganmu dulu.',
        'received' => ':name menulis surat untukmu. Bisa dibuka :when.',
        'when_date' => 'pada tanggalnya',
        'when_mood' => 'saat kamu lagi sedih atau capek',
        'when_manual' => 'kapan saja',
        'locked_date' => 'Surat ini belum waktunya dibuka.',
        'locked_mood' => 'Surat ini untuk saat kamu lagi sedih atau capek. Isi mood hari ini dulu.',
        'locked_manual' => 'Surat ini belum bisa dibuka.',
        'already_opened' => 'Surat yang sudah dibuka tidak bisa diubah.',
        'opened' => ':name membuka suratmu ":title".',
        'unlocked' => 'Surat ":title" dari :name sudah bisa dibuka.',
    ],
    'date_plan' => [
        'created' => ':name menjadwalkan ":title".',
        'reminder' => '":title" mulai 15 menit lagi.',
    ],
    'special_date' => [
        'today' => 'Hari ini :title!',
        'soon' => ':title :days hari lagi.',
    ],
    'activity' => [
        'status' => ':name sekarang: :emoji :label',
        'moment_text' => ':name membagikan momen baru: ":excerpt"',
        'moment_photo' => ':name membagikan foto baru 📷',
        'moment_voice' => ':name mengirim voice note 🎙️',
        'meeting' => ':name menambahkan rencana ketemuan di :location (:date).',
        'trip' => ':name menambahkan perjalanan ke :destination.',
        'journal' => ':name menulis jurnal ":title".',
        'goal' => ':name membuat goal baru: ":title".',
        'task' => ':name memberimu tugas: ":title".',
        'task_both' => ':name menambahkan tugas bersama: ":title".',
        'task_completed' => ':name menyelesaikan tugas ":title" ✅',
        'transfer' => ':name memindahkan :amount dari ":from" ke ":to".',
        'saving_created' => ':name membuat tabungan baru ":saving".',
        'saving_created_target' => ':name membuat tabungan baru ":saving" dengan target :amount.',
        'deposit' => ':name menabung :amount ke ":saving".',
        'withdrawal' => ':name mengambil :amount dari ":saving".',
        'special_date' => ':name menambahkan tanggal spesial ":title".',
        'finance_pocket_created' => ':name membuat pocket baru ":pocket".',
        'finance_pocket_updated' => ':name mengubah pocket ":pocket".',
        'finance_pocket_deleted' => ':name menghapus pocket ":pocket".',
        'finance_income' => ':name mencatat pemasukan :amount (:title) ke pocket ":pocket".',
        'finance_expense' => ':name mencatat pengeluaran :amount (:title) dari pocket ":pocket".',
        'finance_saving' => ':name menabung :amount ke ":saving" dari pocket ":pocket".',
        'finance_updated' => ':name mengubah catatan keuangan ":title" (:amount).',
        'finance_deleted' => ':name menghapus catatan keuangan ":title" (:amount).',
    ],
];
