<?php

namespace App\Support\Ppk;

use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Support\Alur;
use App\Support\Format;
use App\Support\Penerimaan\DataDokumentasi;
use App\Support\Pp\DataPengadaan;
use App\Support\Wadir2\DataMak;

/**
 * Data halaman detail tiap tahap "Alur Perjalanan Pengadaan" (Tracking PPK & Super Admin), dari database.
 *
 * Tahap 1-3 : Detail Permohonan (komponen x-unit.ringkasan-permohonan); kartu kanan mengikuti pihak di tahap itu:
 *             1 = Unit Pengusul, 2 = Wadir 2 & PPK, 3 = Perencanaan (+ daftar MAK yang ditetapkan)
 * Tahap 4   : Memo Wadir 2 & PPK + alokasi MAK
 * Tahap 5   : Penyusunan paket oleh PPBJ (metode, penanggung jawab, vendor, dokumen pengadaan)
 * Tahap 6   : Reviu sesuai jalur nilai paket (Langsung tanpa reviu / PP lalu PPK / PPK)
 * Tahap 7   : Detail Kontrak / SPK
 * Tahap 8   : Dokumentasi Penerimaan (barang)
 * Tahap 9-10: Persetujuan Paket Pembayaran dan Pembayaran Selesai
 */
class DataTahap
{
    /** Tahap 1-3: Informasi Surat Permohonan, Lampiran Dokumen, dan kartu status persetujuan */
    public static function permohonan(PengajuanSurat $pengajuan, int $nomor, string $state): array
    {
        $pengajuan->loadMissing(['dokumen', 'pemohon', 'alokasiMak.mak']);

        $wadir2 = Alur::kartu('Wadir 2', 'Wakil Direktur 2', Alur::approvalPengajuan($pengajuan, 'Wadir 2'), 'Wadir 2');
        $ppk = Alur::kartu('PPK', 'Pejabat Pembuat Komitmen', Alur::approvalPengajuan($pengajuan, 'PPK'), 'PPK');
        $perencanaan = Alur::kartu('Perencanaan', 'Penetapan MAK', Alur::approvalPengajuan($pengajuan, 'Perencanaan'), 'Perencanaan');

        // Tahap 1: pihak yang mengajukan (Unit Pengusul) dan waktu kirim permohonan
        $waktuKirim = Alur::waktuLog($pengajuan, ['Kirim Permohonan']);
        $pengaju = [
            'judul' => 'Unit Pengusul',
            'subjudul' => $pengajuan->Asal_surat ?: 'Unit',
            'status' => $pengajuan->Status_surat === Alur::DRAFT ? 'menunggu' : 'diajukan',
            'penanggung_jawab' => $pengajuan->pemohon?->Nama_lengkap ?? '-',
            'waktu' => ($waktuKirim ? preg_replace('/ - .*$/', '', $waktuKirim) : null) ?? ($pengajuan->Status_surat === Alur::DRAFT ? 'Belum dikirim' : Format::tanggal($pengajuan->Tanggal_surat, 'd F Y')),
        ];

        // Tahap 3: MAK yang ditetapkan Perencanaan untuk permohonan ini
        $daftarMak = $pengajuan->alokasiMak
            ->map(fn ($a) => trim(($a->mak?->Kode_MAK ?? '') . ' - ' . ($a->mak?->Nama_MAK ?? ''), ' -'))
            ->filter()->implode('; ');

        $baris = [
                ['Nomor Surat', $pengajuan->No_surat],
                ['Judul Pengadaan', $pengajuan->Judul_surat],
                ['Nilai Anggaran', Format::rupiah($pengajuan->Nominal_pengadaan)],
                ['Asal Unit Pengusul', $pengajuan->Asal_surat],
                ['Deskripsi & Urgensi', $pengajuan->Tujuan_pengadaan],
                ['Tanggal Pengajuan', Format::tanggal($pengajuan->Tanggal_surat, 'd F Y')],
        ];
        if ($nomor === 3) {
            $baris[] = ['Mata Anggaran (MAK) Ditetapkan', $daftarMak !== '' ? $daftarMak : 'Belum ditetapkan'];
        }

        return [
            'baris' => $baris,
            'lampiran' => $pengajuan->dokumen
                ->whereIn('Kategori_dokumen', ['RAB', 'KAK', 'Spesifikasi'])
                ->map(fn ($d) => Format::berkas($d))->values()->all(),
            'kartu' => match ($nomor) {
                1 => [$pengaju],
                3 => [$perencanaan],
                default => [$wadir2, $ppk],
            },
        ];
    }

    /** Tahap 4-5: informasi pengadaan, identitas pengaju, alokasi MAK, dan memo persetujuan */
    public static function memo(PengajuanSurat $pengajuan): array
    {
        $isiMemo = function (string $tahapan) use ($pengajuan) {
            $approval = Alur::approvalPengajuan($pengajuan, $tahapan);

            return $approval
                ? 'Diterbitkan ' . Format::tanggal($approval->Tanggal_approval, 'd F Y') . ' oleh ' . ($approval->approver?->Nama_lengkap ?? '-')
                : 'Belum diterbitkan';
        };

        return [
            'permohonan' => DataMak::susun($pengajuan),
            'memo' => [
                ['label' => 'Memo Persetujuan Wadir 2', 'nama' => 'memo_wadir2', 'isi' => $isiMemo('Memo Wadir 2')],
                ['label' => 'Memo Persetujuan PPK', 'nama' => 'memo_ppk', 'isi' => $isiMemo('Memo PPK')],
            ],
        ];
    }

    /** Tahap 5: penyusunan paket oleh PPBJ - parameter paket, penanggung jawab, dokumen pengadaan, dan paket lain dalam permohonan */
    public static function ppbj(Pengadaan $p): array
    {
        $p->loadMissing(['pengajuan.pengadaan', 'mak', 'penugasanPP.petugas', 'penugasanPPK.petugas', 'petugasPpbj', 'dokumen']);
        $routing = \App\Support\MetodePengadaan::routing($p->Nominal_harga_akhir ?? $p->Nominal_anggaran);

        return [
            'paket' => [
                'kode' => $p->kode(),
                'baris' => [
                    ['Kode Paket', $p->kode()],
                    ['Mata Anggaran (MAK)', trim(($p->mak?->Kode_MAK ?? '') . ' - ' . ($p->mak?->Nama_MAK ?? ''), ' -') ?: '-'],
                    ['Jenis Pengadaan', $p->Jenis_pengadaan ?: '-'],
                    ['Nilai Paket', Format::rupiah($p->Nominal_anggaran)],
                    ['Metode Pengadaan', $p->Metode_pengadaan ?: 'Belum diisi'],
                    ['Jalur Reviu', \App\Support\MetodePengadaan::labelRouting($routing)],
                    ['Penanggung Jawab', \App\Support\Ppbj\DataPpbj::labelPenanggung($p)],
                    ['Vendor', $p->Vendor ?: 'Belum diisi'],
                    ['Petugas PPBJ', $p->petugasPpbj?->Nama_lengkap ?? '-'],
                    ['Dikirim untuk Reviu', Alur::waktuLog($p->pengajuan, ['Kirim Review'], $p->Id_pengadaan) ?? 'Belum dikirim'],
                ],
                'catatan' => $p->Catatan_pengadaan ?? null,
            ],
            'dokumen' => $p->dokumen->where('Kategori_dokumen', 'Dokumen Resmi')->sortByDesc('Id_dokumen')
                ->map(fn ($d) => Format::berkas($d))->values()->all(),
            // Seluruh paket dalam permohonan yang sama, agar terlihat pembagian paket oleh PPBJ
            'paket_lain' => ($p->pengajuan?->pengadaan ?? collect())->sortBy('Id_pengadaan')->map(fn ($x) => [
                'kode' => $x->kode(),
                'jenis' => $x->Jenis_pengadaan,
                'nilai' => Format::rupiah($x->Nominal_anggaran),
                'pil' => \App\Support\LabelStatus::paket($x, 'admin'),
                'ini' => $x->Id_pengadaan === $p->Id_pengadaan,
            ])->values()->all(),
        ];
    }

    /** Tahap 6: Detail Pengadaan - reviu sesuai jalur nilai paket (Langsung tanpa reviu, PP lalu PPK, atau PPK) */
    public static function review(Pengadaan $pengadaan): array
    {
        $dokumen = $pengadaan->dokumen()->where('Kategori_dokumen', 'Dokumen Resmi')->orderByDesc('Id_dokumen')->first();
        $ttd = Alur::approvalPengadaan($pengadaan, 'Review PPK', null, true);
        $routing = \App\Support\MetodePengadaan::routing($pengadaan->Nominal_harga_akhir ?? $pengadaan->Nominal_anggaran);

        // Kartu peninjau sesuai jalur: PP (bila jalur PP) lalu PPK; jalur Langsung tidak punya peninjau
        $peninjau = [];
        if ($routing === 'PP') {
            $peninjau[] = Alur::kartu('PP', 'Pejabat Pengadaan · reviu pertama', Alur::approvalPengadaan($pengadaan, 'Review PP', null, true),
                $pengadaan->penugasanPP?->petugas?->Nama_lengkap ?? 'PP');
        }
        if ($routing !== 'Langsung') {
            $peninjau[] = Alur::kartu('PPK', $routing === 'PP' ? 'Penanggung jawab akhir · konfirmasi' : 'Pejabat Pembuat Komitmen · reviu',
                $ttd, $pengadaan->penugasanPPK?->petugas?->Nama_lengkap ?? 'PPK');
        }

        return [
            'jalur' => \App\Support\MetodePengadaan::labelRouting($routing),
            'tanpa_reviu' => $routing === 'Langsung',
            'peninjau' => $peninjau,
            'pengadaan' => DataPengadaan::cari($pengadaan->Id_pengadaan, 'tracking'),
            'tanda_tangan' => [
                'berkas' => $dokumen ? Format::berkas($dokumen) : ['nama' => 'Belum ada dokumen', 'ukuran' => '-', 'url' => '#'],
                'keterangan' => $ttd?->Status_approval === 'Disetujui'
                    ? 'Disahkan PPK ' . ($ttd->approver?->Nama_lengkap ?? '') . ' pada ' . Format::tanggal($ttd->Tanggal_approval, 'd F Y') . '.'
                    : ($routing === 'Langsung' ? 'Pengadaan Langsung tidak memerlukan pengesahan reviu; paket langsung ke tahap kontrak/SPK.' : 'Belum disahkan PPK.'),
            ],
        ];
    }

    /** Tahap 7: Detail Kontrak / SPK */
    public static function kontrak(Pengadaan $p): array
    {
        $p->loadMissing(['pengajuan', 'penugasanPPK.petugas', 'terminPengadaan', 'dokumen', 'penerimaan']);

        $termin = $p->terminPengadaan->map(fn ($t) => 'Termin ' . $t->Termin_ke . ': ' . Format::rupiah($t->Nominal_termin))->implode(' · ');

        $pengingat = $p->reminder()->orderBy('Tanggal_alarm_H2')->get();

        return [
            'judul' => $p->pengajuan?->Judul_surat ?? '-',
            'kode' => $p->kode() . ' · ' . ($p->pengajuan?->No_surat ?? '-'),
            'unit' => $p->pengajuan?->Asal_surat ?? '-',
            'nilai' => Format::rupiah($p->Nominal_harga_akhir ?? $p->Nominal_anggaran, false),
            'ppk' => $p->penugasanPPK?->petugas?->Nama_lengkap ?? '-',
            'pengadaan_id' => $p->Id_pengadaan,
            'informasi' => [
                ['Nomor Dokumen', $p->Nomor_kontrak ?: '-'],
                ['Jenis Dokumen', $p->Jenis_dokumen_kontrak ?: '-'],
                ['Nomor Pengadaan', $p->kode()],
                ['Vendor', $p->Vendor ?: '-'],
                ['Nilai', Format::rupiah($p->Nominal_harga_akhir ?? $p->Nominal_anggaran, false)],
                ['Tanggal Terbit', Format::tanggal($p->Tanggal_terbit_kontrak, 'd F Y')],
                ['Tanggal Mulai', Format::tanggal($p->Tanggal_mulai, 'd F Y')],
                ['Target Pengiriman', Format::tanggal($p->Target_pengiriman, 'd F Y')],
                ['Termin Pembayaran', ((int) ($p->Jumlah_termin ?: 1)) . ' termin' . ($termin ? ' · ' . $termin : '')],
                ['Status', $p->Status_kontrak ?: $p->Status_pengadaan],
            ],
            'pengingat' => [
                ['Target', Format::tanggal($p->Target_pengiriman, 'd F Y')],
                ['Jadwal Notifikasi', $pengingat->isNotEmpty()
                    ? $pengingat->map(fn ($r) => $r->Jenis_termin . ' H-2 (' . Format::tanggal($r->Tanggal_alarm_H2) . ')')->implode(', ')
                    : 'Belum dijadwalkan'],
                ['Penerima', 'PPBJ, PPK, Keuangan & Perlengkapan'],
            ],
            'status_barang' => $p->penerimaan
                ? 'Barang diterima pada ' . Format::tanggal($p->penerimaan->Tanggal_terima, 'd F Y') . '.'
                : 'Barang belum diterima.',
            'dokumen' => $p->dokumen
                ->whereIn('Kategori_dokumen', array_merge(\App\Models\Referensi::semuaNilai('Jenis Dokumen Kontrak'), ['Dokumen Resmi', 'Dokumen Vendor']))
                ->sortByDesc('Id_dokumen')
                ->map(fn ($d) => Format::berkas($d))->values()->all(),
        ];
    }

    /** Tahap 8: Dokumentasi Penerimaan barang (bentuk data sama dengan modul Penerimaan) */
    public static function penerimaan(Pengadaan $p): array
    {
        return DataDokumentasi::cari($p->Id_pengadaan) ?? [];
    }
}
