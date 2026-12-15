<?php

namespace App\Support\Admin;

use App\Models\AlokasiMak;
use App\Models\DokumenFile;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\Referensi;
use App\Models\Reminder;
use App\Models\RiwayatApproval;
use App\Models\TerminPengadaan;
use App\Models\User;
use App\Support\Alur;
use App\Support\Format;
use App\Support\Unggah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * CRUD Super Admin untuk data transaksi (pengajuan, paket, dokumen, approval, reminder, penerimaan, pembayaran, notifikasi).
 *
 * Setiap bagian didefinisikan sebagai skema: model, daftar isian (nama input -> kolom database, tipe, pilihan, wajib),
 * penyesuaian sebelum simpan, dan cara hapus berantai. Skema yang sama dipakai untuk:
 * - modal Tambah/Detail/Edit di halaman daftar Admin,
 * - validasi & penyimpanan di Admin\KelolaDataController,
 * sehingga tampilan dan database selalu sinkron.
 *
 * Tipe isian: teks, teksarea, angka, nominal, tanggal, pilihan, berkas.
 */
class KelolaData
{
    public const BAGIAN = ['pengajuan', 'alokasi', 'pengadaan', 'termin', 'dokumen', 'approval', 'reminder', 'penerimaan', 'pembayaran', 'notifikasi'];

    /** Skema satu bagian, atau null bila bagian tidak dikelola di sini. */
    public static function skema(string $bagian): ?array
    {
        return in_array($bagian, self::BAGIAN, true) ? self::$bagian() : null;
    }

    // ------------------------------------------------------------------
    // Integrasi dengan halaman daftar
    // ------------------------------------------------------------------

    /**
     * Lengkapi data halaman daftar: tombol Tambah aktif, isian modal dari skema,
     * dan setiap baris diberi nilai mentah dari database (kunci "f_<nama>") untuk mengisi form Edit.
     */
    public static function lengkapi(string $bagian, array $data): array
    {
        $skema = self::skema($bagian);
        if ($skema === null) {
            return $data;
        }

        $model = $skema['model'];
        $ids = collect($data['baris'])->pluck('id')->filter()->all();
        $rekaman = $ids === [] ? collect() : $model::whereIn((new $model)->getKeyName(), $ids)->get()->keyBy(fn ($m) => $m->getKey());

        $data['baris'] = collect($data['baris'])->map(function (array $baris) use ($skema, $rekaman) {
            $m = $rekaman->get($baris['id'] ?? null);

            return $m ? $baris + self::nilaiForm($skema, $m) : $baris;
        })->all();

        $data['tambah'] = true;
        $data['detail'] = collect($skema['isian'])->map(fn (array $f) => array_filter([
            'label' => $f['label'],
            'kunci' => 'f_' . $f['nama'],
            'nama' => $f['tipe'] === 'tampil' ? null : $f['nama'],
            'tipe' => $f['tipe'],
            'jenis' => match ($f['tipe']) { 'tanggal' => 'date', 'angka' => 'number', default => 'text' },
            'opsi' => isset($f['opsi']) ? self::opsiForm($f) : null,
            'wajib' => ! empty($f['wajib']),
            'tetap' => $f['tipe'] === 'tampil',
            'petunjuk' => $f['petunjuk'] ?? null,
            'lebar' => in_array($f['tipe'], ['teksarea', 'berkas'], true) || ! empty($f['lebar']),
        ], fn ($v) => $v !== null && $v !== false))->values()->all();

        return $data;
    }

    /** Nilai isian form untuk satu rekaman (kunci f_<nama>). */
    public static function nilaiForm(array $skema, Model $m): array
    {
        $hasil = [];
        foreach ($skema['isian'] as $f) {
            $nilai = isset($f['ambil']) ? $f['ambil']($m) : (isset($f['kolom']) ? $m->getAttribute($f['kolom']) : null);
            $hasil['f_' . $f['nama']] = match ($f['tipe']) {
                'tanggal' => $nilai ? Carbon::parse($nilai)->format('Y-m-d') : '',
                'nominal' => ($nilai === null || $nilai === '') ? '' : number_format(Format::angka($nilai), 0, ',', '.'),
                'berkas' => '',
                default => $nilai === null ? '' : (string) $nilai,
            };
        }

        return $hasil;
    }

    /** Normalisasi daftar pilihan isian menjadi [value, label] untuk dropdown formulir. */
    private static function opsiForm(array $f): array
    {
        $opsi = collect($f['opsi'])->map(fn ($o) => is_array($o) ? $o : ['value' => (string) $o, 'label' => (string) $o])->values();

        return empty($f['wajib'])
            ? $opsi->prepend(['value' => '', 'label' => '— Tidak ada —'])->all()
            : $opsi->prepend(['value' => '', 'label' => '— Pilih —'])->all();
    }

    // ------------------------------------------------------------------
    // Simpan & hapus (dipanggil controller)
    // ------------------------------------------------------------------

    /** Validasi lalu simpan (tambah atau ubah) satu rekaman sesuai skema bagian, termasuk unggahan berkas dan aksi sesudah simpan. */
    public static function simpan(string $bagian, Request $request, ?int $id = null): Model
    {
        $skema = self::skema($bagian);
        $model = $skema['model'];
        $rekaman = $id === null ? null : $model::findOrFail($id);

        $valid = $request->validate(self::aturan($skema, $rekaman), [], collect($skema['isian'])->pluck('label', 'nama')->all());

        $kolom = [];
        foreach ($skema['isian'] as $f) {
            if (! isset($f['kolom']) || $f['tipe'] === 'berkas' || $f['tipe'] === 'tampil') {
                continue;
            }
            // Isian opsional yang tidak dikirim dianggap kosong (form modal selalu mengirim semua isian)
            $nilai = $valid[$f['nama']] ?? null;
            $kolom[$f['kolom']] = match (true) {
                $nilai === null || $nilai === '' => null,
                $f['tipe'] === 'nominal' => Format::angka($nilai),
                $f['tipe'] === 'angka' => (int) $nilai,
                default => $nilai,
            };
        }

        return DB::transaction(function () use ($skema, $request, $valid, $kolom, $rekaman, $model) {
            if (isset($skema['sebelum'])) {
                $kolom = $skema['sebelum']($kolom, $valid, $rekaman, $request);
            }

            if ($rekaman === null) {
                $rekaman = $model::create($kolom + ($skema['bawaan'] ?? fn () => [])());
            } else {
                $rekaman->fill($kolom)->save();
            }

            if (isset($skema['sesudah'])) {
                $skema['sesudah']($rekaman, $valid, $request);
            }

            return $rekaman;
        });
    }

    /** Hapus satu rekaman sesuai skema bagian (beserta data turunan bila skema mengaturnya); mengembalikan label rekaman untuk log. */
    public static function hapus(string $bagian, int $id): string
    {
        $skema = self::skema($bagian);
        $rekaman = $skema['model']::findOrFail($id);
        $label = $skema['judul']($rekaman);

        DB::transaction(fn () => isset($skema['hapus']) ? $skema['hapus']($rekaman) : $rekaman->delete());

        return $label;
    }

    /** Susun aturan validasi Laravel dari definisi isian skema (wajib, tipe, pilihan). */
    private static function aturan(array $skema, ?Model $rekaman): array
    {
        $aturan = [];
        foreach ($skema['isian'] as $f) {
            if ($f['tipe'] === 'tampil') {
                continue;
            }
            $wajib = ! empty($f['wajib']) && ! ($f['tipe'] === 'berkas' && $rekaman !== null);
            $dasar = [$wajib ? 'required' : 'nullable'];
            $dasar = array_merge($dasar, match ($f['tipe']) {
                'teks' => ['string', 'max:255'],
                'teksarea' => ['string', 'max:5000'],
                'angka' => ['integer', 'min:0', 'max:1000'],
                'nominal' => ['string', 'max:30', 'regex:/^[\d.\s,Rp]+$/'],
                'tanggal' => ['date'],
                'pilihan' => [Rule::in(collect($f['opsi'])->map(fn ($o) => (string) (is_array($o) ? $o['value'] : $o))->all())],
                'berkas' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:10240'],
                default => [],
            });
            $tambahan = $f['aturan'] ?? [];
            $aturan[$f['nama']] = array_merge($dasar, is_callable($tambahan) ? $tambahan($rekaman) : $tambahan);
        }

        return $aturan;
    }

    // ------------------------------------------------------------------
    // Pilihan (dropdown) dari database
    // ------------------------------------------------------------------

    /** Pilihan dropdown pengguna, bisa disaring per role (mis. hanya PP atau PPK). */
    private static function opsiPengguna(?string $role = null): array
    {
        return User::with('role')
            ->when($role, fn ($q) => $q->whereHas('role', fn ($r) => $r->where('Nama_role', $role)))
            ->orderBy('Nama_lengkap')->get()
            ->map(fn (User $u) => ['value' => (string) $u->Id_user, 'label' => $u->Nama_lengkap . ($role ? '' : ' (' . ($u->role?->Nama_role ?? '-') . ')')])
            ->all();
    }

    /** Pilihan dropdown permohonan (nomor surat - judul), terbaru di atas. */
    private static function opsiPengajuan(): array
    {
        return PengajuanSurat::orderByDesc('Id_pengajuan')->get(['Id_pengajuan', 'No_surat', 'Judul_surat'])
            ->map(fn ($p) => ['value' => (string) $p->Id_pengajuan, 'label' => $p->No_surat . ' — ' . \Illuminate\Support\Str::limit($p->Judul_surat, 40)])
            ->all();
    }

    /** Pilihan dropdown paket pengadaan (kode paket - judul permohonan). */
    private static function opsiPaket(): array
    {
        return Pengadaan::with('pengajuan')->orderByDesc('Id_pengadaan')->get()
            ->map(fn (Pengadaan $p) => ['value' => (string) $p->Id_pengadaan, 'label' => $p->kode() . ' — ' . ($p->pengajuan?->No_surat ?? '-')])
            ->all();
    }

    /** Pilihan dropdown alokasi MAK (kode MAK - nomor surat). */
    private static function opsiAlokasi(): array
    {
        return AlokasiMak::with(['pengajuan', 'mak'])->whereNotNull('Id_MAK')->orderByDesc('Id_alokasi')->get()
            ->map(fn ($a) => ['value' => (string) $a->Id_alokasi, 'label' => ($a->pengajuan?->No_surat ?? '-') . ' — MAK ' . ($a->mak?->Kode_MAK ?? '-')])
            ->all();
    }

    /** Gabungkan pilihan tetap dengan nilai yang sudah tersimpan di kolom tabel agar data lama tetap bisa dipilih. */
    private static function gabung(array $tetap, string $model, string $kolom): array
    {
        return collect($tetap)->merge($model::query()->whereNotNull($kolom)->distinct()->pluck($kolom))
            ->map(fn ($v) => (string) $v)->filter()->unique()->values()->all();
    }

    /** Paket harus milik permohonan yang dipilih (bila keduanya diisi). */
    private static function cocokPaket(array $valid, string $pengajuan = 'pengajuan', string $paket = 'pengadaan'): void
    {
        if (! empty($valid[$paket]) && ! empty($valid[$pengajuan])
            && (int) Pengadaan::whereKey($valid[$paket])->value('Id_pengajuan') !== (int) $valid[$pengajuan]) {
            throw ValidationException::withMessages([$paket => 'Paket yang dipilih bukan bagian dari permohonan tersebut.']);
        }
    }

    // ------------------------------------------------------------------
    // Hapus berantai: urutan mengikuti foreign key database
    // ------------------------------------------------------------------

    /** Hapus berkas fisik dokumen dari penyimpanan. */
    private static function hapusBerkas(\Illuminate\Support\Collection $dokumen): void
    {
        foreach ($dokumen as $d) {
            if ($d->File_path) {
                Storage::disk('public')->delete($d->File_path);
            }
            $d->delete();
        }
    }

    /** Hapus paket beserta seluruh turunannya (pembayaran, termin, dokumen, penugasan, pengingat, penerimaan). */
    public static function hapusPaket(Pengadaan $p): void
    {
        $idBayar = Pembayaran::where('Id_pengadaan', $p->Id_pengadaan)->pluck('Id_pembayaran');
        self::hapusBerkas(DokumenFile::where('Id_pengadaan', $p->Id_pengadaan)->orWhereIn('Id_pembayaran', $idBayar)->get());
        Pembayaran::whereIn('Id_pembayaran', $idBayar)->delete();
        Reminder::where('Id_pengadaan', $p->Id_pengadaan)->delete();
        PenerimaanBarang::where('Id_pengadaan', $p->Id_pengadaan)->delete();
        TerminPengadaan::where('Id_pengadaan', $p->Id_pengadaan)->delete();
        RiwayatApproval::where('Id_pengadaan', $p->Id_pengadaan)->delete();
        $p->delete(); // penugasan PP/PPK ikut terhapus (cascade); notifikasi & log tetap ada tanpa tautan paket
    }

    // ------------------------------------------------------------------
    // Skema per bagian
    // ------------------------------------------------------------------

    /** Skema CRUD Admin untuk "Data Permohonan": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function pengajuan(): array
    {
        $status = [Alur::DRAFT, Alur::MENUNGGU, Alur::REVISI, Alur::DISETUJUI_AWAL, Alur::MENUNGGU_MEMO, Alur::DIPROSES_PPBJ, Alur::SELESAI, Alur::DITOLAK, Alur::DIBATALKAN];

        return [
            'model' => PengajuanSurat::class,
            'judul' => fn ($m) => 'Pengajuan ' . $m->No_surat,
            'isian' => [
                ['nama' => 'no_surat', 'kolom' => 'No_surat', 'label' => 'Nomor Surat', 'tipe' => 'teks', 'wajib' => true,
                    'aturan' => fn ($m) => [Rule::unique('pengajuan_surat', 'No_surat')->ignore($m?->Id_pengajuan, 'Id_pengajuan')]],
                ['nama' => 'tanggal', 'kolom' => 'Tanggal_surat', 'label' => 'Tanggal Surat', 'tipe' => 'tanggal', 'wajib' => true],
                ['nama' => 'pemohon', 'kolom' => 'Id_user_pemohon', 'label' => 'Pemohon (User Unit)', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPengguna('User Unit')],
                ['nama' => 'asal', 'kolom' => 'Asal_surat', 'label' => 'Asal Surat / Unit', 'tipe' => 'teks', 'petunjuk' => 'Kosongkan untuk memakai unit pemohon.'],
                ['nama' => 'judul', 'kolom' => 'Judul_surat', 'label' => 'Judul Pengadaan', 'tipe' => 'teks', 'wajib' => true],
                ['nama' => 'nominal', 'kolom' => 'Nominal_pengadaan', 'label' => 'Nilai Anggaran', 'tipe' => 'nominal', 'wajib' => true],
                ['nama' => 'status', 'kolom' => 'Status_surat', 'label' => 'Status Pengajuan', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => $status],
                ['nama' => 'versi', 'kolom' => 'Versi_pengajuan', 'label' => 'Versi Pengajuan', 'tipe' => 'tampil'],
                ['nama' => 'tujuan', 'kolom' => 'Tujuan_pengadaan', 'label' => 'Tujuan / Latar Belakang', 'tipe' => 'teksarea', 'wajib' => true],
            ],
            'bawaan' => fn () => ['Versi_pengajuan' => 1],
            'sebelum' => function (array $k) {
                $k['Nominal_pengadaan'] = (string) $k['Nominal_pengadaan'];
                if (empty($k['Asal_surat'])) {
                    $pemohon = User::with('unit')->find($k['Id_user_pemohon']);
                    $k['Asal_surat'] = $pemohon?->unit?->Nama_unit ?? $pemohon?->Asal_unit ?? '-';
                }

                return $k;
            },
            'hapus' => function (PengajuanSurat $p) {
                Pengadaan::where('Id_pengajuan', $p->Id_pengajuan)->get()->each(fn ($paket) => self::hapusPaket($paket));
                self::hapusBerkas(DokumenFile::where('Id_pengajuan', $p->Id_pengajuan)->get());
                RiwayatApproval::where('Id_pengajuan', $p->Id_pengajuan)->delete();
                AlokasiMak::where('Id_pengajuan', $p->Id_pengajuan)->delete();
                $p->delete();
            },
        ];
    }

    /** Skema CRUD Admin untuk "Alokasi MAK": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function alokasi(): array
    {
        return [
            'model' => AlokasiMak::class,
            'judul' => fn ($m) => 'Alokasi MAK ' . ($m->mak?->Kode_MAK ?? $m->Id_alokasi) . ' (' . ($m->pengajuan?->No_surat ?? '-') . ')',
            'isian' => [
                ['nama' => 'pengajuan', 'kolom' => 'Id_pengajuan', 'label' => 'Permohonan', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPengajuan()],
                ['nama' => 'mak', 'kolom' => 'Id_MAK', 'label' => 'Mata Anggaran (MAK)', 'tipe' => 'pilihan', 'wajib' => true,
                    'opsi' => \App\Models\Mak::orderBy('Kode_MAK')->get()->map(fn ($m) => ['value' => (string) $m->Id_MAK, 'label' => $m->Kode_MAK . ' — ' . $m->Nama_MAK])->all()],
                ['nama' => 'urutan', 'kolom' => 'Urutan_alokasi', 'label' => 'Urutan', 'tipe' => 'angka', 'petunjuk' => 'Kosongkan untuk ditaruh paling akhir.'],
                ['nama' => 'status', 'kolom' => 'Status_alokasi', 'label' => 'Status MAK', 'tipe' => 'pilihan', 'opsi' => [AlokasiMak::TIDAK_DIPAKAI],
                    'petunjuk' => '"Tidak ada" = MAK dipakai dan perlu dibuatkan paket.'],
                ['nama' => 'catatan', 'kolom' => 'Catatan_alokasi', 'label' => 'Catatan / Alasan', 'tipe' => 'teksarea'],
            ],
            'sebelum' => function (array $k, array $v, ?AlokasiMak $m) {
                // Satu MAK hanya sekali dalam satu permohonan (sama seperti Pembagian MAK di Perencanaan)
                if (AlokasiMak::where('Id_pengajuan', $k['Id_pengajuan'])->where('Id_MAK', $k['Id_MAK'])->when($m, fn ($q) => $q->whereKeyNot($m->Id_alokasi))->exists()) {
                    throw ValidationException::withMessages(['mak' => 'MAK ini sudah ada pada permohonan tersebut.']);
                }
                if ($m && (int) $m->Id_pengajuan !== (int) $k['Id_pengajuan'] && $m->pengadaan()->exists()) {
                    throw ValidationException::withMessages(['pengajuan' => 'Alokasi ini sudah memiliki paket sehingga permohonannya tidak dapat dipindah.']);
                }
                if ($k['Status_alokasi'] === AlokasiMak::TIDAK_DIPAKAI && $m?->pengadaan()->where('Status_pengadaan', '<>', Alur::P_DIBATALKAN)->exists()) {
                    throw ValidationException::withMessages(['status' => 'MAK yang sudah memiliki paket tidak dapat ditandai tidak dipakai.']);
                }
                $k['Urutan_alokasi'] ??= (int) AlokasiMak::where('Id_pengajuan', $k['Id_pengajuan'])->max('Urutan_alokasi') + 1;

                return $k;
            },
            // Paket di MAK ini memakai Id_MAK dari alokasi: ikut diperbarui; status permohonan diperiksa ulang
            'sesudah' => function (AlokasiMak $a) {
                Pengadaan::where('Id_alokasi', $a->Id_alokasi)->update(['Id_MAK' => $a->Id_MAK, 'Id_pengajuan' => $a->Id_pengajuan]);
                if ($p = PengajuanSurat::find($a->Id_pengajuan)) {
                    Alur::periksaPengajuanSelesai($p);
                }
            },
            'hapus' => function (AlokasiMak $a) {
                if ($a->pengadaan()->exists()) {
                    throw ValidationException::withMessages(['hapus' => 'Alokasi ini sudah memiliki paket. Hapus paketnya terlebih dahulu di Data Pengadaan.']);
                }
                $a->delete();
            },
        ];
    }

    /** Skema CRUD Admin untuk "Jadwal Termin": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function termin(): array
    {
        $tempo = fn (TerminPengadaan $t) => Reminder::where('Id_pengadaan', $t->Id_pengadaan)->where('Jenis_termin', 'Pembayaran')->where('Termin_ke', $t->Termin_ke)->first();

        return [
            'model' => TerminPengadaan::class,
            'judul' => fn ($m) => 'Termin ' . $m->Termin_ke . ' paket ' . ($m->pengadaan?->kode() ?? $m->Id_pengadaan),
            'isian' => [
                ['nama' => 'pengadaan', 'kolom' => 'Id_pengadaan', 'label' => 'Paket', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPaket()],
                ['nama' => 'termin', 'kolom' => 'Termin_ke', 'label' => 'Termin ke-', 'tipe' => 'angka', 'wajib' => true, 'aturan' => ['min:1']],
                ['nama' => 'nominal', 'kolom' => 'Nominal_termin', 'label' => 'Nilai Termin', 'tipe' => 'nominal', 'wajib' => true],
                ['nama' => 'jatuh_tempo', 'label' => 'Tanggal Jatuh Tempo', 'tipe' => 'tanggal', 'wajib' => true,
                    'ambil' => fn ($t) => $tempo($t)?->Tanggal_pengiriman, 'petunjuk' => 'Pengingat H-2 pembayaran dibuat/diperbarui otomatis.'],
            ],
            'sebelum' => function (array $k, array $v, ?TerminPengadaan $m) {
                $paket = Pengadaan::findOrFail($k['Id_pengadaan']);
                if (TerminPengadaan::where('Id_pengadaan', $k['Id_pengadaan'])->where('Termin_ke', $k['Termin_ke'])->when($m, fn ($q) => $q->whereKeyNot($m->Id_termin_pengadaan))->exists()) {
                    throw ValidationException::withMessages(['termin' => 'Termin ke-' . $k['Termin_ke'] . ' sudah ada pada paket ini.']);
                }
                // Termin yang sudah ditagih terikat ke pembayaran: paket & nomor termin tidak boleh diubah
                if ($m && ((int) $m->Id_pengadaan !== (int) $k['Id_pengadaan'] || (int) $m->Termin_ke !== (int) $k['Termin_ke'])
                    && Pembayaran::where('Id_pengadaan', $m->Id_pengadaan)->where('Termin_ke', $m->Termin_ke)->exists()) {
                    throw ValidationException::withMessages(['termin' => 'Termin ini sudah memiliki pembayaran; paket dan nomor termin tidak dapat diubah.']);
                }
                // Total termin tidak boleh melebihi nilai kontrak (atau nilai paket bila kontrak belum terbit)
                $nilaiPaket = (float) ($paket->Nominal_harga_akhir ?? $paket->Nominal_anggaran);
                $total = (float) TerminPengadaan::where('Id_pengadaan', $k['Id_pengadaan'])->when($m, fn ($q) => $q->whereKeyNot($m->Id_termin_pengadaan))->sum('Nominal_termin') + $k['Nominal_termin'];
                if ($total > $nilaiPaket) {
                    throw ValidationException::withMessages(['nominal' => 'Total termin ' . Format::rupiah($total, true) . ' melebihi nilai paket ' . Format::rupiah($nilaiPaket, true) . '.']);
                }

                return $k;
            },
            'sesudah' => function (TerminPengadaan $t, array $v) {
                $jatuhTempo = Carbon::parse($v['jatuh_tempo']);
                Reminder::updateOrCreate(
                    ['Id_pengadaan' => $t->Id_pengadaan, 'Jenis_termin' => 'Pembayaran', 'Termin_ke' => $t->Termin_ke],
                    ['Tanggal_pengiriman' => $jatuhTempo->toDateString(), 'Tanggal_alarm_H2' => $jatuhTempo->copy()->subDays(2)->toDateString()]
                        + (Reminder::where('Id_pengadaan', $t->Id_pengadaan)->where('Jenis_termin', 'Pembayaran')->where('Termin_ke', $t->Termin_ke)->exists() ? [] : ['Status_reminder' => 'Terjadwal'])
                );
            },
            'hapus' => function (TerminPengadaan $t) {
                if (Pembayaran::where('Id_pengadaan', $t->Id_pengadaan)->where('Termin_ke', $t->Termin_ke)->exists()) {
                    throw ValidationException::withMessages(['hapus' => 'Termin ini sudah memiliki pembayaran. Hapus pembayarannya terlebih dahulu.']);
                }
                Reminder::where('Id_pengadaan', $t->Id_pengadaan)->where('Jenis_termin', 'Pembayaran')->where('Termin_ke', $t->Termin_ke)->delete();
                $t->delete();
            },
        ];
    }

    /** Skema CRUD Admin untuk "Data Pengadaan": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function pengadaan(): array
    {
        $status = [Alur::P_DRAFT, Alur::P_REVIEW_PP, Alur::P_REVIEW_PPK, Alur::P_REVISI, Alur::P_KONTRAK, Alur::P_PENGIRIMAN, Alur::P_DITERIMA,
            Alur::P_PERSETUJUAN_BAYAR, Alur::P_SIAP_PERINTAH, Alur::P_PEMBAYARAN, Alur::P_SELESAI, Alur::P_DIBATALKAN];

        return [
            'model' => Pengadaan::class,
            'judul' => fn ($m) => 'Paket ' . $m->kode(),
            'isian' => [
                ['nama' => 'kode', 'label' => 'Kode Paket', 'tipe' => 'tampil', 'ambil' => fn ($m) => $m->kode()],
                ['nama' => 'alokasi', 'kolom' => 'Id_alokasi', 'label' => 'Permohonan & MAK', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiAlokasi()],
                ['nama' => 'jenis', 'kolom' => 'Jenis_pengadaan', 'label' => 'Jenis Pengadaan', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::gabung(Referensi::opsi('Jenis Pengadaan'), Pengadaan::class, 'Jenis_pengadaan')],
                ['nama' => 'nominal', 'kolom' => 'Nominal_anggaran', 'label' => 'Nilai Paket', 'tipe' => 'nominal', 'wajib' => true],
                ['nama' => 'metode', 'kolom' => 'Metode_pengadaan', 'label' => 'Metode Pengadaan', 'tipe' => 'pilihan', 'opsi' => self::gabung(Referensi::opsi('Metode Pengadaan'), Pengadaan::class, 'Metode_pengadaan')],
                ['nama' => 'status', 'kolom' => 'Status_pengadaan', 'label' => 'Status Paket', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => $status],
                ['nama' => 'ppk', 'kolom' => 'Id_PPK_assigned', 'label' => 'PPK Penanggung Jawab', 'tipe' => 'pilihan', 'opsi' => self::opsiPengguna('PPK'),
                    'ambil' => fn ($m) => $m->penugasanPPK?->Id_user_ppk ?? $m->Id_PPK_assigned],
                ['nama' => 'pp', 'label' => 'PP Peninjau (Rp50–200 jt)', 'tipe' => 'pilihan', 'opsi' => self::opsiPengguna('PP'),
                    'ambil' => fn ($m) => $m->penugasanPP?->Id_user_pp],
                ['nama' => 'vendor', 'kolom' => 'Vendor', 'label' => 'Penyedia / Vendor', 'tipe' => 'teks'],
                ['nama' => 'nomor_kontrak', 'kolom' => 'Nomor_kontrak', 'label' => 'Nomor Kontrak/SPK', 'tipe' => 'teks'],
                ['nama' => 'jenis_kontrak', 'kolom' => 'Jenis_dokumen_kontrak', 'label' => 'Jenis Dokumen Kontrak', 'tipe' => 'pilihan', 'opsi' => self::gabung(Referensi::opsi('Jenis Dokumen Kontrak'), Pengadaan::class, 'Jenis_dokumen_kontrak')],
                ['nama' => 'tanggal_kontrak', 'kolom' => 'Tanggal_terbit_kontrak', 'label' => 'Tanggal Terbit Kontrak', 'tipe' => 'tanggal'],
                ['nama' => 'target_kirim', 'kolom' => 'Target_pengiriman', 'label' => 'Target Pengiriman', 'tipe' => 'tanggal'],
                ['nama' => 'harga_akhir', 'kolom' => 'Nominal_harga_akhir', 'label' => 'Nilai Kontrak', 'tipe' => 'nominal'],
                ['nama' => 'versi', 'kolom' => 'Versi_pengadaan', 'label' => 'Versi Paket', 'tipe' => 'tampil'],
                ['nama' => 'catatan', 'kolom' => 'Catatan_pengadaan', 'label' => 'Catatan', 'tipe' => 'teksarea'],
            ],
            'bawaan' => fn () => ['Versi_pengadaan' => 1, 'Dibuat_pada' => now()],
            'sebelum' => function (array $k, array $v, ?Pengadaan $m) {
                $alokasi = AlokasiMak::findOrFail($k['Id_alokasi']);
                $k['Id_pengajuan'] = $alokasi->Id_pengajuan;
                $k['Id_MAK'] = $alokasi->Id_MAK;
                $k['Metode_pengadaan'] ??= '';
                $k['Status_kontrak'] = $k['Nomor_kontrak'] ? 'Kontrak Terbit' : ($m?->Status_kontrak);
                $k['Diperbarui_pada'] = now();

                // Nilai semua paket dalam satu permohonan tidak boleh melebihi nilai permohonan (sama seperti alur PPBJ)
                $pengajuan = PengajuanSurat::find($alokasi->Id_pengajuan);
                $terpakai = (float) Pengadaan::where('Id_pengajuan', $alokasi->Id_pengajuan)
                    ->when($m, fn ($q) => $q->whereKeyNot($m->Id_pengadaan))->sum('Nominal_anggaran');
                if ($pengajuan && $terpakai + $k['Nominal_anggaran'] > $pengajuan->nominalAngka()) {
                    throw ValidationException::withMessages(['nominal' => 'Total nilai paket melebihi nilai permohonan '
                        . Format::rupiah($pengajuan->nominalAngka(), true) . ' (sisa ' . Format::rupiah(max(0, $pengajuan->nominalAngka() - $terpakai), true) . ').']);
                }

                return $k;
            },
            // Penugasan PPK & PP disimpan di tabel penugasan (dibaca halaman PPBJ, PPK, PP, pembayaran, pengingat)
            'sesudah' => function (Pengadaan $p, array $v) {
                if (! empty($v['ppk'])) {
                    \App\Models\PenugasanPPK::updateOrCreate(['Id_pengadaan' => $p->Id_pengadaan], ['Id_user_ppk' => $v['ppk']]);
                } else {
                    \App\Models\PenugasanPPK::where('Id_pengadaan', $p->Id_pengadaan)->delete();
                }
                if (! empty($v['pp'])) {
                    \App\Models\PenugasanPP::updateOrCreate(['Id_pengadaan' => $p->Id_pengadaan], ['Id_user_pp' => $v['pp']]);
                } else {
                    \App\Models\PenugasanPP::where('Id_pengadaan', $p->Id_pengadaan)->delete();
                }
            },
            'hapus' => fn (Pengadaan $p) => self::hapusPaket($p),
        ];
    }

    /** Skema CRUD Admin untuk "Dokumen": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function dokumen(): array
    {
        $kategori = [...Referensi::opsi('Kategori Dokumen'), ...Referensi::opsi('Jenis Dokumen Kontrak'), ...Referensi::opsi('Jenis Dokumen Pembayaran'), 'Memo Wadir 2', 'Memo PPK', 'Dokumen Resmi',
            'Foto Barang', 'Dokumen Pendukung', 'Dokumen Serah Terima', 'Invoice', 'Dokumen Pembayaran', 'Perintah Pembayaran', 'Bukti Transfer'];

        return [
            'model' => DokumenFile::class,
            'judul' => fn ($m) => 'Dokumen ' . basename((string) $m->File_path),
            'isian' => [
                ['nama' => 'nama_file', 'label' => 'Nama File Saat Ini', 'tipe' => 'tampil', 'ambil' => fn ($m) => basename((string) $m->File_path)],
                ['nama' => 'pengajuan', 'kolom' => 'Id_pengajuan', 'label' => 'Permohonan', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPengajuan()],
                ['nama' => 'pengadaan', 'kolom' => 'Id_pengadaan', 'label' => 'Paket (opsional)', 'tipe' => 'pilihan', 'opsi' => self::opsiPaket()],
                ['nama' => 'kategori', 'kolom' => 'Kategori_dokumen', 'label' => 'Kategori Dokumen', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::gabung($kategori, DokumenFile::class, 'Kategori_dokumen')],
                ['nama' => 'tanggal', 'kolom' => 'Tanggal_dokumen', 'label' => 'Tanggal Dokumen', 'tipe' => 'tanggal', 'wajib' => true],
                ['nama' => 'berkas', 'label' => 'Berkas', 'tipe' => 'berkas', 'wajib' => true, 'petunjuk' => 'PDF, Word, Excel, JPG/PNG · maks. 10 MB. Saat edit, kosongkan bila berkas tidak diganti.'],
            ],
            'sebelum' => function (array $k, array $v, ?DokumenFile $m, Request $request) {
                self::cocokPaket($v);
                if ($request->hasFile('berkas')) {
                    if ($m?->File_path) {
                        Storage::disk('public')->delete($m->File_path);
                    }
                    $k['File_path'] = Unggah::simpan($request->file('berkas'), 'dokumen/admin');
                }

                return $k;
            },
            'hapus' => fn (DokumenFile $d) => self::hapusBerkas(collect([$d])),
        ];
    }

    /** Skema CRUD Admin untuk "Riwayat Persetujuan": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function approval(): array
    {
        return [
            'model' => RiwayatApproval::class,
            'judul' => fn ($m) => 'Approval ' . $m->Tahapan_approval,
            'isian' => [
                ['nama' => 'pengajuan', 'kolom' => 'Id_pengajuan', 'label' => 'Permohonan', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPengajuan()],
                ['nama' => 'pengadaan', 'kolom' => 'Id_pengadaan', 'label' => 'Paket (opsional)', 'tipe' => 'pilihan', 'opsi' => self::opsiPaket()],
                ['nama' => 'tahapan', 'kolom' => 'Tahapan_approval', 'label' => 'Tahap Approval', 'tipe' => 'pilihan', 'wajib' => true,
                    'opsi' => self::gabung(['Wadir 2', 'PPK', 'Perencanaan', 'Memo Wadir 2', 'Memo PPK', 'Review PP', 'Review PPK', 'Pembayaran Wadir 2', 'Pembayaran PPK'], RiwayatApproval::class, 'Tahapan_approval')],
                ['nama' => 'keputusan', 'kolom' => 'Status_approval', 'label' => 'Keputusan', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::gabung(['Disetujui', 'Revisi', 'Ditolak', 'Catatan'], RiwayatApproval::class, 'Status_approval')],
                ['nama' => 'tanggal', 'kolom' => 'Tanggal_approval', 'label' => 'Tanggal Approval', 'tipe' => 'tanggal', 'wajib' => true],
                ['nama' => 'approver', 'kolom' => 'Id_user_approver', 'label' => 'Pemberi Keputusan', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPengguna()],
                ['nama' => 'uploader', 'kolom' => 'Id_user_uploader', 'label' => 'Pengunggah / Pemohon', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPengguna()],
                ['nama' => 'catatan', 'kolom' => 'Catatan', 'label' => 'Catatan', 'tipe' => 'teksarea'],
            ],
            'sebelum' => function (array $k, array $v, ?RiwayatApproval $m) {
                self::cocokPaket($v);
                if ($m === null) {
                    $k['Versi_pengajuan'] = PengajuanSurat::whereKey($k['Id_pengajuan'])->value('Versi_pengajuan');
                    $k['Versi_pengadaan'] = $k['Id_pengadaan'] ? Pengadaan::whereKey($k['Id_pengadaan'])->value('Versi_pengadaan') : null;
                }

                return $k;
            },
        ];
    }

    /** Skema CRUD Admin untuk "Reminder": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function reminder(): array
    {
        return [
            'model' => Reminder::class,
            'judul' => fn ($m) => 'Reminder ' . $m->Jenis_termin,
            'isian' => [
                ['nama' => 'pengadaan', 'kolom' => 'Id_pengadaan', 'label' => 'Paket', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPaket()],
                ['nama' => 'jenis', 'kolom' => 'Jenis_termin', 'label' => 'Jenis Pengingat', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => ['Pengiriman', 'Pembayaran']],
                ['nama' => 'termin', 'kolom' => 'Termin_ke', 'label' => 'Termin ke- (khusus pembayaran)', 'tipe' => 'angka', 'aturan' => ['required_if:jenis,Pembayaran']],
                ['nama' => 'tanggal', 'kolom' => 'Tanggal_pengiriman', 'label' => 'Tanggal Jatuh Tempo', 'tipe' => 'tanggal', 'wajib' => true],
                ['nama' => 'alarm', 'kolom' => 'Tanggal_alarm_H2', 'label' => 'Tanggal Pengingat (H-2)', 'tipe' => 'tanggal', 'petunjuk' => 'Kosongkan untuk otomatis 2 hari sebelum jatuh tempo.'],
                ['nama' => 'status', 'kolom' => 'Status_reminder', 'label' => 'Status', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => ['Terjadwal', 'Terkirim', 'Selesai', 'Dibatalkan']],
            ],
            'sebelum' => function (array $k) {
                $k['Tanggal_alarm_H2'] ??= Carbon::parse($k['Tanggal_pengiriman'])->subDays(2)->toDateString();
                if ($k['Jenis_termin'] !== 'Pembayaran') {
                    $k['Termin_ke'] = null;
                }

                return $k;
            },
        ];
    }

    /** Skema CRUD Admin untuk "Penerimaan Barang": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function penerimaan(): array
    {
        return [
            'model' => PenerimaanBarang::class,
            'judul' => fn ($m) => 'Penerimaan ' . ($m->Nomor_penerimaan ?? $m->Id_penerimaan),
            'isian' => [
                ['nama' => 'pengadaan', 'kolom' => 'Id_pengadaan', 'label' => 'Paket', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPaket()],
                ['nama' => 'nomor', 'kolom' => 'Nomor_penerimaan', 'label' => 'Nomor Penerimaan', 'tipe' => 'teks'],
                ['nama' => 'tanggal', 'kolom' => 'Tanggal_terima', 'label' => 'Tanggal Diterima', 'tipe' => 'tanggal', 'wajib' => true, 'aturan' => ['before_or_equal:today']],
                ['nama' => 'petugas', 'kolom' => 'Id_user_perlengkapan', 'label' => 'Petugas Perlengkapan', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPengguna('Perlengkapan')],
                ['nama' => 'nama_penerima', 'kolom' => 'Nama_penerima', 'label' => 'Nama Penerima', 'tipe' => 'teks', 'wajib' => true],
                ['nama' => 'unit_penerima', 'kolom' => 'Unit_penerima', 'label' => 'Unit Penerima', 'tipe' => 'teks'],
                ['nama' => 'status', 'kolom' => 'Status_terima', 'label' => 'Status', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::gabung(['Diterima'], PenerimaanBarang::class, 'Status_terima')],
                ['nama' => 'catatan', 'kolom' => 'Catatan_terima', 'label' => 'Catatan / Kondisi Barang', 'tipe' => 'teksarea'],
            ],
            'bawaan' => fn () => ['Dicatat_pada' => now()],
            // Sesuai alur: paket yang menunggu pengiriman otomatis maju ke "Barang Diterima"
            'sesudah' => function (PenerimaanBarang $t) {
                Pengadaan::whereKey($t->Id_pengadaan)->where('Status_pengadaan', Alur::P_PENGIRIMAN)
                    ->update(['Status_pengadaan' => Alur::P_DITERIMA, 'Diperbarui_pada' => now()]);
            },
        ];
    }

    /** Skema CRUD Admin untuk "Pembayaran": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function pembayaran(): array
    {
        return [
            'model' => Pembayaran::class,
            'judul' => fn ($m) => 'Pembayaran termin ' . $m->Termin_ke,
            'isian' => [
                ['nama' => 'pengadaan', 'kolom' => 'Id_pengadaan', 'label' => 'Paket', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPaket()],
                ['nama' => 'termin', 'kolom' => 'Termin_ke', 'label' => 'Termin ke-', 'tipe' => 'angka', 'wajib' => true, 'aturan' => ['min:1']],
                ['nama' => 'nominal', 'kolom' => 'Nominal_dibayar', 'label' => 'Nilai Tagihan', 'tipe' => 'nominal', 'wajib' => true],
                ['nama' => 'status', 'kolom' => 'Status_bayar', 'label' => 'Status Pembayaran', 'tipe' => 'pilihan', 'wajib' => true,
                    'opsi' => self::gabung(['Draft', 'Menunggu Persetujuan', 'Revisi', 'Disetujui', 'Menunggu Pembayaran', 'Lunas'], Pembayaran::class, 'Status_bayar')],
                ['nama' => 'nomor_perintah', 'kolom' => 'Nomor_perintah', 'label' => 'Nomor Perintah Bayar', 'tipe' => 'teks'],
                ['nama' => 'tanggal_bayar', 'kolom' => 'Tanggal_bayar', 'label' => 'Tanggal Dibayar', 'tipe' => 'tanggal'],
                ['nama' => 'bruto', 'kolom' => 'Bruto', 'label' => 'Nilai Bruto', 'tipe' => 'nominal'],
                ['nama' => 'neto', 'kolom' => 'Neto', 'label' => 'Nilai Netto', 'tipe' => 'nominal'],
                ['nama' => 'referensi', 'kolom' => 'Nomor_referensi', 'label' => 'Nomor Referensi Transfer', 'tipe' => 'teks'],
                ['nama' => 'keuangan', 'kolom' => 'Id_user_keuangan', 'label' => 'Petugas Keuangan', 'tipe' => 'pilihan', 'opsi' => self::opsiPengguna('Keuangan')],
                ['nama' => 'catatan', 'kolom' => 'Catatan_bayar', 'label' => 'Catatan', 'tipe' => 'teksarea'],
            ],
            'sebelum' => function (array $k, array $v, ?Pembayaran $m) {
                // Pembayaran terikat ke jadwal termin paket (foreign key paket + termin)
                if (! TerminPengadaan::where('Id_pengadaan', $k['Id_pengadaan'])->where('Termin_ke', $k['Termin_ke'])->exists()) {
                    throw ValidationException::withMessages(['termin' => 'Termin ini belum ada di jadwal termin paket. Atur jadwal termin lewat Kontrak & SPK.']);
                }
                if (Pembayaran::where('Id_pengadaan', $k['Id_pengadaan'])->where('Termin_ke', $k['Termin_ke'])
                    ->when($m, fn ($q) => $q->whereKeyNot($m->Id_pembayaran))->exists()) {
                    throw ValidationException::withMessages(['termin' => 'Pembayaran untuk termin ini sudah ada.']);
                }
                foreach (['Bruto', 'Neto'] as $kol) {
                    $k[$kol] = $k[$kol] === null ? null : (string) $k[$kol];
                }
                if ($k['Status_bayar'] === 'Lunas') {
                    $k['Tanggal_bayar'] ??= now()->toDateString();
                    $k['Selesai_pada'] = $m?->Selesai_pada ?? now();
                }

                return $k;
            },
            'hapus' => function (Pembayaran $b) {
                DokumenFile::where('Id_pembayaran', $b->Id_pembayaran)->update(['Id_pembayaran' => null]);
                $b->delete();
            },
        ];
    }

    /** Skema CRUD Admin untuk "Notifikasi": model, isian formulir, aturan, dan aksi sesudah simpan/hapus. */
    private static function notifikasi(): array
    {
        return [
            'model' => Notifikasi::class,
            'judul' => fn ($m) => 'Notifikasi ' . $m->Judul,
            'isian' => [
                ['nama' => 'penerima', 'kolom' => 'Id_user', 'label' => 'Penerima', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::opsiPengguna()],
                ['nama' => 'kategori', 'kolom' => 'Kategori', 'label' => 'Kategori', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => self::gabung(['Approval', 'Reminder', 'Informasi'], Notifikasi::class, 'Kategori')],
                ['nama' => 'judul', 'kolom' => 'Judul', 'label' => 'Judul', 'tipe' => 'teks', 'wajib' => true],
                ['nama' => 'dibaca', 'label' => 'Status Baca', 'tipe' => 'pilihan', 'wajib' => true, 'opsi' => ['Belum dibaca', 'Dibaca'],
                    'ambil' => fn ($m) => $m->Dibaca_pada ? 'Dibaca' : 'Belum dibaca'],
                ['nama' => 'pengajuan', 'kolom' => 'Id_pengajuan', 'label' => 'Terkait Permohonan', 'tipe' => 'pilihan', 'opsi' => self::opsiPengajuan()],
                ['nama' => 'pengadaan', 'kolom' => 'Id_pengadaan', 'label' => 'Terkait Paket', 'tipe' => 'pilihan', 'opsi' => self::opsiPaket()],
                ['nama' => 'tautan', 'kolom' => 'Tautan', 'label' => 'Tautan (opsional)', 'tipe' => 'teks', 'lebar' => true],
                ['nama' => 'pesan', 'kolom' => 'Pesan', 'label' => 'Pesan', 'tipe' => 'teksarea', 'wajib' => true],
            ],
            'sebelum' => function (array $k, array $v, ?Notifikasi $m) {
                self::cocokPaket($v);
                $k['Dibaca_pada'] = ($v['dibaca'] ?? '') === 'Dibaca' ? ($m?->Dibaca_pada ?? now()) : null;

                return $k;
            },
        ];
    }
}
