<?php

namespace App\Http\Controllers\Keuangan;

use App\Http\Controllers\Controller;
use App\Support\Unit\DataProfil;

class ProfilController extends Controller
{
    /** Halaman Profil Keuangan: memakai komponen profil yang sama dengan role lain */
    public function show()
    {
        return view('keuangan.profil.show', ['user' => DataProfil::pengguna()]);
    }
}
