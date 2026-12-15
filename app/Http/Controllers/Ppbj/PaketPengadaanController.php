<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Controller;
use App\Models\AlokasiMak;
use App\Models\Pengadaan;
use App\Models\Referensi;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pembentukan paket pengadaan dari alokasi MAK (FR-16): PPBJ memecah satu alokasi menjadi satu atau
 * beberapa paket menurut jenis pengadaan (Barang / Jasa / Konstruksi).
 */
class PaketPengadaanController extends Controller
{
    /** Menu lama "Paket Pengadaan" kini menyatu di Dashboard PPBJ */
    public function index()
    {
        return redirect()->route('ppbj.pengadaan.index');
    }

    /**
     * Tandai MAK tidak dipakai (anggaran sudah cukup dipaketkan di MAK lain) atau pakai kembali.
     * MAK yang ditandai tidak menghalangi permohonan berstatus Selesai.
     */
    public function tandaiTidakDipakai(Request $request, int $id)
    {
        $alokasi = AlokasiMak::with('pengajuan')->findOrFail($id);
        abort_unless($alokasi->pengajuan?->Status_surat === Alur::DIPROSES_PPBJ, 403);
        $pakaiKembali = $request->boolean('pakai_kembali');

        if (! $pakaiKembali) {
            $request->validate(['catatan_alokasi' => ['required', 'string', 'max:500']], [], ['catatan_alokasi' => 'alasan']);
            if ($alokasi->pengadaan()->where('Status_pengadaan', '<>', Alur::P_DIBATALKAN)->exists()) {
                return back()->withErrors(['catatan_alokasi' => 'MAK ini sudah memiliki paket sehingga tidak dapat ditandai tidak dipakai.']);
            }
        }

        $alokasi->update([
            'Status_alokasi' => $pakaiKembali ? null : AlokasiMak::TIDAK_DIPAKAI,
            'Catatan_alokasi' => $pakaiKembali ? null : $request->input('catatan_alokasi'),
        ]);
        $kode = $alokasi->mak?->Kode_MAK ?? $alokasi->Id_alokasi;
        Alur::log('PPBJ', $pakaiKembali ? 'MAK Dipakai Kembali' : 'MAK Tidak Dipakai', "MAK {$kode} pada permohonan {$alokasi->pengajuan->No_surat} "
            . ($pakaiKembali ? 'dipakai kembali.' : 'ditandai tidak dipakai: ' . $request->input('catatan_alokasi')), $alokasi->Id_pengajuan);
        Alur::periksaPengajuanSelesai($alokasi->pengajuan->fresh());

        return redirect()->route('ppbj.pengadaan.index')->with('success', $pakaiKembali ? "MAK {$kode} dipakai kembali." : "MAK {$kode} ditandai tidak dipakai.");
    }

    /** Data daftar alokasi MAK + paket untuk Dashboard PPBJ */
    public static function data(): array
    {
        $alokasi = AlokasiMak::query()
            ->with(['mak', 'pengajuan.pemohon', 'pengajuan.pengadaan', 'pengadaan'])
            ->whereNotNull('Id_MAK')
            ->whereHas('pengajuan', fn ($q) => $q->whereIn('Status_surat', [Alur::DIPROSES_PPBJ, Alur::SELESAI]))
            ->orderByDesc('Id_pengajuan')
            ->orderBy('Urutan_alokasi')
            ->get()
            ->map(function (AlokasiMak $item) {
                $paket = $item->pengadaan->where('Status_pengadaan', '<>', Alur::P_DIBATALKAN);
                $terpakai = (float) $paket->sum('Nominal_anggaran');
                // Batas anggaran = nilai permohonan User Unit, berlaku untuk seluruh MAK pada permohonan
                $nilaiPermohonan = (float) $item->pengajuan->nominalAngka();
                $terpakaiPermohonan = self::terpakaiPermohonan($item->pengajuan);

                return [
                    'id' => $item->Id_alokasi,
                    'nomor_surat' => $item->pengajuan->No_surat,
                    'judul' => $item->pengajuan->Judul_surat,
                    'unit' => $item->pengajuan->Asal_surat ?: '-',
                    'mak' => $item->mak->Kode_MAK . ' - ' . $item->mak->Nama_MAK,
                    'jenis_anggaran' => $item->mak->Jenis_anggaran,
                    'nominal_alokasi' => $nilaiPermohonan,
                    'nilai_permohonan' => $nilaiPermohonan,
                    'total_paket' => $terpakai,
                    'total_paket_permohonan' => $terpakaiPermohonan,
                    'sisa_anggaran' => $nilaiPermohonan - $terpakaiPermohonan,
                    'jumlah_mak' => $item->pengajuan->alokasiMak()->count(),
                    'tidak_dipakai' => $item->tidakDipakai(),
                    'catatan_alokasi' => $item->Catatan_alokasi,
                    'paket' => $item->pengadaan->sortBy('Id_pengadaan')->map(fn (Pengadaan $p) => [
                        'id' => $p->Id_pengadaan,
                        'kode' => $p->kode(),
                        'jenis' => $p->Jenis_pengadaan,
                        'nilai' => Format::rupiah($p->Nominal_anggaran),
                        'nominal' => (float) $p->Nominal_anggaran,
                        'status' => $p->Status_pengadaan,
                        'posisi' => Alur::posisiPaket($p),
                        'bisa_hapus' => $p->Status_pengadaan === Alur::P_DRAFT,
                    ])->values()->all(),
                ];
            });

        return [
            'alokasi' => $alokasi,
            'opsiJenis' => Referensi::opsi('Jenis Pengadaan'),
        ];
    }

    /** Total nilai paket (selain yang dibatalkan) dari seluruh MAK pada satu permohonan */
    public static function terpakaiPermohonan(\App\Models\PengajuanSurat $pengajuan): float
    {
        return (float) $pengajuan->pengadaan()->where('Status_pengadaan', '<>', Alur::P_DIBATALKAN)->sum('Nominal_anggaran');
    }

    /** Halaman Split Paket: memecah satu alokasi MAK menjadi beberapa paket pengadaan */
    public function split(int $id)
    {
        $alokasi = collect(self::data()['alokasi'])->firstWhere('id', $id);
        abort_if($alokasi === null, 404);

        $model = AlokasiMak::with('pengajuan')->findOrFail($id);

        return view('ppbj.paket.split', [
            'alokasi' => $alokasi,
            'opsiJenis' => Referensi::opsi('Jenis Pengadaan'),
            'bisaUbah' => $model->pengajuan->Status_surat === Alur::DIPROSES_PPBJ,
        ]);
    }

    /** Simpan hasil Split Paket: tiap baris (jenis + nominal) menjadi satu paket draf; total tidak boleh melebihi sisa alokasi */
    public function simpanSplit(Request $request, int $id)
    {
        $data = $request->validate([
            'paket' => ['required', 'array', 'min:1', 'max:20'],
            'paket.*.jenis' => ['required', Rule::in(Referensi::opsi('Jenis Pengadaan'))],
            'paket.*.nominal' => ['required', 'string', 'max:30'],
        ], [
            'paket.required' => 'Tambahkan minimal satu paket.',
            'paket.*.jenis.required' => 'Jenis pengadaan setiap paket wajib dipilih.',
            'paket.*.nominal.required' => 'Nominal setiap paket wajib diisi.',
        ]);

        $baris = collect($data['paket'])->map(fn ($b) => ['jenis' => $b['jenis'], 'nominal' => Format::angka($b['nominal'])]);

        $dibuat = DB::transaction(function () use ($id, $baris) {
            $alokasi = AlokasiMak::with(['pengajuan', 'pengadaan'])->where('Id_alokasi', $id)->lockForUpdate()->firstOrFail();
            if ($alokasi->tidakDipakai()) {
                throw ValidationException::withMessages(['paket' => 'MAK ini ditandai tidak dipakai. Klik "Pakai Kembali" sebelum membuat paket.']);
            }

            if ($alokasi->pengajuan->Status_surat !== Alur::DIPROSES_PPBJ) {
                throw ValidationException::withMessages(['paket' => 'Permohonan untuk alokasi ini tidak sedang diproses PPBJ.']);
            }
            if ($baris->contains(fn ($b) => $b['nominal'] <= 0)) {
                throw ValidationException::withMessages(['paket' => 'Nominal setiap paket harus lebih dari nol.']);
            }

            $sisa = (float) $alokasi->pengajuan->nominalAngka() - self::terpakaiPermohonan($alokasi->pengajuan);
            if ($baris->sum('nominal') > $sisa) {
                throw ValidationException::withMessages(['paket' => 'Total paket baru (' . Format::rupiah($baris->sum('nominal')) . ') melebihi sisa anggaran permohonan (' . Format::rupiah($sisa) . ').']);
            }

            return $baris->map(function ($b) use ($alokasi) {
                $paket = Pengadaan::create([
                    'Id_pengajuan' => $alokasi->Id_pengajuan,
                    'Id_MAK' => $alokasi->Id_MAK,
                    'Id_alokasi' => $alokasi->Id_alokasi,
                    'Jenis_pengadaan' => $b['jenis'],
                    'Metode_pengadaan' => '',
                    'Nominal_anggaran' => $b['nominal'],
                    'Status_pengadaan' => Alur::P_DRAFT,
                    'Jumlah_termin' => 1,
                    'Id_user_ppbj' => Auth::id(),
                    'Versi_pengadaan' => 1,
                    'Dibuat_pada' => now(),
                    'Diperbarui_pada' => now(),
                ]);
                Alur::log('Pengadaan', 'Bentuk Paket', "Paket {$paket->kode()} ({$b['jenis']}, " . Format::rupiah($b['nominal']) . ") dibentuk dari alokasi {$alokasi->Urutan_alokasi} permohonan {$alokasi->pengajuan->No_surat}.", $alokasi->Id_pengajuan, $paket->Id_pengadaan);

                return $paket->kode();
            });
        });

        return redirect()->route('ppbj.paket.split', $id)
            ->with('success', count($dibuat) . ' paket terbentuk: ' . $dibuat->implode(', ') . '. Lengkapi metode, vendor, PPK, dan dokumen dari Dashboard.');
    }

    /** Bentuk paket baru dari satu alokasi */
    public function store(Request $request)
    {
        $data = $request->validate([
            'id_alokasi' => ['required', 'integer', 'exists:alokasi_mak,Id_alokasi'],
            'jenis_pengadaan' => ['required', Rule::in(Referensi::opsi('Jenis Pengadaan'))],
            'nominal' => ['required', 'string', 'max:30'],
        ]);

        $nominal = Format::angka($data['nominal']);

        $paket = DB::transaction(function () use ($data, $nominal) {
            $alokasi = AlokasiMak::with(['pengajuan', 'pengadaan'])->where('Id_alokasi', $data['id_alokasi'])->lockForUpdate()->firstOrFail();
            if ($alokasi->tidakDipakai()) {
                throw ValidationException::withMessages(['nominal' => 'MAK ini ditandai tidak dipakai. Klik "Pakai Kembali" sebelum membuat paket.']);
            }

            if ($alokasi->pengajuan->Status_surat !== Alur::DIPROSES_PPBJ) {
                throw ValidationException::withMessages(['nominal' => 'Permohonan untuk alokasi ini tidak sedang diproses PPBJ.']);
            }

            $sisa = (float) $alokasi->pengajuan->nominalAngka() - self::terpakaiPermohonan($alokasi->pengajuan);

            if ($nominal <= 0 || $nominal > $sisa) {
                throw ValidationException::withMessages(['nominal' => 'Nominal paket harus lebih dari nol dan tidak melebihi sisa anggaran permohonan (' . Format::rupiah($sisa) . ').']);
            }

            $paket = Pengadaan::create([
                'Id_pengajuan' => $alokasi->Id_pengajuan,
                'Id_MAK' => $alokasi->Id_MAK,
                'Id_alokasi' => $alokasi->Id_alokasi,
                'Jenis_pengadaan' => $data['jenis_pengadaan'],
                'Metode_pengadaan' => '',
                'Nominal_anggaran' => $nominal,
                'Status_pengadaan' => Alur::P_DRAFT,
                'Jumlah_termin' => 1,
                'Id_user_ppbj' => Auth::id(),
                'Versi_pengadaan' => 1,
                'Dibuat_pada' => now(),
                'Diperbarui_pada' => now(),
            ]);

            Alur::log('Pengadaan', 'Bentuk Paket', "Paket {$paket->kode()} ({$data['jenis_pengadaan']}, " . Format::rupiah($nominal) . ") dibentuk dari alokasi {$alokasi->Urutan_alokasi} permohonan {$alokasi->pengajuan->No_surat}.", $alokasi->Id_pengajuan, $paket->Id_pengadaan);

            return $paket;
        });

        return redirect()->route('ppbj.pengadaan.show', $paket->Id_pengadaan)
            ->with('success', "Paket {$paket->kode()} terbentuk. Lengkapi metode, vendor, PPK, dan dokumen resmi.");
    }

    /** Hapus paket yang masih draf (belum pernah dikirim) */
    public function destroy(int $id)
    {
        $paket = Pengadaan::findOrFail($id);

        if ($paket->Status_pengadaan !== Alur::P_DRAFT || $paket->riwayatApproval()->exists()) {
            return back()->withErrors(['paket' => 'Hanya paket draf yang belum pernah direviu yang dapat dihapus.']);
        }

        DB::transaction(function () use ($paket) {
            $kode = $paket->kode();
            $paket->dokumen()->get()->each(function ($d) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($d->File_path);
                $d->delete();
            });
            $paket->penugasanPP()->delete();
            $paket->penugasanPPK()->delete();
            \App\Models\Notifikasi::where('Id_pengadaan', $paket->Id_pengadaan)->update(['Id_pengadaan' => null]);
            \App\Models\LogAktivitas::where('Id_pengadaan', $paket->Id_pengadaan)->update(['Id_pengadaan' => null]);
            Alur::log('Pengadaan', 'Hapus Paket', "Paket draf {$kode} dihapus.", $paket->Id_pengajuan);
            $paket->delete();
        });

        return back()->with('success', 'Paket draf dihapus.');
    }
}
