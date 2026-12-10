<?php

namespace App\Http\Controllers\Wadir2;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    protected string $prefixRute = 'wadir2';

    private const FILTER_STATUS = [
        'menunggu',
        'diproses',
        'selesai',
        'revisi',
        'ditolak',
    ];

    private const PER_HALAMAN = 6;

    /**
     * Mengubah status database menjadi status untuk tampilan dashboard.
     */
    private function mapStatus(?string $status): ?string
    {
        $status = strtolower(trim((string) $status));

        if ($status === 'draft' || $status === '') {
            return null;
        }

        if (str_contains($status, 'batal')) {
            return 'ditolak';
        }

        if (str_contains($status, 'menunggu')) {
            return 'menunggu';
        }

        if (str_contains($status, 'revisi')) {
            return 'revisi';
        }

        if (str_contains($status, 'tolak')) {
            return 'ditolak';
        }

        if (str_contains($status, 'selesai')) {
            return 'selesai';
        }

        if (
            str_contains($status, 'proses') ||
            str_contains($status, 'setuju')
        ) {
            return 'diproses';
        }

        return 'diproses';
    }

    /**
     * Dashboard utama Wadir 2 menggunakan data PostgreSQL.
     */
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $dipilih = \App\Support\FilterStatus::dipilih($request, self::FILTER_STATUS);
        $status = implode(',', $dipilih);

        // Mengambil status pengajuan untuk menghitung ringkasan.
        $semuaStatus = DB::table('pengajuan_surat')
            ->pluck('Status_surat');

        $jumlahMenunggu = 0;
        $jumlahSelesai = 0;
        $jumlahRevisi = 0;
        $jumlahDitolak = 0;

        foreach ($semuaStatus as $statusDatabase) {
            $statusDashboard = $this->mapStatus($statusDatabase);

            if ($statusDashboard === 'menunggu') {
                $jumlahMenunggu++;
            } elseif ($statusDashboard === 'selesai') {
                $jumlahSelesai++;
            } elseif ($statusDashboard === 'revisi') {
                $jumlahRevisi++;
            } elseif ($statusDashboard === 'ditolak') {
                $jumlahDitolak++;
            }
        }

        // Query pengajuan yang sudah dikirim, bukan Draft.
        $query = DB::table('pengajuan_surat as p')
            ->leftJoin('users as u', 'u.Id_user', '=', 'p.Id_user_pemohon')
            ->whereRaw('LOWER(p."Status_surat") <> ?', ['draft'])
            ->select([
                'p.Id_pengajuan',
                'p.No_surat',
                'p.Tanggal_surat',
                'p.Asal_surat',
                'p.Judul_surat',
                'p.Status_surat',
                'u.Nama_lengkap',
            ]);

        // Pencarian berdasarkan nomor surat atau judul.
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('p.No_surat', 'ILIKE', "%{$q}%")->orWhere('p.Judul_surat', 'ILIKE', "%{$q}%");
            });
        }

        // Filter bulan (Y-m) dan unit pengaju (FR-30).
        $opsiBulan = DB::table('pengajuan_surat')
            ->whereRaw('LOWER("Status_surat") <> ?', ['draft'])
            ->selectRaw("DISTINCT to_char(\"Tanggal_surat\", 'YYYY-MM') as bulan")
            ->orderByDesc('bulan')
            ->pluck('bulan')
            ->mapWithKeys(fn ($b) => [$b => \Illuminate\Support\Carbon::createFromFormat('Y-m', $b)->locale('id')->translatedFormat('F Y')])
            ->all();
        $opsiUnit = DB::table('pengajuan_surat')
            ->whereRaw('LOWER("Status_surat") <> ?', ['draft'])
            ->whereNotNull('Asal_surat')
            ->distinct()
            ->orderBy('Asal_surat')
            ->pluck('Asal_surat')
            ->all();

        $bulan = (string) $request->query('bulan', '');
        $bulan = array_key_exists($bulan, $opsiBulan) ? $bulan : '';
        $unit = (string) $request->query('unit', '');
        $unit = in_array($unit, $opsiUnit, true) ? $unit : '';

        if ($bulan !== '') {
            $query->whereRaw("to_char(p.\"Tanggal_surat\", 'YYYY-MM') = ?", [$bulan]);
        }

        if ($unit !== '') {
            $query->where('p.Asal_surat', $unit);
        }

        // Filter berdasarkan status dashboard.
        if ($dipilih !== []) {
            // Status database yang dipetakan ke status tampilan terpilih (bisa lebih dari satu, mis. dari kartu ringkasan)
            $statusDb = collect($semuaStatus)->unique()
                ->filter(fn ($db) => in_array($this->mapStatus($db), $dipilih, true))
                ->values()->all();
            $query->whereIn('p.Status_surat', $statusDb ?: ['__tidak_ada__']);
        }

        // Pagination database.
        $paginator = $query
            ->orderByDesc('p.Id_pengajuan')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        // Menyesuaikan bentuk data dengan kebutuhan Blade.
        // Indikator MAK (Perencanaan sudah/belum menetapkan MAK) untuk permohonan yang sudah disetujui awal
        $modelPengajuan = \App\Models\PengajuanSurat::whereIn('Id_pengajuan', $paginator->getCollection()->pluck('Id_pengajuan'))->get()->keyBy('Id_pengajuan');

        $baris = $paginator->getCollection()->map(function ($item) use ($modelPengajuan) {
            $model = $modelPengajuan->get($item->Id_pengajuan);
            $mak = $model && ! in_array($model->Status_surat, [\App\Support\Alur::DRAFT, \App\Support\Alur::MENUNGGU, \App\Support\Alur::REVISI, \App\Support\Alur::DITOLAK], true)
                ? \App\Support\Wadir2\DataDetailPermohonan::statusMak($model, \App\Support\Alur::approvalPengajuan($model, 'Perencanaan'))
                : null;

            return [
                'mak' => $mak ? ['keadaan' => $mak['keadaan'], 'label' => $mak['label']] : null,
                'id' => $item->Id_pengajuan,
                'no_surat' => $item->No_surat,
                'tgl_surat' => \App\Support\Format::tanggal($item->Tanggal_surat),
                'unit' => $item->Asal_surat ?: '-',
                'judul' => $item->Judul_surat,
                'status' => $this->mapStatus($item->Status_surat),
                'tgl_kirim' => \App\Support\Format::tanggal($item->Tanggal_surat),
            ];
        });

        return view('wadir2.dashboard', [
            'prefixRute' => $this->prefixRute,

            'ringkasan' => [
                [
                    'jumlah' => $jumlahMenunggu,
                    'status' => 'menunggu',
                    'label' => "Menunggu\nProses",
                ],
                [
                    'jumlah' => $jumlahSelesai,
                    'status' => 'selesai',
                    'label' => "Permohonan\nSelesai",
                ],
                [
                    'jumlah' => $jumlahRevisi,
                    'status' => 'revisi',
                    'label' => "Perlu\nDirevisi",
                ],
                [
                    'jumlah' => $jumlahDitolak,
                    'status' => 'ditolak',
                    'label' => "Permohonan\nDitolak",
                ],
            ],

            'pengajuan' => $baris,

            'totalPengajuan' => $paginator->total(),

            'paginasi' => [
                'halaman' => $paginator->currentPage(),
                'total_halaman' => max(1, $paginator->lastPage()),
                'dari' => $paginator->firstItem() ?? 0,
                'sampai' => $paginator->lastItem() ?? 0,
                'total' => $paginator->total(),
            ],

            'filter' => [
                'q' => $q,
                'status' => $status,
                'bulan' => $bulan,
                'unit' => $unit,
            ],

            'opsiFilter' => ['bulan' => $opsiBulan, 'unit' => $opsiUnit],
        ]);
    }
}
