<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Models\Unit;

class PenggunaController extends Controller
{
    /**
     * Form tambah pengguna.
     */
    public function create()
{
    $roles = Role::orderBy('Id_role')->get();
    $units = Unit::orderBy('Nama_unit')->get();

    return view('admin.pengguna.create', compact('roles', 'units'));
}

    /**
     * Simpan pengguna baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'Nama_lengkap' => ['required', 'string', 'max:255'],
            'Email_user' => ['required', 'email', 'max:255', 'unique:users,Email_user'],
            'NIP' => ['required', 'string', 'max:30', 'unique:users,NIP'],
            'Id_unit' => ['nullable', 'exists:units,Id_unit'],
            'Id_role' => ['required', 'exists:roles,Id_role'],
            'Status_user' => ['required', Rule::in(['Aktif', 'Nonaktif'])],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            DB::transaction(function () use ($validated) {
                $user = new User();

                $user->Nama_lengkap = $validated['Nama_lengkap'];
                $user->Email_user = $validated['Email_user'];
                $user->NIP = $validated['NIP'];
                $user->Id_unit = $validated['Id_unit'] ?? null;
                $user->Id_role = $validated['Id_role'];
                $user->Status_user = $validated['Status_user'];

                $user->setPasswordWithFingerprint($validated['password']);
                $user->save();
            });
        } catch (QueryException $e) {
            if ($this->isDuplicateFingerprint($e)) {
                return back()
                    ->withInput($request->except(['password', 'password_confirmation']))
                    ->withErrors([
                        'password' => 'Password sudah digunakan oleh akun lain. Silakan gunakan password berbeda.',
                    ]);
            }

            throw $e;
        }

        return redirect()
            ->route('admin.pengguna.index')
            ->with('success', 'Pengguna berhasil ditambahkan.');
    }

    /**
     * Perbarui data pengguna.
     */
    public function update(Request $request, int $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'Email_user')->ignore($user->Id_user, 'Id_user'),
            ],
            'nip' => [
                'required',
                'string',
                'max:30',
                Rule::unique('users', 'NIP')->ignore($user->Id_user, 'Id_user'),
            ],
            'Id_unit' => ['nullable', 'exists:units,Id_unit'],
            'role_id' => ['required', 'exists:roles,Id_role'],
            'status' => ['required', Rule::in(['Aktif', 'Nonaktif'])],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            DB::transaction(function () use ($user, $validated) {
                $user->Nama_lengkap = $validated['nama'];
                $user->Email_user = $validated['email'];
                $user->NIP = $validated['nip'];
                $user->Id_unit = $validated['Id_unit'] ?? null;
                $user->Id_role = $validated['role_id'];
                $user->Status_user = $validated['status'];

                if (!empty($validated['password'])) {
                    $user->setPasswordWithFingerprint($validated['password']);
                }

                $user->save();
            });
        } catch (QueryException $e) {
            if ($this->isDuplicateFingerprint($e)) {
                return back()
                    ->withInput($request->except(['password', 'password_confirmation']))
                    ->withErrors([
                        'password' => 'Password sudah digunakan oleh akun lain. Silakan gunakan password berbeda.',
                    ]);
            }

            throw $e;
        }

        return redirect()
            ->route('admin.pengguna.index')
            ->with('success', 'Data pengguna berhasil diperbarui.');
    }

    /**
     * Hapus pengguna.
     */
    public function destroy(int $id)
    {
        $user = User::findOrFail($id);

        if ((int) Auth::id() === (int) $user->Id_user) {
            return back()->withErrors([
                'pengguna' => 'Akun yang sedang digunakan tidak dapat dihapus.',
            ]);
        }

        // Akun yang sudah tercatat dalam proses pengadaan tidak dihapus agar riwayat tetap utuh; cukup dinonaktifkan
        $terpakai = \App\Models\PengajuanSurat::where('Id_user_pemohon', $user->Id_user)->exists()
            || \App\Models\RiwayatApproval::where('Id_user_approver', $user->Id_user)->orWhere('Id_user_uploader', $user->Id_user)->exists()
            || \App\Models\Pengadaan::where('Id_PPK_assigned', $user->Id_user)->exists()
            || \App\Models\PenugasanPP::where('Id_user_pp', $user->Id_user)->exists()
            || \App\Models\PenugasanPPK::where('Id_user_ppk', $user->Id_user)->exists()
            || \App\Models\PenerimaanBarang::where('Id_user_perlengkapan', $user->Id_user)->exists()
            || \App\Models\Pembayaran::where('Id_user_keuangan', $user->Id_user)->exists();
        if ($terpakai) {
            return back()->withErrors([
                'pengguna' => 'Pengguna ini sudah tercatat dalam proses pengadaan sehingga tidak dapat dihapus. Ubah statusnya menjadi Nonaktif.',
            ]);
        }

        $user->delete();
        \App\Support\Alur::log('Admin', 'Hapus Data', "Pengguna {$user->Email_user} dihapus oleh Super Admin.");

        return redirect()
            ->route('admin.pengguna.index')
            ->with('success', 'Pengguna berhasil dihapus.');
    }

    /**
     * Periksa benturan unique index fingerprint PostgreSQL.
     */
    private function isDuplicateFingerprint(QueryException $e): bool
    {
        return ($e->errorInfo[0] ?? null) === '23505'
            && str_contains(
                $e->getMessage(),
                'users_password_fingerprint_unique'
            );
    }
}
