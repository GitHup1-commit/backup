<?php

namespace App\Http\Controllers\Keuangan;

use App\Http\Controllers\Controller;
use App\Models\DokumenFile;
use App\Models\Pembayaran;
use App\Models\Reminder;
use App\Support\Alur;
use App\Support\Format;
use App\Support\Keuangan\DataPenerimaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PembayaranController extends Controller
{
    /** Detail Pembayaran: diproses = form realisasi, selesai = dokumentasi pembayaran */
    public function show(int $id)
    {
        $pembayaran = DataPenerimaan::cari($id);
        abort_if($pembayaran === null, 404);

        return view('keuangan.pembayaran.show', ['pembayaran' => $pembayaran]);
    }

    /** Kirim Bukti Penerimaan: unggah bukti transfer dan tandai lunas (FR-29) */
    public function realisasi(Request $request, int $id)
    {
        $data = $request->validate([
            'tanggal_pembayaran' => ['required', 'date', 'before_or_equal:today'],
            'jumlah_dibayar' => ['required', 'string', 'max:50'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'bukti_transfer' => ['required', 'file', 'mimes:pdf,jpg,jpeg', 'max:5120'],
            'pernyataan_dana' => ['accepted'],
        ], [
            'bukti_transfer.required' => 'Bukti transfer wajib diunggah.',
            'pernyataan_dana.accepted' => 'Pernyataan dana wajib dicentang.',
        ]);

        $jumlah = Format::angka($data['jumlah_dibayar']);
        $path = \App\Support\Unggah::simpan($request->file('bukti_transfer'), 'dokumen/pembayaran');

        try {
            $hasil = DB::transaction(function () use ($id, $data, $jumlah, $path) {
                $bayar = Pembayaran::where('Id_pembayaran', $id)->lockForUpdate()->firstOrFail();
                $p = Alur::kunciPaket($bayar->Id_pengadaan);

                if ($bayar->Status_bayar !== 'Menunggu Pembayaran' || $p->Status_pengadaan !== Alur::P_PEMBAYARAN) {
                    throw ValidationException::withMessages(['bukti_transfer' => 'Pembayaran ini tidak sedang menunggu realisasi.']);
                }

                if ($jumlah <= 0 || $jumlah > (int) round((float) $bayar->Nominal_dibayar)) {
                    throw ValidationException::withMessages(['jumlah_dibayar' => 'Jumlah dibayar harus lebih dari nol dan tidak melebihi nilai perintah bayar.']);
                }

                $bayar->update([
                    'Status_bayar' => 'Lunas',
                    'Tanggal_bayar' => $data['tanggal_pembayaran'],
                    'Id_user_keuangan' => Auth::id(),
                    'Bruto' => (string) $jumlah,
                    'Neto' => (string) $jumlah,
                    'Catatan_bayar' => $data['catatan'] ?? null,
                    'Nomor_referensi' => sprintf('TRF-%s-%04d', now()->format('Ymd'), $bayar->Id_pembayaran),
                    'Selesai_pada' => now(),
                ]);

                DokumenFile::create([
                    'Id_pengadaan' => $p->Id_pengadaan,
                    'Id_pengajuan' => $p->Id_pengajuan,
                    'Id_pembayaran' => $bayar->Id_pembayaran,
                    'Tanggal_dokumen' => now()->toDateString(),
                    'File_path' => $path,
                    'Kategori_dokumen' => 'Bukti Transfer',
                ]);

                Reminder::where('Id_pengadaan', $p->Id_pengadaan)->where('Termin_ke', $bayar->Termin_ke)->update(['Status_reminder' => 'Selesai']);

                $sisaTermin = (int) ($p->Jumlah_termin ?: 1) > $bayar->Termin_ke;
                $p->update([
                    'Status_pengadaan' => $sisaTermin ? Alur::P_DITERIMA : Alur::P_SELESAI,
                    'Status_kontrak' => $sisaTermin ? 'Termin ' . $bayar->Termin_ke . ' Lunas' : 'Selesai',
                    'Diperbarui_pada' => now(),
                ]);

                $p->load('pengajuan', 'penugasanPPK');
                Alur::log('Pembayaran', 'Realisasi Pembayaran', "Termin {$bayar->Termin_ke} paket {$p->kode()} dibayar " . Format::rupiah($jumlah) . '.', $p->Id_pengajuan, $p->Id_pengadaan);

                Alur::notifikasi([$p->Id_user_ppbj, $p->penugasanPPK?->Id_user_ppk], 'Pembayaran Terealisasi', "Pembayaran termin {$bayar->Termin_ke} paket {$p->kode()} telah direalisasikan Keuangan." . ($sisaTermin ? ' Siapkan dokumen termin berikutnya.' : ''), [
                    'pengadaan' => $p->Id_pengadaan,
                    'pengajuan' => $p->Id_pengajuan,
                ]);

                if (! $sisaTermin) {
                    Alur::periksaPengajuanSelesai($p->pengajuan);
                }

                return $bayar;
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }

        return redirect()->route('keuangan.pembayaran.show', $hasil->Id_pembayaran)->with('success', 'Bukti pembayaran tersimpan dan pembayaran ditandai lunas.');
    }
}
