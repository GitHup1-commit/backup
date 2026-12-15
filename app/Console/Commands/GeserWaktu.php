<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Sebelum v5 aplikasi memakai zona waktu UTC, sehingga jam yang tersimpan 7 jam lebih lambat dari WIB.
 * Perintah ini menambah 7 jam pada semua kolom tanggal-jam (timestamp) yang tercatat SEBELUM v5 dipasang.
 *
 *   php artisan simpatik:geser-waktu --sampai="2026-12-10 07:00"            (pratinjau, tidak mengubah apa pun)
 *   php artisan simpatik:geser-waktu --sampai="2026-12-10 07:00" --jalankan (menerapkan)
 *
 * --sampai = waktu (WIB) ketika v5 mulai dipakai. Data yang dibuat setelahnya sudah dalam WIB dan tidak diubah.
 * Kolom tanggal saja (tanpa jam) tidak diubah.
 */
class GeserWaktu extends Command
{
    protected $signature = 'simpatik:geser-waktu {--sampai= : Waktu WIB saat v5 mulai dipakai, mis. "2026-12-10 07:00"} {--jam=7 : Selisih jam} {--jalankan : Terapkan perubahan} {--paksa : Izinkan dijalankan lebih dari sekali}';

    protected $description = 'Geser jam data lama (UTC) menjadi WIB';

    private const LEWATI = ['migrations', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'sessions', 'password_reset_tokens'];

    private const PENANDA = 'geser-waktu.selesai';

    /** Jalankan perintah: geser waktu data lama (sebelum --sampai) agar sesuai zona WIB; --uji hanya menampilkan pratinjau. */
    public function handle(): int
    {
        if (! $this->option('sampai')) {
            $this->error('Isi --sampai dengan waktu (WIB) ketika v5 mulai dipakai, mis. --sampai="2026-12-10 07:00".');

            return self::FAILURE;
        }
        if (DB::getDriverName() !== 'pgsql') {
            $this->error('Perintah ini dibuat untuk PostgreSQL.');

            return self::FAILURE;
        }
        if ($this->option('jalankan') && Storage::disk('local')->exists(self::PENANDA) && ! $this->option('paksa')) {
            $this->error('Penggeseran sudah pernah dijalankan (' . trim(Storage::disk('local')->get(self::PENANDA)) . '). Tambahkan --paksa bila memang perlu diulang.');

            return self::FAILURE;
        }

        $jam = (int) $this->option('jam');
        // Data lama tersimpan dalam UTC: batasnya = waktu WIB dikurangi selisih jam
        $batas = Carbon::parse($this->option('sampai'), 'Asia/Jakarta')->setTimezone('UTC')->format('Y-m-d H:i:s');

        $kolom = DB::select("select table_name, column_name from information_schema.columns
            where table_schema = current_schema() and data_type = 'timestamp without time zone'
            order by table_name, column_name");

        $baris = [];
        $total = 0;
        foreach ($kolom as $k) {
            if (in_array($k->table_name, self::LEWATI, true)) {
                continue;
            }
            $jumlah = DB::table($k->table_name)->where($k->column_name, '<', $batas)->count();
            if ($jumlah > 0) {
                $baris[] = [$k->table_name, $k->column_name, $jumlah];
                $total += $jumlah;
            }
        }

        $this->table(['Tabel', 'Kolom', 'Jumlah nilai'], $baris);
        $this->line("Nilai sebelum {$batas} (UTC tersimpan) akan ditambah {$jam} jam.");

        if (! $this->option('jalankan')) {
            $this->warn('Pratinjau saja. Tambahkan --jalankan untuk menerapkan. Sangat disarankan membuat cadangan database terlebih dahulu.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($baris, $batas, $jam) {
            foreach ($baris as [$tabel, $kol]) {
                DB::table($tabel)->where($kol, '<', $batas)->update([$kol => DB::raw('"' . $kol . '" + interval \'' . $jam . ' hours\'')]);
            }
        });
        Storage::disk('local')->put(self::PENANDA, now()->toDateTimeString() . " sampai={$this->option('sampai')}");
        $this->info("{$total} nilai waktu berhasil digeser {$jam} jam.");

        return self::SUCCESS;
    }
}
