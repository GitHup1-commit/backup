<?php

namespace App\Http\Controllers\Concerns;

use App\Support\Unit\DataNotifikasi;
use Illuminate\Http\Request;

/**
 * Logika Notifikasi yang sama untuk semua role. Controller role cukup memakai trait ini dan mengisi dua method:
 *   prefixRute() : awalan nama route dan view, contoh "unit" atau "wadir2"
 *   urlDetail()  : alamat halaman detail untuk satu notifikasi (setiap role punya halaman detail sendiri)
 * View yang dirender: "{prefix}.notifikasi.index" (cukup membungkus komponen x-notifikasi-panel).
 */
trait KelolaNotifikasi
{
    /**
     * Tab filter per role: kunci tab => [label, topik yang dicakup]. "semua" dan "belum-dibaca" selalu ada.
     * Topik ditentukan dari judul/kategori notifikasi (lihat topik()).
     */
    private const TAB_ROLE = [
        'unit' => [
            'permohonan' => ['Permohonan', ['permohonan']],
            'proses' => ['Proses Pengadaan', ['reviu', 'kontrak', 'pengiriman', 'pembayaran']],
            'status' => ['Selesai & Batal', ['status']],
        ],
        'wadir2' => [
            'permohonan' => ['Permohonan & MAK', ['permohonan']],
            'pembayaran' => ['Persetujuan Bayar', ['pembayaran']],
            'pengingat' => ['Pengingat', ['pengingat']],
        ],
        'ppk' => [
            'permohonan' => ['Permohonan & MAK', ['permohonan']],
            'reviu' => ['Reviu Dokumen', ['reviu', 'kontrak']],
            'pembayaran' => ['Persetujuan Bayar', ['pembayaran']],
            'pengingat' => ['Pengingat', ['pengingat']],
        ],
        'perencanaan' => [
            'permohonan' => ['Permohonan & MAK', ['permohonan']],
            'status' => ['Selesai & Batal', ['status']],
        ],
        'ppbj' => [
            'permohonan' => ['Permohonan', ['permohonan']],
            'reviu' => ['Reviu', ['reviu']],
            'kontrak' => ['Kontrak & Barang', ['kontrak', 'pengiriman']],
            'pembayaran' => ['Pembayaran', ['pembayaran']],
            'pengingat' => ['Pengingat', ['pengingat']],
        ],
        'pp' => [
            'reviu' => ['Reviu Dokumen', ['reviu', 'kontrak']],
            'status' => ['Selesai & Batal', ['status']],
        ],
        'penerimaan' => [
            'pengiriman' => ['Pengiriman Barang', ['kontrak', 'pengiriman']],
            'pengingat' => ['Pengingat', ['pengingat']],
        ],
        'keuangan' => [
            'pembayaran' => ['Pembayaran', ['pembayaran']],
            'pengingat' => ['Pengingat', ['pengingat']],
        ],
    ];

    abstract protected function prefixRute(): string;

    abstract protected function urlDetail(object $notifikasi): string;

    /** Topik notifikasi berdasarkan kategori dan kata kunci judul */
    public static function topik(object $n): string
    {
        $judul = mb_strtolower((string) $n->title);

        return match (true) {
            $n->category === 'Reminder' || str_contains($judul, 'pengingat') => 'pengingat',
            (bool) preg_match('/pembayaran|bayar|termin|kuitansi|invoice/', $judul) => 'pembayaran',
            (bool) preg_match('/barang|pengiriman|penerimaan/', $judul) => 'pengiriman',
            (bool) preg_match('/kontrak|spk/', $judul) => 'kontrak',
            (bool) preg_match('/review|reviu|dikembalikan|perbaikan|dokumen pengadaan/', $judul) => 'reviu',
            (bool) preg_match('/selesai|dibatalkan|batal/', $judul) => 'status',
            default => 'permohonan',
        };
    }

    /** Halaman Notifikasi: daftar dengan filter tab (?tab=) di sisi server, tab menyesuaikan role */
    public function index(Request $request)
    {
        $tabRole = self::TAB_ROLE[$this->prefixRute()] ?? [];
        $daftarTab = ['semua' => 'Semua', 'belum-dibaca' => 'Belum Dibaca'] + array_map(fn ($t) => $t[0], $tabRole);
        $tab = array_key_exists((string) $request->query('tab'), $daftarTab) ? $request->query('tab') : 'semua';

        $semua = DataNotifikasi::semua()->each(function (object $n) {
            $n->detail_url = $n->tautan ?: $this->urlDetail($n);
            $n->topik = self::topik($n);
        });

        $saring = fn (string $kunci) => match ($kunci) {
            'semua' => $semua,
            'belum-dibaca' => $semua->where('is_read', false),
            default => $semua->whereIn('topik', $tabRole[$kunci][1]),
        };

        // Jumlah pada setiap tab dihitung dari seluruh data
        $jumlahTab = collect($daftarTab)->map(fn ($label, $kunci) => $saring($kunci)->count())->all();

        return view($this->prefixRute() . '.notifikasi.index', [
            'notifikasi' => $saring($tab)->values(),
            'jumlahTab'  => $jumlahTab,
            'tabAktif'   => $tab,
            'daftarTab'  => $daftarTab,
        ]);
    }

    /** Tandai satu notifikasi sebagai dibaca lalu kembali ke halaman sebelumnya */
    public function tandaiDibaca(int $id)
    {
        abort_unless(DataNotifikasi::semua()->contains('id', $id), 404);

        DataNotifikasi::tandaiDibaca($id);

        return back();
    }

    /** Tandai seluruh notifikasi sebagai dibaca */
    public function tandaiSemuaDibaca()
    {
        DataNotifikasi::tandaiSemuaDibaca();

        return back();
    }
}
