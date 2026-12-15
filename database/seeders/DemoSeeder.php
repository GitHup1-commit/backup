<?php

namespace Database\Seeders;

use App\Models\AlokasiMak;
use App\Models\DokumenFile;
use App\Models\LogAktivitas;
use App\Models\Mak;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\PenugasanPP;
use App\Models\PenugasanPPK;
use App\Models\Reminder;
use App\Models\RiwayatApproval;
use App\Models\TerminPengadaan;
use App\Models\User;
use App\Support\Alur;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Data contoh untuk mencoba semua halaman tanpa input manual: satu permohonan di setiap tahap,
 * dan satu permohonan besar berisi paket di setiap tahap paket (draf s.d. proses pembayaran).
 *
 *   php artisan db:seed --class=DemoSeeder
 *   (otomatis ikut pada `php artisan migrate:fresh --seed` bila APP_ENV=local)
 *
 * Aman dijalankan berulang: bila data contoh sudah ada, seeder dilewati.
 * Semua nomor surat berakhiran "/DEMO/2026".
 */
class DemoSeeder extends Seeder
{
    /** Urutan status paket, dipakai untuk menentukan data apa saja yang sudah ada pada suatu tahap */
    private const URUTAN_PAKET = [
        Alur::P_DRAFT, Alur::P_REVIEW_PP, Alur::P_REVIEW_PPK, Alur::P_REVISI, Alur::P_KONTRAK, Alur::P_PENGIRIMAN, Alur::P_DITERIMA,
        Alur::P_PERSETUJUAN_BAYAR, Alur::P_SIAP_PERINTAH, Alur::P_PEMBAYARAN, Alur::P_SELESAI,
    ];

    private array $u = [];

    private array $mak = [];

    private int $nomor = 0;

    /** Buat 10 permohonan dan 12 paket demo yang mewakili setiap tahap alur; dilewati bila data demo sudah ada. */
    public function run(): void
    {
        if (PengajuanSurat::where('No_surat', 'like', '%/DEMO/2026')->exists()) {
            $this->command?->info('Data demo sudah ada, dilewati.');

            return;
        }

        foreach (['unit' => 'User Unit', 'wadir' => 'Wadir 2', 'ppk' => 'PPK', 'perencanaan' => 'Perencanaan', 'ppbj' => 'PPBJ',
            'pp' => 'PP', 'perlengkapan' => 'Perlengkapan', 'keuangan' => 'Keuangan'] as $kunci => $role) {
            $this->u[$kunci] = User::whereHas('role', fn ($q) => $q->where('Nama_role', $role))->orderBy('Id_user')->first();
            if (! $this->u[$kunci]) {
                $this->command?->warn("Tidak ada pengguna dengan role {$role}; jalankan DatabaseSeeder terlebih dahulu.");

                return;
            }
        }
        $this->mak = Mak::orderBy('Id_MAK')->take(4)->pluck('Id_MAK')->all();
        if (count($this->mak) < 2) {
            $this->command?->warn('Minimal 2 MAK dibutuhkan; jalankan MasterDataSeeder terlebih dahulu.');

            return;
        }

        DB::transaction(function () {
            // ---- Tahap permohonan ----
            $this->permohonan('Pengadaan Alat Tulis Kantor', 15_000_000, Alur::DRAFT, 2);
            $this->permohonan('Pengadaan Laptop Dosen', 180_000_000, Alur::MENUNGGU, 3);
            $p = $this->permohonan('Pengadaan Kursi Kelas', 95_000_000, Alur::REVISI, 6);
            $this->approval($p, null, 'wadir', 'Wadir 2', 'Revisi', 'Lengkapi spesifikasi ukuran dan jumlah kursi per ruang.', $this->waktu($p, 1));
            $p = $this->permohonan('Pengadaan Drone Dokumentasi', 60_000_000, Alur::DITOLAK, 8);
            $this->approval($p, null, 'ppk', 'PPK', 'Ditolak', 'Belum menjadi prioritas anggaran tahun ini.', $this->waktu($p, 1));
            $this->permohonan('Pengadaan Proyektor Ruang Rapat', 70_000_000, Alur::DISETUJUI_AWAL, 9);
            $p = $this->permohonan('Pengadaan Software Statistik', 120_000_000, Alur::MENUNGGU_MEMO, 12, mak: 2);
            $this->approval($p, null, 'wadir', 'Memo Wadir 2', 'Disetujui', 'Memo persetujuan MAK.', $this->waktu($p, 3), 'Memo Wadir 2');
            $this->permohonan('Pengadaan Perabot Perpustakaan', 140_000_000, Alur::DIPROSES_PPBJ, 14, mak: 2);

            // ---- Permohonan besar: satu paket di setiap tahap ----
            $p = $this->permohonan('Pengadaan Laboratorium Komputer Terpadu', 1_200_000_000, Alur::DIPROSES_PPBJ, 40, mak: 2);
            [$a1, $a2] = $p->alokasiMak()->orderBy('Urutan_alokasi')->get()->all();
            $daftar = [
                [$a1, 'Barang', 30_000_000, Alur::P_DRAFT],
                [$a1, 'Barang', 60_000_000, Alur::P_REVIEW_PP],
                [$a1, 'Barang', 250_000_000, Alur::P_REVIEW_PPK],
                [$a1, 'Jasa', 40_000_000, Alur::P_REVISI],
                [$a1, 'Barang', 45_000_000, Alur::P_KONTRAK],
                [$a2, 'Barang', 80_000_000, Alur::P_PENGIRIMAN],
                [$a2, 'Barang', 120_000_000, Alur::P_DITERIMA],
                [$a2, 'Barang', 150_000_000, Alur::P_PERSETUJUAN_BAYAR],
                [$a2, 'Jasa', 90_000_000, Alur::P_SIAP_PERINTAH],
                [$a2, 'Barang', 100_000_000, Alur::P_PEMBAYARAN],
            ];
            foreach ($daftar as $i => [$alokasi, $jenis, $nominal, $status]) {
                $this->paket($p, $alokasi, $jenis, $nominal, $status, 5 + $i);
            }

            // ---- Permohonan selesai: satu MAK dipaketkan, MAK lain ditandai tidak dipakai ----
            $p = $this->permohonan('Pengadaan Printer Jurusan', 48_000_000, Alur::DIPROSES_PPBJ, 70, mak: 2);
            [$a1, $a2] = $p->alokasiMak()->orderBy('Urutan_alokasi')->get()->all();
            $this->paket($p, $a1, 'Barang', 48_000_000, Alur::P_SELESAI, 5);
            $a2->update(['Status_alokasi' => AlokasiMak::TIDAK_DIPAKAI, 'Catatan_alokasi' => 'Anggaran sudah cukup di MAK pertama.']);
            $p->update(['Status_surat' => Alur::SELESAI]);

            // ---- Permohonan dibatalkan Admin ----
            $p = $this->permohonan('Pengadaan Kendaraan Operasional', 450_000_000, Alur::DIPROSES_PPBJ, 30);
            $paket = $this->paket($p, $p->alokasiMak()->first(), 'Barang', 450_000_000, Alur::P_DRAFT, 5);
            $paket->update(['Status_pengadaan' => Alur::P_DIBATALKAN, 'Catatan_pengadaan' => 'Dibatalkan: anggaran direalokasi.']);
            $p->update(['Status_surat' => Alur::DIBATALKAN]);
            $this->log($p, null, 'Admin', 'Batalkan Pengadaan', 'Dibatalkan Super Admin: anggaran direalokasi.', $this->waktu($p, 8));
        });

        $this->command?->info('Data demo berhasil dibuat: ' . PengajuanSurat::where('No_surat', 'like', '%/DEMO/2026')->count() . ' permohonan, '
            . Pengadaan::whereIn('Id_pengajuan', PengajuanSurat::where('No_surat', 'like', '%/DEMO/2026')->pluck('Id_pengajuan'))->count() . ' paket.');
    }

    // ------------------------------------------------------------------

    /** Waktu kejadian ke-n untuk satu permohonan (berjarak ±1 hari, jam kerja) */
    private function waktu(PengajuanSurat $p, int $langkah): Carbon
    {
        return Carbon::parse($p->Tanggal_surat)->setTime(8, 30)->addDays($langkah)->addMinutes(($langkah * 37) % 300);
    }

    /** Buat satu permohonan demo beserta lampiran, persetujuan, dan log sesuai status yang diminta. */
    private function permohonan(string $judul, int $nominal, string $status, int $hariLalu, int $mak = 1): PengajuanSurat
    {
        $this->nomor++;
        $p = PengajuanSurat::create([
            'Id_user_pemohon' => $this->u['unit']->Id_user,
            'No_surat' => sprintf('%03d/UNIT/DEMO/2026', $this->nomor),
            'Judul_surat' => $judul,
            'Tujuan_pengadaan' => "Kebutuhan {$judul} untuk menunjang kegiatan akademik.",
            'Asal_surat' => $this->u['unit']->unit?->Nama_unit ?? $this->u['unit']->Asal_unit ?? 'Unit Pengusul',
            'Tanggal_surat' => now()->subDays($hariLalu)->toDateString(),
            'Nominal_pengadaan' => (string) $nominal,
            'Status_surat' => $status,
            'Versi_pengajuan' => $status === Alur::REVISI ? 2 : 1,
        ]);
        $this->dokumen($p, null, 'Spesifikasi', 'Spesifikasi ' . $judul . '.pdf', $this->waktu($p, 0));

        $tahap = array_search($status, [Alur::DRAFT, Alur::MENUNGGU, Alur::REVISI, Alur::DITOLAK, Alur::DISETUJUI_AWAL, Alur::MENUNGGU_MEMO, Alur::DIPROSES_PPBJ], true);
        if ($status !== Alur::DRAFT) {
            $this->log($p, null, 'Unit', 'Kirim Permohonan', "Permohonan {$p->No_surat} dikirim.", $this->waktu($p, 0));
        }
        if ($tahap >= 4) {
            $this->approval($p, null, 'wadir', 'Wadir 2', 'Disetujui', 'Disetujui.', $this->waktu($p, 1));
            $this->approval($p, null, 'ppk', 'PPK', 'Disetujui', 'Disetujui.', $this->waktu($p, 1)->addHours(2));
            $this->log($p, null, 'PPK', 'Persetujuan Awal Lengkap', 'Disetujui Wadir 2 & PPK.', $this->waktu($p, 1)->addHours(2));
        }
        if ($tahap >= 5) {
            foreach (array_slice($this->mak, 0, $mak) as $i => $idMak) {
                AlokasiMak::create(['Id_pengajuan' => $p->Id_pengajuan, 'Id_MAK' => $idMak, 'Urutan_alokasi' => $i + 1]);
            }
            $this->approval($p, null, 'perencanaan', 'Perencanaan', 'Disetujui', 'MAK ditetapkan.', $this->waktu($p, 2));
            $this->log($p, null, 'Perencanaan', 'Penetapan MAK', 'MAK ditetapkan Perencanaan.', $this->waktu($p, 2));
        }
        if ($tahap >= 6) {
            foreach (['wadir' => 'Memo Wadir 2', 'ppk' => 'Memo PPK'] as $kunci => $tahapan) {
                $this->approval($p, null, $kunci, $tahapan, 'Disetujui', 'Memo persetujuan MAK.', $this->waktu($p, 3), $tahapan);
            }
            $this->log($p, null, 'PPK', 'Memo Lengkap', 'Memo lengkap, diteruskan ke PPBJ.', $this->waktu($p, 3));
        }

        return $p;
    }

    /** Buat satu paket demo dan seluruh jejak tahap sebelumnya (penugasan, reviu, kontrak, penerimaan, pembayaran) sampai status yang diminta. */
    private function paket(PengajuanSurat $p, AlokasiMak $a, string $jenis, int $nominal, string $status, int $langkah): Pengadaan
    {
        $ke = array_search($status, self::URUTAN_PAKET, true);
        $sudah = fn (string $s) => $ke >= array_search($s, self::URUTAN_PAKET, true) && $status !== Alur::P_REVISI;
        $routing = \App\Support\MetodePengadaan::routing($nominal);
        $t = $this->waktu($p, $langkah);

        $paket = Pengadaan::create([
            'Id_pengajuan' => $p->Id_pengajuan, 'Id_alokasi' => $a->Id_alokasi, 'Id_MAK' => $a->Id_MAK,
            'Jenis_pengadaan' => $jenis, 'Nominal_anggaran' => $nominal, 'Status_pengadaan' => $status,
            'Metode_pengadaan' => $ke >= 1 ? ($routing === 'PPK' ? 'Tender' : 'Pengadaan Langsung') : '',
            'Id_user_ppbj' => $this->u['ppbj']->Id_user, 'Versi_pengadaan' => $status === Alur::P_REVISI ? 2 : 1,
            'Dibuat_pada' => $t, 'Diperbarui_pada' => $t,
        ]);
        $this->log($p, $paket, 'PPBJ', 'Buat Paket', 'Paket ' . $paket->kode() . ' dibuat.', $t);
        if ($ke === 0) {
            return $paket;
        }

        // Dikirim untuk direviu (atau langsung ke kontrak bila < Rp50 jt)
        $paket->update(['Vendor' => 'CV Mitra Sejahtera ' . $paket->Id_pengadaan, 'Id_PPK_assigned' => $this->u['ppk']->Id_user]);
        $this->dokumen($p, $paket, 'Dokumen Resmi', 'Dokumen Pengadaan ' . $paket->kode() . '.pdf', $t->copy()->addHours(2));
        $this->log($p, $paket, 'PPBJ', 'Kirim Review', 'Paket dikirim untuk direviu.', $t->copy()->addHours(2));
        if ($routing === 'PP') {
            PenugasanPP::create(['Id_pengadaan' => $paket->Id_pengadaan, 'Id_user_pp' => $this->u['pp']->Id_user]);
        }
        if (in_array($routing, ['PP', 'PPK'], true)) {
            // Jalur PP: setelah direviu PP tetap dikonfirmasi PPK
            PenugasanPPK::create(['Id_pengadaan' => $paket->Id_pengadaan, 'Id_user_ppk' => $this->u['ppk']->Id_user]);
        }
        if ($status === Alur::P_REVISI) {
            $this->approval($p, $paket, $routing === 'PPK' ? 'ppk' : 'pp', $routing === 'PPK' ? 'Review PPK' : 'Review PP', 'Revisi', 'Lengkapi rincian HPS.', $t->copy()->addDay());
            $paket->update(['Catatan_pengadaan' => 'Lengkapi rincian HPS.']);

            return $paket;
        }
        if (! $sudah(Alur::P_KONTRAK)) {
            return $paket;
        }

        if ($routing !== 'Langsung') {
            $this->approval($p, $paket, $routing === 'PPK' ? 'ppk' : 'pp', 'Review ' . $routing, 'Disetujui', 'Dokumen sesuai.', $t->copy()->addDay());
            $this->log($p, $paket, $routing, "Review {$routing} Disetujui", 'Reviu disetujui.', $t->copy()->addDay());
        }
        if (! $sudah(Alur::P_PENGIRIMAN)) {
            return $paket;
        }

        // Kontrak/SPK dan jadwal termin (dua termin untuk paket di atas Rp100 jt)
        $tKontrak = $t->copy()->addDays(2);
        $termin = $nominal > 100_000_000 ? [round($nominal * 0.6), $nominal - round($nominal * 0.6)] : [$nominal];
        $paket->update([
            'Nomor_kontrak' => 'KTR/' . $paket->Id_pengadaan . '/DEMO/2026', 'Jenis_dokumen_kontrak' => $nominal > 50_000_000 ? 'Surat Kontrak' : 'SPK',
            'Tanggal_terbit_kontrak' => $tKontrak->toDateString(), 'Status_kontrak' => 'Kontrak Terbit', 'Nominal_harga_akhir' => $nominal,
            'Jumlah_termin' => count($termin), 'Target_pengiriman' => $tKontrak->copy()->addDays(14)->toDateString(),
            'Tanggal_pengingat' => $tKontrak->copy()->addDays(12)->toDateString(),
        ]);
        foreach ($termin as $i => $nilai) {
            TerminPengadaan::create(['Id_pengadaan' => $paket->Id_pengadaan, 'Termin_ke' => $i + 1, 'Nominal_termin' => $nilai]);
            $tempo = $tKontrak->copy()->addDays(30 * ($i + 1));
            Reminder::create(['Id_pengadaan' => $paket->Id_pengadaan, 'Jenis_termin' => 'Pembayaran', 'Termin_ke' => $i + 1, 'Status_reminder' => 'Terjadwal',
                'Tanggal_pengiriman' => $tempo->toDateString(), 'Tanggal_alarm_H2' => $tempo->copy()->subDays(2)->toDateString()]);
        }
        Reminder::create(['Id_pengadaan' => $paket->Id_pengadaan, 'Jenis_termin' => 'Pengiriman', 'Status_reminder' => $sudah(Alur::P_DITERIMA) ? 'Selesai' : 'Terjadwal',
            'Tanggal_pengiriman' => $paket->Target_pengiriman, 'Tanggal_alarm_H2' => Carbon::parse($paket->Target_pengiriman)->subDays(2)->toDateString()]);
        $this->dokumen($p, $paket, $paket->Jenis_dokumen_kontrak, 'Kontrak ' . $paket->kode() . '.pdf', $tKontrak);
        $this->log($p, $paket, 'PPBJ', 'Unggah Kontrak', 'Kontrak/SPK diunggah.', $tKontrak);
        if (! $sudah(Alur::P_DITERIMA)) {
            return $paket;
        }

        $tTerima = $tKontrak->copy()->addDays(10);
        PenerimaanBarang::create([
            'Id_pengadaan' => $paket->Id_pengadaan, 'Id_user_perlengkapan' => $this->u['perlengkapan']->Id_user, 'Status_terima' => 'Diterima',
            'Tanggal_terima' => $tTerima->toDateString(), 'Nama_penerima' => $this->u['perlengkapan']->Nama_lengkap, 'Unit_penerima' => 'Bagian Perlengkapan',
            'Catatan_terima' => 'Barang lengkap dan sesuai spesifikasi.', 'Nomor_penerimaan' => 'BAST/' . $paket->Id_pengadaan . '/DEMO/2026', 'Dicatat_pada' => $tTerima,
        ]);
        $this->dokumen($p, $paket, 'Foto Barang', 'Foto Barang ' . $paket->kode() . '.jpg', $tTerima);
        $this->log($p, $paket, 'Perlengkapan', 'Penerimaan Barang', 'Barang diterima.', $tTerima);
        if (! $sudah(Alur::P_PERSETUJUAN_BAYAR)) {
            return $paket;
        }

        // Pembayaran termin 1
        $tBayar = $tTerima->copy()->addDays(2);
        $statusBayar = match ($status) {
            Alur::P_PERSETUJUAN_BAYAR => 'Menunggu Persetujuan',
            Alur::P_SIAP_PERINTAH => 'Disetujui',
            Alur::P_PEMBAYARAN => 'Menunggu Pembayaran',
            default => 'Lunas',
        };
        $bayar = Pembayaran::create([
            'Id_pengadaan' => $paket->Id_pengadaan, 'Termin_ke' => 1, 'Nominal_dibayar' => $termin[0], 'Status_bayar' => $statusBayar,
            'Id_user_ppbj' => $this->u['ppbj']->Id_user, 'Tanggal_kirim_dokumen' => $tBayar->toDateString(),
        ]);
        $this->dokumen($p, $paket, 'Dokumen Pembayaran', 'Invoice ' . $paket->kode() . ' T1.pdf', $tBayar, $bayar);
        if ($statusBayar === 'Menunggu Persetujuan') {
            return $paket;
        }
        foreach (['wadir' => 'Pembayaran Wadir 2', 'ppk' => 'Pembayaran PPK'] as $kunci => $tahapan) {
            $this->approval($p, $paket, $kunci, $tahapan, 'Disetujui', 'Pembayaran termin 1 disetujui.', $tBayar->copy()->addDay(), 'Memo ' . $tahapan);
        }
        if ($statusBayar === 'Disetujui') {
            return $paket;
        }
        $tPerintah = $tBayar->copy()->addDays(2);
        $bayar->update(['Nomor_perintah' => 'PB/' . $bayar->Id_pembayaran . '/DEMO/2026', 'Tanggal_perintah' => $tPerintah->toDateString()]);
        $this->dokumen($p, $paket, 'Perintah Pembayaran', 'Perintah Bayar ' . $paket->kode() . '.pdf', $tPerintah, $bayar);
        $this->log($p, $paket, 'PPBJ', 'Terbitkan Perintah Bayar', 'Perintah bayar termin 1 diterbitkan.', $tPerintah);
        if ($statusBayar === 'Menunggu Pembayaran') {
            return $paket;
        }

        $tLunas = $tPerintah->copy()->addDays(1);
        $bayar->update(['Id_user_keuangan' => $this->u['keuangan']->Id_user, 'Tanggal_bayar' => $tLunas->toDateString(), 'Bruto' => (string) $termin[0],
            'Neto' => (string) round($termin[0] * 0.89), 'Nomor_referensi' => 'TRF' . $bayar->Id_pembayaran . '2026', 'Selesai_pada' => $tLunas]);
        $this->dokumen($p, $paket, 'Bukti Transfer', 'Bukti Transfer ' . $paket->kode() . '.pdf', $tLunas, $bayar);
        $this->log($p, $paket, 'Keuangan', 'Realisasi Pembayaran', 'Pembayaran termin 1 lunas.', $tLunas);
        Notifikasi::create(['Id_user' => $this->u['unit']->Id_user, 'Id_pengajuan' => $p->Id_pengajuan, 'Id_pengadaan' => $paket->Id_pengadaan, 'Kategori' => 'Approval',
            'Judul' => 'Pengadaan Selesai', 'Pesan' => "Seluruh proses pengadaan untuk permohonan {$p->No_surat} telah selesai.", 'Icon' => 'approval',
            'Tautan' => route('unit.permohonan.show', $p->Id_pengajuan)]);

        return $paket;
    }

    // ------------------------------------------------------------------

    /** Catat satu riwayat persetujuan demo. */
    private function approval(PengajuanSurat $p, ?Pengadaan $paket, string $kunci, string $tahapan, string $status, string $catatan, Carbon $waktu, ?string $kategoriMemo = null): void
    {
        RiwayatApproval::create([
            'Id_pengajuan' => $p->Id_pengajuan, 'Id_pengadaan' => $paket?->Id_pengadaan,
            'Id_user_approver' => $this->u[$kunci]->Id_user, 'Id_user_uploader' => $paket ? $this->u['ppbj']->Id_user : $this->u['unit']->Id_user,
            'Tahapan_approval' => $tahapan, 'Status_approval' => $status, 'Catatan' => $catatan, 'Tanggal_approval' => $waktu,
            'Versi_pengajuan' => $p->Versi_pengajuan, 'Versi_pengadaan' => $paket?->Versi_pengadaan,
        ]);
        if ($kategoriMemo) {
            $this->dokumen($p, $paket, $kategoriMemo, $kategoriMemo . ' ' . ($paket?->kode() ?? $p->Id_pengajuan) . '.pdf', $waktu);
        }
    }

    /** Buat berkas PDF demo di penyimpanan dan catat sebagai dokumen. */
    private function dokumen(PengajuanSurat $p, ?Pengadaan $paket, string $kategori, string $nama, Carbon $waktu, ?Pembayaran $bayar = null): void
    {
        $path = 'dokumen/demo/' . $p->Id_pengajuan . '/' . $nama;
        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, str_ends_with($nama, '.jpg') ? base64_decode(self::JPG) : self::pdf($nama));
        }
        DokumenFile::create([
            'Id_pengajuan' => $p->Id_pengajuan, 'Id_pengadaan' => $paket?->Id_pengadaan, 'Id_pembayaran' => $bayar?->Id_pembayaran,
            'Kategori_dokumen' => $kategori, 'Tanggal_dokumen' => $waktu->toDateString(), 'File_path' => $path,
        ]);
    }

    /** Catat satu log aktivitas demo pada waktu tertentu. */
    private function log(PengajuanSurat $p, ?Pengadaan $paket, string $modul, string $aksi, string $ket, Carbon $waktu): void
    {
        LogAktivitas::create([
            'Id_user' => null, 'Id_pengajuan' => $p->Id_pengajuan, 'Id_pengadaan' => $paket?->Id_pengadaan,
            'Modul' => $modul, 'Aksi' => $aksi, 'Keterangan' => $ket, 'Ip_address' => '127.0.0.1', 'Waktu' => $waktu,
        ]);
    }

    /** PDF satu halaman sederhana berisi judul dokumen */
    private static function pdf(string $judul): string
    {
        $teks = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], 'SIMPATIK-PBJ - Dokumen contoh: ' . $judul);
        $isi = "BT /F1 12 Tf 60 780 Td ({$teks}) Tj ET";
        $obj = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($isi) . " >>\nstream\n{$isi}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $posisi = [];
        foreach ($obj as $i => $o) {
            $posisi[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
        foreach ($posisi as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }

        return $pdf . "trailer\n<< /Size " . (count($obj) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** Gambar JPG kecil sebagai foto barang contoh */
    private const JPG = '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';
}
