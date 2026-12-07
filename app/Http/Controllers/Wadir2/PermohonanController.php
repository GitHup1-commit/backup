<?php

namespace App\Http\Controllers\Wadir2;

use App\Http\Controllers\Controller;
use App\Models\PengajuanSurat;
use App\Support\Alur;
use App\Support\Wadir2\DataDetailPermohonan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Detail permohonan dan persetujuan awal (paralel) oleh Wadir 2.
 * PPK memakai ulang controller ini dengan $prefixRute = 'ppk' dan $tahapan = 'PPK'.
 */
class PermohonanController extends Controller
{
    protected string $prefixRute = 'wadir2';

    /** Nama tahapan pada riwayat_approval */
    protected string $tahapan = 'Wadir 2';

    /** Detail pengajuan. */
    public function show(int $id)
    {
        $permohonan = DataDetailPermohonan::cari($id, $this->tahapan);

        abort_if($permohonan === null, 404);

        return view('wadir2.permohonan.show', [
            'permohonan' => $permohonan,
            'prefixRute' => $this->prefixRute,
        ]);
    }

    /** Keputusan persetujuan awal (setuju | revisi | tolak); persetujuan lengkap bila Wadir 2 DAN PPK setuju (FR-12, FR-15). */
    public function keputusan(Request $request, int $id)
    {
        $validated = $request->validate([
            'permohonan_id' => ['required', 'integer', Rule::in([$id])],
            'keputusan' => ['required', Rule::in(['setuju', 'revisi', 'tolak'])],
            'alasan_persetujuan' => ['nullable', 'string', 'max:2000'],
        ]);

        $catatan = trim((string) ($validated['alasan_persetujuan'] ?? ''));

        if (in_array($validated['keputusan'], ['revisi', 'tolak'], true) && $catatan === '') {
            return back()
                ->withErrors(['alasan_persetujuan' => 'Alasan revisi atau penolakan wajib diisi.'])
                ->withInput();
        }

        $statusApproval = match ($validated['keputusan']) {
            'setuju' => 'Disetujui',
            'revisi' => 'Revisi',
            'tolak' => 'Ditolak',
        };

        $pengajuan = DB::transaction(function () use ($id, $statusApproval, $catatan) {
            $pengajuan = PengajuanSurat::where('Id_pengajuan', $id)->lockForUpdate()->firstOrFail();

            if ($pengajuan->Status_surat !== Alur::MENUNGGU) {
                throw ValidationException::withMessages(['keputusan' => 'Permohonan ini tidak sedang menunggu persetujuan awal.']);
            }

            $versi = (int) ($pengajuan->Versi_pengajuan ?? 1);

            if (Alur::approvalPengajuan($pengajuan, $this->tahapan)) {
                throw ValidationException::withMessages(['keputusan' => "{$this->tahapan} sudah memberikan keputusan pada versi pengajuan ini."]);
            }

            Alur::catatApproval([
                'Id_pengajuan' => $pengajuan->Id_pengajuan,
                'Versi_pengajuan' => $versi,
                'Id_user_uploader' => $pengajuan->Id_user_pemohon,
                'Tahapan_approval' => $this->tahapan,
                'Catatan' => $catatan !== '' ? $catatan : null,
                'Status_approval' => $statusApproval,
            ]);

            Alur::log('Persetujuan Awal', "Keputusan {$this->tahapan}", "{$statusApproval}: {$pengajuan->No_surat}" . ($catatan ? " - {$catatan}" : ''), $pengajuan->Id_pengajuan);

            if (in_array($statusApproval, ['Revisi', 'Ditolak'], true)) {
                $pengajuan->update(['Status_surat' => $statusApproval]);

                Alur::notifikasi($pengajuan->Id_user_pemohon, "Permohonan {$statusApproval} oleh {$this->tahapan}", "Permohonan {$pengajuan->No_surat}: {$catatan}", [
                    'pengajuan' => $pengajuan->Id_pengajuan,
                    'tautan' => route('unit.permohonan.show', $pengajuan->Id_pengajuan),
                ]);

                return $pengajuan;
            }

            $setuju = $pengajuan->riwayatApproval()
                ->where('Versi_pengajuan', $versi)
                ->whereIn('Tahapan_approval', ['Wadir 2', 'PPK'])
                ->where('Status_approval', 'Disetujui')
                ->distinct()
                ->count('Tahapan_approval');

            if ($setuju === 2) {
                $pengajuan->update(['Status_surat' => Alur::DISETUJUI_AWAL]);
                Alur::log('Persetujuan Awal', 'Persetujuan Awal Lengkap', "Permohonan {$pengajuan->No_surat} disetujui Wadir 2 dan PPK.", $pengajuan->Id_pengajuan);

                Alur::notifikasi($pengajuan->Id_user_pemohon, 'Permohonan Disetujui', "Permohonan {$pengajuan->No_surat} disetujui Wadir 2 dan PPK dan diteruskan ke Perencanaan.", [
                    'pengajuan' => $pengajuan->Id_pengajuan,
                    'tautan' => route('unit.permohonan.show', $pengajuan->Id_pengajuan),
                ]);
                Alur::notifikasiRole('Perencanaan', 'Permohonan Menunggu Penetapan MAK', "Permohonan {$pengajuan->No_surat} - {$pengajuan->Judul_surat} siap ditetapkan MAK-nya.", [
                    'pengajuan' => $pengajuan->Id_pengajuan,
                    'tautan' => route('perencanaan.permohonan.show', $pengajuan->Id_pengajuan),
                ]);
            }

            return $pengajuan;
        });

        return redirect()
            ->route($this->prefixRute . '.dashboard')
            ->with('success', "Keputusan {$this->tahapan} untuk permohonan {$pengajuan->No_surat} berhasil disimpan.");
    }

    /** "Kirim Ke PPBJ": meneruskan permohonan bila Perencanaan, memo Wadir 2, dan memo PPK sudah lengkap. */
    public function kirimPpbj(int $id)
    {
        $pengajuan = PengajuanSurat::findOrFail($id);

        if ($pengajuan->Status_surat === Alur::DIPROSES_PPBJ) {
            return back()->with('info', 'Permohonan ini sudah diteruskan ke PPBJ.');
        }

        if (! DataDetailPermohonan::siapKePpbj($pengajuan)) {
            return back()->withErrors(['permohonan' => 'Permohonan belum dapat diteruskan: Perencanaan, memo Wadir 2, dan memo PPK harus lengkap terlebih dahulu.']);
        }

        \App\Http\Controllers\Wadir2\MakController::teruskanKePpbj($pengajuan);

        return back()->with('success', "Permohonan {$pengajuan->No_surat} diteruskan ke PPBJ.");
    }
}
