<?php

namespace App\Http\Controllers\Perencanaan;

use App\Http\Controllers\Controller;
use App\Models\PengajuanSurat;
use App\Support\Perencanaan\DataPerencanaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SplitMakController extends Controller
{
    /** Menampilkan halaman Split MAK */
    public function show(int $id)
    {
        $split = DataPerencanaan::split($id);

        abort_if($split === null, 404);

        return view('perencanaan.mak.split', ['split' => $split]);
    }

    /** Menyimpan pilihan MAK permohonan (tanpa nominal) */
    

/** Simpan pembagian (split) MAK untuk permohonan: pilih satu atau beberapa MAK tanpa nominal. */
public function store(Request $request, int $id)
{
    // Split MAK hanya memilih MAK (tanpa nominal); batas anggaran = nilai permohonan User Unit
    $data = $request->validate([
        'mak_alokasi' => ['required', 'array', 'min:1', 'max:20'],
        'mak_alokasi.*' => ['required', 'integer', 'distinct', 'exists:mak,Id_MAK'],
    ], [
        'mak_alokasi.required' => 'Pilih minimal satu MAK.',
        'mak_alokasi.*.required' => 'Setiap baris wajib memilih MAK.',
        'mak_alokasi.*.distinct' => 'MAK yang sama tidak boleh dipilih lebih dari sekali.',
    ]);

    $barisSimpan = [];
    foreach (array_values($data['mak_alokasi']) as $index => $idMak) {
        $barisSimpan[] = [
            'Id_pengajuan' => $id,
            'Id_MAK' => (int) $idMak,
            'Urutan_alokasi' => $index + 1,
            'Nominal_alokasi' => null,
        ];
    }
    $jumlahAlokasi = 0;

    DB::transaction(function () use (
        $id,
        $barisSimpan,
        $jumlahAlokasi
    ) {
        // Kunci pengajuan agar nominal tidak berubah saat diproses.
        $pengajuan = PengajuanSurat::where(
            'Id_pengajuan',
            $id
        )
            ->lockForUpdate()
            ->firstOrFail();

        if ($pengajuan->Status_surat !== \App\Support\Alur::DISETUJUI_AWAL) {
            throw ValidationException::withMessages([
                'mak_alokasi' => 'Pembagian MAK hanya dapat diubah sebelum MAK ditetapkan.',
            ]);
        }

        // Persetujuan awal wajib lengkap dari kedua pihak.
        foreach (['Wadir 2', 'PPK'] as $tahapan) {
            $approvalTerakhir = DB::table('riwayat_approval')
                ->where('Id_pengajuan', $id)
                ->where('Tahapan_approval', $tahapan)
                ->orderByDesc('Id_approval')
                ->lockForUpdate()
                ->first();

            if (
                !$approvalTerakhir ||
                $approvalTerakhir->Status_approval !== 'Disetujui'
            ) {
                throw ValidationException::withMessages([
                    'mak_alokasi' => "Pengajuan belum mendapatkan persetujuan dari {$tahapan}.",
                ]);
            }
        }

        // Kunci alokasi lama sebelum memeriksa keterkaitan paket.
        $alokasiLama = DB::table('alokasi_mak')
            ->where('Id_pengajuan', $id)
            ->lockForUpdate()
            ->pluck('Id_alokasi');

        // Alokasi yang sudah memiliki paket tidak boleh dihapus.
        $sudahDipakai = DB::table('pengadaan')
            ->whereIn('Id_alokasi', $alokasiLama)
            ->exists();

        if ($sudahDipakai) {
            throw ValidationException::withMessages([
                'mak_alokasi' => 'Alokasi MAK sudah digunakan oleh paket pengadaan sehingga tidak dapat diubah.',
            ]);
        }

        // Ganti pembagian lama hanya jika belum digunakan paket.
        DB::table('alokasi_mak')
            ->where('Id_pengajuan', $id)
            ->delete();

        DB::table('alokasi_mak')->insert($barisSimpan);

        \App\Support\Alur::log('Perencanaan', 'Simpan Pembagian MAK', 'Pemilihan ' . count($barisSimpan) . " MAK untuk permohonan {$pengajuan->No_surat}.", $pengajuan->Id_pengajuan);
    });

    return redirect()
        ->route('perencanaan.permohonan.show', $id)
        ->with('success', 'Pilihan MAK berhasil disimpan. Tekan "Tetapkan MAK" untuk meneruskan permohonan.');
}
}