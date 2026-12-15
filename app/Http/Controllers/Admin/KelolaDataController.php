<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\KelolaData;
use App\Support\Alur;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/**
 * Tambah / ubah / hapus data transaksi oleh Super Admin (skema di App\Support\Admin\KelolaData).
 * Setiap perubahan dicatat di Audit Log.
 */
class KelolaDataController extends Controller
{
    /** Tambah satu rekaman pada bagian data transaksi (KelolaData), catat ke log, lalu kembali dengan pesan sukses. */
    public function store(Request $request, string $bagian)
    {
        $rekaman = KelolaData::simpan($bagian, $request);
        $judul = KelolaData::skema($bagian)['judul']($rekaman);
        Alur::log('Admin', 'Tambah Data', "{$judul} ditambahkan oleh Super Admin.", ...$this->tautan($rekaman));

        return redirect()->route("admin.{$bagian}.index")->with('success', "{$judul} berhasil ditambahkan.");
    }

    /** Simpan perubahan satu rekaman data transaksi, catat ke log, lalu kembali dengan pesan sukses. */
    public function update(Request $request, string $bagian, int $id)
    {
        $rekaman = KelolaData::simpan($bagian, $request, $id);
        $judul = KelolaData::skema($bagian)['judul']($rekaman);
        Alur::log('Admin', 'Ubah Data', "{$judul} diperbarui oleh Super Admin.", ...$this->tautan($rekaman));

        return back()->with('success', "{$judul} berhasil diperbarui.");
    }

    /** Hapus satu rekaman data transaksi; bila masih dipakai data lain, tampilkan pesan gagal yang jelas. */
    public function destroy(string $bagian, int $id)
    {
        try {
            $judul = KelolaData::hapus($bagian, $id);
        } catch (QueryException $e) {
            report($e);

            return back()->withErrors(['hapus' => 'Data tidak dapat dihapus karena masih dipakai oleh data lain.']);
        }
        Alur::log('Admin', 'Hapus Data', "{$judul} dihapus oleh Super Admin.");

        return back()->with('success', "{$judul} berhasil dihapus.");
    }

    /** Id pengajuan & paket untuk Audit Log (bila rekaman memilikinya). */
    private function tautan($rekaman): array
    {
        $pengajuan = $rekaman->getAttribute('Id_pengajuan');
        $paket = $rekaman->getAttribute('Id_pengadaan');

        return [$pengajuan ? (int) $pengajuan : null, $paket ? (int) $paket : null];
    }
}
