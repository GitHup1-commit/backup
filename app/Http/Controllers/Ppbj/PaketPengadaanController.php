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
        return redirect()->to(route('ppbj.dashboard') . '#paket-pengadaan');
    }

    /** Data daftar alokasi MAK + paket untuk Dashboard PPBJ */
    public static function data(): array
    {
        $alokasi = AlokasiMak::query()
            ->with(['mak', 'pengajuan.pemohon', 'pengadaan'])
            ->whereNotNull('Id_MAK')
            ->whereHas('pengajuan', fn ($q) => $q->whereIn('Status_surat', [Alur::DIPROSES_PPBJ, Alur::SELESAI]))
            ->orderByDesc('Id_pengajuan')
            ->orderBy('Urutan_alokasi')
            ->get()
            ->map(function (AlokasiMak $item) {
                $paket = $item->pengadaan->where('Status_pengadaan', '<>', Alur::P_DIBATALKAN);
                $terpakai = (float) $paket->sum('Nominal_anggaran');

                return [
                    'id' => $item->Id_alokasi,
                    'nomor_surat' => $item->pengajuan->No_surat,
                    'judul' => $item->pengajuan->Judul_surat,
                    'unit' => $item->pengajuan->Asal_surat ?: '-',
                    'mak' => $item->mak->Kode_MAK . ' - ' . $item->mak->Nama_MAK,
                    'jenis_anggaran' => $item->mak->Jenis_anggaran,
                    'nominal_alokasi' => (float) $item->Nominal_alokasi,
                    'total_paket' => $terpakai,
                    'sisa_anggaran' => (float) $item->Nominal_alokasi - $terpakai,
                    'paket' => $item->pengadaan->sortBy('Id_pengadaan')->map(fn (Pengadaan $p) => [
                        'id' => $p->Id_pengadaan,
                        'kode' => $p->kode(),
                        'jenis' => $p->Jenis_pengadaan,
                        'nilai' => Format::rupiah($p->Nominal_anggaran),
                        'status' => $p->Status_pengadaan,
                        'bisa_hapus' => $p->Status_pengadaan === Alur::P_DRAFT,
                    ])->values()->all(),
                ];
            });

        return [
            'alokasi' => $alokasi,
            'opsiJenis' => Referensi::opsi('Jenis Pengadaan'),
        ];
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

            if ($alokasi->pengajuan->Status_surat !== Alur::DIPROSES_PPBJ) {
                throw ValidationException::withMessages(['nominal' => 'Permohonan untuk alokasi ini tidak sedang diproses PPBJ.']);
            }

            $sisa = (float) $alokasi->Nominal_alokasi - (float) $alokasi->pengadaan->where('Status_pengadaan', '<>', Alur::P_DIBATALKAN)->sum('Nominal_anggaran');

            if ($nominal <= 0 || $nominal > $sisa) {
                throw ValidationException::withMessages(['nominal' => 'Nominal paket harus lebih dari nol dan tidak melebihi sisa alokasi (' . Format::rupiah($sisa) . ').']);
            }

            $paket = Pengadaan::create([
                'Id_pengajuan' => $alokasi->Id_pengajuan,
                'Id_MAK' => $alokasi->Id_MAK,
                'Id_alokasi' => $alokasi->Id_alokasi,
                'Jenis_pengadaan' => $data['jenis_pengadaan'],
                'Metode_pengadaan' => Referensi::opsi('Metode Pengadaan')[0] ?? 'Pengadaan Langsung',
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
