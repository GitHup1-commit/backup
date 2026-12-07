<?php

namespace App\Http\Controllers\Pp;

use App\Http\Controllers\Controller;
use App\Models\Pengadaan;
use App\Support\Alur;
use App\Support\Pp\DataPengadaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Review dokumen pengadaan oleh PP (FR-18): menambahkan catatan review dan mengonfirmasi review
 * sehingga paket diteruskan ke PPK.
 */
class PengadaanController extends Controller
{
    public function show(int $id)
    {
        $pengadaan = DataPengadaan::cari($id, 'pp');
        abort_if($pengadaan === null, 404);

        return view('pp.pengadaan.show', ['pengadaan' => $pengadaan]);
    }

    /** Simpan catatan review PP (tanpa mengubah status) */
    public function catatan(Request $request, int $id)
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:2000'], 'kembalikan' => ['nullable', 'boolean']]);
        $kembalikan = (bool) ($data['kembalikan'] ?? false);

        DB::transaction(function () use ($id, $data, $kembalikan) {
            $p = $this->paketGiliranSaya($id);

            Alur::catatApproval([
                'Id_pengadaan' => $p->Id_pengadaan,
                'Id_pengajuan' => $p->Id_pengajuan,
                'Versi_pengadaan' => (int) $p->Versi_pengadaan,
                'Tahapan_approval' => 'Review PP',
                'Status_approval' => $kembalikan ? 'Revisi' : 'Catatan',
                'Catatan' => $data['catatan'],
            ]);
            Alur::log('Review', $kembalikan ? 'Review PP Revisi' : 'Catatan Review PP', $data['catatan'], $p->Id_pengajuan, $p->Id_pengadaan);

            if ($kembalikan) {
                $p->update(['Status_pengadaan' => Alur::P_REVISI, 'Diperbarui_pada' => now()]);
                Alur::notifikasi($p->Id_user_ppbj ?: Alur::penggunaRole('PPBJ')->pluck('Id_user'), 'Paket Dikembalikan untuk Perbaikan', "PP mengembalikan paket {$p->kode()}: {$data['catatan']}", [
                    'pengadaan' => $p->Id_pengadaan,
                    'pengajuan' => $p->Id_pengajuan,
                    'tautan' => route('ppbj.pengadaan.show', $p->Id_pengadaan),
                ]);
            }
        });

        return $kembalikan
            ? redirect()->route('pp.dashboard')->with('success', 'Paket dikembalikan ke PPBJ untuk perbaikan.')
            : back()->with('success', 'Catatan review berhasil disimpan.');
    }

    /** Konfirmasi review PP (peninjau akhir untuk nilai Rp50-200 juta): paket lanjut ke tahap kontrak */
    public function konfirmasi(int $id)
    {
        $p = DB::transaction(function () use ($id) {
            $p = $this->paketGiliranSaya($id);

            Alur::catatApproval([
                'Id_pengadaan' => $p->Id_pengadaan,
                'Id_pengajuan' => $p->Id_pengajuan,
                'Versi_pengadaan' => (int) $p->Versi_pengadaan,
                'Tahapan_approval' => 'Review PP',
                'Status_approval' => 'Disetujui',
            ]);

            // Routing Rp50-200 juta: PP adalah peninjau akhir, paket lanjut ke tahap kontrak
            $p->update(['Status_pengadaan' => Alur::P_KONTRAK, 'Diperbarui_pada' => now()]);
            Alur::log('Review', 'Review PP Disetujui', "Paket {$p->kode()} disetujui PP dan siap kontrak/SPK.", $p->Id_pengajuan, $p->Id_pengadaan);

            Alur::notifikasi($p->Id_user_ppbj ?: Alur::penggunaRole('PPBJ')->pluck('Id_user'), 'Paket Siap Kontrak/SPK', "Paket {$p->kode()} telah disetujui PP. Unggah kontrak/SPK setelah pelaksanaan selesai.", [
                'pengadaan' => $p->Id_pengadaan,
                'pengajuan' => $p->Id_pengajuan,
                'tautan' => route('ppbj.kontrak.show', $p->Id_pengadaan),
            ]);

            return $p;
        });

        return redirect()->route('pp.dashboard')->with('success', "Review paket {$p->kode()} disetujui dan diteruskan ke tahap kontrak.");
    }

    private function paketGiliranSaya(int $id): Pengadaan
    {
        $p = Alur::kunciPaket($id);
        $p->load('penugasanPP', 'penugasanPPK');

        $admin = Auth::user()->namaRole() === 'Super Admin';
        abort_unless($admin || $p->penugasanPP?->Id_user_pp === Auth::id(), 403, 'Paket ini tidak ditugaskan kepada Anda.');

        if ($p->Status_pengadaan !== Alur::P_REVIEW_PP) {
            throw ValidationException::withMessages(['catatan' => 'Paket ini tidak sedang dalam tahap review PP.']);
        }

        return $p;
    }
}
