<?php

namespace App\Http\Controllers\Bersama;

use App\Http\Controllers\Controller;
use App\Support\Alur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Aksi Profil yang sama untuk semua role: ubah data diri, ubah kata sandi, dan preferensi notifikasi. */
class ProfilController extends Controller
{
    /** Simpan perubahan data profil (nama, NIP, unit, foto) pengguna yang login. */
    public function update(Request $request)
    {
        $user = Auth::user();

        $data = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:255'],
            'email_kedinasan' => ['required', 'email', 'max:255', Rule::unique('users', 'Email_user')->ignore($user->Id_user, 'Id_user')],
            'nomor_telepon' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\s\-]+$/'],
            'unit_kerja' => ['nullable', 'integer', 'exists:units,Id_unit'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'hapus_foto' => ['nullable', 'in:0,1'],
        ]);

        $user->Nama_lengkap = $data['nama_lengkap'];
        $user->Email_user = $data['email_kedinasan'];
        $user->Telepon = $data['nomor_telepon'] ?? null;

        if (! empty($data['unit_kerja'])) {
            $user->Id_unit = (int) $data['unit_kerja'];
        }

        if ($request->hasFile('foto_profil')) {
            if ($user->Foto_profil) {
                Storage::disk('public')->delete($user->Foto_profil);
            }
            $user->Foto_profil = $request->file('foto_profil')->store('foto-profil', 'public');
        } elseif (($data['hapus_foto'] ?? '0') === '1' && $user->Foto_profil) {
            Storage::disk('public')->delete($user->Foto_profil);
            $user->Foto_profil = null;
        }

        $user->save();
        Alur::log('Profil', 'Ubah Profil', 'Memperbarui data profil.');

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    /** Ganti kata sandi setelah memeriksa kata sandi lama. */
    public function password(Request $request)
    {
        $user = Auth::user();

        $data = $request->validate([
            'kata_sandi_lama' => ['required', 'string'],
            'kata_sandi_baru' => ['required', 'string', 'min:8', 'confirmed', 'different:kata_sandi_lama'],
        ], [
            'kata_sandi_baru.confirmed' => 'Konfirmasi kata sandi baru tidak sama.',
            'kata_sandi_baru.min' => 'Kata sandi baru minimal 8 karakter.',
        ]);

        if (! Hash::check($data['kata_sandi_lama'], $user->Password)) {
            return back()->withErrors(['kata_sandi_lama' => 'Kata sandi lama tidak sesuai.']);
        }

        $user->setPasswordWithFingerprint($data['kata_sandi_baru']);
        $user->save();
        Alur::log('Profil', 'Ubah Kata Sandi', 'Mengubah kata sandi akun.');

        return back()->with('success', 'Kata sandi berhasil diubah.');
    }

    /** Simpan preferensi notifikasi pengguna (pengingat H-2 dan ringkasan). */
    public function preferensi(Request $request)
    {
        $user = Auth::user();
        $user->Notif_reminder = $request->boolean('notif_pengingat_status');
        $user->Notif_ringkasan = $request->boolean('notif_ringkasan_mingguan');
        $user->save();

        return back()->with('success', 'Preferensi notifikasi disimpan.');
    }
}
