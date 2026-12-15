<?php

namespace App\Http\Controllers\Unit;

use App\Http\Controllers\Controller;
use App\Models\PengajuanSurat;
use App\Support\Alur;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    private const FILTER_STATUS = [
        'draft',
        'menunggu',
        'diproses',
        'selesai',
        'revisi',
        'ditolak',
    ];

    /** Dashboard User Unit: kartu ringkasan dan daftar permohonan milik pengguna dengan pencarian dan filter status. */
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $dipilih = \App\Support\FilterStatus::dipilih($request, self::FILTER_STATUS);
        $status = implode(',', $dipilih);

        // Identitas pengguna yang sedang login.
        $idUser = auth()->user()->Id_user;

        // Query dasar: hanya pengajuan milik pengguna login.
        $queryDasar = PengajuanSurat::query()
            ->where('Id_user_pemohon', $idUser);

        // Menghitung kartu ringkasan berdasarkan status database.
        $menungguProses = (clone $queryDasar)
            ->whereIn('Status_surat', [
                Alur::MENUNGGU,
                Alur::DISETUJUI_AWAL,
                Alur::MENUNGGU_MEMO,
                Alur::DIPROSES_PPBJ,
            ])
            ->count();

        $selesai = (clone $queryDasar)
            ->where('Status_surat', 'Selesai')
            ->count();

        $revisi = (clone $queryDasar)
            ->where('Status_surat', 'Revisi')
            ->count();

        $ditolak = (clone $queryDasar)
            ->whereIn('Status_surat', ['Ditolak', Alur::DIBATALKAN])
            ->count();

        // Query tabel dashboard.
        $query = clone $queryDasar;

        // Pemetaan status tampilan ke status database.
        $pemetaanStatus = [
            'draft' => ['Draft'],
            'menunggu' => ['Menunggu Persetujuan Awal'],
            'diproses' => [Alur::DISETUJUI_AWAL, Alur::MENUNGGU_MEMO, Alur::DIPROSES_PPBJ],
            'selesai' => ['Selesai'],
            'revisi' => ['Revisi'],
            'ditolak' => ['Ditolak', Alur::DIBATALKAN],
        ];

        if ($dipilih !== []) {
            $query->whereIn(
                'Status_surat',
                collect($dipilih)->flatMap(fn ($s) => $pemetaanStatus[$s])->all()
            );
        }

        // Pencarian berdasarkan nomor surat atau judul.
        if ($q !== '') {
            $query->where(function ($subQuery) use ($q) {
                $subQuery
                    ->where('No_surat', 'ILIKE', "%{$q}%")
                    ->orWhere('Judul_surat', 'ILIKE', "%{$q}%");
            });
        }

        // Ambil data terbaru.
        $data = $query
            ->orderByDesc('Id_pengajuan')
            ->get();

        // Sesuaikan bentuk data dengan dashboard.blade.php.
        $pengajuan = $data->map(function ($item) {
            $pemetaanTampilan = [
                'Draft' => 'draft',
                'Menunggu Persetujuan Awal' => 'menunggu',
                'Disetujui Wadir 2 & PPK' => 'diproses',
                'Selesai' => 'selesai',
                'Revisi' => 'revisi',
                'Ditolak' => 'ditolak',
            ];

            return [
                'id' => $item->Id_pengajuan,
                'no_surat' => $item->No_surat,
                'judul' => $item->Judul_surat,
                'status' => $pemetaanTampilan[$item->Status_surat]
                    ?? Alur::statusRingkas($item->Status_surat),
                'tgl_surat' => $item->Tanggal_surat
                    ? $item->Tanggal_surat->locale('id')->translatedFormat('d M Y')
                    : '-',
                'tgl_kirim' => $item->Tanggal_surat
                    ? $item->Tanggal_surat->locale('id')->translatedFormat('d M Y')
                    : '-',
            ];
        });

        // Pagination 6 data per halaman.
        $perHalaman = 6;
        $total = $pengajuan->count();

        $totalHalaman = max(
            1,
            (int) ceil($total / $perHalaman)
        );

        $halaman = min(
            max(1, (int) $request->query('page', 1)),
            $totalHalaman
        );

        $baris = $pengajuan
            ->forPage($halaman, $perHalaman)
            ->values();

        return view('unit.dashboard', [
            'ringkasan' => [
                [
                    'jumlah' => $menungguProses,
                    'status' => 'menunggu,diproses',
                    'label' => "Menunggu\nProses",
                ],
                [
                    'jumlah' => $selesai,
                    'status' => 'selesai',
                    'label' => "Permohonan\nSelesai",
                ],
                [
                    'jumlah' => $revisi,
                    'status' => 'revisi',
                    'label' => "Perlu\nDirevisi",
                ],
                [
                    'jumlah' => $ditolak,
                    'status' => 'ditolak',
                    'label' => "Permohonan\nDitolak",
                ],
            ],

            'pengajuan' => $baris,
            'totalPengajuan' => (clone $queryDasar)->count(),

            'paginasi' => [
                'halaman' => $halaman,
                'total_halaman' => $totalHalaman,
                'dari' => $total === 0
                    ? 0
                    : (($halaman - 1) * $perHalaman) + 1,
                'sampai' => (($halaman - 1) * $perHalaman)
                    + $baris->count(),
                'total' => $total,
            ],

            'filter' => [
                'q' => $q,
                'status' => $status,
            ],
        ]);
    }
}
