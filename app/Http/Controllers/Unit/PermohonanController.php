<?php

namespace App\Http\Controllers\Unit;

use App\Models\PengajuanSurat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Http\Request;

class PermohonanController extends Controller
{
    /** Jumlah baris per halaman pada Daftar Permohonan */
    private const PER_HALAMAN = 8;

    /** Kunci filter status yang diizinkan pada query string ?status= */
    private const FILTER_STATUS = ['semua', 'draft', 'menunggu', 'diproses', 'selesai'];

    /**
     * Daftar Permohonan Saya.
     * Mendukung filter tab (?status=), pencarian (?q=), dan paginasi (?page=) di sisi server,
     * sehingga URL dapat dibagikan dan nanti mudah dialihkan ke query Eloquent.
     */
    
public function index(Request $request)
{
    $status = in_array($request->query('status'), self::FILTER_STATUS, true)
        ? $request->query('status')
        : 'semua';

    $kataKunci = trim((string) $request->query('q', ''));

    $idUser = auth()->user()->Id_user;

    // Pemetaan status tampilan ke status database.
    $pemetaanStatus = [
        'draft' => [Alur::DRAFT],
        'menunggu' => [Alur::MENUNGGU, Alur::REVISI],
        'diproses' => [Alur::DISETUJUI_AWAL, Alur::MENUNGGU_MEMO, Alur::DIPROSES_PPBJ],
        'selesai' => [Alur::SELESAI],
    ];

    // Query dasar hanya untuk permohonan milik pengguna login.
    $queryDasar = PengajuanSurat::query()
        ->where('Id_user_pemohon', $idUser);

    // Menghitung jumlah data setiap tab.
    $jumlahTab = [
        'semua' => (clone $queryDasar)->count(),
        'draft' => (clone $queryDasar)->whereIn('Status_surat', $pemetaanStatus['draft'])->count(),
        'menunggu' => (clone $queryDasar)->whereIn('Status_surat', $pemetaanStatus['menunggu'])->count(),
        'diproses' => (clone $queryDasar)->whereIn('Status_surat', $pemetaanStatus['diproses'])->count(),
        'selesai' => (clone $queryDasar)->whereIn('Status_surat', $pemetaanStatus['selesai'])->count(),
    ];

    $query = clone $queryDasar;

    // Filter status.
    if ($status !== 'semua') {
        if (isset($pemetaanStatus[$status])) {
            $query->whereIn('Status_surat', $pemetaanStatus[$status]);
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    // Pencarian nomor surat dan judul pengadaan.
    if ($kataKunci !== '') {
        $query->where(function ($subQuery) use ($kataKunci) {
            $subQuery
                ->where('No_surat', 'ILIKE', "%{$kataKunci}%")
                ->orWhere('Judul_surat', 'ILIKE', "%{$kataKunci}%");
        });
    }

    // Mengambil data terbaru dengan paginasi.
    $permohonan = $query
        ->orderByDesc('Id_pengajuan')
        ->paginate(self::PER_HALAMAN)
        ->withQueryString();

    return view('unit.permohonan.index', [
        'permohonan' => $permohonan,
        'jumlahTab' => $jumlahTab,
        'statusAktif' => $status,
        'kataKunci' => $kataKunci,
    ]);
}


    /** Formulir Buat Permohonan */
    public function create()
    {
        return view('unit.permohonan.create');
    }

    /** Formulir Revisi Pengajuan: formulir terisi data lama + kotak Permintaan Perbaikan */
   
public function revisi(int $id)
{
    // Pemilik dapat mengedit Draft, Revisi, atau Ditolak.
    $pengajuan = PengajuanSurat::with('dokumen')
    ->where('Id_user_pemohon', auth()->user()->Id_user)
    ->whereIn('Status_surat', ['Draft', 'Revisi', 'Ditolak'])
    ->findOrFail($id);

    // Ambil dokumen lama berdasarkan kategori.
    $dokumenLama = $pengajuan->dokumen
        ->keyBy('Kategori_dokumen');

    // Ambil catatan revisi atau penolakan dari approval versi saat ini.
$approvalTerakhir = DB::table('riwayat_approval')
    ->leftJoin(
        'users',
        'riwayat_approval.Id_user_approver',
        '=',
        'users.Id_user'
    )
    ->where('riwayat_approval.Id_pengajuan', $id)
    ->where(
        'riwayat_approval.Versi_pengajuan',
        $pengajuan->Versi_pengajuan
    )
    ->whereIn('riwayat_approval.Tahapan_approval', ['Wadir 2', 'PPK'])
    ->whereIn('riwayat_approval.Status_approval', ['Revisi', 'Ditolak'])
    ->select(
        'riwayat_approval.*',
        'users.Nama_lengkap'
    )
    ->orderByDesc('riwayat_approval.Id_approval')
    ->first();

    $permohonan = [
        'id' => $pengajuan->Id_pengajuan,
        'no_surat' => $pengajuan->No_surat,
        'judul' => $pengajuan->Judul_surat,
        'nilai_anggaran' => $pengajuan->Nominal_pengadaan,
        'deskripsi' => $pengajuan->Tujuan_pengadaan,
        'asal_unit' => $pengajuan->Asal_surat,

        'dokumen' => [
            'rab' => $dokumenLama->get('RAB'),
            'kak' => $dokumenLama->get('KAK'),
            'spesifikasi' => $dokumenLama->get('Spesifikasi'),
        ],

        // Draft belum memiliki catatan permintaan revisi dari peninjau.
        'permintaan_perbaikan' => [
        'diminta_oleh' => $approvalTerakhir->Nama_lengkap ?? '-',
        'peninjau' => $approvalTerakhir->Tahapan_approval ?? '-',
        'waktu' => $approvalTerakhir && $approvalTerakhir->Tanggal_approval
        ? \Carbon\Carbon::parse($approvalTerakhir->Tanggal_approval)
            ->format('d/m/Y H:i')
        : '-',
        'penanggung_jawab' => 'Unit Pemohon',
        'catatan' => $approvalTerakhir->Catatan
        ?? 'Pengajuan ini masih berstatus Draft dan dapat dilengkapi sebelum dikirim.',
],

    ];

    return view('unit.permohonan.revisi', [
        'permohonan' => $permohonan,
    ]);
}


    /** Detail Permohonan berdasarkan id */
    
public function show(int $id)
{
    // 1. Ambil pengajuan milik pengguna yang sedang login.
    $pengajuan = PengajuanSurat::with('dokumen')
        ->where('Id_user_pemohon', auth()->user()->Id_user)
        ->findOrFail($id);

    // 2. Ambil riwayat persetujuan berdasarkan pengajuan.
    $riwayatApproval = DB::table('riwayat_approval')
        ->leftJoin(
            'users',
            'riwayat_approval.Id_user_approver',
            '=',
            'users.Id_user'
        )
        ->where('riwayat_approval.Id_pengajuan', $id)
        ->select(
            'riwayat_approval.*',
            'users.Nama_lengkap'
        )
        ->orderBy('riwayat_approval.Tanggal_approval')
        ->orderBy('riwayat_approval.Id_approval')
        ->get();

    // 3. Pemetaan status database ke status komponen frontend.
    $ubahStatus = function ($status) {
        $status = mb_strtolower(trim((string) $status));

        if (str_contains($status, 'belum disetujui')) {
            return 'menunggu';
        }

        if (
            str_contains($status, 'tidak disetujui') ||
            str_contains($status, 'tolak') ||
            str_contains($status, 'reject')
        ) {
            return 'ditolak';
        }

        if (
            str_contains($status, 'revisi') ||
            str_contains($status, 'perbaikan')
        ) {
            return 'revisi';
        }

        if (
            str_contains($status, 'setuju') ||
            str_contains($status, 'approved') ||
            str_contains($status, 'accept')
        ) {
            return 'disetujui';
        }

        return 'menunggu';
    };

    // 4. Cari approval terakhir berdasarkan nama tahapan.
    $versiAktif = (int) ($pengajuan->Versi_pengajuan ?? 1);

    $approvalTerakhir = function ($kataKunci) use (
    $riwayatApproval,
    $versiAktif
    ) {
        return $riwayatApproval
        ->filter(function ($item) use ($kataKunci, $versiAktif) {
            return (int) $item->Versi_pengajuan === $versiAktif
                && str_contains(
                    mb_strtolower((string) $item->Tahapan_approval),
                    $kataKunci
                );
        })
         ->last();
};

    $approvalWadir = $approvalTerakhir('wadir');
    $approvalPpk = $approvalTerakhir('ppk');
    $approvalPerencanaan = $approvalTerakhir('perencanaan');

    // 5. Format nominal pengadaan.
    $nominal = preg_replace(
        '/\D+/',
        '',
        (string) $pengajuan->Nominal_pengadaan
    );

    $nominalFormat = $nominal !== ''
        ? 'Rp ' . number_format((int) $nominal, 0, ',', '.')
        : '-';

    // 6. Format tanggal pengajuan.
    $tanggalPengajuan = $pengajuan->Tanggal_surat
        ? $pengajuan->Tanggal_surat->format('d/m/Y')
        : '-';

    // 7. Ambil informasi dokumen lampiran.
    $lampiran = $pengajuan->dokumen->map(function ($dokumen) {
        $disk = Storage::disk('public');

        $ukuran = $disk->exists($dokumen->File_path)
            ? $disk->size($dokumen->File_path)
            : 0;

        return [
            'url' => route('berkas.unduh', $dokumen->Id_dokumen),
            'nama' => basename($dokumen->File_path),
            'ukuran' => $ukuran > 0
                ? number_format($ukuran / 1024, 1, ',', '.') . ' KB'
                : 'Ukuran tidak tersedia',
        ];
    })->values()->all();

    // 8. Data kartu persetujuan Wadir 2.
    $dataWadir = [
        'judul' => 'Persetujuan Wadir 2',
        'subjudul' => 'Pemeriksaan dan persetujuan awal',
        'status' => $approvalWadir
            ? $ubahStatus($approvalWadir->Status_approval)
            : 'menunggu',
        'penanggung_jawab' => $approvalWadir->Nama_lengkap
            ?? 'Wadir 2',
        'waktu' => $approvalWadir && $approvalWadir->Tanggal_approval
            ? \Carbon\Carbon::parse($approvalWadir->Tanggal_approval)
                ->format('d/m/Y H:i')
            : '-',
    ];

    // Data kartu persetujuan PPK.
$dataPpk = [
    'judul' => 'Persetujuan PPK',
    'subjudul' => 'Pemeriksaan dan persetujuan awal',
    'status' => $approvalPpk
        ? $ubahStatus($approvalPpk->Status_approval)
        : 'menunggu',
    'penanggung_jawab' => $approvalPpk->Nama_lengkap
        ?? 'PPK',
    'waktu' => $approvalPpk && $approvalPpk->Tanggal_approval
        ? \Carbon\Carbon::parse($approvalPpk->Tanggal_approval)
            ->format('d/m/Y H:i')
        : '-',
];

    // 9. Data kartu persetujuan Perencanaan.
    $dataPerencanaan = [
        'judul' => 'Pemeriksaan Perencanaan',
        'subjudul' => 'Pemeriksaan anggaran dan penentuan MAK',
        'status' => $approvalPerencanaan
            ? $ubahStatus($approvalPerencanaan->Status_approval)
            : 'menunggu',
        'penanggung_jawab' => $approvalPerencanaan->Nama_lengkap
            ?? 'Tim Perencanaan',
        'waktu' => $approvalPerencanaan && $approvalPerencanaan->Tanggal_approval
            ? \Carbon\Carbon::parse($approvalPerencanaan->Tanggal_approval)
                ->format('d/m/Y H:i')
            : '-',
    ];

    // 10. Data tabel riwayat aktivitas.
    $riwayat = $riwayatApproval->map(function ($item) {
        return [
            'waktu' => $item->Tanggal_approval
                ? \Carbon\Carbon::parse($item->Tanggal_approval)
                    ->format('d/m/Y H:i')
                : '-',

            'user' => $item->Nama_lengkap ?? '-',
            'role' => $item->Tahapan_approval ?? '-',
            'aktivitas' => 'Proses persetujuan',
            'sebelumnya' => '-',
            'baru' => $item->Status_approval ?? '-',
            'catatan' => $item->Catatan ?? '-',
        ];
    })->values()->all();

    // 11. Susun data sesuai kebutuhan show.blade.php.
    $permohonan = [
        'id' => $pengajuan->Id_pengajuan,
        'status' => $pengajuan->Status_surat,
        'no_surat' => $pengajuan->No_surat,
        'judul' => $pengajuan->Judul_surat,
        'nilai_anggaran' => $nominalFormat,
        'unit' => $pengajuan->Asal_surat,
        'deskripsi' => $pengajuan->Tujuan_pengadaan,
        'tgl_kirim_lengkap' => $tanggalPengajuan,
        'lampiran' => $lampiran,

        'persetujuan' => [
            'wadir2' => $dataWadir,
            'ppk' => $dataPpk,
            'perencanaan' => $dataPerencanaan,
        ],

        'riwayat' => $riwayat,
    ];

    // 12. Tentukan status timeline.
    // 12. Tentukan status timeline.
$statusSurat = $pengajuan->Status_surat;

$wadirState = $approvalWadir
    ? $ubahStatus($approvalWadir->Status_approval)
    : (
        $statusSurat === 'Menunggu Persetujuan Awal'
            ? 'aktif'
            : 'menunggu'
    );

$ppkState = $approvalPpk
    ? $ubahStatus($approvalPpk->Status_approval)
    : (
        $statusSurat === 'Menunggu Persetujuan Awal'
            ? 'aktif'
            : 'menunggu'
    );

// Perencanaan baru aktif setelah Wadir 2 dan PPK menyetujui.
$persetujuanAwalLengkap = (
    $wadirState === 'disetujui'
    && $ppkState === 'disetujui'
);

$perencanaanState = $approvalPerencanaan
    ? $ubahStatus($approvalPerencanaan->Status_approval)
    : (
        $persetujuanAwalLengkap
            ? 'aktif'
            : 'menunggu'
    );

    // 13. Susun timeline 10 tahap dari status pengajuan dan paket pengadaan.
    $alur = collect(Alur::alur($pengajuan->load('pengadaan')))->map(fn (array $tahap) => [
        'state' => $tahap['state'],
        'nomor' => sprintf('%02d.', $tahap['nomor']),
        'judul' => $tahap['judul'],
        'peran' => $tahap['peran'],
        'bullet' => true,
        'keterangan' => $tahap['teks'],
    ])->all();

    return view('unit.permohonan.show', [
        'permohonan' => $permohonan,
        'alur' => $alur,
    ]);
}



/**
 * Menyimpan draf atau mengirim pengajuan permohonan.
 */
public function store(Request $request)
{
    $request->validate([
        'aksi' => ['required', Rule::in(['draf', 'kirim'])],

        'nomor_surat' => [
            'required',
            'string',
            'max:255',
            'unique:pengajuan_surat,No_surat',
        ],

        'judul_pengadaan' => ['required', 'string', 'max:255'],
        'asal_unit' => ['required', 'string', 'max:255'],
        'alasan_kebutuhan' => ['required', 'string', 'max:255'],
        'nilai_anggaran' => ['nullable', 'string', 'max:255'],

        'rab' => [
            Rule::requiredIf($request->aksi === 'kirim'),
            'nullable',
            'file',
            'mimes:pdf,xlsx,zip',
            'max:10240',
        ],

        'kak' => [
            Rule::requiredIf($request->aksi === 'kirim'),
            'nullable',
            'file',
            'mimes:pdf,xlsx,zip',
            'max:10240',
        ],

        'spesifikasi' => [
            Rule::requiredIf($request->aksi === 'kirim'),
            'nullable',
            'file',
            'mimes:pdf,xlsx,zip',
            'max:10240',
        ],
    ], [
        'rab.required' => 'Dokumen RAB wajib diunggah sebelum pengajuan dikirim.',
        'kak.required' => 'Dokumen KAK wajib diunggah sebelum pengajuan dikirim.',
        'spesifikasi.required' => 'Dokumen Spesifikasi wajib diunggah sebelum pengajuan dikirim.',
        'nomor_surat.unique' => 'Nomor surat tersebut sudah pernah digunakan.',
    ]);

    $fileTersimpan = [];

    try {
        $idPengajuanBaru = null;

        DB::transaction(function () use ($request, &$fileTersimpan, &$idPengajuanBaru) {

            // Menentukan status berdasarkan tombol yang ditekan.
            $status = $request->aksi === 'draf'
                ? 'Draft'
                : 'Menunggu Persetujuan Awal';

            // Membuat data pengajuan.
            $pengajuan = PengajuanSurat::create([
                'Id_user_pemohon' => auth()->user()->Id_user,
                'Tujuan_pengadaan' => $request->alasan_kebutuhan,
                'Status_surat' => $status,
                'Asal_surat' => $request->asal_unit,
                'Tanggal_surat' => now()->toDateString(),
                'Judul_surat' => $request->judul_pengadaan,
                'No_surat' => $request->nomor_surat,
                'Nominal_pengadaan' => $this->nominal($request->nilai_anggaran),
            ]);

            $idPengajuanBaru = $pengajuan->Id_pengajuan;

            // Menyimpan setiap dokumen yang diunggah.
            $kategoriDokumen = [
                'rab' => 'RAB',
                'kak' => 'KAK',
                'spesifikasi' => 'Spesifikasi',
            ];

            foreach ($kategoriDokumen as $field => $kategori) {
                if ($request->hasFile($field)) {
                    $file = $request->file($field);

                    $path = \App\Support\Unggah::simpan($file, 'dokumen-pengajuan');

                    $fileTersimpan[] = $path;

                    $pengajuan->dokumen()->create([
                        'Id_pengadaan' => null,
                        'Tanggal_dokumen' => now()->toDateString(),
                        'File_path' => $path,
                        'Kategori_dokumen' => $kategori,
                    ]);
                }
            }
        });
    } catch (\Throwable $e) {
        // Membersihkan file jika transaksi database gagal.
        if (!empty($fileTersimpan)) {
            Storage::disk('public')->delete($fileTersimpan);
        }

        throw $e;
    }

    $pengajuanBaru = PengajuanSurat::find($idPengajuanBaru);

    if ($request->aksi === 'draf') {
        Alur::log('Pengajuan', 'Simpan Draf', "Draf permohonan {$pengajuanBaru->No_surat} disimpan.", $pengajuanBaru->Id_pengajuan);

        return redirect()
            ->route('unit.permohonan.index')
            ->with('success', 'Draf permohonan berhasil disimpan.');
    }

    $this->kabariPenyetuju($pengajuanBaru);

    return redirect()
        ->route('unit.permohonan.show', $pengajuanBaru->Id_pengajuan)
        ->with('success', 'Permohonan berhasil dikirim dan menunggu persetujuan awal.');
}

    


public function update(Request $request, int $id)
{
    // Ambil pengajuan milik pengguna yang login.
$pengajuan = PengajuanSurat::with('dokumen')
    ->where('Id_user_pemohon', auth()->user()->Id_user)
    ->whereIn('Status_surat', ['Draft', 'Revisi', 'Ditolak'])
    ->findOrFail($id);

    $statusSebelumnya = $pengajuan->Status_surat;

    $request->validate([
        'aksi' => ['required', Rule::in(['draf', 'kirim'])],

        'nomor_surat' => [
            'required',
            'string',
            'max:255',
            Rule::unique('pengajuan_surat', 'No_surat')
                ->ignore($pengajuan->Id_pengajuan, 'Id_pengajuan'),
        ],

        'judul_pengadaan' => ['required', 'string', 'max:255'],
        'asal_unit' => ['required', 'string', 'max:255'],
        'alasan_kebutuhan' => ['required', 'string', 'max:255'],
        'nilai_anggaran' => ['nullable', 'string', 'max:255'],

        'rab' => ['nullable', 'file', 'mimes:pdf,xlsx,zip', 'max:10240'],
        'kak' => ['nullable', 'file', 'mimes:pdf,xlsx,zip', 'max:10240'],
        'spesifikasi' => ['nullable', 'file', 'mimes:pdf,xlsx,zip', 'max:10240'],
    ]);

    $kategoriDokumen = [
        'rab' => 'RAB',
        'kak' => 'KAK',
        'spesifikasi' => 'Spesifikasi',
    ];

    // Periksa dokumen yang sudah tersimpan.
    $dokumenLama = $pengajuan->dokumen->keyBy('Kategori_dokumen');

    // Jika akan dikirim, setiap kategori wajib memiliki dokumen.
    if ($request->aksi === 'kirim') {
        $pesanError = [];

        foreach ($kategoriDokumen as $field => $kategori) {
            $sudahAda = $dokumenLama->has($kategori);
            $adaUploadBaru = $request->hasFile($field);

            if (!$sudahAda && !$adaUploadBaru) {
                $pesanError[$field] = "Dokumen {$kategori} wajib diunggah sebelum permohonan dikirim.";
            }
        }

        if (!empty($pesanError)) {
            return back()
                ->withErrors($pesanError)
                ->withInput();
        }
    }

    $fileTersimpan = [];
    $fileLamaUntukDihapus = [];

    try {
        DB::transaction(function () use (
            $request,
            $pengajuan,
            $statusSebelumnya,
            $kategoriDokumen,
            $dokumenLama,
            &$fileTersimpan,
            &$fileLamaUntukDihapus
        ) {
            // Perbarui informasi pengajuan yang sudah ada.
           // Versi hanya bertambah ketika pengajuan Revisi/Ditolak dikirim ulang.
$versiPengajuan = (int) ($pengajuan->Versi_pengajuan ?? 1);

if (
    $request->aksi === 'kirim' &&
    in_array($statusSebelumnya, ['Revisi', 'Ditolak'], true)
) {
    $versiPengajuan++;
}

// Jika disimpan sebagai draf, pertahankan status Revisi/Ditolak.
// Dengan begitu, pengajuan tetap bisa dilanjutkan.
$statusBaru = $request->aksi === 'kirim'
    ? 'Menunggu Persetujuan Awal'
    : (
        in_array($statusSebelumnya, ['Revisi', 'Ditolak'], true)
            ? $statusSebelumnya
            : 'Draft'
    );

// Perbarui informasi pengajuan.
$pengajuan->update([
    'Tujuan_pengadaan' => $request->alasan_kebutuhan,
    'Asal_surat' => $request->asal_unit,
    'Judul_surat' => $request->judul_pengadaan,
    'No_surat' => $request->nomor_surat,
    'Nominal_pengadaan' => $this->nominal($request->nilai_anggaran),
    'Status_surat' => $statusBaru,
]);
$pengajuan->Versi_pengajuan = $versiPengajuan;
$pengajuan->save();

            // Ganti dokumen hanya jika pengguna mengunggah file baru.
            foreach ($kategoriDokumen as $field => $kategori) {
                if (!$request->hasFile($field)) {
                    continue;
                }

                $file = $request->file($field);

                $path = \App\Support\Unggah::simpan($file, 'dokumen-pengajuan');

                $fileTersimpan[] = $path;

                $dokumenSebelumnya = $dokumenLama->get($kategori);

                if ($dokumenSebelumnya) {
                    $fileLamaUntukDihapus[] = $dokumenSebelumnya->File_path;

                    $dokumenSebelumnya->update([
                        'File_path' => $path,
                        'Tanggal_dokumen' => now()->toDateString(),
                    ]);
                } else {
                    $pengajuan->dokumen()->create([
                        'Id_pengadaan' => null,
                        'Tanggal_dokumen' => now()->toDateString(),
                        'File_path' => $path,
                        'Kategori_dokumen' => $kategori,
                    ]);
                }
            }
        });
    } catch (\Throwable $e) {
        // Hapus file baru jika transaksi database gagal.
        if (!empty($fileTersimpan)) {
            Storage::disk('public')->delete($fileTersimpan);
        }

        throw $e;
    }

    // File lama dihapus setelah transaksi berhasil.
    if (!empty($fileLamaUntukDihapus)) {
        Storage::disk('public')->delete($fileLamaUntukDihapus);
    }

    if ($request->aksi === 'kirim') {
        $this->kabariPenyetuju($pengajuan->fresh());
    } else {
        Alur::log('Pengajuan', 'Simpan Draf', "Draf permohonan {$pengajuan->No_surat} diperbarui.", $pengajuan->Id_pengajuan);
    }

    return redirect()
        ->route('unit.permohonan.index')
        ->with(
            'success',
            $request->aksi === 'draf'
                ? 'Draf permohonan berhasil diperbarui.'
                : 'Permohonan berhasil dikirim dan menunggu persetujuan awal.'
        );
}

    /** Nominal hanya angka (format rupiah dibersihkan); null bila kosong */
    private function nominal(?string $nilai): ?string
    {
        $angka = Format::angka($nilai);

        return $angka > 0 ? (string) $angka : null;
    }

    /** Catat log dan kabari Wadir 2 serta PPK bahwa ada permohonan menunggu persetujuan awal */
    private function kabariPenyetuju(PengajuanSurat $pengajuan): void
    {
        Alur::log('Pengajuan', 'Kirim Permohonan', "Permohonan {$pengajuan->No_surat} dikirim untuk persetujuan awal (versi {$pengajuan->Versi_pengajuan}).", $pengajuan->Id_pengajuan);

        foreach (['Wadir 2' => 'wadir2', 'PPK' => 'ppk'] as $role => $prefix) {
            Alur::notifikasiRole($role, 'Permohonan Baru Menunggu Persetujuan', "Permohonan {$pengajuan->No_surat} - {$pengajuan->Judul_surat} dari {$pengajuan->Asal_surat} menunggu keputusan Anda.", [
                'pengajuan' => $pengajuan->Id_pengajuan,
                'tautan' => route($prefix . '.permohonan.show', $pengajuan->Id_pengajuan),
            ]);
        }
    }
}
