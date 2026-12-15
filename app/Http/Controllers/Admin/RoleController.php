<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    /** Tambah role baru beserta deskripsi dan hak aksesnya. */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama' => [
                'required',
                'string',
                'max:255',
                'unique:roles,Nama_role',
            ],
            'hak_akses' => [
                'nullable',
                'string',
                'max:255',
            ],
        ], [
            'nama.required' => 'Nama Role wajib diisi.',
            'nama.unique' => 'Nama Role sudah digunakan.',
            'nama.max' => 'Nama Role maksimal 255 karakter.',
            'hak_akses.max' => 'Hak Akses maksimal 255 karakter.',
        ]);

        Role::create([
            'Nama_role' => $validated['nama'],
            'Hak_akses' => $validated['hak_akses'] ?? null,
        ]);

        return redirect()
            ->route('admin.role.index')
            ->with('success', 'Role berhasil ditambahkan.');
    }

    /** Ubah nama, deskripsi, atau hak akses role; role bawaan sistem dilindungi dari penggantian nama. */
    public function update(Request $request, int $id)
    {
        $role = Role::findOrFail($id);

        $validated = $request->validate([
            'nama' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'Nama_role')
                    ->ignore($role->Id_role, 'Id_role'),
            ],
            'hak_akses' => [
                'nullable',
                'string',
                'max:255',
            ],
        ], [
            'nama.required' => 'Nama Role wajib diisi.',
            'nama.unique' => 'Nama Role sudah digunakan.',
            'nama.max' => 'Nama Role maksimal 255 karakter.',
            'hak_akses.max' => 'Hak Akses maksimal 255 karakter.',
        ]);

        // Nama Super Admin tidak boleh diubah.
        if (
            $role->Nama_role === 'Super Admin' &&
            $validated['nama'] !== 'Super Admin'
        ) {
            return back()->withErrors([
                'nama' => 'Nama Role Super Admin tidak boleh diubah.',
            ]);
        }

        $role->Nama_role = $validated['nama'];
        $role->Hak_akses = $validated['hak_akses'] ?? null;
        $role->save();

        return redirect()
            ->route('admin.role.index')
            ->with('success', 'Role berhasil diperbarui.');
    }

    /** Hapus role yang tidak dipakai pengguna mana pun; role Super Admin tidak dapat dihapus. */
    public function destroy(int $id)
    {
        $role = Role::findOrFail($id);

        if ($role->Nama_role === 'Super Admin') {
            return back()->withErrors([
                'role' => 'Role Super Admin tidak boleh dihapus.',
            ]);
        }

        if ($role->users()->exists()) {
            return back()->withErrors([
                'role' => 'Role tidak dapat dihapus karena masih digunakan oleh pengguna.',
            ]);
        }

        $role->delete();

        return redirect()
            ->route('admin.role.index')
            ->with('success', 'Role berhasil dihapus.');
    }
}
