<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Concerns\PaginasiDaftar;
use App\Http\Controllers\Controller;
use App\Models\DokumenFile;
use App\Models\Pembayaran;
use App\Models\Pengadaan;
use App\Support\Alur;
use App\Support\Format;
use App\Support\Keuangan\DataPenerimaan;
use App\Support\PdfSederhana;
use App\Support\Ppbj\DataPpbj;
use App\Support\Wadir2\DataPembayaran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pembayaran PPBJ: unggah dokumen pembayaran & kirim untuk persetujuan Wadir 2/PPK (FR-25),
 * lengkapi dokumen legal vendor (FR-26), dan terbitkan perintah bayar ke Keuangan (FR-27).
 */
class PembayaranController extends Controller
{
    use PaginasiDaftar;

    public function index(Request $request)
    {
        $semua = DataPpbj::pembayaran();
        $daftar = $this->paginasiDaftar($request, $semua, ['tinjauan', 'persetujuan', 'diproses', 'pembayaran', 'selesai']);

        return view('ppbj.pembayaran.index', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'tinjauan')->count(), 'label' => "Perlu\nUnggah"],
                ['jumlah' => $semua->where('status', 'persetujuan')->count(), 'label' => "Menunggu\nPersetujuan"],
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'label' => "Terbitkan\nPembayaran"],
                ['jumlah' => $semua->where('status', 'pembayaran')->count(), 'label' => "Menunggu\nPembayaran"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'label' => "Pengadaan\nSelesai"],
            ],
        ] + $daftar);
    }

    public function show(int $id)
    {
        $pembayaran = DataPpbj::detailPembayaran($id);
        abort_if($pembayaran === null, 404);

        return match ($pembayaran['status']) {
            'tinjauan', 'persetujuan' => view('ppbj.pembayaran.unggah', ['pembayaran' => $pembayaran]),
            'diproses', 'pembayaran'  => view('ppbj.pembayaran.persetujuan', ['pembayaran' => $pembayaran]),
            default                   => view('keuangan.pembayaran.show', [
                'pembayaran' => DataPenerimaan::cariPaket($id) ?? abort(404),
                'layoutRole' => 'ppbj',
                'menuAktif'  => 'pembayaran',
                'urlKembali' => route('ppbj.pembayaran.index'),
            ]),
        };
    }

    /** Simpan dokumen pembayaran (aksi=unggah) atau kirim paket untuk persetujuan Wadir 2 & PPK */
    public function kirim(Request $request, int $id)
    {
        $unggahSaja = $request->input('aksi') === 'unggah';

        $data = $request->validate([
            'dokumen_pembayaran' => [$unggahSaja ? 'required' : 'nullable', 'file', 'mimes:pdf,xlsx,jpg,jpeg', 'max:10240'],
            'jenis_dokumen' => ['nullable', Rule::in(['Invoice', 'Kuitansi', 'BAST', 'Surat Jalan', 'Dokumen Pendukung'])],
        ], [
            'dokumen_pembayaran.required' => 'Pilih berkas dokumen pembayaran terlebih dahulu.',
        ]);

        $path = $request->hasFile('dokumen_pembayaran') ? \App\Support\Unggah::simpan($request->file('dokumen_pembayaran'), 'dokumen/pembayaran') : null;

        try {
            $pesan = DB::transaction(function () use ($id, $data, $path, $unggahSaja) {
                $p = Alur::kunciPaket($id);

                if ($p->Status_pengadaan !== Alur::P_DITERIMA) {
                    throw ValidationException::withMessages(['dokumen_pembayaran' => 'Paket ini tidak sedang menunggu dokumen pembayaran.']);
                }

                $termin = Alur::terminAktif($p);
                $nominal = (float) ($p->terminPengadaan()->where('Termin_ke', $termin)->value('Nominal_termin') ?? 0);

                if ($nominal <= 0) {
                    throw ValidationException::withMessages(['dokumen_pembayaran' => 'Jadwal termin belum diatur. Lengkapi data kontrak terlebih dahulu.']);
                }

                $bayar = Pembayaran::firstOrCreate(
                    ['Id_pengadaan' => $p->Id_pengadaan, 'Termin_ke' => $termin],
                    ['Status_bayar' => 'Draft', 'Nominal_dibayar' => $nominal, 'Id_user_ppbj' => Auth::id()]
                );

                if ($path) {
                    DokumenFile::create([
                        'Id_pengadaan' => $p->Id_pengadaan,
                        'Id_pengajuan' => $p->Id_pengajuan,
                        'Id_pembayaran' => $bayar->Id_pembayaran,
                        'Tanggal_dokumen' => now()->toDateString(),
                        'File_path' => $path,
                        'Kategori_dokumen' => $data['jenis_dokumen'] ?? 'Dokumen Pendukung',
                    ]);
                }

                if ($unggahSaja) {
                    return 'Dokumen pembayaran tersimpan.';
                }

                if (! $bayar->dokumen()->exists()) {
                    throw ValidationException::withMessages(['dokumen_pembayaran' => 'Unggah minimal satu dokumen pembayaran (mis. invoice) sebelum dikirim.']);
                }

                $revisiUlang = $bayar->Status_bayar === 'Revisi';
                if ($revisiUlang) {
                    $p->Versi_pengadaan = (int) $p->Versi_pengadaan + 1;
                }

                $bayar->update([
                    'Status_bayar' => 'Menunggu Persetujuan',
                    'Nominal_dibayar' => $nominal,
                    'Tanggal_kirim_dokumen' => now(),
                    'Id_user_ppbj' => Auth::id(),
                ]);

                $p->Status_pengadaan = Alur::P_PERSETUJUAN_BAYAR;
                $p->Diperbarui_pada = now();
                $p->save();
                $p->load('penugasanPPK');

                Alur::log('Pembayaran', 'Kirim Dokumen Pembayaran', "Paket {$p->kode()} termin {$termin} dikirim untuk persetujuan" . ($revisiUlang ? ' (perbaikan)' : '') . '.', $p->Id_pengajuan, $p->Id_pengadaan);

                foreach (['wadir2' => Alur::penggunaRole('Wadir 2')->pluck('Id_user'), 'ppk' => [$p->penugasanPPK?->Id_user_ppk]] as $prefix => $penerima) {
                    Alur::notifikasi($penerima, 'Paket Pembayaran Menunggu Persetujuan', "Paket pembayaran {$p->kode()} termin {$termin} senilai " . Format::rupiah($nominal) . ' menunggu persetujuan Anda.', [
                        'pengadaan' => $p->Id_pengadaan, 'pengajuan' => $p->Id_pengajuan, 'tautan' => route($prefix . '.pembayaran.show', $p->Id_pengadaan),
                    ]);
                }

                return 'Dokumen pembayaran dikirim ke Wadir 2 dan PPK untuk persetujuan.';
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        return redirect()->route('ppbj.pembayaran.show', $id)->with('success', $pesan);
    }

    /** Unggah dokumen legal vendor setelah paket disetujui (FR-26) */
    public function legal(Request $request, int $id)
    {
        $request->validate(['dokumen_legal' => ['required', 'file', 'mimes:pdf,jpg,jpeg', 'max:10240']]);

        $p = Pengadaan::findOrFail($id);
        abort_unless($p->Status_pengadaan === Alur::P_SIAP_PERINTAH, 422, 'Paket belum disetujui Wadir 2 dan PPK.');

        $bayar = $p->pembayaran()->where('Termin_ke', Alur::terminAktif($p))->firstOrFail();
        $path = \App\Support\Unggah::simpan($request->file('dokumen_legal'), 'dokumen/pembayaran');

        DokumenFile::create([
            'Id_pengadaan' => $p->Id_pengadaan,
            'Id_pengajuan' => $p->Id_pengajuan,
            'Id_pembayaran' => $bayar->Id_pembayaran,
            'Tanggal_dokumen' => now()->toDateString(),
            'File_path' => $path,
            'Kategori_dokumen' => 'Dokumen Legal Vendor',
        ]);

        Alur::log('Pembayaran', 'Unggah Dokumen Legal Vendor', "Dokumen legal vendor paket {$p->kode()} diunggah.", $p->Id_pengajuan, $p->Id_pengadaan);

        return back()->with('success', 'Dokumen legal vendor tersimpan.');
    }

    /** Terbitkan perintah bayar ke Keuangan (FR-27) */
    public function terbitkan(int $id)
    {
        $pathPerintah = null;

        try {
            $bayar = DB::transaction(function () use ($id, &$pathPerintah) {
                $p = Alur::kunciPaket($id);
                $p->load('pengajuan');

                if ($p->Status_pengadaan !== Alur::P_SIAP_PERINTAH) {
                    throw ValidationException::withMessages(['pembayaran_id' => 'Paket harus disetujui PPK dan Wadir 2 sebelum perintah diterbitkan.']);
                }

                $termin = Alur::terminAktif($p);
                $bayar = Pembayaran::where('Id_pengadaan', $p->Id_pengadaan)->where('Termin_ke', $termin)->lockForUpdate()->firstOrFail();

                if (! $bayar->dokumen()->where('Kategori_dokumen', 'Dokumen Legal Vendor')->exists()) {
                    throw ValidationException::withMessages(['dokumen_legal' => 'Unggah dokumen legal vendor terlebih dahulu.']);
                }

                $nomor = sprintf('PP/PBJ/%s/%04d-%d', now()->format('Y'), $p->Id_pengadaan, $termin);
                $user = Auth::user();

                $pathPerintah = 'dokumen/pembayaran/Perintah_Pembayaran_' . $p->Id_pengadaan . '_T' . $termin . '.pdf';
                Storage::disk('public')->put($pathPerintah, PdfSederhana::buat([
                    '# PERINTAH PEMBAYARAN',
                    'Nomor Perintah   : ' . $nomor,
                    'ID Paket         : ' . DataPembayaran::idPaket($p, $termin),
                    'Nomor Pengadaan  : ' . $p->kode(),
                    'Nomor Surat      : ' . ($p->pengajuan?->No_surat ?? '-'),
                    'Judul            : ' . ($p->pengajuan?->Judul_surat ?? '-'),
                    'Vendor           : ' . ($p->Vendor ?: '-'),
                    'Nomor Kontrak    : ' . ($p->Nomor_kontrak ?: '-'),
                    'Termin           : ' . $termin . ' dari ' . (int) ($p->Jumlah_termin ?: 1),
                    'Jumlah           : ' . Format::rupiah($bayar->Nominal_dibayar),
                    'Tujuan           : Bagian Keuangan',
                    'Diterbitkan oleh : ' . $user->Nama_lengkap . ' (PPBJ)',
                    'Tanggal          : ' . Format::waktu(now()),
                    '',
                    'Paket telah disetujui oleh Wadir 2 dan PPK melalui SIMPATIK-PBJ.',
                ]));

                DokumenFile::create([
                    'Id_pengadaan' => $p->Id_pengadaan,
                    'Id_pengajuan' => $p->Id_pengajuan,
                    'Id_pembayaran' => $bayar->Id_pembayaran,
                    'Tanggal_dokumen' => now()->toDateString(),
                    'File_path' => $pathPerintah,
                    'Kategori_dokumen' => 'Perintah Pembayaran',
                ]);

                $bayar->update([
                    'Status_bayar' => 'Menunggu Pembayaran',
                    'Nomor_perintah' => $nomor,
                    'Tanggal_perintah' => now(),
                    'Id_user_ppbj' => $user->Id_user,
                ]);

                $p->update(['Status_pengadaan' => Alur::P_PEMBAYARAN, 'Diperbarui_pada' => now()]);
                Alur::log('Pembayaran', 'Terbitkan Perintah Bayar', "Perintah {$nomor} senilai " . Format::rupiah($bayar->Nominal_dibayar) . ' diterbitkan.', $p->Id_pengajuan, $p->Id_pengadaan);

                Alur::notifikasiRole('Keuangan', 'Perintah Bayar Baru', "Perintah {$nomor} untuk {$p->Vendor} senilai " . Format::rupiah($bayar->Nominal_dibayar) . ' menunggu realisasi.', [
                    'pengadaan' => $p->Id_pengadaan, 'pengajuan' => $p->Id_pengajuan, 'tautan' => route('keuangan.pembayaran.show', $bayar->Id_pembayaran),
                ]);

                return $bayar;
            });
        } catch (\Throwable $e) {
            if ($pathPerintah) {
                Storage::disk('public')->delete($pathPerintah);
            }
            throw $e;
        }

        return redirect()->route('ppbj.pembayaran.show', $id)->with('success', "Perintah pembayaran {$bayar->Nomor_perintah} diterbitkan dan dikirim ke Keuangan.");
    }
}
