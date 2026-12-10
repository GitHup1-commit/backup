<?php

namespace App\Support\Wadir2;

use App\Models\PengajuanSurat;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Support\Collection;

/**
 * Data fitur "Permohonan MAK" (Wadir 2 & PPK): permohonan yang MAK-nya sudah ditetapkan Perencanaan
 * dan menunggu memo persetujuan sebelum diteruskan ke PPBJ (FR-15).
 *
 * Status tampilan: "tinjau" (memo dari role ini belum terbit) dan "selesai" (memo sudah terbit).
 */
class DataMak
{
    /** Tahapan memo milik role (Memo Wadir 2 | Memo PPK) */
    public static function tahapan(string $prefixRute): string
    {
        return $prefixRute === 'ppk' ? 'Memo PPK' : 'Memo Wadir 2';
    }

    /** Daftar permohonan MAK */
    public static function daftar(string $prefixRute = 'wadir2'): Collection
    {
        $tahapan = self::tahapan($prefixRute);

        return PengajuanSurat::query()
            ->whereIn('Status_surat', [Alur::MENUNGGU_MEMO, Alur::DIPROSES_PPBJ, Alur::SELESAI])
            ->whereHas('riwayatApproval', fn ($q) => $q->where('Tahapan_approval', 'Perencanaan')->where('Status_approval', 'Disetujui'))
            ->orderByDesc('Id_pengajuan')
            ->get()
            ->map(function (PengajuanSurat $p) use ($tahapan) {
                $memo = Alur::approvalPengajuan($p, $tahapan);

                return [
                    'id' => $p->Id_pengajuan,
                    'no_surat' => $p->No_surat,
                    'tgl_surat' => Format::tanggal($p->Tanggal_surat),
                    'unit' => $p->Asal_surat ?: '-',
                    'judul' => $p->Judul_surat,
                    // Tiga keadaan yang tidak saling tumpang tindih:
                    // tinjau = memo saya belum terbit; menunggu = memo saya sudah, menunggu pihak lain; diteruskan = sudah di PPBJ
                    'status' => ! $memo ? 'tinjau' : ($p->Status_surat === Alur::MENUNGGU_MEMO ? 'menunggu' : 'diteruskan'),
                    'memo_saya' => (bool) $memo,
                    'tgl_kirim' => Format::tanggal($p->Tanggal_surat),
                    'bulan' => Format::carbon($p->Tanggal_surat)?->format('Y-m'),
                ];
            });
    }

    /** Satu permohonan MAK lengkap; null jika tidak ditemukan */
    public static function cari(int $id, string $prefixRute = 'wadir2'): ?array
    {
        $pengajuan = PengajuanSurat::with(['pemohon', 'dokumen', 'alokasiMak.mak'])
            ->whereIn('Status_surat', [Alur::MENUNGGU_MEMO, Alur::DIPROSES_PPBJ, Alur::SELESAI])
            ->find($id);

        return $pengajuan ? self::susun($pengajuan, $prefixRute) : null;
    }

    /** Susun data tampilan Permohonan MAK dari satu pengajuan (tanpa memeriksa status) */
    public static function susun(PengajuanSurat $pengajuan, string $prefixRute = 'wadir2'): array
    {
        $pengajuan->loadMissing(['pemohon', 'dokumen', 'alokasiMak.mak']);
        $tahapan = self::tahapan($prefixRute);
        $memo = Alur::approvalPengajuan($pengajuan, $tahapan);
        $berkasMemo = $pengajuan->dokumen->where('Kategori_dokumen', $tahapan)->sortByDesc('Id_dokumen')->first();

        // Kartu status pihak lain (Wadir 2 melihat PPK, PPK melihat Wadir 2)
        $pihakLain = $tahapan === 'Memo PPK' ? 'Memo Wadir 2' : 'Memo PPK';
        $judulLain = $tahapan === 'Memo PPK' ? 'Wadir 2' : 'PPK';

        $alokasi = $pengajuan->alokasiMak->sortBy('Urutan_alokasi');

        return [
            'id' => $pengajuan->Id_pengajuan,
            'status' => $memo ? 'selesai' : 'tinjau',
            'nomor_surat' => $pengajuan->No_surat,
            'unit_pengaju' => $pengajuan->Asal_surat ?: '-',
            'judul' => $pengajuan->Judul_surat,
            'tujuan' => $pengajuan->Tujuan_pengadaan,
            'total_anggaran' => Format::rupiah($pengajuan->Nominal_pengadaan),
            'lampiran' => $pengajuan->dokumen
                ->whereIn('Kategori_dokumen', ['RAB', 'KAK', 'Spesifikasi'])
                ->map(fn ($d) => Format::berkas($d))->values()->all(),
            'pengaju' => Format::identitas($pengajuan->pemohon),
            'anggaran' => [
                'mata_anggaran' => $alokasi->map(fn ($a) => ($a->mak?->Kode_MAK ?? '-') . ' - ' . ($a->mak?->Nama_MAK ?? '-'))->implode('; ') ?: '-',
                // Nilai anggaran = nilai permohonan User Unit (Split MAK tidak membagi nominal)
                'jumlah_alokasi' => number_format((float) $pengajuan->nominalAngka(), 0, ',', '.'),
            ],
            'alokasi' => $alokasi->map(fn ($a) => [
                'mak' => ($a->mak?->Kode_MAK ?? '-') . ' - ' . ($a->mak?->Nama_MAK ?? '-'),
                'jenis' => $a->mak?->Jenis_anggaran ?? '-',
            ])->values()->all(),
            'memo' => $berkasMemo ? Format::berkas($berkasMemo) : null,
            'ppk' => Alur::kartu($judulLain, 'Memo persetujuan ' . $judulLain, Alur::approvalPengajuan($pengajuan, $pihakLain), $judulLain),
        ];
    }
}
