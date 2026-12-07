<?php

namespace App\Http\Controllers\Penerimaan;

use App\Http\Controllers\Controller;
use App\Models\DokumenFile;
use App\Models\PenerimaanBarang;
use App\Models\Reminder;
use App\Support\Alur;
use App\Support\Penerimaan\DataDokumentasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DokumentasiController extends Controller
{
    /** Dokumentasi Penerimaan (satu halaman, tampilan menyesuaikan status: dijalankan = form dapat diisi, selesai = hanya baca) */
    public function show(int $id)
    {
        $penerimaan = DataDokumentasi::cari($id);
        abort_if($penerimaan === null, 404);

        return view('penerimaan.dokumentasi.show', ['penerimaan' => $penerimaan]);
    }

    /** Catat penerimaan barang: verifikasi, foto bukti, dokumen serah terima, dan tanda tangan digital (FR-22..24) */
    public function store(Request $request, int $id)
    {
        $data = $request->validate([
            'nama_penerima' => ['required', 'string', 'max:255'],
            'unit_bagian' => ['required', 'string', 'max:255'],
            'tanggal_penerimaan' => ['required', 'date', 'before_or_equal:today'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'foto_barang' => ['required', 'array', 'min:1', 'max:12'],
            'foto_barang.*' => ['image', 'max:5120'],
            'sertifikat_uji_fungsi' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'dokumen_serah_terima' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'tanda_tangan' => ['required', 'string', 'starts_with:data:image/png;base64,'],
        ], [
            'foto_barang.required' => 'Minimal satu foto fisik barang wajib diunggah.',
            'dokumen_serah_terima.required' => 'Dokumen serah terima penyedia wajib diunggah.',
            'tanda_tangan.required' => 'Tanda tangan digital penerima wajib diisi.',
        ]);

        $ttdBiner = base64_decode(substr($data['tanda_tangan'], strlen('data:image/png;base64,')), true);
        if ($ttdBiner === false || strlen($ttdBiner) < 100 || substr($ttdBiner, 1, 3) !== 'PNG') {
            throw ValidationException::withMessages(['tanda_tangan' => 'Format tanda tangan tidak valid.']);
        }

        $tersimpan = [];

        try {
            $p = DB::transaction(function () use ($request, $id, $data, $ttdBiner, &$tersimpan) {
                $p = Alur::kunciPaket($id);

                if ($p->Status_pengadaan !== Alur::P_PENGIRIMAN || PenerimaanBarang::where('Id_pengadaan', $id)->exists()) {
                    throw ValidationException::withMessages(['nama_penerima' => 'Paket ini tidak sedang menunggu penerimaan barang.']);
                }

                $simpan = function ($berkas, string $kategori) use ($p, &$tersimpan) {
                    $path = \App\Support\Unggah::simpan($berkas, 'dokumen/penerimaan');
                    $tersimpan[] = $path;

                    return DokumenFile::create([
                        'Id_pengadaan' => $p->Id_pengadaan,
                        'Id_pengajuan' => $p->Id_pengajuan,
                        'Tanggal_dokumen' => now()->toDateString(),
                        'File_path' => $path,
                        'Kategori_dokumen' => $kategori,
                    ]);
                };

                foreach ($request->file('foto_barang', []) as $foto) {
                    $simpan($foto, 'Foto Barang');
                }

                $serahTerima = $simpan($request->file('dokumen_serah_terima'), 'Dokumen Serah Terima');

                if ($request->hasFile('sertifikat_uji_fungsi')) {
                    $simpan($request->file('sertifikat_uji_fungsi'), 'Sertifikat Uji Fungsi');
                }

                $pathTtd = 'dokumen/tanda-tangan/ttd-' . $p->Id_pengadaan . '-' . now()->format('YmdHis') . '.png';
                Storage::disk('public')->put($pathTtd, $ttdBiner);
                $tersimpan[] = $pathTtd;

                PenerimaanBarang::create([
                    'Id_pengadaan' => $p->Id_pengadaan,
                    'Id_user_perlengkapan' => Auth::id(),
                    'Status_terima' => 'Diterima',
                    'Bukti_terima' => $serahTerima->File_path,
                    'Tanggal_terima' => $data['tanggal_penerimaan'],
                    'Nama_penerima' => $data['nama_penerima'],
                    'Unit_penerima' => $data['unit_bagian'],
                    'Catatan_terima' => $data['catatan'] ?? null,
                    'Tanda_tangan' => $pathTtd,
                    'Nomor_penerimaan' => sprintf('PB-%s-%04d', now()->format('Y'), $p->Id_pengadaan),
                    'Dicatat_pada' => now(),
                ]);

                $p->update(['Status_pengadaan' => Alur::P_DITERIMA, 'Status_kontrak' => 'Barang Diterima', 'Diperbarui_pada' => now()]);

                Reminder::where('Id_pengadaan', $p->Id_pengadaan)
                    ->where('Jenis_termin', 'Pengiriman')
                    ->update(['Status_reminder' => 'Selesai']);

                $p->loadMissing('pengajuan', 'penugasanPPK');
                Alur::log('Penerimaan', 'Penerimaan Barang', "Barang paket {$p->kode()} diterima oleh {$data['nama_penerima']}.", $p->Id_pengajuan, $p->Id_pengadaan);

                Alur::notifikasi($p->Id_user_ppbj ?: Alur::penggunaRole('PPBJ')->pluck('Id_user'), 'Barang Telah Diterima', "Barang paket {$p->kode()} sudah diterima Perlengkapan. Unggah dokumen pembayaran.", [
                    'pengadaan' => $p->Id_pengadaan, 'pengajuan' => $p->Id_pengajuan, 'tautan' => route('ppbj.pembayaran.show', $p->Id_pengadaan),
                ]);
                Alur::notifikasi([$p->penugasanPPK?->Id_user_ppk, $p->pengajuan?->Id_user_pemohon], 'Barang Telah Diterima', "Barang untuk permohonan {$p->pengajuan?->No_surat} ({$p->kode()}) telah diterima.", [
                    'pengadaan' => $p->Id_pengadaan, 'pengajuan' => $p->Id_pengajuan, 'kategori' => 'Approval',
                ]);

                return $p;
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($tersimpan);
            throw $e;
        }

        return redirect()->route('penerimaan.dokumentasi.show', $p->Id_pengadaan)->with('success', 'Penerimaan barang berhasil dicatat.');
    }
}
