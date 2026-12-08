<?php

namespace App\Console\Commands;

use App\Models\LogAktivitas;
use Illuminate\Console\Command;

/** Menghapus catatan log aktivitas yang lebih lama dari AKTIVITAS_SIMPAN_HARI (bawaan 180 hari), bertahap agar tabel tidak terkunci lama. */
class BersihkanAktivitasCommand extends Command
{
    protected $signature = 'aktivitas:bersihkan {--hari= : jumlah hari yang dipertahankan (bawaan dari config aktivitas.simpan_hari)}';

    protected $description = 'Hapus log aktivitas pengguna yang sudah melewati masa simpan';

    public function handle(): int
    {
        if (!LogAktivitas::tersedia()) {
            $this->info('Tabel log_aktivitas belum ada, dilewati.');

            return self::SUCCESS;
        }
        $hari = max(1, (int) ($this->option('hari') ?: config('aktivitas.simpan_hari', 180)));
        $batas = now()->subDays($hari);
        $total = 0;
        do {
            $n = LogAktivitas::where('created_at', '<', $batas)->limit(5000)->delete();
            $total += $n;
        } while ($n > 0);
        $this->info("Dihapus {$total} catatan lebih lama dari {$hari} hari.");

        return self::SUCCESS;
    }
}
