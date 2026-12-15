<?php

namespace App\Support;

use App\Models\LogAktivitas;
use App\Models\Notifikasi;
use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\RiwayatApproval;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Pusat aturan alur SIMPATIK-PBJ: daftar status, perpindahan tahap, notifikasi, dan log aktivitas.
 *
 * Alur pengajuan (pengajuan_surat.Status_surat):
 *   Draft -> Menunggu Persetujuan Awal (Wadir 2 & PPK paralel) -> Disetujui Wadir 2 & PPK (Perencanaan menetapkan/split MAK)
 *   -> Menunggu Memo (Wadir 2 & PPK menerbitkan memo) -> Diproses PPBJ -> Selesai
 *   Cabang: Revisi / Ditolak (kembali ke pemohon), Dibatalkan (force cancel Super Admin).
 *
 * Alur paket (pengadaan.Status_pengadaan):
 *   Draft PPBJ -> Review PP -> Review PPK -> Menunggu Kontrak -> Menunggu Pengiriman -> Barang Diterima
 *   -> Persetujuan Pembayaran (Wadir 2 & PPK paralel) -> Siap Perintah Bayar -> Proses Pembayaran -> Selesai
 *   Cabang: Revisi (dikembalikan PPK), Dibatalkan.
 */
class Alur
{
    // ----- Status pengajuan -----
    public const DRAFT = 'Draft';
    public const MENUNGGU = 'Menunggu Persetujuan Awal';
    public const REVISI = 'Revisi';
    public const DITOLAK = 'Ditolak';
    public const DISETUJUI_AWAL = 'Disetujui Wadir 2 & PPK';
    public const MENUNGGU_MEMO = 'Menunggu Memo';
    public const DIPROSES_PPBJ = 'Diproses PPBJ';
    public const SELESAI = 'Selesai';
    public const DIBATALKAN = 'Dibatalkan';

    // ----- Status paket pengadaan -----
    public const P_DRAFT = 'Draft PPBJ';
    public const P_REVIEW_PP = 'Review PP';
    public const P_REVIEW_PPK = 'Review PPK';
    public const P_REVISI = 'Revisi';
    public const P_KONTRAK = 'Menunggu Kontrak';
    public const P_PENGIRIMAN = 'Menunggu Pengiriman';
    public const P_DITERIMA = 'Barang Diterima';
    public const P_PERSETUJUAN_BAYAR = 'Persetujuan Pembayaran';
    public const P_SIAP_PERINTAH = 'Siap Perintah Bayar';
    public const P_PEMBAYARAN = 'Proses Pembayaran';
    public const P_SELESAI = 'Selesai';
    public const P_DIBATALKAN = 'Dibatalkan';

    /** Urutan status paket (untuk menghitung kemajuan) */
    public const URUTAN_PAKET = [
        self::P_DRAFT => 1, self::P_REVISI => 1, self::P_REVIEW_PP => 2, self::P_REVIEW_PPK => 3,
        self::P_KONTRAK => 4, self::P_PENGIRIMAN => 5, self::P_DITERIMA => 6, self::P_PERSETUJUAN_BAYAR => 7,
        self::P_SIAP_PERINTAH => 8, self::P_PEMBAYARAN => 9, self::P_SELESAI => 10,
    ];

    /** Pengajuan yang masih "aktif" di alur (belum selesai / dibatalkan / ditolak) */
    public const PENGAJUAN_AKTIF = [self::MENUNGGU, self::DISETUJUI_AWAL, self::MENUNGGU_MEMO, self::DIPROSES_PPBJ];

    /** Batas nilai pengadaan langsung yang wajib direviu PP sebelum PPK (Perpres 16/2018 jo. 12/2021) */
    public const BATAS_PENGADAAN_LANGSUNG = 200000000;

    // =====================================================================
    // Notifikasi & log
    // =====================================================================

    /** Kirim notifikasi ke satu atau beberapa pengguna */
    public static function notifikasi(iterable|int|null $penerima, string $judul, string $pesan, array $opsi = []): void
    {
        $daftar = collect(is_iterable($penerima) ? $penerima : [$penerima])
            ->map(fn ($u) => $u instanceof User ? $u->Id_user : $u)
            ->filter()
            ->unique();

        foreach ($daftar as $idUser) {
            Notifikasi::create([
                'Id_user' => $idUser,
                'Id_pengajuan' => $opsi['pengajuan'] ?? null,
                'Id_pengadaan' => $opsi['pengadaan'] ?? null,
                'Kategori' => $opsi['kategori'] ?? 'Approval',
                'Judul' => $judul,
                'Pesan' => $pesan,
                'Icon' => $opsi['icon'] ?? 'approval',
                'Tautan' => $tautan = is_callable($opsi['tautan'] ?? null) ? ($opsi['tautan'])($idUser) : ($opsi['tautan'] ?? null),
            ]);

            // Salinan ke email (opsional). Masuk antrean agar proses tidak menunggu SMTP; kegagalan tidak menghentikan alur.
            if (config('simpatik.email_notifikasi')) {
                try {
                    $user = User::find($idUser);
                    if ($user?->Email_user) {
                        \Illuminate\Support\Facades\Mail::to($user->Email_user)
                            ->queue(new \App\Mail\NotifikasiSimpatik($judul, $pesan, $tautan, (string) $user->Nama_lengkap));
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
    }

    /** Kirim notifikasi ke semua pengguna aktif dengan role tertentu */
    public static function notifikasiRole(string $namaRole, string $judul, string $pesan, array $opsi = []): void
    {
        self::notifikasi(self::penggunaRole($namaRole)->pluck('Id_user'), $judul, $pesan, $opsi);
    }

    /** Pengguna aktif pada satu role */
    public static function penggunaRole(string $namaRole): Collection
    {
        $idRole = Role::where('Nama_role', $namaRole)->value('Id_role');

        if (! $idRole) {
            return collect();
        }

        return User::where('Id_role', $idRole)
            ->where('Status_user', 'Aktif')
            ->orderBy('Nama_lengkap')
            ->get();
    }

    /** Catat aktivitas ke log audit */
    public static function log(string $modul, string $aksi, ?string $keterangan = null, ?int $idPengajuan = null, ?int $idPengadaan = null): void
    {
        LogAktivitas::create([
            'Id_user' => Auth::id(),
            'Id_pengajuan' => $idPengajuan,
            'Id_pengadaan' => $idPengadaan,
            'Modul' => $modul,
            'Aksi' => $aksi,
            'Keterangan' => $keterangan,
            'Ip_address' => request()?->ip(),
            'Waktu' => now(),
        ]);
    }

    /** Simpan satu baris riwayat approval */
    public static function catatApproval(array $data): RiwayatApproval
    {
        return RiwayatApproval::create($data + [
            'Id_user_approver' => Auth::id(),
            'Id_user_uploader' => Auth::id(),
            'Tanggal_approval' => now()->toDateString(),
        ]);
    }

    // =====================================================================
    // Approval
    // =====================================================================

    /** Approval terakhir pada versi pengajuan aktif untuk satu tahapan */
    public static function approvalPengajuan(PengajuanSurat $pengajuan, string $tahapan): ?RiwayatApproval
    {
        return RiwayatApproval::with('approver')
            ->where('Id_pengajuan', $pengajuan->Id_pengajuan)
            ->where('Versi_pengajuan', (int) ($pengajuan->Versi_pengajuan ?? 1))
            ->where('Tahapan_approval', $tahapan)
            ->orderByDesc('Id_approval')
            ->first();
    }

    /** Approval terakhir pada versi paket aktif untuk satu tahapan (opsional dibatasi termin melalui Versi_pengajuan) */
    public static function approvalPengadaan(Pengadaan $pengadaan, string $tahapan, ?int $termin = null, bool $semuaVersi = false): ?RiwayatApproval
    {
        return RiwayatApproval::with('approver')
            ->where('Id_pengadaan', $pengadaan->Id_pengadaan)
            ->when(! $semuaVersi, fn ($q) => $q->where('Versi_pengadaan', (int) ($pengadaan->Versi_pengadaan ?? 1)))
            ->where('Tahapan_approval', $tahapan)
            ->when($termin !== null, fn ($q) => $q->where('Versi_pengajuan', $termin))
            ->orderByDesc('Id_approval')
            ->first();
    }

    /** Status kartu persetujuan (menunggu | disetujui | ditolak | revisi) dari baris approval */
    public static function statusKartu(?RiwayatApproval $approval): string
    {
        return match ($approval?->Status_approval) {
            'Disetujui' => 'disetujui',
            'Ditolak' => 'ditolak',
            'Revisi' => 'revisi',
            default => 'menunggu',
        };
    }

    /** Data kartu persetujuan untuk komponen x-unit.kartu-persetujuan */
    public static function kartu(string $judul, string $subjudul, ?RiwayatApproval $approval, string $bawaanPj = '-'): array
    {
        return [
            'judul' => $judul,
            'subjudul' => $subjudul,
            'status' => self::statusKartu($approval),
            'penanggung_jawab' => $approval?->approver?->Nama_lengkap ?? $bawaanPj,
            'waktu' => $approval ? Format::tanggal($approval->Tanggal_approval, 'd F Y') : 'Belum diputuskan',
        ];
    }

    // =====================================================================
    // Perpindahan status otomatis
    // =====================================================================

    /** Termin yang sedang diproses: termin lunas + 1 (dibatasi jumlah termin) */
    public static function terminAktif(Pengadaan $pengadaan): int
    {
        $lunas = $pengadaan->pembayaran()->where('Status_bayar', 'Lunas')->count();

        return min(max(1, (int) ($pengadaan->Jumlah_termin ?: 1)), $lunas + 1);
    }

    /** Tandai pengajuan selesai jika seluruh alokasi sudah berpaket dan seluruh paket selesai */
    /** Sisa nilai permohonan yang belum dibagi ke paket (paket batal tidak dihitung) */
    public static function sisaAnggaran(PengajuanSurat $pengajuan): float
    {
        $terpakai = (float) $pengajuan->pengadaan()->where('Status_pengadaan', '<>', self::P_DIBATALKAN)->sum('Nominal_anggaran');

        return max(0, $pengajuan->nominalAngka() - $terpakai);
    }

    /** Tandai permohonan Selesai bila seluruh MAK sudah berpaket atau tidak dipakai dan seluruh paket aktif sudah selesai; kabari User Unit. */
    public static function periksaPengajuanSelesai(PengajuanSurat $pengajuan): void
    {
        $paket = $pengajuan->pengadaan()->where('Status_pengadaan', '<>', self::P_DIBATALKAN)->get();

        if ($paket->isEmpty() || $paket->contains(fn ($p) => $p->Status_pengadaan !== self::P_SELESAI)) {
            return;
        }

        // MAK tanpa paket hanya boleh ada bila ditandai "Tidak Dipakai" atau anggaran permohonan sudah habis dipaketkan
        $alokasiTanpaPaket = $pengajuan->alokasiMak()
            ->where(fn ($q) => $q->whereNull('Status_alokasi')->orWhere('Status_alokasi', '<>', \App\Models\AlokasiMak::TIDAK_DIPAKAI))
            ->whereDoesntHave('pengadaan', fn ($q) => $q->where('Status_pengadaan', '<>', self::P_DIBATALKAN))
            ->exists();

        if ($alokasiTanpaPaket && self::sisaAnggaran($pengajuan) > 0) {
            return;
        }

        $pengajuan->update(['Status_surat' => self::SELESAI]);

        self::notifikasi($pengajuan->Id_user_pemohon, 'Pengadaan Selesai', "Seluruh proses pengadaan untuk permohonan {$pengajuan->No_surat} telah selesai.", [
            'pengajuan' => $pengajuan->Id_pengajuan,
            'kategori' => 'Approval',
            'tautan' => route('unit.permohonan.show', $pengajuan->Id_pengajuan),
        ]);
    }

    // =====================================================================
    // Tracking 10 tahap
    // =====================================================================

    /** Nomor tahap aktif 1-10 (11 = semua selesai) untuk satu pengajuan */
    public static function tahapAktif(PengajuanSurat $pengajuan): int
    {
        return match ($pengajuan->Status_surat) {
            self::DRAFT => 1,
            self::MENUNGGU, self::REVISI, self::DITOLAK => 2,
            self::DISETUJUI_AWAL => 3,
            self::MENUNGGU_MEMO => 4,
            self::SELESAI => 11,
            self::DIPROSES_PPBJ, self::DIBATALKAN => self::tahapDariPaket($pengajuan),
            default => 1,
        };
    }

    /** Tahap dari paket paling lambat (5-11) */
    public static function tahapDariPaket(PengajuanSurat $pengajuan): int
    {
        $paket = $pengajuan->pengadaan->where('Status_pengadaan', '<>', self::P_DIBATALKAN);

        if ($paket->isEmpty()) {
            return 5;
        }

        return $paket->map(fn (Pengadaan $p) => self::tahapPaket($p))->min();
    }

    /** Tahap tracking untuk satu paket */
    public static function tahapPaket(Pengadaan $p): int
    {
        return match ($p->Status_pengadaan) {
            self::P_DRAFT, self::P_REVISI => 5,
            self::P_REVIEW_PP, self::P_REVIEW_PPK => 6,
            self::P_KONTRAK => 7,
            self::P_PENGIRIMAN => 8,
            self::P_DITERIMA, self::P_PERSETUJUAN_BAYAR, self::P_SIAP_PERINTAH => 9,
            self::P_PEMBAYARAN => 10,
            self::P_SELESAI => 11,
            default => 5,
        };
    }

    /** Paket yang mewakili pengajuan pada tahap 5-10 (paket paling lambat; bila tidak ada, null) */
    public static function paketUtama(PengajuanSurat $pengajuan): ?Pengadaan
    {
        return $pengajuan->pengadaan
            ->where('Status_pengadaan', '<>', self::P_DIBATALKAN)
            ->sortBy(fn (Pengadaan $p) => self::tahapPaket($p) * 100000 + $p->Id_pengadaan)
            ->first()
            ?? $pengajuan->pengadaan->sortBy('Id_pengadaan')->first();
    }

    /** Waktu log terakhir untuk satu aksi pada pengajuan (dipakai teks "Selesai pada ...") */
    public static function waktuLog(PengajuanSurat $pengajuan, array $aksi, ?int $idPaket = null): ?string
    {
        $waktu = LogAktivitas::query()
            ->when($idPaket !== null,
                fn ($q) => $q->where('Id_pengadaan', $idPaket),
                fn ($q) => $q->where(function ($q) use ($pengajuan) {
                    $q->where('Id_pengajuan', $pengajuan->Id_pengajuan)
                        ->orWhereIn('Id_pengadaan', $pengajuan->pengadaan->pluck('Id_pengadaan'));
                }))
            ->whereIn('Aksi', $aksi)
            ->max('Waktu');

        return $waktu ? Format::tanggal($waktu, 'd M Y - H:i') . ' WIB' : null;
    }

    /**
     * Sepuluh tahap "Alur Perjalanan Pengadaan" untuk satu pengajuan.
     * Kunci tiap tahap: nomor, judul, pelaku, peran, state (selesai | aktif | menunggu), teks.
     */
    public static function alur(PengajuanSurat $pengajuan, ?Pengadaan $paketDipilih = null): array
    {
        $pengajuan->loadMissing(['pemohon', 'pengadaan.penugasanPPK.petugas']);
        // Tracking per paket: tahap 5-10 mengikuti paket yang dipilih (bila ada)
        $aktif = $paketDipilih && in_array($pengajuan->Status_surat, [self::DIPROSES_PPBJ, self::SELESAI, self::DIBATALKAN], true)
            ? ($paketDipilih->Status_pengadaan === self::P_DIBATALKAN ? 5 : self::tahapPaket($paketDipilih))
            : self::tahapAktif($pengajuan);
        $paket = $paketDipilih ?? self::paketUtama($pengajuan);
        $routing = $paket ? MetodePengadaan::routing($paket->Nominal_harga_akhir ?? $paket->Nominal_anggaran) : null;

        $wadir = self::approvalPengajuan($pengajuan, 'Wadir 2');
        $perencanaan = self::approvalPengajuan($pengajuan, 'Perencanaan');

        // [judul, pelaku, aksi log penanda selesai, teks saat berjalan]
        $tahap = [
            1 => ['Permohonan Diajukan', ($pengajuan->pemohon?->Nama_lengkap ?? '-') . ' / Unit Pengusul', ['Kirim Permohonan'], 'Permohonan masih berupa draf.'],
            2 => ['Persetujuan Wadir 2 dan PPK', ($wadir?->approver?->Nama_lengkap ?? 'Wadir 2') . ' / Wadir 2 & PPK', ['Persetujuan Awal Lengkap'], match ($pengajuan->Status_surat) {
                self::REVISI => 'Permohonan dikembalikan untuk revisi.',
                self::DITOLAK => 'Permohonan ditolak.',
                default => 'Menunggu persetujuan Wadir 2 dan PPK.',
            }],
            3 => ['Perencanaan/MAK', ($perencanaan?->approver?->Nama_lengkap ?? 'Tim') . ' / Perencanaan', ['Penetapan MAK'], 'Perencanaan sedang menetapkan MAK.'],
            4 => ['Memo Wadir 2 dan PPK', 'Wadir 2 & PPK', ['Memo Lengkap'], 'Menunggu memo Wadir 2 dan PPK sebelum diteruskan ke PPBJ.'],
            5 => ['PPBJ', 'PPBJ / Pokja', ['Kirim Review'], 'PPBJ menyusun paket, metode, dan dokumen pengadaan.'],
            6 => ['Review PP/PPK', match ($routing) {
                'Langsung' => 'Pengadaan Langsung (<Rp50 juta, tanpa reviu)',
                'PP' => 'Direviu PP lalu PPK (Rp50-200 juta)',
                'PPK' => 'Direviu PPK (>Rp200 juta)',
                default => 'Routing sesuai nilai pengadaan',
            }, ['Review PPK Disetujui', 'Review PP Disetujui', 'Kirim Review'], $paket ? 'Posisi saat ini: ' . self::posisiPaket($paket) . '.' : 'Dokumen pengadaan sedang direviu PP/PPK.'],
            7 => ['Proses Pengadaan dan Kontrak/SPK', $paket?->Vendor ?: 'Vendor', ['Unggah Kontrak'], 'Menunggu kontrak/SPK diunggah PPBJ.'],
            8 => ['Pengiriman dan Penerimaan Barang', 'Perlengkapan', ['Penerimaan Barang'], $paket?->Target_pengiriman ? 'Target pengiriman ' . Format::tanggal($paket->Target_pengiriman) . '.' : 'Menunggu barang diterima.'],
            9 => ['Dokumen, Persetujuan, dan Proses Pembayaran', 'PPBJ, Wadir 2 & PPK', ['Terbitkan Perintah Bayar'], 'Dokumen pembayaran sedang diproses.'],
            10 => ['Pembayaran Selesai', 'Keuangan', ['Realisasi Pembayaran'], 'Menunggu realisasi pembayaran oleh Keuangan.'],
        ];

        $hasil = [];

        foreach ($tahap as $nomor => [$judul, $pelaku, $aksiLog, $teksAktif]) {
            $state = $nomor < $aktif ? 'selesai' : ($nomor === $aktif ? 'aktif' : 'menunggu');

            if (($pengajuan->Status_surat === self::DIBATALKAN || $paketDipilih?->Status_pengadaan === self::P_DIBATALKAN) && $nomor >= $aktif) {
                $state = $nomor === $aktif ? 'aktif' : 'menunggu';
                $teksAktif = 'Pengadaan dibatalkan oleh Super Admin.';
            }

            $teks = match ($state) {
                'selesai' => ($nomor === 1 ? 'Diajukan pada ' : 'Selesai pada ') . (self::waktuLog($pengajuan, $aksiLog, $nomor >= 5 && $paketDipilih ? $paketDipilih->Id_pengadaan : null) ?? Format::tanggal($pengajuan->Tanggal_surat)),
                'aktif' => $teksAktif,
                default => 'Yang akan datang',
            };

            $hasil[] = [
                'nomor' => $nomor,
                'judul' => $judul,
                'pelaku' => $pelaku,
                'peran' => $pelaku,
                'state' => $state,
                'teks' => $teks,
            ];
        }

        return $hasil;
    }

    /** Status ringkas pengajuan untuk tabel (draft | menunggu | diproses | selesai | revisi | ditolak | dibatalkan) */
    public static function statusRingkas(?string $statusSurat): string
    {
        return match ($statusSurat) {
            self::DRAFT => 'draft',
            self::MENUNGGU => 'menunggu',
            self::REVISI => 'revisi',
            self::DITOLAK => 'ditolak',
            self::SELESAI => 'selesai',
            self::DIBATALKAN => 'ditolak',
            default => 'diproses',
        };
    }

    /** Nomor berikutnya untuk dokumen berpola, contoh PP/PBJ/2026/0007 */
    public static function nomor(string $awalan, int $id): string
    {
        return sprintf('%s/%s/%04d', $awalan, now()->format('Y'), $id);
    }

    /** Jalankan dalam transaksi dan kunci baris paket */
    public static function kunciPaket(int $id): Pengadaan
    {
        return Pengadaan::where('Id_pengadaan', $id)->lockForUpdate()->firstOrFail();
    }

    /** Jalankan fungsi di dalam transaksi database. */
    public static function transaksi(callable $fn): mixed
    {
        return DB::transaction($fn);
    }

    /**
     * Posisi proses paket saat ini: siapa yang sedang memegang paket (indikator untuk PPBJ, PP, PPK).
     */
    public static function posisiPaket(Pengadaan $p): string
    {
        $termin = $p->Status_pengadaan === self::P_PERSETUJUAN_BAYAR ? self::terminAktif($p) : 1;

        return match ($p->Status_pengadaan) {
            self::P_DRAFT => 'Disusun PPBJ',
            self::P_REVISI => 'Revisi di PPBJ',
            self::P_REVIEW_PP => 'Review di PP',
            self::P_REVIEW_PPK => 'Review di PPK',
            self::P_KONTRAK => 'Kontrak/SPK di PPBJ',
            self::P_PENGIRIMAN => 'Pengiriman Barang',
            self::P_DITERIMA => 'Dokumen Bayar di PPBJ',
            self::P_PERSETUJUAN_BAYAR => self::posisiPersetujuanBayar($p, $termin),
            self::P_SIAP_PERINTAH => 'Perintah Bayar di PPBJ',
            self::P_PEMBAYARAN => 'Pembayaran di Keuangan',
            self::P_SELESAI => 'Selesai',
            self::P_DIBATALKAN => 'Dibatalkan',
            default => $p->Status_pengadaan,
        };
    }

    /** Persetujuan pembayaran: tampilkan pihak yang belum mengunggah memo */
    private static function posisiPersetujuanBayar(Pengadaan $p, int $termin): string
    {
        $sudah = RiwayatApproval::where('Id_pengadaan', $p->Id_pengadaan)
            ->whereIn('Tahapan_approval', ['Pembayaran Wadir 2', 'Pembayaran PPK'])
            ->where('Versi_pengajuan', $termin)
            ->where('Versi_pengadaan', (int) $p->Versi_pengadaan)
            ->where('Status_approval', 'Disetujui')
            ->pluck('Tahapan_approval')->all();

        $belum = array_values(array_filter(['Wadir 2', 'PPK'], fn ($r) => ! in_array('Pembayaran ' . $r, $sudah, true)));

        return $belum === [] ? 'Persetujuan Bayar' : 'Persetujuan ' . implode(' & ', $belum);
    }

    /**
     * Pilihan tracking per paket: alokasi MAK pada pengajuan beserta paket-paketnya.
     * Bentuk: [['id' => idAlokasi, 'mak' => label, 'nominal' => rupiah, 'paket' => [['id','kode','jenis','nilai','posisi'], ...]], ...]
     */
    public static function pilihanPaket(PengajuanSurat $pengajuan): array
    {
        $pengajuan->loadMissing(['alokasiMak.mak', 'pengadaan']);

        return $pengajuan->alokasiMak->sortBy('Urutan_alokasi')->map(fn ($a) => [
            'id' => $a->Id_alokasi,
            'mak' => $a->mak ? $a->mak->Kode_MAK . ' - ' . $a->mak->Nama_MAK : 'MAK belum ditetapkan',
            'nominal' => count($pengajuan->pengadaan->where('Id_alokasi', $a->Id_alokasi)) . ' paket',
            'paket' => $pengajuan->pengadaan->where('Id_alokasi', $a->Id_alokasi)->sortBy('Id_pengadaan')->map(fn (Pengadaan $p) => [
                'id' => $p->Id_pengadaan,
                'kode' => $p->kode(),
                'jenis' => $p->Jenis_pengadaan,
                'nilai' => Format::rupiah($p->Nominal_harga_akhir ?? $p->Nominal_anggaran),
                'posisi' => self::posisiPaket($p),
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * Paket yang dipilih untuk tracking:
     * 1) dari ?paket= (lalu diingat di sesi per permohonan),
     * 2) pilihan terakhir yang diingat di sesi (mis. setelah membuka detail tahap lalu kembali),
     * 3) bawaan: paket pertama dari MAK pertama, agar timeline langsung menunjukkan posisi sebenarnya.
     */
    public static function paketDipilih(PengajuanSurat $pengajuan, mixed $id): ?Pengadaan
    {
        $pengajuan->loadMissing(['pengadaan', 'alokasiMak']);
        $kunci = 'tracking_paket.' . $pengajuan->Id_pengajuan;

        if ($id && ($paket = $pengajuan->pengadaan->firstWhere('Id_pengadaan', (int) $id))) {
            session([$kunci => $paket->Id_pengadaan]);

            return $paket;
        }

        $ingat = session($kunci);
        if ($ingat && ($paket = $pengajuan->pengadaan->firstWhere('Id_pengadaan', (int) $ingat))) {
            return $paket;
        }

        $urutan = $pengajuan->alokasiMak->pluck('Urutan_alokasi', 'Id_alokasi');

        return $pengajuan->pengadaan
            ->sortBy(fn (Pengadaan $p) => [(int) ($urutan[$p->Id_alokasi] ?? 999), $p->Id_pengadaan])
            ->first();
    }
}
