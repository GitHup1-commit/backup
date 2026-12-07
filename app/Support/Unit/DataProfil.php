<?php

namespace App\Support\Unit;

use App\Models\Unit;
use App\Support\Format;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Data halaman Profil (dipakai bersama oleh semua role) dari pengguna yang sedang login.
 * Komponen x-profil-panel dan x-profil-modal membaca properti objek yang dikembalikan di sini.
 */
class DataProfil
{
    private const DESKRIPSI_ROLE = [
        'User Unit' => 'Dapat mengajukan surat permohonan, merevisi, dan memantau status pengadaan unit.',
        'Wadir 2' => 'Dapat menyetujui permohonan, menerbitkan memo, dan menyetujui paket pembayaran.',
        'Perencanaan' => 'Dapat menetapkan dan membagi (split) Mata Anggaran Kegiatan (MAK).',
        'PPBJ' => 'Dapat membentuk paket, menetapkan metode, menugaskan PP/PPK, mengelola kontrak, dan perintah bayar.',
        'PP' => 'Dapat mereviu dokumen pengadaan yang ditugaskan.',
        'PPK' => 'Dapat meninjau paket, menyetujui permohonan & pembayaran, dan memantau proses.',
        'Perlengkapan' => 'Dapat memverifikasi dan mendokumentasikan penerimaan barang.',
        'Keuangan' => 'Dapat memverifikasi perintah bayar dan mengunggah bukti realisasi pembayaran.',
        'Super Admin' => 'Dapat mengelola seluruh data master, pengguna, dan memantau seluruh aktivitas sistem.',
    ];

    /** Data profil pengguna yang sedang login */
    public static function pengguna(): object
    {
        $user = Auth::user();
        $user?->loadMissing(['role', 'unit']);

        $role = $user?->role?->Nama_role ?? '-';
        $telepon = (string) ($user?->Telepon ?? '');
        $teleponSamar = strlen($telepon) > 4
            ? substr($telepon, 0, 2) . str_repeat('•', max(0, strlen($telepon) - 6)) . substr($telepon, -4)
            : ($telepon ?: '-');

        return (object) [
            'name' => $user?->Nama_lengkap ?? '-',
            'status' => $user?->Status_user ?? 'Aktif',
            'role' => $user?->Jabatan ?: $role,
            'unit' => $user?->unit?->Nama_unit ?? $user?->Asal_unit ?? '-',
            'unit_id' => $user?->Id_unit,
            'opsi_unit' => Unit::orderBy('Nama_unit')->get(['Id_unit', 'Nama_unit'])
                ->map(fn ($u) => ['value' => $u->Id_unit, 'label' => $u->Nama_unit])->all(),
            'institution' => config('app.instansi', 'Politeknik Negeri Jakarta'),
            'nip' => $user?->NIP ?: '-',
            'email' => $user?->Email_user ?? '-',
            'phone' => $telepon,
            'phone_masked' => $teleponSamar,
            'access_level' => $role,
            'photo_url' => $user?->Foto_profil && Storage::disk('public')->exists($user->Foto_profil)
                ? Storage::url($user->Foto_profil) : null,
            'password_changed_at' => $user?->Password_diubah_pada ? Format::tanggal($user->Password_diubah_pada) : '-',
            'last_login' => $user?->Terakhir_login ? Format::tanggal($user->Terakhir_login, 'd M Y · H:i') . ' WIB' : '-',
            'active_session' => 'Browser saat ini · ' . (request()->ip() ?? '-'),
            'role_description' => self::DESKRIPSI_ROLE[$role] ?? '-',
            'assignment_status' => 'Aktif sejak ' . ($user?->created_at ? Format::tanggal($user->created_at, 'd F Y') : '-'),
            'notify_status_reminder' => (bool) ($user?->Notif_reminder ?? true),
            'notify_weekly_summary' => (bool) ($user?->Notif_ringkasan ?? true),
        ];
    }
}
