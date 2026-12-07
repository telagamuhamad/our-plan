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

    'mood' => [
        'saved' => 'Mood hari ini tersimpan.',
    ],

    'question' => [
        'prefers_call' => 'Kamu memilih menjawab saat telepon. Ubah answer_mode ke "app" untuk menjawab di sini.',
        'not_today' => 'Pertanyaan ini sudah lewat dan tidak bisa dijawab lagi.',
    ],

    'missing_you' => [
        'cooldown' => 'Kamu sudah mengirim 3 kali dalam satu jam terakhir. Coba lagi nanti ya.',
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
];
