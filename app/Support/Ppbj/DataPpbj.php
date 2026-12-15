<?php

namespace App\Support\Ppbj;

use App\Models\Pembayaran;
use App\Models\Pengadaan;
use App\Models\Referensi;
use App\Models\RiwayatApproval;
use App\Support\Alur;
use App\Support\Format;
use App\Support\Ppk\DataTahap;
use App\Support\Wadir2\DataPembayaran;
use Illuminate\Support\Collection;

/**
 * Data role PPBJ dari database: Dashboard (paket pengadaan), Kontrak & SPK, dan Pembayaran. Id = Id_pengadaan.
 *   Pengadaan  : diproses (susun dokumen) | revisi (dikembalikan PPK) | tinjauan (direviu PP/PPK) | selesai (review selesai)
 *   Kontrak    : tinjauan (perlu unggah) | diproses (menunggu pengiriman) | selesai (barang diterima)
 *   Pembayaran : tinjauan (perlu unggah) | persetujuan | diproses (siap terbit perintah) | pembayaran (menunggu Keuangan) | selesai
 */
class DataPpbj
{
    /** Query dasar paket PPBJ (tanpa paket dibatalkan) beserta relasi yang sering dipakai. */
    private static function dasar(): \Illuminate\Database\Eloquent\Builder
    {
        return Pengadaan::with(['pengajuan', 'penugasanPPK.petugas', 'penugasanPP.petugas'])
            ->where('Status_pengadaan', '<>', Alur::P_DIBATALKAN)
            ->orderByDesc('Id_pengadaan');
    }

    /** Ubah satu paket menjadi baris tabel PPBJ (nomor surat, kode paket, nilai, status). */
    private static function baris(Pengadaan $p, string $status): array
    {
        return [
            'id' => $p->Id_pengadaan,
            'no_surat' => $p->pengajuan?->No_surat ?? '-',
            'tgl_surat' => Format::tanggal($p->pengajuan?->Tanggal_surat),
            'jenis' => strtolower((string) $p->Jenis_pengadaan),
            'judul' => $p->pengajuan?->Judul_surat ?? '-',
            'status' => $status,
            'pic' => $p->penugasanPPK?->petugas?->Nama_lengkap ?? 'Belum ditugaskan',
            // Indikator posisi proses saat ini (mis. "Review di PP")
            'posisi' => Alur::posisiPaket($p),
            'kode' => $p->kode(),
            'nomor_spk' => $p->Nomor_kontrak ?: $p->kode(),
            'tanggal' => Format::tanggal($p->Tanggal_terbit_kontrak ?? $p->Target_pengiriman),
            'bulan' => Format::carbon($p->pengajuan?->Tanggal_surat)?->format('Y-m'),
            'unit' => $p->pengajuan?->Asal_surat,
        ];
    }

    /** Status ringkas paket di menu Pengadaan PPBJ. */
    public static function statusPengadaan(Pengadaan $p): string
    {
        return match ($p->Status_pengadaan) {
            Alur::P_DRAFT => 'diproses',
            Alur::P_REVISI => 'revisi',
            Alur::P_REVIEW_PP, Alur::P_REVIEW_PPK => 'tinjauan',
            default => 'selesai',
        };
    }

    /** Status ringkas paket di menu Kontrak & SPK; null bila paket belum/tidak di tahap kontrak. */
    public static function statusKontrak(Pengadaan $p): ?string
    {
        return match ($p->Status_pengadaan) {
            Alur::P_KONTRAK => 'tinjauan',
            Alur::P_PENGIRIMAN => 'diproses',
            Alur::P_DITERIMA, Alur::P_PERSETUJUAN_BAYAR, Alur::P_SIAP_PERINTAH, Alur::P_PEMBAYARAN, Alur::P_SELESAI => 'selesai',
            default => null,
        };
    }

    /** Status ringkas paket di menu Pembayaran PPBJ; null bila paket belum di tahap pembayaran. */
    public static function statusPembayaran(Pengadaan $p): ?string
    {
        return match ($p->Status_pengadaan) {
            Alur::P_DITERIMA => 'tinjauan',
            Alur::P_PERSETUJUAN_BAYAR => 'persetujuan',
            Alur::P_SIAP_PERINTAH => 'diproses',
            Alur::P_PEMBAYARAN => 'pembayaran',
            Alur::P_SELESAI => 'selesai',
            default => null,
        };
    }

    /** Daftar paket untuk Dashboard PPBJ */
    public static function pengadaan(): Collection
    {
        return self::dasar()->get()->map(fn ($p) => self::baris($p, self::statusPengadaan($p)));
    }

    /** Daftar paket untuk menu Kontrak & SPK. */
    public static function kontrak(): Collection
    {
        return self::dasar()->get()
            ->filter(fn ($p) => self::statusKontrak($p) !== null)
            ->map(fn ($p) => self::baris($p, self::statusKontrak($p)))
            ->values();
    }

    /** Daftar paket untuk menu Pembayaran PPBJ. */
    public static function pembayaran(): Collection
    {
        return self::dasar()->get()
            ->filter(fn ($p) => self::statusPembayaran($p) !== null)
            ->map(fn ($p) => self::baris($p, self::statusPembayaran($p)))
            ->values();
    }

    /** Ringkasan paket yang sama pada semua halaman detail PPBJ */
    public static function ringkasan(Pengadaan $p): array
    {
        $p->loadMissing(['pengajuan', 'penugasanPPK.petugas']);

        return [
            'judul' => $p->pengajuan?->Judul_surat ?? '-',
            'kode' => $p->kode() . ' · ' . ($p->pengajuan?->No_surat ?? '-'),
            'unit' => $p->pengajuan?->Asal_surat ?? '-',
            'nilai' => Format::rupiah($p->Nominal_harga_akhir ?? $p->Nominal_anggaran, false),
            'ppk' => $p->penugasanPPK?->petugas?->Nama_lengkap ?? 'Belum ditugaskan',
        ];
    }

    /** Pencatatan Metode Pengadaan */
    /** Nilai dropdown Penanggung Jawab: langsung | pp:{id} | ppk:{id} */
    public static function penanggungTerpilih(Pengadaan $p): string
    {
        return match (\App\Support\MetodePengadaan::routing($p->Nominal_harga_akhir ?? $p->Nominal_anggaran)) {
            'Langsung' => 'langsung',
            'PP' => 'pp:' . ($p->penugasanPP?->Id_user_pp ?: \App\Http\Controllers\Ppbj\PengadaanController::pilihPpOtomatis()),
            default => $p->penugasanPPK?->Id_user_ppk ? 'ppk:' . $p->penugasanPPK->Id_user_ppk : '',
        };
    }

    /** Teks penanggung jawab paket sesuai jalur: Pengadaan Langsung, PP lalu PPK penanggung jawab akhir, atau PPK. */
    public static function labelPenanggung(Pengadaan $p): string
    {
        return match (\App\Support\MetodePengadaan::routing($p->Nominal_harga_akhir ?? $p->Nominal_anggaran)) {
            'Langsung' => 'Pengadaan Langsung (PPBJ)',
            'PP' => 'PP — ' . ($p->penugasanPP?->petugas?->Nama_lengkap ?? 'ditunjuk otomatis') . ', penanggung jawab akhir PPK — ' . ($p->penugasanPPK?->petugas?->Nama_lengkap ?? 'belum dipilih'),
            default => 'PPK — ' . ($p->penugasanPPK?->petugas?->Nama_lengkap ?? 'belum dipilih'),
        };
    }

    /** Data halaman Metode Pengadaan satu paket: parameter, jalur reviu, opsi PP/PPK, penanggung jawab terpilih, dan dokumen. */
    public static function detailPengadaan(int $id): ?array
    {
        $p = Pengadaan::with(['pengajuan', 'mak', 'dokumen', 'penugasanPPK.petugas', 'penugasanPP.petugas'])->find($id);

        if (! $p || $p->Status_pengadaan === Alur::P_DIBATALKAN) {
            return null;
        }

        $status = self::statusPengadaan($p);
        $dokumen = $p->dokumen->where('Kategori_dokumen', 'Dokumen Resmi')->sortByDesc('Id_dokumen')->first();

        $revisi = null;
        if ($status === 'revisi') {
            $r = RiwayatApproval::with('approver')->where('Id_pengadaan', $p->Id_pengadaan)
                ->whereIn('Tahapan_approval', ['Review PP', 'Review PPK'])->where('Status_approval', 'Revisi')
                ->orderByDesc('Id_approval')->first();

            $revisi = [
                'diminta_oleh' => $r?->approver?->Nama_lengkap ?? '-',
                'peninjau' => 'PPK — ' . ($r?->approver?->Nama_lengkap ?? '-'),
                'waktu' => $r ? Format::tanggal($r->Tanggal_approval, 'd F Y') : '-',
                'penanggung_jawab' => 'PPBJ — ' . ($p->petugasPpbj?->Nama_lengkap ?? '-'),
                'catatan' => $r?->Catatan ?? '-',
            ];
        }

        return self::ringkasan($p) + [
            'id' => $p->Id_pengadaan,
            'status' => $status,
            'metode' => $p->Metode_pengadaan ?: \App\Support\MetodePengadaan::tentukan($p->Nominal_harga_akhir ?? $p->Nominal_anggaran, $p->Jenis_pengadaan ?: 'Barang'),
            'nilai_dasar_metode' => (float) ($p->Nominal_harga_akhir ?? $p->Nominal_anggaran),
            'aturan_metode' => \App\Support\MetodePengadaan::ATURAN,
            'routing' => \App\Support\MetodePengadaan::routing($p->Nominal_harga_akhir ?? $p->Nominal_anggaran),
            'posisi' => Alur::posisiPaket($p),
            'opsi_metode' => Referensi::opsi('Metode Pengadaan') ?: ['Pengadaan Langsung', 'E-Purchasing (Inaproc)', 'SPSE', 'Tender', 'Non-Tender'],
            'jenis' => $p->Jenis_pengadaan,
            'opsi_jenis' => Referensi::opsi('Jenis Pengadaan') ?: ['Barang', 'Jasa', 'Konstruksi'],
            'anggaran_akhir' => $p->Nominal_harga_akhir !== null ? number_format((float) $p->Nominal_harga_akhir, 0, ',', '.') : '',
            'hps' => $p->Nominal_harga_perkiraan !== null ? number_format((float) $p->Nominal_harga_perkiraan, 0, ',', '.') : '',
            'pagu' => Format::rupiah($p->Nominal_anggaran),
            'vendor' => $p->Vendor,
            'catatan' => $p->Catatan_pengadaan,
            'ppk_id' => $p->penugasanPPK?->Id_user_ppk,
            'pp_id' => $p->penugasanPP?->Id_user_pp,
            'pp_nama' => $p->penugasanPP?->petugas?->Nama_lengkap ?? 'Tanpa PP',
            'opsi_ppk' => Alur::penggunaRole('PPK')->map(fn ($u) => ['value' => $u->Id_user, 'label' => $u->Nama_lengkap])->all(),
            'opsi_pp' => Alur::penggunaRole('PP')->map(fn ($u) => ['value' => $u->Id_user, 'label' => $u->Nama_lengkap])->all(),
            // Penanggung jawab reviu: Pengadaan Langsung (PPBJ) / PP / PPK; nilai bawaan mengikuti routing nominal
            'penanggung' => self::penanggungTerpilih($p),
            'penanggung_label' => self::labelPenanggung($p),
            'dokumen_resmi' => $dokumen
                ? ['judul' => 'Dokumen Resmi', 'keterangan' => Format::keteranganBerkas($dokumen), 'url' => route('berkas.unduh', $dokumen->Id_dokumen)]
                : ['judul' => 'Belum ada dokumen', 'keterangan' => 'Dokumen belum diunggah', 'url' => '#'],
            'revisi' => $revisi,
        ];
    }

    /** Detail Kontrak (bentuk data sama dengan tahap 7 Tracking PPK) */
    public static function detailKontrak(int $id): ?array
    {
        $p = Pengadaan::find($id);

        if (! $p || self::statusKontrak($p) === null) {
            return null;
        }

        return array_merge(DataTahap::kontrak($p), ['id' => $p->Id_pengadaan, 'status' => self::statusKontrak($p)]);
    }

    /** Nilai awal form Unggah / Edit Kontrak & SPK */
    public static function formKontrak(Pengadaan $p): array
    {
        $p->loadMissing('terminPengadaan');
        $pengingatTermin = $p->reminder()->whereNotNull('Termin_ke')->get()->keyBy('Termin_ke');
        $nilai = $p->Nominal_harga_akhir ?? $p->Nominal_anggaran;

        return [
            'nomor_dokumen' => old('nomor_dokumen', $p->Nomor_kontrak ?? sprintf('KTR/PBJ/%s/%04d', now()->format('Y'), $p->Id_pengadaan)),
            'jenis_dokumen' => old('jenis_dokumen', $p->Jenis_dokumen_kontrak ?? 'Surat Kontrak'),
            'opsi_jenis_dokumen' => \App\Models\Referensi::opsi('Jenis Dokumen Kontrak'),
            // Nilai kontrak = nilai paket (tidak diisi ulang); status kontrak diatur otomatis oleh sistem
            'nilai_paket' => Format::rupiah($nilai),
            // Nomor pengadaan: angka berurut otomatis dari sistem (tetap bila sudah pernah diberikan)
            'nomor_pengadaan' => $p->Nomor_pengadaan ?: self::nomorPengadaanBerikutnya(),
            'nilai' => old('nilai', number_format((float) $nilai, 0, ',', '.')),
            'status' => old('status', $p->Status_kontrak ?? 'Kontrak Terbit'),
            'opsi_status' => ['Kontrak Terbit', 'Menunggu Pengiriman'],
            'tanggal_terbit' => old('tanggal_terbit', $p->Tanggal_terbit_kontrak?->format('Y-m-d') ?? now()->format('Y-m-d')),
            'target_pengiriman' => old('target_pengiriman', $p->Target_pengiriman?->format('Y-m-d') ?? now()->addDays(14)->format('Y-m-d')),
            'tanggal_pengingat' => old('tanggal_pengingat', $p->Tanggal_pengingat?->format('Y-m-d') ?? now()->addDays(12)->format('Y-m-d')),
            // Termin pembayaran: boleh lebih dari satu (baris dinamis)
            'termin' => old('termin', $p->terminPengadaan->isNotEmpty()
                ? $p->terminPengadaan->sortBy('Termin_ke')->map(fn ($t) => [
                    'nominal' => number_format((float) $t->Nominal_termin, 0, ',', '.'),
                    'tanggal' => $pengingatTermin->get($t->Termin_ke)?->Tanggal_pengiriman?->format('Y-m-d') ?? now()->addDays(30 * $t->Termin_ke)->format('Y-m-d'),
                ])->values()->all()
                : [['nominal' => number_format((float) $nilai, 0, ',', '.'), 'tanggal' => now()->addDays(30)->format('Y-m-d')]]),
        ];
    }

    /** Nomor pengadaan berikutnya: angka berurut 4 digit (0001, 0002, ...) */
    public static function nomorPengadaanBerikutnya(): string
    {
        $terakhir = (int) Pengadaan::whereNotNull('Nomor_pengadaan')->get(['Nomor_pengadaan'])
            ->map(fn ($p) => (int) $p->Nomor_pengadaan)->max();

        return str_pad((string) ($terakhir + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Detail pembayaran untuk satu paket */
    public static function detailPembayaran(int $id): ?array
    {
        $p = Pengadaan::with(['pengajuan', 'penugasanPPK.petugas', 'penerimaan', 'pembayaran.dokumen', 'pembayaran.petugasPpbj', 'dokumen'])->find($id);

        if (! $p || self::statusPembayaran($p) === null) {
            return null;
        }

        $status = self::statusPembayaran($p);
        $termin = Alur::terminAktif($p);
        $bayar = $p->pembayaran->firstWhere('Termin_ke', $termin);
        $nominalTermin = (float) ($p->terminPengadaan()->where('Termin_ke', $termin)->value('Nominal_termin') ?? ($p->Nominal_harga_akhir ?? $p->Nominal_anggaran));
        $jumlahTermin = (int) ($p->Jumlah_termin ?: 1);

        $dokumenBayar = ($bayar?->dokumen ?? collect())
            ->whereNotIn('Kategori_dokumen', ['Bukti Transfer'])
            ->sortByDesc('Id_dokumen')
            ->map(fn ($d) => Format::berkas($d))
            ->values()
            ->all();

        $legal = collect($dokumenBayar)->where('kategori', 'Dokumen Legal Vendor')->values()->all();
        $kontrakDok = $p->dokumen->whereIn('Kategori_dokumen', \App\Models\Referensi::semuaNilai('Jenis Dokumen Kontrak'))->map(fn ($d) => Format::berkas($d))->values()->all();

        $revisi = $bayar?->Status_bayar === 'Revisi'
            ? RiwayatApproval::with('approver')->where('Id_pengadaan', $p->Id_pengadaan)
                ->whereIn('Tahapan_approval', ['Pembayaran Wadir 2', 'Pembayaran PPK'])
                ->whereIn('Status_approval', ['Revisi', 'Ditolak'])
                ->orderByDesc('Id_approval')->first()
            : null;

        $total = Format::rupiah($nominalTermin, false);
        $nomorPerintah = $bayar?->Nomor_perintah ?? sprintf('PP/PBJ/%s/%04d-%d', now()->format('Y'), $p->Id_pengadaan, $termin);
        $penerbit = ($bayar?->petugasPpbj?->Nama_lengkap ?? auth()->user()?->Nama_lengkap ?? '-') . ' — PPBJ';
        $keuangan = Alur::penggunaRole('Keuangan')->first()?->Nama_lengkap;
        $perintah = $bayar?->dokumen?->firstWhere('Kategori_dokumen', 'Perintah Pembayaran');

        return self::ringkasan($p) + [
            'id' => $p->Id_pengadaan,
            'status' => $status,
            'termin' => $termin,
            'jumlah_termin' => $jumlahTermin,
            'vendor' => $p->Vendor ?: '-',
            'kontrak_id' => $p->Id_pengadaan,
            'kontrak' => $p->Nomor_kontrak ?: '-',
            'nomor_pengadaan' => $p->kode(),
            'penerimaan' => $p->penerimaan ? Format::tanggal($p->penerimaan->Tanggal_terima) . ' · diterima' : '-',
            'catatan_terima' => $p->penerimaan
                ? ($p->penerimaan->Nama_penerima ?? '-') . ' · ' . Format::tanggal($p->penerimaan->Tanggal_terima, 'd F Y') . '.'
                : '-',
            'catatan_revisi' => $revisi ? str_replace('Pembayaran ', '', $revisi->Tahapan_approval) . ' (' . $revisi->Status_approval . '): ' . $revisi->Catatan : null,
            'catatan_paket' => "Termin {$termin} dari {$jumlahTermin}. Paket diteruskan ke Keuangan hanya setelah PPK DAN Wadir 2 menyetujui.",
            // Pesan Wadir 2 & PPK yang menyertai memo persetujuan pembayaran termin ini
            'pesan_persetujuan' => \App\Models\RiwayatApproval::with('approver')
                ->where('Id_pengadaan', $p->Id_pengadaan)
                ->whereIn('Tahapan_approval', ['Pembayaran Wadir 2', 'Pembayaran PPK'])
                ->where('Versi_pengajuan', $termin)
                ->orderByDesc('Tanggal_approval')
                ->get()
                ->unique('Tahapan_approval')
                ->map(fn ($r) => [
                    'pihak' => str_replace('Pembayaran ', '', $r->Tahapan_approval),
                    'nama' => $r->approver?->Nama_lengkap ?? '-',
                    'status' => $r->Status_approval,
                    'pesan' => $r->Catatan ?: '-',
                    'waktu' => Format::tanggal($r->Tanggal_approval, 'd M Y'),
                ])->values()->all(),
            'dokumen_unggah' => $dokumenBayar,
            'dokumen_paket' => array_merge($dokumenBayar, $kontrakDok),
            'dokumen_legal' => $legal,
            'opsi_jenis_dokumen' => \App\Models\Referensi::opsi('Jenis Dokumen Pembayaran'),
            'penerbit' => $penerbit,
            'tujuan' => 'Keuangan' . ($keuangan ? ' — ' . $keuangan : ''),
            'total' => $total,
            'id_paket' => DataPembayaran::idPaket($p, $termin),
            'nomor_perintah' => $nomorPerintah,
            'perintah' => [
                ['Nomor Perintah', $bayar?->Nomor_perintah ?? $nomorPerintah . ' (draf)'],
                ['ID Paket', DataPembayaran::idPaket($p, $termin)],
                ['Nomor Pengadaan', $p->kode()],
                ['Termin', $termin . ' dari ' . $jumlahTermin],
                ['Penerbit', $penerbit],
                ['Tanggal Terbit', $bayar?->Tanggal_perintah ? Format::waktu($bayar->Tanggal_perintah) : '-'],
                ['Tujuan', 'Keuangan' . ($keuangan ? ' — ' . $keuangan : '')],
                ['Jumlah', $total],
                ['Kontrak', $p->Nomor_kontrak ?: '-'],
                ['Realisasi', $status === 'pembayaran' ? 'Menunggu proses Keuangan' : ($status === 'selesai' ? 'Selesai' : '-')],
            ],
            'berkas_perintah' => $perintah
                ? ['judul' => 'Perintah Pembayaran', 'keterangan' => Format::keteranganBerkas($perintah), 'url' => route('berkas.unduh', $perintah->Id_dokumen)]
                : ['judul' => 'Perintah Pembayaran', 'keterangan' => 'Dibuat otomatis saat perintah diterbitkan', 'url' => '#'],
            'bisa_terbit' => $status === 'diproses',
            'pembayaran_id' => $bayar?->Id_pembayaran,
        ];
    }
}
