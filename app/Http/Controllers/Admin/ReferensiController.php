<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Referensi;
use App\Support\Alur;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Master referensi pengadaan (FR-05): jenis anggaran, jenis pengadaan, metode pengadaan. */
class ReferensiController extends Controller
{
    /** Tambah pilihan dropdown baru pada Master Data Referensi. */
    public function store(Request $request)
    {
        $data = $this->validasi($request);
        $ref = Referensi::create(['Kategori' => $data['kategori'], 'Nilai' => $data['nilai'], 'Aktif' => ($data['status'] ?? 'Aktif') === 'Aktif']);
        Alur::log('Master Data', 'Tambah Referensi', "{$ref->Kategori}: {$ref->Nilai}");

        return redirect()->route('admin.referensi.index')->with('success', 'Referensi berhasil ditambahkan.');
    }

    /** Ubah kategori, nilai, atau status aktif satu pilihan Referensi. */
    public function update(Request $request, int $id)
    {
        $ref = Referensi::findOrFail($id);
        $data = $this->validasi($request, $ref);
        $ref->update(['Kategori' => $data['kategori'], 'Nilai' => $data['nilai'], 'Aktif' => ($data['status'] ?? 'Aktif') === 'Aktif']);
        Alur::log('Master Data', 'Ubah Referensi', "{$ref->Kategori}: {$ref->Nilai}");

        return redirect()->route('admin.referensi.index')->with('success', 'Referensi berhasil diperbarui.');
    }

    /** Hapus satu pilihan Referensi dan catat ke log aktivitas. */
    public function destroy(int $id)
    {
        $ref = Referensi::findOrFail($id);
        $ref->delete();
        Alur::log('Master Data', 'Hapus Referensi', "{$ref->Kategori}: {$ref->Nilai}");

        return redirect()->route('admin.referensi.index')->with('success', 'Referensi berhasil dihapus.');
    }

    /** Aturan validasi formulir Referensi (kategori terdaftar, nilai unik per kategori). */
    private function validasi(Request $request, ?Referensi $ref = null): array
    {
        return $request->validate([
            'kategori' => ['required', Rule::in(Referensi::KATEGORI)],
            'nilai' => [
                'required', 'string', 'max:255',
                Rule::unique('referensi', 'Nilai')->where('Kategori', $request->input('kategori'))->ignore($ref?->Id_referensi, 'Id_referensi'),
            ],
            'status' => ['nullable', Rule::in(['Aktif', 'Nonaktif'])],
        ], ['nilai.unique' => 'Nilai tersebut sudah ada pada kategori yang sama.']);
    }
}
