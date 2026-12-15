<?php

namespace App\Http\Controllers\Wadir2;

use App\Http\Controllers\Concerns\FilterDaftar;
use App\Http\Controllers\Controller;
use App\Models\Pengadaan;
use App\Support\Alur;
use App\Support\Wadir2\DataPembayaran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Persetujuan paket pembayaran oleh Wadir 2 (PPK memakai ulang dengan $prefixRute = 'ppk').
 * Keduanya menyetujui secara paralel; bila keduanya setuju, paket siap diterbitkan perintah bayarnya oleh PPBJ (FR-25).
 */
class PembayaranController extends Controller
{
    use FilterDaftar;

    protected string $prefixRute = 'wadir2';

    private const FILTER_STATUS = ['diproses', 'selesai', 'tinjauan'];

    /** Daftar persetujuan pembayaran untuk Wadir 2/PPK dengan kartu ringkasan dan filter. */
    public function index(Request $request)
    {
        $semua = DataPembayaran::semua($this->prefixRute);
        $daftar = $this->saringDaftar($request, $semua, self::FILTER_STATUS);

        return view('wadir2.pembayaran.index', [
            'prefixRute' => $this->prefixRute,
            'ringkasan' => [
                ['jumlah' => $semua->count(), 'status' => '', 'label' => "Dokumen\nDitugaskan"],
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'status' => 'diproses', 'label' => "Menunggu\nPersetujuan"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'status' => 'selesai', 'label' => 'Persetujuan Selesai'],
            ],
            'permohonan' => $daftar['baris'],
            'totalPermohonan' => $daftar['total'],
            'paginasi' => $daftar['paginasi'],
            'filter' => $daftar['filter'],
            'opsiFilter' => $daftar['opsi'],
        ]);
    }

    /** Persetujuan Paket Pembayaran: dokumen paket (kiri) serta informasi paket dan status persetujuan (kanan) */
    public function show(int $id)
    {
        $paket = DataPembayaran::cari($id, $this->prefixRute);

        abort_if($paket === null, 404);

        return view('wadir2.pembayaran.show', [
            'paket' => $paket,
            'prefixRute' => $this->prefixRute,
            'kartuKedua' => 'kartu_ppk',
        ]);
    }

    /** Keputusan atas paket pembayaran (setuju | revisi | tolak) */
    public function keputusan(Request $request, int $id)
    {
        $data = $request->validate([
            'paket_id' => ['required', 'integer', Rule::in([$id])],
            'keputusan' => ['required', Rule::in(['setuju', 'revisi', 'tolak'])],
            // Pesan untuk PPBJ wajib menyertai setiap keputusan (memo persetujuan maupun pengembalian)
            'alasan_persetujuan' => ['required', 'string', 'max:2000'],
            // Persetujuan pembayaran = unggah memo persetujuan (Wadir 2 / PPK)
            'memo_persetujuan' => ['required_if:keputusan,setuju', 'nullable', 'array', 'max:10'],
            'memo_persetujuan.*' => ['file', 'mimes:pdf,xlsx,jpg,jpeg', 'max:10240'],
        ], [
            'memo_persetujuan.required_if' => 'Memo persetujuan pembayaran wajib diunggah.',
            'alasan_persetujuan.required' => 'Pesan untuk PPBJ wajib diisi.',
        ]);

        $catatan = trim((string) ($data['alasan_persetujuan'] ?? ''));

        if ($data['keputusan'] !== 'setuju' && $catatan === '') {
            return back()->withErrors(['alasan_persetujuan' => 'Alasan revisi atau penolakan wajib diisi.'])->withInput();
        }

        $tahapan = DataPembayaran::tahapan($this->prefixRute);
        $status = ['setuju' => 'Disetujui', 'revisi' => 'Revisi', 'tolak' => 'Ditolak'][$data['keputusan']];

        $daftarPath = $status === 'Disetujui' ? \App\Support\Unggah::simpanSemua($request, 'memo_persetujuan', 'dokumen/memo-pembayaran') : [];
        $pathMemo = $daftarPath[0] ?? null;

        $pesan = DB::transaction(function () use ($id, $tahapan, $status, $catatan, $pathMemo, $daftarPath) {
            $p = Alur::kunciPaket($id);

            if ($p->Status_pengadaan !== Alur::P_PERSETUJUAN_BAYAR) {
                throw ValidationException::withMessages(['keputusan' => 'Paket ini tidak sedang menunggu persetujuan pembayaran.']);
            }

            $termin = Alur::terminAktif($p);

            if (Alur::approvalPengadaan($p, $tahapan, $termin)) {
                throw ValidationException::withMessages(['keputusan' => 'Anda sudah memberikan keputusan untuk paket pembayaran ini.']);
            }

            Alur::catatApproval([
                'Id_pengadaan' => $p->Id_pengadaan,
                'Id_pengajuan' => $p->Id_pengajuan,
                'Versi_pengadaan' => (int) $p->Versi_pengadaan,
                'Versi_pengajuan' => $termin,
                'Tahapan_approval' => $tahapan,
                'Status_approval' => $status,
                'Catatan' => $catatan ?: null,
            ]);

            $bayar = $p->pembayaran()->where('Termin_ke', $termin)->first();

            if ($pathMemo) {
                foreach ($daftarPath as $pathMemo) {
                    \App\Models\DokumenFile::create([
                        'Id_pengajuan' => $p->Id_pengajuan,
                        'Id_pengadaan' => $p->Id_pengadaan,
                        'Id_pembayaran' => $bayar?->Id_pembayaran,
                        'Tanggal_dokumen' => now()->toDateString(),
                        'File_path' => $pathMemo,
                        'Kategori_dokumen' => 'Memo ' . $tahapan,
                    ]);
                }
            }

            $p->loadMissing('pengajuan');
            Alur::log('Pembayaran', "Keputusan {$tahapan}", "{$status} termin {$termin} paket {$p->kode()}" . ($catatan ? ": {$catatan}" : ''), $p->Id_pengajuan, $p->Id_pengadaan);

            $kePpbj = fn () => $p->Id_user_ppbj ? [$p->Id_user_ppbj] : Alur::penggunaRole('PPBJ')->pluck('Id_user');

            if ($status !== 'Disetujui') {
                $p->update(['Status_pengadaan' => Alur::P_DITERIMA]);
                $bayar?->update(['Status_bayar' => 'Revisi']);

                Alur::notifikasi($kePpbj(), "Paket Pembayaran {$status}", "Paket pembayaran {$p->kode()} termin {$termin} dikembalikan oleh " . str_replace('Pembayaran ', '', $tahapan) . ": {$catatan}", [
                    'pengadaan' => $p->Id_pengadaan,
                    'tautan' => route('ppbj.pembayaran.show', $p->Id_pengadaan),
                ]);

                return 'Paket pembayaran dikembalikan ke PPBJ.';
            }

            $lainnya = $tahapan === 'Pembayaran PPK' ? 'Pembayaran Wadir 2' : 'Pembayaran PPK';

            if (Alur::approvalPengadaan($p, $lainnya, $termin)?->Status_approval === 'Disetujui') {
                $p->update(['Status_pengadaan' => Alur::P_SIAP_PERINTAH]);
                $bayar?->update(['Status_bayar' => 'Disetujui']);
                Alur::log('Pembayaran', 'Persetujuan Pembayaran Lengkap', "Paket {$p->kode()} termin {$termin} disetujui Wadir 2 dan PPK.", $p->Id_pengajuan, $p->Id_pengadaan);

                Alur::notifikasi($kePpbj(), 'Paket Pembayaran Disetujui', "Paket {$p->kode()} termin {$termin} disetujui Wadir 2 dan PPK. Lengkapi dokumen legal vendor lalu terbitkan perintah bayar.", [
                    'pengadaan' => $p->Id_pengadaan,
                    'tautan' => route('ppbj.pembayaran.show', $p->Id_pengadaan),
                ]);

                return 'Persetujuan lengkap. Paket diteruskan ke PPBJ untuk penerbitan perintah bayar.';
            }

            return 'Memo persetujuan tersimpan. Menunggu memo pihak lainnya.';
        });

        return redirect()->route($this->prefixRute . '.pembayaran.index')->with('success', $pesan);
    }
}
