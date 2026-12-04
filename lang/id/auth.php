<?php

return [
    // Sengaja satu pesan umum untuk akun tidak ada, password salah, maupun akun nonaktif
    // agar tidak membocorkan keberadaan akun (PRD-000 §6).
    'failed' => 'Email/username atau kata sandi belum cocok. Periksa lagi (huruf besar/kecil berpengaruh), lalu coba lagi.',
    'password' => 'Kata sandi yang dimasukkan salah.',
    'throttle' => 'Terlalu banyak percobaan masuk. Demi keamanan akun, coba lagi dalam :seconds detik.',
];
