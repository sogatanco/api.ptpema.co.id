<?php

/**
 * Log aktivitas pengguna (tabel ptpemaco_apam.log_aktivitas, Setting > Log Aktivitas untuk SuperAdmin).
 */
return [
    // catatan lebih lama dari ini (hari) dihapus otomatis oleh perintah aktivitas:bersihkan (terjadwal harian)
    'simpan_hari' => (int) env('AKTIVITAS_SIMPAN_HARI', 180),

    // jalur API yang TIDAK dicatat otomatis: detak jantung/pengingat sesi, pelaporan lokasi, chat terenkripsi (privasi), dan pencatat itu sendiri
    'abaikan' => [
        'api/auth/refresh',
        'api/auth/sessions/*',
        'api/auth/login',
        'api/auth/login-sso',
        'api/auth/logout',
        'api/client/*',
        'api/chat',
        'api/chat/*',
        'dapi/aktivitas/*',
        'dapi/ai/*',
        // Setting > Lokasi User dan riwayat Alischa (dapi/ai/* di atas) tidak dicatat; halaman Setting lain tetap dicatat
        'api/pengaturan/lokasi-user',
        'api/pengaturan/lokasi-user/*',
    ],
];
