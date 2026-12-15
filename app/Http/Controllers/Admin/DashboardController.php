<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\DaftarAdmin;
use App\Http\Controllers\Concerns\TampilTahapTracking;
use App\Support\Admin\DataAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\PenugasanPP;
use App\Models\PenugasanPPK;
use App\Models\Reminder;
use App\Support\Alur;
use App\Support\Format;
use App\Support\Ppk\DataTracking;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    use DaftarAdmin, TampilTahapTracking;

    /** Dashboard Super Admin: kartu ringkasan per kelompok status dan tabel seluruh permohonan. */
    public function index(Request $request)
    {
        // Kelompok status untuk kartu ringkasan (tidak saling tumpang tindih) dan filter tabel
        $kelompok = [
            'aktif' => Alur::PENGAJUAN_AKTIF,
            'selesai' => [Alur::SELESAI],
            'ditutup' => [Alur::DITOLAK, Alur::DIBATALKAN],
        ];
        $jumlahKelompok = collect($kelompok)->map(fn ($st) => DB::table('pengajuan_surat')->whereIn('Status_surat', $st)->count());
        $dipilih = \App\Support\FilterStatus::dipilih($request, array_keys($kelompok));

        // 1. Hitung jumlah pengajuan surat.
        $jumlahPengajuan = DB::table('pengajuan_surat')->count();

        // 2. Hitung jumlah paket pengadaan.
        $jumlahPengadaan = DB::table('pengadaan')->count();

        // 3. Hitung pengajuan yang masih menunggu tindak lanjut.
        $menungguTindakLanjut = DB::table('pengajuan_surat')
            ->whereIn('Status_surat', Alur::PENGAJUAN_AKTIF)
            ->count();

        // 4. Hitung seluruh data pada tabel utama aplikasi.
        $tabelUtama = [
            'users',
            'roles',
            'mak',
            'pengajuan_surat',
            'pengadaan',
            'riwayat_approval',
            'dokumen_file',
            'reminder',
            'penerimaan_barang',
            'pembayaran',
            'notifikasi',
            'log_aktivitas',
            'referensi',
        ];

        $totalData = 0;

        foreach ($tabelUtama as $tabel) {
            $totalData += DB::table($tabel)->count();
        }

        // 5. Ambil daftar pengajuan terbaru.
        $baris = DB::table('pengajuan_surat as ps')
            ->leftJoin(
                'users as u',
                'u.Id_user',
                '=',
                'ps.Id_user_pemohon'
            )
            ->select([
                'ps.Id_pengajuan',
                'ps.No_surat',
                'ps.Asal_surat',
                'ps.Judul_surat',
                'ps.Nominal_pengadaan',
                'ps.Status_surat',
                'ps.Tanggal_surat',
                'u.Asal_unit',
            ])
            // Kartu "Menunggu Tindak Lanjut" diklik: hanya pengajuan yang masih aktif
            ->when($dipilih !== [], fn ($q) => $q->whereIn('ps.Status_surat', collect($dipilih)->flatMap(fn ($k) => $kelompok[$k])->all()))
            ->orderByDesc('ps.Tanggal_surat')
            ->orderByDesc('ps.Id_pengajuan')
            ->get()
            ->map(function ($pengajuan) {
                return [
                    'id' => $pengajuan->Id_pengajuan,
                    'no_surat' => $pengajuan->No_surat,
                    'unit' => $pengajuan->Asal_unit
                        ?: ($pengajuan->Asal_surat ?: '-'),
                    'judul' => $pengajuan->Judul_surat,
                    'nilai' => Format::rupiah($pengajuan->Nominal_pengadaan),
                    'status' => $pengajuan->Status_surat,
                    'keterangan' => $pengajuan->Tanggal_surat
                        ? date(
                            'd M Y',
                            strtotime($pengajuan->Tanggal_surat)
                        )
                        : '-',
                ];
            })
            ->all();

        // 6. Susun struktur data untuk tampilan Dashboard.
        $data = [
            'judul' => 'Dashboard',
            'deskripsi' => 'Ringkasan administrasi dan pengelolaan SIMPATIK-PBJ.',
            'menu' => 'dashboard',
            'tambah' => false,
            'filter' => 'status',

            'kartu' => [
                ['jumlah' => $jumlahPengajuan, 'status' => '', 'label' => 'Total Pengajuan', 'tetap' => true],
                ['jumlah' => $jumlahKelompok['aktif'], 'status' => 'aktif', 'label' => 'Masih Diproses', 'tetap' => true],
                ['jumlah' => $jumlahKelompok['selesai'], 'status' => 'selesai', 'label' => 'Selesai', 'tetap' => true],
                ['jumlah' => $jumlahKelompok['ditutup'], 'status' => 'ditutup', 'label' => 'Ditolak / Dibatalkan', 'tetap' => true],
            ],

            'kolom' => [
                [
                    'label' => 'No. Surat',
                    'tipe' => 'utama',
                    'kunci' => 'no_surat',
                ],
                [
                    'label' => 'Unit Pengaju',
                    'tipe' => 'teks',
                    'kunci' => 'unit',
                ],
                [
                    'label' => 'Judul Pengadaan',
                    'tipe' => 'teks',
                    'kunci' => 'judul',
                ],
                [
                    'label' => 'Nilai Estimasi',
                    'tipe' => 'teks',
                    'kunci' => 'nilai',
                ],
                [
                    'label' => 'Status',
                    'tipe' => 'teks',
                    'kunci' => 'status',
                ],
            ],

            'baris' => $baris,
        ];

        return view(
            'admin.daftar',
            $this->susunDaftar($request, $data) + [
                'ruteDetail' => 'admin.dashboard.show',
            ]
        );
    }

    
/** Detail Tracking satu permohonan untuk Super Admin (memakai tampilan Tracking PPK + tombol pembatalan). */
public function show(int $id)
    {
        $pengajuan = DataTracking::cari($id, request("paket"));
        abort_if($pengajuan === null, 404);

        return view('ppk.tracking.show', [
            'pengajuan' => $pengajuan,
            'layoutRole' => 'admin',
            'menuAktif' => 'dashboard',
            'urlKembali' => route('admin.dashboard'),
            'rutePerTahap' => 'admin.dashboard.tahap',
            'bisaBatalkan' => ! in_array($pengajuan['model']->Status_surat, [Alur::SELESAI, Alur::DIBATALKAN, Alur::DRAFT], true),
        ]);
    }

    /**
     * Force cancel (FR-07): Super Admin membatalkan pengadaan pada tahap apa pun.
     * Paket yang belum selesai ikut dibatalkan, pengingat dihentikan, dan pemohon serta PPBJ dikabari (FR-08).
     */
    public function batalkan(Request $request, int $id)
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:1000']], ['alasan.required' => 'Alasan pembatalan wajib diisi.']);

        $pengajuan = DB::transaction(function () use ($id, $data) {
            $pengajuan = PengajuanSurat::with('pengadaan')->where('Id_pengajuan', $id)->lockForUpdate()->firstOrFail();

            if (in_array($pengajuan->Status_surat, [Alur::SELESAI, Alur::DIBATALKAN], true)) {
                throw ValidationException::withMessages(['alasan' => 'Pengajuan yang sudah selesai atau dibatalkan tidak dapat dibatalkan.']);
            }

            $pengajuan->update(['Status_surat' => Alur::DIBATALKAN]);
            $idPaket = $pengajuan->pengadaan->where('Status_pengadaan', '<>', Alur::P_SELESAI)->pluck('Id_pengadaan');

            Pengadaan::whereIn('Id_pengadaan', $idPaket)->update(['Status_pengadaan' => Alur::P_DIBATALKAN, 'Diperbarui_pada' => now()]);
            Reminder::whereIn('Id_pengadaan', $idPaket)->where('Status_reminder', 'Terjadwal')->update(['Status_reminder' => 'Dibatalkan']);

            Alur::log('Pengajuan', 'Batalkan Pengajuan', $data['alasan'], $pengajuan->Id_pengajuan);

            $pesan = "Pengadaan untuk permohonan {$pengajuan->No_surat} dibatalkan oleh Super Admin. Alasan: {$data['alasan']}";
            $opsi = ['pengajuan' => $pengajuan->Id_pengajuan, 'kategori' => 'Approval', 'icon' => 'info'];

            Alur::notifikasi($pengajuan->Id_user_pemohon, 'Pengadaan Dibatalkan', $pesan, $opsi + ['tautan' => route('unit.permohonan.show', $pengajuan->Id_pengajuan)]);
            Alur::notifikasiRole('PPBJ', 'Pengadaan Dibatalkan', $pesan, $opsi);

            $terlibat = PenugasanPPK::whereIn('Id_pengadaan', $idPaket)->pluck('Id_user_ppk')
                ->merge(PenugasanPP::whereIn('Id_pengadaan', $idPaket)->pluck('Id_user_pp'));
            Alur::notifikasi($terlibat, 'Pengadaan Dibatalkan', $pesan, $opsi);

            return $pengajuan;
        });

        return redirect()->route('admin.dashboard.show', $id)->with('success', "Pengajuan {$pengajuan->No_surat} berhasil dibatalkan.");
    }

    /** Detail satu tahap Alur Perjalanan Pengadaan untuk Super Admin (logika di trait TampilTahapTracking). */
    public function tahap(int $id, int $nomor)
    {
        return $this->tampilTahap(
            $id,
            $nomor,
            'admin',
            route('admin.dashboard.show', $id),
            'dashboard'
        );
    }
}
