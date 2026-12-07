<?php

namespace App\Http\Controllers\Perencanaan;

use App\Http\Controllers\Controller;
use App\Models\PengajuanSurat;
use App\Support\Alur;
use App\Support\Perencanaan\DataPerencanaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PermohonanController extends Controller
{
    /** Detail Permohonan Perencanaan: tampilan mengikuti status (diproses/tinjauan = form dapat diisi, selesai = hanya baca) */
    public function show(int $id)
    {
        $permohonan = DataPerencanaan::cari($id);

        abort_if($permohonan === null, 404);

        return view('perencanaan.permohonan.show', [
            'permohonan'   => $permohonan,
            'jenisAnggaran' => DataPerencanaan::jenisAnggaran(),
        ]);
    }

    /**
     * Penetapan MAK oleh Perencanaan (FR-13/FR-14).
     * Perencanaan tidak memberi persetujuan; ia hanya menetapkan MAK (hasil Pembagian MAK),
     * lalu permohonan diteruskan ke Wadir 2 & PPK untuk memo.
     */
    public function keputusan(Request $request, int $id)
    {
        $request->validate([
            'permohonan_id' => ['required', 'integer', Rule::in([$id])],
        ]);

        DB::transaction(function () use ($id) {
            $pengajuan = PengajuanSurat::with('alokasiMak')->where('Id_pengajuan', $id)->lockForUpdate()->firstOrFail();

            if ($pengajuan->Status_surat !== Alur::DISETUJUI_AWAL) {
                throw ValidationException::withMessages(['keputusan' => 'Permohonan ini tidak sedang menunggu penetapan MAK.']);
            }

            $alokasi = $pengajuan->alokasiMak;

            if ($alokasi->isEmpty() || $alokasi->contains(fn ($a) => $a->Id_MAK === null)) {
                throw ValidationException::withMessages(['keputusan' => 'Setiap alokasi wajib memiliki MAK. Lengkapi melalui Pembagian MAK.']);
            }

            if ((int) $alokasi->sum('Nominal_alokasi') !== $pengajuan->nominalAngka()) {
                throw ValidationException::withMessages(['keputusan' => 'Total alokasi MAK harus sama dengan nilai permohonan.']);
            }

            // Dicatat sebagai jejak penetapan MAK (dipakai tracking tahap Perencanaan/MAK)
            Alur::catatApproval([
                'Id_pengajuan' => $pengajuan->Id_pengajuan,
                'Versi_pengajuan' => (int) $pengajuan->Versi_pengajuan,
                'Id_user_uploader' => $pengajuan->Id_user_pemohon,
                'Tahapan_approval' => 'Perencanaan',
                'Status_approval' => 'Disetujui',
                'Catatan' => 'MAK ditetapkan',
            ]);

            $pengajuan->update(['Status_surat' => Alur::MENUNGGU_MEMO]);
            Alur::log('Perencanaan', 'Penetapan MAK', "MAK permohonan {$pengajuan->No_surat} ditetapkan ({$alokasi->count()} alokasi).", $pengajuan->Id_pengajuan);

            foreach (['Wadir 2' => 'wadir2', 'PPK' => 'ppk'] as $role => $prefix) {
                Alur::notifikasiRole($role, 'Permohonan MAK Menunggu Memo', "MAK permohonan {$pengajuan->No_surat} telah ditetapkan Perencanaan. Terbitkan memo persetujuan.", [
                    'pengajuan' => $pengajuan->Id_pengajuan,
                    'tautan' => route($prefix . '.mak.show', $pengajuan->Id_pengajuan),
                ]);
            }
        });

        return redirect()->route('perencanaan.dashboard')->with('success', 'MAK ditetapkan dan permohonan diteruskan ke Wadir 2 & PPK untuk memo.');
    }
}
