<?php

namespace App\Support\Perencanaan;

use Illuminate\Support\Collection;
use App\Models\PengajuanSurat;
use App\Models\Pengadaan;
use App\Models\Mak;
use Illuminate\Support\Facades\DB;
/**
 * Data role Perencanaan dari database.
 *
 * Status permohonan: "diproses" (belum ada pembagian MAK), "tinjauan" (rancangan MAK tersimpan, belum diputuskan),
 * "selesai" (MAK sudah ditetapkan dan diteruskan ke Wadir 2 & PPK untuk memo).
 */
class DataPerencanaan
{
    /** Daftar permohonan untuk tabel Daftar Permohonan di Dashboard Perencanaan (34 data) */
    /**
 * Daftar permohonan untuk Dashboard Perencanaan.
 * Data diambil langsung dari tabel pengajuan_surat.
 */
public static function daftar(): Collection
{
    return PengajuanSurat::with(['pemohon', 'alokasiMak'])
        ->whereIn('Status_surat', self::STATUS_TERKAIT)
        ->orderByDesc('Id_pengajuan')
        ->get()
        ->map(function (PengajuanSurat $pengajuan) {
            $unit = $pengajuan->Asal_surat ?: $pengajuan->pemohon?->Asal_unit ?: '-';

            return [
                'id'       => $pengajuan->Id_pengajuan,
                'no_surat' => $pengajuan->No_surat,
                'tgl_surat' => $pengajuan->Tanggal_surat
                    ? $pengajuan->Tanggal_surat->locale('id')->translatedFormat('d M Y')
                    : '-',
                'unit'     => $unit,
                'judul'    => $pengajuan->Judul_surat,
                'nilai'    => \App\Support\Format::rupiah($pengajuan->Nominal_pengadaan),
                'status'   => self::status($pengajuan),
                'bulan'    => $pengajuan->Tanggal_surat?->format('Y-m'),
            ];
        });
}

    /** Status permohonan yang terlihat oleh Perencanaan */
    public const STATUS_TERKAIT = [
        \App\Support\Alur::DISETUJUI_AWAL,
        \App\Support\Alur::MENUNGGU_MEMO,
        \App\Support\Alur::DIPROSES_PPBJ,
        \App\Support\Alur::SELESAI,
    ];

    /** diproses = belum ada pembagian MAK, tinjauan = rancangan MAK tersimpan, selesai = MAK sudah ditetapkan */
    public static function status(PengajuanSurat $pengajuan): string
    {
        if ($pengajuan->Status_surat !== \App\Support\Alur::DISETUJUI_AWAL) {
            return 'selesai';
        }

        return $pengajuan->alokasiMak->isEmpty() ? 'diproses' : 'tinjauan';
    }

    /** Opsi "Jenis Anggaran" pada Form Alokasi Anggaran (MAK) */
    public static function jenisAnggaran(): array
{
    return Mak::query()
        ->whereNotNull('Jenis_anggaran')
        ->where('Jenis_anggaran', '<>', '')
        ->distinct()
        ->orderBy('Jenis_anggaran')
        ->pluck('Jenis_anggaran')
        ->values()
        ->all();
}

    /** Satu permohonan lengkap untuk halaman Detail Permohonan; null jika tidak ditemukan */
    
/**
 * Satu permohonan lengkap untuk halaman Detail Permohonan;
 * null jika tidak ditemukan.
 */

/** Detail satu permohonan untuk Perencanaan: data surat, lampiran, persetujuan, dan MAK yang sudah dipilih. */
public static function cari(int $id): ?array
{
    $pengajuan = PengajuanSurat::with([
        'pemohon',
        'dokumen',
        'alokasiMak',
    ])
        ->whereIn('Status_surat', self::STATUS_TERKAIT)
        ->find($id);

    if ($pengajuan === null) {
        return null;
    }

    // Identitas pemohon
    $namaPengaju = $pengajuan->pemohon?->Nama_lengkap ?: '-';
    $nipPengaju = $pengajuan->pemohon?->NIP ?: '-';
    $asalUnit = $pengajuan->pemohon?->Asal_unit
        ?: $pengajuan->Asal_surat
        ?: '-';

    // Inisial pemohon
    $inisial = collect(
        preg_split('/\s+/', trim($namaPengaju))
    )
        ->filter()
        ->map(fn ($kata) => strtoupper(substr($kata, 0, 1)))
        ->take(2)
        ->implode('');

    // Total estimasi anggaran pengajuan
    $totalAnggaran = \App\Support\Format::rupiah($pengajuan->Nominal_pengadaan) . ',00';

    // Lampiran dokumen
    $lampiran = $pengajuan->dokumen->map(function ($dokumen) {
        $disk = \Illuminate\Support\Facades\Storage::disk('public');

        $tersedia = $disk->exists($dokumen->File_path);
        $ukuran = '-';

        if ($tersedia) {
            $bytes = $disk->size($dokumen->File_path);

            $ukuran = $bytes >= 1048576
                ? number_format($bytes / 1048576, 1) . ' MB'
                : number_format($bytes / 1024, 0) . ' KB';
        }

        return [
            'id' => $dokumen->Id_dokumen,
            'nama' => basename($dokumen->File_path),
            'kategori' => $dokumen->Kategori_dokumen,
            'ukuran' => $ukuran,
            'path' => $dokumen->File_path,
            'url' => route('berkas.unduh', $dokumen->Id_dokumen),
        ];
    })->values()->toArray();

    $lampiran = array_values(array_filter($lampiran, fn ($b) => in_array($b['kategori'], ['RAB', 'KAK', 'Spesifikasi'], true)));

    // Status permohonan
    $status = self::status($pengajuan);

    // Ambil semua alokasi MAK yang sudah disimpan.
    // Data berasal dari alokasi_mak, bukan dari tabel pengadaan.
    $alokasi = DB::table('alokasi_mak')
        ->leftJoin(
            'mak',
            'alokasi_mak.Id_MAK',
            '=',
            'mak.Id_MAK'
        )
        ->where('alokasi_mak.Id_pengajuan', $pengajuan->Id_pengajuan)
        ->orderBy('alokasi_mak.Urutan_alokasi')
        ->get([
            'alokasi_mak.Urutan_alokasi',
            'alokasi_mak.Id_MAK',
            'alokasi_mak.Nominal_alokasi',
            'mak.Jenis_anggaran',
            'mak.Kode_MAK',
            'mak.Nama_MAK',
        ])
        ->map(function ($item) {
            return [
                'urutan' => $item->Urutan_alokasi,
                'mak_id' => $item->Id_MAK,
                'jenis_anggaran' => $item->Jenis_anggaran ?: '-',
                'mata_anggaran' => $item->Kode_MAK
                    ? $item->Kode_MAK . ' - ' . ($item->Nama_MAK ?: '-')
                    : 'Belum dipilih',
                'jumlah_alokasi' => number_format(
                    (float) $item->Nominal_alokasi,
                    0,
                    ',',
                    '.'
                ),
                'nominal' => (float) $item->Nominal_alokasi,
            ];
        })
        ->values()
        ->toArray();

    // Hitung total seluruh alokasi
    $totalAlokasi = array_sum(
        array_column($alokasi, 'nominal')
    );

    // Data anggaran tunggal tetap disediakan untuk kompatibilitas
    // dengan tampilan lama yang belum menggunakan perulangan.
    $anggaranPertama = $alokasi[0] ?? null;

    $anggaran = [
        'jenis_anggaran' => $anggaranPertama['jenis_anggaran'] ?? '-',
        'mata_anggaran' => $anggaranPertama['mata_anggaran'] ?? '-',
        'jumlah_alokasi' => $anggaranPertama['jumlah_alokasi'] ?? '-',
    ];

    return [
        'id' => $pengajuan->Id_pengajuan,
        'status' => $status,

        'nomor_surat' => $pengajuan->No_surat ?: '-',
        'unit_pengaju' => $asalUnit,
        'judul' => $pengajuan->Judul_surat ?: '-',
        'tujuan' => $pengajuan->Tujuan_pengadaan ?: '-',
        'total_anggaran' => $totalAnggaran,

        'lampiran' => $lampiran,

        'pengaju' => [
            'nama' => $namaPengaju,
            'nip' => $nipPengaju,
            'inisial' => $inisial ?: '-',
        ],

        // Semua baris alokasi MAK
        'alokasi' => $alokasi,

        // Total nominal seluruh alokasi
        'total_alokasi' => number_format(
            $totalAlokasi,
            0,
            ',',
            '.'
        ),

        // Data kompatibilitas tampilan lama
        'anggaran' => $anggaran,

        'memo' => $pengajuan->dokumen
            ->whereIn('Kategori_dokumen', ['Memo Wadir 2', 'Memo PPK'])
            ->map(fn ($d) => \App\Support\Format::berkas($d))
            ->values()
            ->all(),

        // Kartu info keputusan persetujuan awal Wadir 2 & PPK (Perencanaan bukan pihak penyetuju)
        'persetujuan' => [
            'wadir2' => \App\Support\Alur::kartu('Persetujuan Wadir 2', 'Pemeriksaan dan persetujuan awal', \App\Support\Alur::approvalPengajuan($pengajuan, 'Wadir 2'), 'Wadir 2'),
            'ppk' => \App\Support\Alur::kartu('Persetujuan PPK', 'Pemeriksaan dan persetujuan awal', \App\Support\Alur::approvalPengajuan($pengajuan, 'PPK'), 'PPK'),
        ],

        // Kelengkapan pembagian MAK untuk tombol Tetapkan MAK
        // Lengkap = minimal satu MAK dan setiap baris sudah memilih MAK (tanpa pembagian nominal)
        'alokasi_lengkap' => count($alokasi) > 0
            && collect($alokasi)->every(fn ($a) => $a['mak_id'] !== null),
    ];
}



    /** Opsi Mata Anggaran Kegiatan untuk halaman Split MAK; 'kategori' dipakai pada label dokumen turunan di diagram */
   
/**
 * Opsi Mata Anggaran Kegiatan berdasarkan master MAK.
 */
public static function opsiMak(): array
{
    return Mak::query()
        ->whereNotNull('Kode_MAK')
        ->whereNotNull('Nama_MAK')
        ->orderBy('Kode_MAK')
        ->get([
            'Id_MAK',
            'Kode_MAK',
            'Nama_MAK',
            'Jenis_anggaran',
        ])
        ->map(function (Mak $mak) {
            return [
                'id' => $mak->Id_MAK,
                'kode' => $mak->Kode_MAK,
                'label' => $mak->Kode_MAK . ' - ' . $mak->Nama_MAK,
                'kategori' => $mak->Jenis_anggaran ?: '-',
            ];
        })
        ->values()
        ->all();
}

    /** Data halaman Split MAK untuk satu permohonan; null jika tidak ditemukan */
    
/** Data halaman Split MAK; hanya untuk permohonan yang sudah disetujui Wadir 2 dan PPK. */
public static function split(int $id): ?array
{
    $pengajuan = PengajuanSurat::query()
        ->where('Status_surat', \App\Support\Alur::DISETUJUI_AWAL)
        ->find($id);

    if ($pengajuan === null) {
        return null;
    }

    $total = $pengajuan->nominalAngka();

    $status = match ($pengajuan->Status_surat) {
        'Ditolak' => 'ditolak',
        'Selesai' => 'selesai',
        default => 'diproses',
    };

    // Ambil rancangan alokasi yang sudah tersimpan.
    $baris = DB::table('alokasi_mak')
        ->leftJoin(
            'mak',
            'alokasi_mak.Id_MAK',
            '=',
            'mak.Id_MAK'
        )
        ->where('alokasi_mak.Id_pengajuan', $id)
        ->orderBy('alokasi_mak.Urutan_alokasi')
        ->get([
            'alokasi_mak.Id_MAK',
            'alokasi_mak.Nominal_alokasi',
            'mak.Kode_MAK',
        ])
        ->map(function ($alokasi) {
            return [
                'mak_id' => $alokasi->Id_MAK,
                'kode' => $alokasi->Kode_MAK ?? '',
                'nominal' => (int) $alokasi->Nominal_alokasi,
            ];
        })
        ->values()
        ->all();

    return [
        'id' => $pengajuan->Id_pengajuan,
        'status' => $status,
        'kode_induk' => $pengajuan->No_surat,
        'total' => $total,
        'opsi_mak' => self::opsiMak(),
        'baris' => $baris,
    ];
}
}
