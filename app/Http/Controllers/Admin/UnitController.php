<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UnitController extends Controller
{
    /**
     * Simpan Unit baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:255', 'unique:units,Nama_unit'],
        ], [
            'nama.required' => 'Nama Unit wajib diisi.',
            'nama.unique' => 'Nama Unit sudah terdaftar.',
        ]);

        Unit::create([
            'Nama_unit' => $validated['nama'],
        ]);

        return redirect()
            ->route('admin.unit.index')
            ->with('success', 'Unit berhasil ditambahkan.');
    }

    /**
     * Perbarui Unit.
     */
    public function update(Request $request, int $id)
    {
        $unit = Unit::findOrFail($id);

        $validated = $request->validate([
            'nama' => [
                'required',
                'string',
                'max:255',
                Rule::unique('units', 'Nama_unit')->ignore($unit->Id_unit, 'Id_unit'),
            ],
        ], [
            'nama.required' => 'Nama Unit wajib diisi.',
            'nama.unique' => 'Nama Unit sudah digunakan oleh data lain.',
        ]);

        $unit->Nama_unit = $validated['nama'];
        $unit->save();

        return redirect()
            ->route('admin.unit.index')
            ->with('success', 'Unit berhasil diperbarui.');
    }

    /**
     * Hapus Unit jika belum digunakan pengguna.
     */
    public function destroy(int $id)
    {
        $unit = Unit::findOrFail($id);

        if ($unit->users()->exists()) {
            return redirect()
                ->route('admin.unit.index')
                ->withErrors([
                    'unit' => 'Unit tidak dapat dihapus karena masih digunakan oleh pengguna.',
                ]);
        }

        $unit->delete();

        return redirect()
            ->route('admin.unit.index')
            ->with('success', 'Unit berhasil dihapus.');
    }
}