<?php

namespace App\Http\Controllers\Bersama;

use App\Http\Controllers\Controller;
use App\Models\DokumenFile;
use App\Models\PenerimaanBarang;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Unduh / lihat berkas yang tersimpan di disk "public".
 * User Unit hanya dapat membuka berkas milik pengajuannya sendiri; role internal lain dapat membuka seluruh berkas.
 */
class BerkasController extends Controller
{
    /** Unduh berkas dokumen (setelah pemeriksaan hak akses). */
    public function unduh(int $id)
    {
        $dokumen = $this->dokumen($id);

        return Storage::disk('public')->download($dokumen->File_path, basename($dokumen->File_path));
    }

    /** Tampilkan berkas dokumen langsung di browser (setelah pemeriksaan hak akses). */
    public function lihat(int $id)
    {
        $dokumen = $this->dokumen($id);

        return Storage::disk('public')->response($dokumen->File_path, basename($dokumen->File_path));
    }

    /** Tanda tangan digital penerimaan barang (gambar PNG) */
    public function tandaTangan(int $id)
    {
        $penerimaan = PenerimaanBarang::findOrFail($id);

        abort_unless($penerimaan->Tanda_tangan && Storage::disk('public')->exists($penerimaan->Tanda_tangan), 404);
        abort_if(Auth::user()->namaRole() === 'User Unit', 403);

        return Storage::disk('public')->response($penerimaan->Tanda_tangan);
    }

    /** Ambil dokumen dan pastikan pengguna yang login berhak membukanya (pemilik permohonan atau role terkait); selain itu 403. */
    private function dokumen(int $id): DokumenFile
    {
        $dokumen = DokumenFile::with(['pengajuan', 'pengadaan.pengajuan'])->findOrFail($id);
        $user = Auth::user();

        if ($user->namaRole() === 'User Unit') {
            $pemilik = $dokumen->pengajuan?->Id_user_pemohon ?? $dokumen->pengadaan?->pengajuan?->Id_user_pemohon;
            abort_unless($pemilik === $user->Id_user, 403, 'Anda tidak memiliki akses ke berkas ini.');
        }

        abort_unless(Storage::disk('public')->exists($dokumen->File_path), 404, 'Berkas tidak ditemukan di penyimpanan.');

        return $dokumen;
    }
}
