<?php

namespace Database\Seeders;

use App\Models\Mak;
use App\Models\Unit;
use Illuminate\Database\Seeder;

/** Data master awal: unit/fakultas dan Mata Anggaran Kegiatan (MAK). */
class MasterDataSeeder extends Seeder
{
    /** Isi master data: unit/jurusan, MAK, dan pilihan Referensi bawaan. */
    public function run(): void
    {
        foreach ([
            'Jurusan Teknik Informatika dan Komputer',
            'Jurusan Teknik Elektro',
            'Jurusan Teknik Mesin',
            'Jurusan Teknik Sipil',
            'Jurusan Akuntansi',
            'Jurusan Administrasi Niaga',
            'Biro Umum dan Keuangan',
            'Unit Perencanaan',
            'Unit Pengadaan Barang/Jasa',
            'Unit Perlengkapan',
            'Pimpinan',
        ] as $nama) {
            Unit::firstOrCreate(['Nama_unit' => $nama]);
        }

        foreach ([
            ['525112', 'Belanja Barang (BLU) - Bahan Habis Pakai', 'BLU'],
            ['525113', 'Belanja Jasa (BLU)', 'BLU'],
            ['525115', 'Belanja Pemeliharaan (BLU)', 'BLU'],
            ['537112', 'Belanja Modal Peralatan dan Mesin (BLU)', 'BLU'],
            ['521211', 'Belanja Bahan', 'Rupiah Murni'],
            ['532111', 'Belanja Modal Peralatan dan Mesin', 'Rupiah Murni'],
            ['533111', 'Belanja Modal Gedung dan Bangunan', 'Rupiah Murni'],
            ['525121', 'Belanja Barang Persediaan (PNBP)', 'PNBP'],
        ] as [$kode, $nama, $jenis]) {
            Mak::firstOrCreate(['Kode_MAK' => $kode], ['Nama_MAK' => $nama, 'Jenis_anggaran' => $jenis]);
        }
    }
}
