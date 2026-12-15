<?php

namespace App\Http\Controllers\Ppk;

use App\Http\Controllers\Pp\DashboardController as DashboardPp;
use App\Models\Pengadaan;
use App\Support\Alur;
use App\Support\Pp\DataPengadaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengadaan PPK (FR-18): daftar paket yang ditugaskan, review dokumen pengadaan,
 * "Kembalikan Untuk Perbaikan" (ke PPBJ) dan "Konfirmasi Review" (TTD -> tahap kontrak).
 */
class PengadaanController extends DashboardPp
{
    protected string $peran = 'ppk';

    protected string $view = 'ppk.pengadaan.index';

    /** Detail paket yang direviu PPK; tombol aksi hanya tampil saat paket berstatus Review PPK. */
    public function show(int $id)
    {
        $pengadaan = DataPengadaan::cari($id, 'ppk');
        abort_if($pengadaan === null, 404);

        return view('ppk.pengadaan.show', ['pengadaan' => $pengadaan]);
    }

    /** Kembalikan untuk perbaikan: paket kembali ke PPBJ dengan catatan */
    public function kembalikan(Request $request, int $id)
    {
        $data = $request->validate(['catatan_perbaikan' => ['required', 'string', 'max:2000']], [
            'catatan_perbaikan.required' => 'Catatan perbaikan wajib diisi.',
        ]);

        $p = DB::transaction(function () use ($id, $data) {
            $p = $this->paketGiliranSaya($id);

            Alur::catatApproval([
                'Id_pengadaan' => $p->Id_pengadaan,
                'Id_pengajuan' => $p->Id_pengajuan,
                'Versi_pengadaan' => (int) $p->Versi_pengadaan,
                'Tahapan_approval' => 'Review PPK',
                'Status_approval' => 'Revisi',
                'Catatan' => $data['catatan_perbaikan'],
            ]);

            $p->update(['Status_pengadaan' => Alur::P_REVISI, 'Diperbarui_pada' => now()]);
            Alur::log('Review', 'Review PPK Revisi', $data['catatan_perbaikan'], $p->Id_pengajuan, $p->Id_pengadaan);

            Alur::notifikasi($p->Id_user_ppbj ?: Alur::penggunaRole('PPBJ')->pluck('Id_user'), 'Paket Dikembalikan untuk Perbaikan', "PPK mengembalikan paket {$p->kode()}: {$data['catatan_perbaikan']}", [
                'pengadaan' => $p->Id_pengadaan,
                'pengajuan' => $p->Id_pengajuan,
                'tautan' => route('ppbj.pengadaan.show', $p->Id_pengadaan),
            ]);

            return $p;
        });

        return redirect()->route('ppk.pengadaan.index')->with('success', "Paket {$p->kode()} dikembalikan ke PPBJ untuk perbaikan.");
    }

    /** Konfirmasi review & tanda tangan PPK: paket lanjut ke tahap kontrak/SPK */
    public function konfirmasi(int $id)
    {
        $p = DB::transaction(function () use ($id) {
            $p = $this->paketGiliranSaya($id);

            Alur::catatApproval([
                'Id_pengadaan' => $p->Id_pengadaan,
                'Id_pengajuan' => $p->Id_pengajuan,
                'Versi_pengadaan' => (int) $p->Versi_pengadaan,
                'Tahapan_approval' => 'Review PPK',
                'Status_approval' => 'Disetujui',
                'Catatan' => 'Dokumen pengadaan direviu dan ditandatangani PPK.',
            ]);

            $p->update(['Status_pengadaan' => Alur::P_KONTRAK, 'Diperbarui_pada' => now()]);
            Alur::log('Review', 'Review PPK Disetujui', "Paket {$p->kode()} disetujui dan ditandatangani PPK.", $p->Id_pengajuan, $p->Id_pengadaan);

            Alur::notifikasi($p->Id_user_ppbj ?: Alur::penggunaRole('PPBJ')->pluck('Id_user'), 'Paket Siap Kontrak/SPK', "Paket {$p->kode()} telah disetujui PPK. Unggah kontrak/SPK setelah pelaksanaan selesai.", [
                'pengadaan' => $p->Id_pengadaan,
                'pengajuan' => $p->Id_pengajuan,
                'tautan' => route('ppbj.kontrak.show', $p->Id_pengadaan),
            ]);

            return $p;
        });

        return redirect()->route('ppk.pengadaan.index')->with('success', "Review paket {$p->kode()} dikonfirmasi.");
    }

    /** Kunci paket dan pastikan paket berstatus Review PPK serta ditugaskan ke PPK yang login; selain itu ditolak dengan pesan posisi paket. */
    private function paketGiliranSaya(int $id): Pengadaan
    {
        $p = Alur::kunciPaket($id);
        $p->load('penugasanPPK');

        $admin = Auth::user()->namaRole() === 'Super Admin';
        abort_unless($admin || $p->penugasanPPK?->Id_user_ppk === Auth::id(), 403, 'Paket ini tidak ditugaskan kepada Anda.');

        if ($p->Status_pengadaan !== Alur::P_REVIEW_PPK) {
            $posisi = Alur::posisiPaket($p);
            throw ValidationException::withMessages(['catatan_perbaikan' => "Paket ini tidak sedang menunggu konfirmasi PPK (posisi saat ini: {$posisi}). Muat ulang halaman untuk melihat status terbaru."]);
        }

        return $p;
    }
}
