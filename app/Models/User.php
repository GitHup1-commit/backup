<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'users';

    protected $primaryKey = 'Id_user';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = [
        'Email_user',
        'Password',
        'Nama_lengkap',
        'Id_role',
        'Id_unit',
        'Asal_unit',
        'NIP',
        'Status_user',
        'Telepon',
        'Jabatan',
        'Foto_profil',
        'Notif_reminder',
        'Notif_ringkasan',
        'Terakhir_login',
        'Password_diubah_pada',
    ];
    protected $hidden = [
        'Password',
        'Password_fingerprint',
        'remember_token',
    ];

    /** Nama kolom kata sandi pada tabel users (bukan "password" bawaan Laravel). */
    public function getAuthPasswordName(): string
    {
        return 'Password';
    }

    /** Konversi tipe kolom: kata sandi di-hash otomatis, preferensi notifikasi sebagai boolean. */
    protected function casts(): array
    {
        return [
            'Password' => 'hashed',
            'Notif_reminder' => 'boolean',
            'Notif_ringkasan' => 'boolean',
            'Terakhir_login' => 'datetime',
            'Password_diubah_pada' => 'datetime',
        ];
    }

    /** Email untuk reset kata sandi (kolom kustom Email_user) */
    public function getEmailForPasswordReset(): string
    {
        return (string) $this->Email_user;
    }

    /** Alamat email untuk notifikasi via mail */
    public function routeNotificationForMail(): string
    {
        return (string) $this->Email_user;
    }

    /**
     * Menetapkan password sekaligus membuat fingerprint unik.
     */
    public function setPasswordWithFingerprint(string $plainPassword): void
    {
        $key = config('app.password_fingerprint_key');

        if (empty($key)) {
            throw new RuntimeException(
                'PASSWORD_FINGERPRINT_KEY belum dikonfigurasi.'
            );
        }

        // Membuat fingerprint dari password asli.
        $fingerprint = hash_hmac('sha256', $plainPassword, $key);

        // Memeriksa apakah password sudah digunakan akun lain.
        $query = static::where('Password_fingerprint', $fingerprint);

        if ($this->exists) {
            $query->whereKeyNot($this->getKey());
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'password' => 'Password sudah digunakan oleh akun lain. Silakan gunakan password berbeda.',
            ]);
        }

        // Laravel akan meng-hash password melalui hashed cast.
        $this->Password = $plainPassword;

        // Fingerprint disimpan terpisah dari password hash.
        $this->Password_fingerprint = $fingerprint;
        $this->Password_diubah_pada = now();
    }

    /** Relasi BelongsTo: role pengguna (satu Role). */
    public function role(): BelongsTo
    {
        return $this->belongsTo(
            Role::class,
            'Id_role',
            'Id_role'
        );
    }

    /** Relasi BelongsTo: unit/jurusan pengguna (satu Unit). */
    public function unit(): BelongsTo
{
    return $this->belongsTo(
        Unit::class,
        'Id_unit',
        'Id_unit'
    );
}

    // Relasi: Satu user dapat memiliki banyak penugasan sebagai PP.
public function penugasanPP(): HasMany
{
    return $this->hasMany(
        PenugasanPP::class,
        'Id_user_pp',
        'Id_user'
    );
}

// Relasi: Satu user dapat memiliki banyak penugasan sebagai PPK.
public function penugasanPPK(): HasMany
{
    return $this->hasMany(
        PenugasanPPK::class,
        'Id_user_ppk',
        'Id_user'
    );
}

    // Nama role pengguna (mis. "PPK").
    public function namaRole(): ?string
    {
        return $this->role?->Nama_role;
    }

    // Inisial dua huruf untuk avatar.
    public function inisial(): string
    {
        return collect(preg_split('/\s+/', trim((string) $this->Nama_lengkap)))
            ->filter()
            ->take(2)
            ->map(fn ($kata) => mb_strtoupper(mb_substr($kata, 0, 1)))
            ->implode('') ?: 'U';
    }
}
