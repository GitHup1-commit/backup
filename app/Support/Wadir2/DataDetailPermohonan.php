<?php

namespace App\Support\Wadir2;

use App\Models\PengajuanSurat;
use App\Support\Alur;
use App\Support\Format;

/** Data halaman Detail Permohonan (Wadir 2 / PPK) dari database. */
class DataDetailPermohonan
{
    /**
     * Mengambil detail pengajuan berdasarkan ID; null jika tidak ada atau masih draf.
     * $tahapan menentukan apakah tombol keputusan tampil ("Wadir 2" atau "PPK").
     */
    public static function cari(int $id, string $tahapan = 'Wadir 2'): ?array
    {
        $pengajuan = PengajuanSurat::with(['pemohon', 'dokumen'])
            ->where('Status_surat', '<>', Alur::DRAFT)
            ->find($id);

        if (! $pengajuan) {
            return null;
        }

        $lampiran = $pengajuan->dokumen
            ->whereIn('Kategori_dokumen', ['RAB', 'KAK', 'Spesifikasi'])
            ->sortBy('Id_dokumen')
            ->map(fn ($d) => Format::berkas($d))
            ->values()
            ->all();

        $milikSaya = Alur::approvalPengajuan($pengajuan, $tahapan);
        $perencanaan = Alur::approvalPengajuan($pengajuan, 'Perencanaan');

        // Catatan revisi/penolakan terakhir (dari versi mana pun) agar riwayat perbaikan tetap terlihat.
        $catatanRevisi = $pengajuan->riwayatApproval()
            ->whereIn('Status_approval', ['Revisi', 'Ditolak'])
            ->orderByDesc('Id_approval')
            ->value('Catatan');

        return [
            'id' => $pengajuan->Id_pengajuan,
            'status' => $pengajuan->Status_surat,
            'nomor_surat' => $pengajuan->No_surat,
            'unit_pengaju' => $pengajuan->Asal_surat ?? '-',
            'judul' => $pengajuan->Judul_surat ?? '-',
            'tujuan' => $pengajuan->Tujuan_pengadaan ?? '-',
            'total_anggaran' => Format::rupiah($pengajuan->Nominal_pengadaan),
            'lampiran' => $lampiran,
            'pengaju' => Format::identitas($pengajuan->pemohon),
            'catatan_revisi' => $catatanRevisi ?? '-',
            'keputusan_saya' => $milikSaya ? $milikSaya->Status_approval . ' pada ' . Format::tanggal($milikSaya->Tanggal_approval, 'd F Y') : null,
            'bisa_memutuskan' => $pengajuan->Status_surat === Alur::MENUNGGU && $milikSaya === null,
            // Kartu "Keputusan Persetujuan": persetujuan awal Wadir 2 dan PPK
            'persetujuan' => [
                'wadir2' => Alur::kartu('Persetujuan Wadir 2', 'Pemeriksaan dan persetujuan awal', Alur::approvalPengajuan($pengajuan, 'Wadir 2'), 'Wadir 2'),
                'ppk' => Alur::kartu('Persetujuan PPK', 'Pemeriksaan dan persetujuan awal', Alur::approvalPengajuan($pengajuan, 'PPK'), 'PPK'),
            ],
            // Indikator input MAK oleh Perencanaan
            'mak' => self::statusMak($pengajuan, $perencanaan),
        ];
    }

    /** Status input MAK oleh Perencanaan: belum | proses | selesai, beserta rincian split MAK */
    public static function statusMak(PengajuanSurat $pengajuan, $perencanaan): array
    {
        $alokasi = $pengajuan->alokasiMak()->with('mak')->orderBy('Id_alokasi')->get();
        $terisi = $alokasi->isNotEmpty() && ! $alokasi->contains(fn ($a) => $a->Id_MAK === null);

        $keadaan = match (true) {
            $perencanaan?->Status_approval === 'Disetujui' => 'selesai',
            $terisi => 'proses',
            default => 'belum',
        };

        return [
            'keadaan' => $keadaan,
            'label' => ['selesai' => 'MAK Sudah Ditetapkan', 'proses' => 'MAK Sedang Diisi', 'belum' => 'MAK Belum Diinput'][$keadaan],
            'keterangan' => match ($keadaan) {
                'selesai' => 'Perencanaan telah menetapkan MAK pada ' . Format::tanggal($perencanaan->Tanggal_approval, 'd F Y') . '.',
                'proses' => 'Perencanaan sudah mengisi pembagian MAK, tetapi belum menekan "Tetapkan MAK".',
                default => in_array($pengajuan->Status_surat, [Alur::MENUNGGU, Alur::REVISI, Alur::DRAFT], true)
                    ? 'Perencanaan akan menginput MAK setelah Wadir 2 dan PPK menyetujui permohonan.'
                    : 'Perencanaan belum menginput MAK untuk permohonan ini.',
            },
            'alokasi' => $alokasi->map(fn ($a) => [
                'mak' => $a->mak ? $a->mak->Kode_MAK . ' - ' . $a->mak->Nama_MAK : 'MAK belum dipilih',
                'nominal' => $a->mak?->Jenis_anggaran ?? '-',
            ])->values()->all(),
        ];
    }

    /** Perencanaan sudah menetapkan MAK dan kedua memo sudah terbit */
    public static function siapKePpbj(PengajuanSurat $pengajuan): bool
    {
        return Alur::approvalPengajuan($pengajuan, 'Perencanaan')?->Status_approval === 'Disetujui'
            && Alur::approvalPengajuan($pengajuan, 'Memo Wadir 2')?->Status_approval === 'Disetujui'
            && Alur::approvalPengajuan($pengajuan, 'Memo PPK')?->Status_approval === 'Disetujui';
    }
}
