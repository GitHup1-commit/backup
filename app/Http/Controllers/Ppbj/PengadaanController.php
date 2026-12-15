<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Controller;
use App\Models\DokumenFile;
use App\Models\Pengadaan;
use App\Models\PenugasanPP;
use App\Models\PenugasanPPK;
use App\Models\Referensi;
use App\Models\User;
use App\Support\Alur;
use App\Support\Format;
use App\Support\Ppbj\DataPpbj;
use App\Support\Ppk\DataTahap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pencatatan metode pengadaan, penugasan PPK/PP, dan dokumen resmi paket (FR-16, FR-17).
 * "Kirim untuk Review" meneruskan paket ke PP (bila ditugaskan) lalu PPK.
 */
class PengadaanController extends Controller
{
    private const KATEGORI_DOKUMEN = 'Dokumen Resmi';

    use \App\Http\Controllers\Concerns\PaginasiDaftar;

    use \App\Http\Controllers\Concerns\PaginasiDaftar;

    /**
     * Menu Pengadaan = penentuan paket pengadaan (FR-16): daftar alokasi MAK yang siap dipaketkan.
     * Satu MAK dapat dipecah menjadi beberapa paket (seperti Split MAK) melalui tombol "Split Paket".
     */
    public function index(Request $request)
    {
        $semua = collect(PaketPengadaanController::data()['alokasi'])->map(fn (array $a) => $a + [
            'no_surat' => $a['nomor_surat'],
            'tgl_surat' => $a['unit'],
            'nilai_alokasi' => \App\Support\Format::rupiah($a['nilai_permohonan']),
            'nilai_paket' => \App\Support\Format::rupiah($a['total_paket']),
            'nilai_sisa' => \App\Support\Format::rupiah($a['sisa_anggaran']),
            'jumlah_paket' => count($a['paket']) . ' paket',
            // Status per MAK: belum punya paket / sudah punya paket
            'status' => count($a['paket']) > 0 ? 'sudah' : ($a['tidak_dipakai'] ? 'tidak' : 'belum'),
        ]);
        $daftar = $this->paginasiDaftar($request, $semua, ['belum', 'sudah', 'tidak']);

        return view('ppbj.pengadaan.index', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'belum')->count(), 'status' => 'belum', 'label' => "MAK Belum\nDipaketkan"],
                ['jumlah' => $semua->where('status', 'sudah')->count(), 'status' => 'sudah', 'label' => "MAK Sudah\nDipaketkan"],
                ['jumlah' => $semua->where('status', 'tidak')->count(), 'status' => 'tidak', 'label' => "MAK Tidak\nDipakai"],
                ['jumlah' => $semua->count(), 'status' => '', 'label' => "Total\nMAK"],
            ],
        ] + $daftar);
    }

    /** Halaman Metode Pengadaan satu paket: metode, penanggung jawab sesuai nilai paket, vendor, dan dokumen pengadaan. */
    public function show(int $id)
    {
        $pengadaan = DataPpbj::detailPengadaan($id);
        abort_if($pengadaan === null, 404);

        return view('ppbj.pengadaan.show', ['pengadaan' => $pengadaan]);
    }

    /** Simpan draf atau kirim paket untuk reviu: validasi penanggung jawab sesuai nilai paket, tetapkan PP/PPK, lalu ubah status sesuai jalur (Langsung/PP/PPK). */
    public function update(Request $request, int $id)
    {
        $pengadaan = Pengadaan::with('dokumen')->findOrFail($id);

        if (! in_array($pengadaan->Status_pengadaan, [Alur::P_DRAFT, Alur::P_REVISI], true)) {
            return back()->withErrors(['metode_pengadaan' => 'Paket sedang/sudah direviu sehingga tidak dapat diubah.']);
        }

        $kirim = $request->input('aksi', 'kirim') === 'kirim';
        $dokumenLama = $pengadaan->dokumen->where('Kategori_dokumen', self::KATEGORI_DOKUMEN)->isNotEmpty();
        $wajib = $kirim ? 'required' : 'nullable';

        // Jalur reviu ditentukan nilai paket: < Rp50 jt Langsung, Rp50-200 jt PP lalu PPK, > Rp200 jt PPK
        $routing = \App\Support\MetodePengadaan::routing((float) $pengadaan->Nominal_anggaran);

        // Penanggung jawab reviu: langsung | pp:{id} | ppk:{id}. Bila PPK yang dipilih, ia menjadi PPK paket ini.
        // Isian PPK terpisah (id_ppk) hanya ada untuk jalur PP, karena paket direviu ulang oleh PPK setelah PP.
        $penanggung = (string) $request->input('penanggung_jawab', '');
        if (preg_match('/^ppk:(\d+)$/', $penanggung, $m)) {
            $request->merge(['id_ppk' => (int) $m[1]]);
        }

        $validated = $request->validate([
            'penanggung_jawab' => ['nullable', 'string', 'regex:/^(langsung|pp:\d+|ppk:\d+)$/'],
            // Metode diisi manual; jenis pengadaan sudah ditetapkan saat pembentukan paket
            'metode_pengadaan' => [$wajib, 'nullable', Rule::in(Referensi::opsi('Metode Pengadaan'))],
            'vendor' => [$wajib, 'nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'id_ppk' => [($kirim && $routing !== 'Langsung') ? 'required' : 'nullable', 'integer', Rule::exists('users', 'Id_user')],
            'dokumen_resmi' => [($kirim && ! $dokumenLama) ? 'required' : 'nullable', 'array', 'max:10'],
            'dokumen_resmi.*' => ['file', 'mimes:pdf,xlsx,jpg,jpeg', 'max:10240'],
        ], [
            'dokumen_resmi.required' => 'Dokumen pengadaan wajib diunggah sebelum paket dikirim untuk review.',
            'metode_pengadaan.required' => 'Metode pengadaan wajib dipilih.',
            'id_ppk.required' => $routing === 'PP' ? 'Penanggung jawab akhir (PPK) wajib dipilih.' : 'Penanggung jawab PPK wajib dipilih.',
            'penanggung_jawab.regex' => 'Penanggung jawab tidak valid.',
        ]);

        $this->pastikanRole($validated['id_ppk'] ?? null, 'PPK', 'id_ppk');

        // Anggaran akhir tidak lagi diisi; nilai paket = nominal dari Split Paket
        $akhir = 0;
        if ($akhir > 0 && $akhir > (float) $pengadaan->Nominal_anggaran) {
            throw ValidationException::withMessages(['anggaran_akhir' => 'Anggaran akhir tidak boleh melebihi pagu paket (' . Format::rupiah($pengadaan->Nominal_anggaran) . ').']);
        }

        // Penanggung jawab harus sesuai percabangan nominal (< Rp50 jt Langsung, Rp50-200 jt PP, > Rp200 jt PPK)
        $tipeSesuai = ['Langsung' => 'langsung', 'PP' => 'pp', 'PPK' => 'ppk'][$routing];
        $tipeDipilih = $penanggung === '' ? null : explode(':', $penanggung)[0];
        if ($tipeDipilih !== null && $tipeDipilih !== $tipeSesuai) {
            throw ValidationException::withMessages(['penanggung_jawab' => 'Nilai paket ' . Format::rupiah($pengadaan->Nominal_anggaran)
                . ' termasuk "' . \App\Support\MetodePengadaan::labelRouting($routing) . '"; pilih penanggung jawab ' . strtoupper($tipeSesuai === 'langsung' ? 'Pengadaan Langsung' : $tipeSesuai) . '.']);
        }
        $ppDipilih = $tipeDipilih === 'pp' ? (int) explode(':', $penanggung)[1] : null;
        if ($ppDipilih) {
            $this->pastikanRole($ppDipilih, 'PP', 'penanggung_jawab');
        }

        // Rp50-200 juta: PP dipilih PPBJ; bila tidak dipilih, ditunjuk otomatis (PP aktif dengan beban tinjauan paling sedikit)
        $validated['id_pp'] = null;
        if ($routing === 'PP') {
            $validated['id_pp'] = $ppDipilih ?: ($pengadaan->penugasanPP?->Id_user_pp ?: self::pilihPpOtomatis());
            if ($kirim && ! $validated['id_pp']) {
                throw ValidationException::withMessages(['id_pp' => 'Belum ada akun PP aktif untuk meninjau paket Rp50-200 juta. Hubungi Admin.']);
            }
        }

        $daftarPath = \App\Support\Unggah::simpanSemua($request, 'dokumen_resmi', 'dokumen/pengadaan');
        $pathDokumen = $daftarPath[0] ?? null;

        try {
            $p = DB::transaction(function () use ($id, $validated, $pathDokumen, $daftarPath, $kirim, $akhir, $routing) {
                $p = Alur::kunciPaket($id);
                $dariRevisi = $p->Status_pengadaan === Alur::P_REVISI;

                $p->fill([
                    'Metode_pengadaan' => $validated['metode_pengadaan'] ?? $p->Metode_pengadaan,
                    'Nominal_harga_akhir' => $akhir > 0 ? $akhir : null,
                    'Vendor' => $validated['vendor'] ?? $p->Vendor,
                    'Catatan_pengadaan' => $validated['catatan'] ?? null,
                    'Id_user_ppbj' => $p->Id_user_ppbj ?: Auth::id(),
                    'Diperbarui_pada' => now(),
                ]);

                if (! empty($validated['id_ppk'])) {
                    PenugasanPPK::updateOrCreate(['Id_pengadaan' => $p->Id_pengadaan], ['Id_user_ppk' => $validated['id_ppk']]);
                    $p->Id_PPK_assigned = $validated['id_ppk'];
                }

                if (! empty($validated['id_pp'])) {
                    PenugasanPP::updateOrCreate(['Id_pengadaan' => $p->Id_pengadaan], ['Id_user_pp' => $validated['id_pp']]);
                } else {
                    PenugasanPP::where('Id_pengadaan', $p->Id_pengadaan)->delete();
                }

                if ($pathDokumen !== null) {
                    foreach ($daftarPath as $pathDokumen) {
                        DokumenFile::create([
                            'Id_pengadaan' => $p->Id_pengadaan,
                            'Id_pengajuan' => $p->Id_pengajuan,
                            'Tanggal_dokumen' => now()->toDateString(),
                            'File_path' => $pathDokumen,
                            'Kategori_dokumen' => self::KATEGORI_DOKUMEN,
                        ]);
                    }
                }

                if ($kirim) {
                    if ($dariRevisi) {
                        $p->Versi_pengadaan = (int) $p->Versi_pengadaan + 1;
                    }

                    $p->Status_pengadaan = match ($routing) {
                        'Langsung' => Alur::P_KONTRAK,
                        'PP' => Alur::P_REVIEW_PP,
                        default => Alur::P_REVIEW_PPK,
                    };
                }

                $p->save();
                $p->load('pengajuan');

                if ($kirim) {
                    Alur::log('Pengadaan', 'Kirim Review', "Paket {$p->kode()} ({$p->Metode_pengadaan}) diproses dengan routing " . \App\Support\MetodePengadaan::labelRouting($routing) . " versi {$p->Versi_pengadaan}.", $p->Id_pengajuan, $p->Id_pengadaan);

                    if ($p->Status_pengadaan === Alur::P_KONTRAK) {
                        // < Rp50 juta: Pengadaan Langsung, tanpa reviu PP/PPK
                    } elseif ($p->Status_pengadaan === Alur::P_REVIEW_PP) {
                        Alur::notifikasi($validated['id_pp'], 'Dokumen Pengadaan Menunggu Review PP', "Paket {$p->kode()} - {$p->pengajuan?->Judul_surat} ditugaskan kepada Anda untuk direviu.", [
                            'pengadaan' => $p->Id_pengadaan, 'pengajuan' => $p->Id_pengajuan, 'tautan' => route('pp.pengadaan.show', $p->Id_pengadaan),
                        ]);
                    } else {
                        Alur::notifikasi($validated['id_ppk'], 'Dokumen Pengadaan Menunggu Review PPK', "Paket {$p->kode()} - {$p->pengajuan?->Judul_surat} ditugaskan kepada Anda untuk direviu dan ditandatangani.", [
                            'pengadaan' => $p->Id_pengadaan, 'pengajuan' => $p->Id_pengajuan, 'tautan' => route('ppk.pengadaan.show', $p->Id_pengadaan),
                        ]);
                    }
                } else {
                    Alur::log('Pengadaan', 'Simpan Draf Paket', "Draf metode paket {$p->kode()} disimpan.", $p->Id_pengajuan, $p->Id_pengadaan);
                }

                return $p;
            });
        } catch (Throwable $exception) {
            if ($pathDokumen !== null) {
                Storage::disk('public')->delete($daftarPath);
            }

            throw $exception;
        }

        return redirect()
            ->route($kirim ? 'ppbj.dashboard' : 'ppbj.pengadaan.show', $kirim ? [] : $id)
            ->with('success', $kirim ? "Paket {$p->kode()} dikirim untuk review." : 'Draf paket pengadaan disimpan.');
    }

    /** Lihat Permohonan: Detail Permohonan beserta memo dan alokasi MAK (tampilan tahap 5) */
    public function permohonan(int $id)
    {
        $pengadaan = Pengadaan::with('pengajuan')->findOrFail($id);

        return view(
            'ppk.tracking.tahap.memo',
            DataTahap::memo($pengadaan->pengajuan) + [
                'tampilKeputusan' => true,
                'layoutRole' => 'ppbj',
                'menuAktif' => 'dashboard',
                'urlKembali' => route('ppbj.pengadaan.show', $id),
            ]
        );
    }

    /** Pastikan pengguna yang dipilih memiliki role yang diharapkan (PP atau PPK); bila tidak, lempar error validasi pada field terkait. */
    private function pastikanRole(?int $idUser, string $role, string $field): void
    {
        if ($idUser && User::where('Id_user', $idUser)->first()?->namaRole() !== $role) {
            throw ValidationException::withMessages([$field => "Pengguna yang dipilih bukan {$role}."]);
        }
    }

    /** PP aktif dengan jumlah paket dalam tinjauan paling sedikit (penunjukan otomatis) */
    public static function pilihPpOtomatis(): ?int
    {
        $pp = Alur::penggunaRole('PP');
        if ($pp->isEmpty()) {
            return null;
        }

        $beban = \App\Models\PenugasanPP::query()
            ->whereIn('Id_user_pp', $pp->pluck('Id_user'))
            ->whereHas('pengadaan', fn ($q) => $q->whereNotIn('Status_pengadaan', [Alur::P_SELESAI, Alur::P_DIBATALKAN]))
            ->selectRaw('"Id_user_pp", count(*) as jumlah')
            ->groupBy('Id_user_pp')
            ->pluck('jumlah', 'Id_user_pp');

        return $pp->sortBy(fn ($u) => [(int) ($beban[$u->Id_user] ?? 0), $u->Id_user])->first()->Id_user;
    }
}
