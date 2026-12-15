<?php

namespace App\Http\Controllers\Wadir2;

use App\Http\Controllers\Concerns\FilterDaftar;
use App\Http\Controllers\Controller;
use App\Models\DokumenFile;
use App\Models\PengajuanSurat;
use App\Support\Alur;
use App\Support\Wadir2\DataMak;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Permohonan MAK: Wadir 2 dan PPK menerbitkan memo persetujuan setelah Perencanaan menetapkan MAK.
 * Bila kedua memo sudah terbit, permohonan otomatis diteruskan ke PPBJ (FR-15).
 */
class MakController extends Controller
{
    use FilterDaftar;

    /** Awalan nama route role pemilik halaman (PPK memakai ulang tampilan ini dengan awalan "ppk") */
    protected string $prefixRute = 'wadir2';

    /** Status yang boleh dipakai pada filter tabel Daftar Permohonan */
    private const FILTER_STATUS = ['tinjau', 'menunggu', 'diteruskan'];

    /** Daftar Permohonan MAK untuk Wadir 2/PPK: permohonan yang perlu memo, menunggu pihak lain, atau sudah diteruskan. */
    public function index(Request $request)
    {
        $semua = DataMak::daftar($this->prefixRute);
        $daftar = $this->saringDaftar($request, $semua, self::FILTER_STATUS);

        return view('wadir2.mak.index', [
            'prefixRute' => $this->prefixRute,
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'tinjau')->count(), 'status' => 'tinjau', 'label' => "Perlu\nMemo Saya"],
                ['jumlah' => $semua->where('status', 'menunggu')->count(), 'status' => 'menunggu', 'label' => "Menunggu\nPihak Lain"],
                ['jumlah' => $semua->where('status', 'diteruskan')->count(), 'status' => 'diteruskan', 'label' => "Diteruskan\nke PPBJ"],
            ],
            'permohonan' => $daftar['baris'],
            'totalPermohonan' => $daftar['total'],
            'paginasi' => $daftar['paginasi'],
            'filter' => $daftar['filter'],
            'opsiFilter' => $daftar['opsi'],
        ]);
    }

    /** Detail Permohonan MAK; tampilan mengikuti status (tinjau = perlu aksi, selesai = memo sudah terbit) */
    public function show(int $id)
    {
        $permohonan = DataMak::cari($id, $this->prefixRute);
        abort_if($permohonan === null, 404);

        return view('wadir2.mak.show', ['permohonan' => $permohonan, 'prefixRute' => $this->prefixRute]);
    }

    /** Terbitkan memo persetujuan (berkas memo_persetujuan) */
    public function memo(Request $request, int $id)
    {
        $request->validate([
            'memo_persetujuan' => ['required', 'array', 'max:10'],
            'memo_persetujuan.*' => ['file', 'mimes:pdf,xlsx,jpg,jpeg', 'max:10240'],
        ], [
            'memo_persetujuan.required' => 'Berkas memo persetujuan wajib diunggah.',
        ]);

        $tahapan = DataMak::tahapan($this->prefixRute);
        $daftarPath = \App\Support\Unggah::simpanSemua($request, 'memo_persetujuan', 'dokumen/memo');
        $path = $daftarPath[0] ?? null;

        try {
            $pengajuan = DB::transaction(function () use ($id, $tahapan, $path, $daftarPath) {
                $pengajuan = PengajuanSurat::where('Id_pengajuan', $id)->lockForUpdate()->firstOrFail();

                if ($pengajuan->Status_surat !== Alur::MENUNGGU_MEMO) {
                    throw ValidationException::withMessages(['memo_persetujuan' => 'Permohonan ini tidak sedang menunggu memo.']);
                }

                if (Alur::approvalPengajuan($pengajuan, $tahapan)) {
                    throw ValidationException::withMessages(['memo_persetujuan' => 'Memo Anda untuk permohonan ini sudah diterbitkan.']);
                }

                foreach ($daftarPath as $path) {
                    DokumenFile::create([
                        'Id_pengajuan' => $pengajuan->Id_pengajuan,
                        'Id_pengadaan' => null,
                        'Tanggal_dokumen' => now()->toDateString(),
                        'File_path' => $path,
                        'Kategori_dokumen' => $tahapan,
                    ]);
                }

                Alur::catatApproval([
                    'Id_pengajuan' => $pengajuan->Id_pengajuan,
                    'Versi_pengajuan' => (int) $pengajuan->Versi_pengajuan,
                    'Id_user_uploader' => $pengajuan->Id_user_pemohon,
                    'Tahapan_approval' => $tahapan,
                    'Status_approval' => 'Disetujui',
                    'Catatan' => 'Memo persetujuan diterbitkan.',
                ]);

                Alur::log('Memo', "Terbitkan {$tahapan}", "Memo untuk permohonan {$pengajuan->No_surat}.", $pengajuan->Id_pengajuan);

                if (\App\Support\Wadir2\DataDetailPermohonan::siapKePpbj($pengajuan)) {
                    self::teruskanKePpbj($pengajuan);
                }

                return $pengajuan;
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($daftarPath);
            throw $e;
        }

        $pesan = $pengajuan->fresh()->Status_surat === Alur::DIPROSES_PPBJ
            ? 'Memo diterbitkan. Kedua memo lengkap sehingga permohonan diteruskan ke PPBJ.'
            : 'Memo diterbitkan. Menunggu memo dari pihak lainnya.';

        return redirect()->route($this->prefixRute . '.mak.show', $id)->with('success', $pesan);
    }

    /** Pindahkan permohonan ke PPBJ dan kabari pihak terkait */
    public static function teruskanKePpbj(PengajuanSurat $pengajuan): void
    {
        $pengajuan->update(['Status_surat' => Alur::DIPROSES_PPBJ]);
        Alur::log('Memo', 'Memo Lengkap', "Permohonan {$pengajuan->No_surat} diteruskan ke PPBJ.", $pengajuan->Id_pengajuan);

        Alur::notifikasiRole('PPBJ', 'Permohonan Siap Dipaketkan', "Permohonan {$pengajuan->No_surat} - {$pengajuan->Judul_surat} sudah lengkap memonya dan siap dibentuk paket pengadaan.", [
            'pengajuan' => $pengajuan->Id_pengajuan,
            'tautan' => route('ppbj.pengadaan.index'),
        ]);
        Alur::notifikasi($pengajuan->Id_user_pemohon, 'Permohonan Diproses PPBJ', "Permohonan {$pengajuan->No_surat} telah diteruskan ke PPBJ untuk proses pengadaan.", [
            'pengajuan' => $pengajuan->Id_pengajuan,
            'tautan' => route('unit.permohonan.show', $pengajuan->Id_pengajuan),
        ]);
    }
}
