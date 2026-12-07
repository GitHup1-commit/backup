<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mak;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MakController extends Controller
{
    /**
     * Simpan MAK baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:255', 'unique:mak,Kode_MAK'],
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', 'string', 'max:255'],
        ], [
            'kode.required' => 'Kode MAK wajib diisi.',
            'kode.unique' => 'Kode MAK sudah terdaftar.',
            'nama.required' => 'Nama mata anggaran wajib diisi.',
            'jenis.required' => 'Jenis anggaran wajib diisi.',
        ]);

        Mak::create([
            'Kode_MAK' => $validated['kode'],
            'Nama_MAK' => $validated['nama'],
            'Jenis_anggaran' => $validated['jenis'],
        ]);

        return redirect()
            ->route('admin.mak.index')
            ->with('success', 'Mata Anggaran berhasil ditambahkan.');
    }

    /**
     * Perbarui MAK.
     */
    public function update(Request $request, int $id)
    {
        $mak = Mak::findOrFail($id);

        $validated = $request->validate([
            'kode' => [
                'required',
                'string',
                'max:255',
                Rule::unique('mak', 'Kode_MAK')->ignore($mak->Id_MAK, 'Id_MAK'),
            ],
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', 'string', 'max:255'],
        ], [
            'kode.required' => 'Kode MAK wajib diisi.',
            'kode.unique' => 'Kode MAK sudah digunakan oleh data lain.',
            'nama.required' => 'Nama mata anggaran wajib diisi.',
            'jenis.required' => 'Jenis anggaran wajib diisi.',
        ]);

        $mak->Kode_MAK = $validated['kode'];
        $mak->Nama_MAK = $validated['nama'];
        $mak->Jenis_anggaran = $validated['jenis'];
        $mak->save();

        return redirect()
            ->route('admin.mak.index')
            ->with('success', 'Mata Anggaran berhasil diperbarui.');
    }

    /**
     * Hapus MAK jika belum digunakan.
     */
    public function destroy(int $id)
    {
        $mak = Mak::findOrFail($id);

        if ($mak->pengadaan()->exists() || $mak->alokasiMak()->exists()) {
            return redirect()
                ->route('admin.mak.index')
                ->withErrors([
                    'mak' => 'MAK tidak dapat dihapus karena sudah digunakan pada data pengadaan atau alokasi MAK.',
                ]);
        }

        $mak->delete();

        return redirect()
            ->route('admin.mak.index')
            ->with('success', 'Mata Anggaran berhasil dihapus.');
    }
}