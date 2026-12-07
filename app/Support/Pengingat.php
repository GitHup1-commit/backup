<?php

namespace App\Support;

use App\Models\Reminder;

/**
 * Pemicu notifikasi H-2 (FR-21): mengirim pengingat tenggat pengiriman barang dan jatuh tempo termin pembayaran
 * kepada PPBJ, PPK, dan Keuangan (serta Perlengkapan untuk pengiriman) saat tanggal alarm H-2 sudah tiba.
 * Dijalankan oleh penjadwal harian (php artisan pengingat:kirim) dan juga dipicu ringan saat pengguna membuka aplikasi.
 */
class Pengingat
{
    /** @return int jumlah pengingat yang dikirim */
    public static function proses(): int
    {
        $jatuhTempo = Reminder::with(['pengadaan.pengajuan', 'pengadaan.penugasanPPK'])
            ->where('Status_reminder', 'Terjadwal')
            ->whereDate('Tanggal_alarm_H2', '<=', now()->toDateString())
            ->get();

        $terkirim = 0;

        foreach ($jatuhTempo as $r) {
            $p = $r->pengadaan;

            // Pengingat tidak relevan lagi bila tahapnya sudah lewat atau paket dibatalkan.
            $kadaluarsa = ! $p
                || $p->Status_pengadaan === Alur::P_DIBATALKAN
                || ($r->Jenis_termin === 'Pengiriman' && $p->Status_pengadaan !== Alur::P_PENGIRIMAN)
                || ($r->Jenis_termin === 'Pembayaran' && $p->pembayaran()->where('Termin_ke', $r->Termin_ke)->where('Status_bayar', 'Lunas')->exists());

            if ($kadaluarsa) {
                $r->update(['Status_reminder' => 'Selesai']);
                continue;
            }

            $tanggal = Format::tanggal($r->Tanggal_pengiriman, 'd F Y');
            $judul = $r->Jenis_termin === 'Pembayaran'
                ? "Pengingat H-2: Jatuh Tempo Termin {$r->Termin_ke}"
                : 'Pengingat H-2: Target Pengiriman Barang';
            $pesan = $r->Jenis_termin === 'Pembayaran'
                ? "Termin {$r->Termin_ke} paket {$p->kode()} ({$p->pengajuan?->Judul_surat}) jatuh tempo pada {$tanggal}."
                : "Barang paket {$p->kode()} ({$p->pengajuan?->Judul_surat}) dari {$p->Vendor} dijadwalkan tiba pada {$tanggal}.";

            $penerima = collect([$p->Id_user_ppbj, $p->penugasanPPK?->Id_user_ppk])
                ->merge(Alur::penggunaRole('Keuangan')->pluck('Id_user'));

            if ($r->Jenis_termin === 'Pengiriman') {
                $penerima = $penerima->merge(Alur::penggunaRole('Perlengkapan')->pluck('Id_user'));
            }

            if (! $p->Id_user_ppbj) {
                $penerima = $penerima->merge(Alur::penggunaRole('PPBJ')->pluck('Id_user'));
            }

            // Hormati preferensi notifikasi pengguna.
            $penerima = \App\Models\User::whereIn('Id_user', $penerima->filter()->unique())
                ->where('Notif_reminder', true)
                ->pluck('Id_user');

            Alur::notifikasi($penerima, $judul, $pesan, [
                'pengadaan' => $p->Id_pengadaan,
                'pengajuan' => $p->Id_pengajuan,
                'kategori' => 'Reminder',
                'icon' => 'reminder',
            ]);

            $r->update(['Status_reminder' => 'Terkirim']);
            $terkirim++;
        }

        return $terkirim;
    }
}
