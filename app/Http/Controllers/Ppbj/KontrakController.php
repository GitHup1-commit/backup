<?php

namespace App\Http\Controllers\Ppbj;

use App\Http\Controllers\Concerns\PaginasiDaftar;
use App\Http\Controllers\Controller;
use App\Models\DokumenFile;
use App\Models\Pengadaan;
use App\Models\Reminder;
use App\Models\TerminPengadaan;
use App\Support\Alur;
use App\Support\Format;
use App\Support\Penerimaan\DataDokumentasi;
use App\Support\Ppbj\DataPpbj;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Kontrak & SPK (FR-19, FR-20): unggah kontrak setelah pelaksanaan, jadwal pengiriman, dan termin pembayaran. */
class KontrakController extends Controller
{
    use PaginasiDaftar;

    public function index(Request $request)
    {
        $semua = DataPpbj::kontrak();
        $daftar = $this->paginasiDaftar($request, $semua, ['tinjauan', 'diproses', 'selesai']);

        return view('ppbj.kontrak.index', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'tinjauan')->count(), 'label' => "Perlu\nUnggah"],
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'label' => "Kontrak\nAktif"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'label' => "Kontrak\nSelesai"],
            ],
        ] + $daftar);
    }

    public function show(int $id)
    {
        $kontrak = DataPpbj::detailKontrak($id);
        abort_if($kontrak === null, 404);

        return view('ppk.tracking.tahap.kontrak', [
            'kontrak'    => $kontrak,
            'layoutRole' => 'ppbj',
            'menuAktif'  => 'kontrak',
            'urlKembali' => route('ppbj.kontrak.index'),
        ]);
    }

    public function edit(int $id)
    {
        $kontrak = DataPpbj::detailKontrak($id);
        abort_if($kontrak === null || ! in_array($kontrak['status'], ['tinjauan', 'diproses'], true), 404);

        return view('ppbj.kontrak.edit', ['kontrak' => $kontrak, 'form' => DataPpbj::formKontrak(Pengadaan::findOrFail($id))]);
    }

    public function update(Request $request, int $id)
    {
        $pengadaan = Pengadaan::with('dokumen')->findOrFail($id);
        $adaDokumen = $pengadaan->dokumen->whereIn('Kategori_dokumen', ['Surat Kontrak', 'SPK', 'Surat Pesanan'])->isNotEmpty();

        $data = $request->validate([
            'dokumen_resmi' => [$adaDokumen ? 'nullable' : 'required', 'file', 'mimes:pdf,xlsx,jpg,jpeg', 'max:10240'],
            'nomor_dokumen' => ['required', 'string', 'max:255'],
            'jenis_dokumen' => ['required', Rule::in(['Surat Kontrak', 'SPK', 'Surat Pesanan'])],
            'nilai' => ['required', 'string', 'max:30'],
            'status' => ['required', Rule::in(['Kontrak Terbit', 'Menunggu Pengiriman'])],
            'tanggal_terbit' => ['required', 'date'],
            'tanggal_mulai' => ['required', 'date', 'after_or_equal:tanggal_terbit'],
            'target_pengiriman' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'tanggal_pengingat' => ['required', 'date', 'before_or_equal:target_pengiriman'],
            'jumlah_termin' => ['required', Rule::in(['1', '2'])],
            'termin_1_nominal' => ['required', 'string', 'max:30'],
            'termin_1_tanggal' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'termin_2_nominal' => ['required_if:jumlah_termin,2', 'nullable', 'string', 'max:30'],
            'termin_2_tanggal' => ['required_if:jumlah_termin,2', 'nullable', 'date', 'after_or_equal:termin_1_tanggal'],
        ], [
            'dokumen_resmi.required' => 'Dokumen kontrak/SPK wajib diunggah.',
            'tanggal_pengingat.before_or_equal' => 'Tanggal pengingat tidak boleh melewati target pengiriman.',
        ]);

        $nilai = Format::angka($data['nilai']);
        $jumlahTermin = (int) $data['jumlah_termin'];
        $termin = [1 => Format::angka($data['termin_1_nominal'])];
        if ($jumlahTermin === 2) {
            $termin[2] = Format::angka($data['termin_2_nominal']);
        }

        if ($nilai <= 0 || $nilai > (float) $pengadaan->Nominal_anggaran) {
            throw ValidationException::withMessages(['nilai' => 'Nilai kontrak harus lebih dari nol dan tidak melebihi pagu paket (' . Format::rupiah($pengadaan->Nominal_anggaran) . ').']);
        }

        if (min($termin) <= 0 || array_sum($termin) !== $nilai) {
            throw ValidationException::withMessages(['termin_1_nominal' => 'Jumlah nominal termin harus sama dengan nilai kontrak (' . Format::rupiah($nilai) . ').']);
        }

        $path = $request->hasFile('dokumen_resmi') ? \App\Support\Unggah::simpan($request->file('dokumen_resmi'), 'dokumen/kontrak') : null;

        try {
            $p = DB::transaction(function () use ($id, $data, $nilai, $termin, $jumlahTermin, $path) {
                $p = Alur::kunciPaket($id);

                if (! in_array($p->Status_pengadaan, [Alur::P_KONTRAK, Alur::P_PENGIRIMAN], true)) {
                    throw ValidationException::withMessages(['nomor_dokumen' => 'Kontrak hanya dapat diunggah/diubah sebelum barang diterima.']);
                }

                $baru = $p->Status_pengadaan === Alur::P_KONTRAK;

                $p->update([
                    'Nomor_kontrak' => $data['nomor_dokumen'],
                    'Jenis_dokumen_kontrak' => $data['jenis_dokumen'],
                    'Nominal_harga_akhir' => $nilai,
                    'Status_kontrak' => $data['status'],
                    'Tanggal_terbit_kontrak' => $data['tanggal_terbit'],
                    'Tanggal_mulai' => $data['tanggal_mulai'],
                    'Target_pengiriman' => $data['target_pengiriman'],
                    'Tanggal_pengingat' => $data['tanggal_pengingat'],
                    'Jumlah_termin' => $jumlahTermin,
                    'Status_pengadaan' => Alur::P_PENGIRIMAN,
                    'Diperbarui_pada' => now(),
                ]);

                // Termin pembayaran (FK pembayaran -> termin_pengadaan)
                TerminPengadaan::where('Id_pengadaan', $p->Id_pengadaan)->where('Termin_ke', '>', $jumlahTermin)->delete();
                foreach ($termin as $ke => $nominal) {
                    TerminPengadaan::updateOrCreate(['Id_pengadaan' => $p->Id_pengadaan, 'Termin_ke' => $ke], ['Nominal_termin' => $nominal]);
                }

                if ($path) {
                    DokumenFile::create([
                        'Id_pengadaan' => $p->Id_pengadaan,
                        'Id_pengajuan' => $p->Id_pengajuan,
                        'Tanggal_dokumen' => now()->toDateString(),
                        'File_path' => $path,
                        'Kategori_dokumen' => $data['jenis_dokumen'],
                    ]);
                }

                // Pengingat H-2 (FR-21): pengiriman barang dan jatuh tempo setiap termin
                Reminder::where('Id_pengadaan', $p->Id_pengadaan)->where('Status_reminder', 'Terjadwal')->delete();
                $target = Carbon::parse($data['target_pengiriman']);
                Reminder::create([
                    'Id_pengadaan' => $p->Id_pengadaan,
                    'Jenis_termin' => 'Pengiriman',
                    'Status_reminder' => 'Terjadwal',
                    'Tanggal_pengiriman' => $target->toDateString(),
                    'Tanggal_alarm_H2' => $target->copy()->subDays(2)->toDateString(),
                    'Termin_ke' => null,
                ]);

                if (! Carbon::parse($data['tanggal_pengingat'])->isSameDay($target->copy()->subDays(2))) {
                    Reminder::create([
                        'Id_pengadaan' => $p->Id_pengadaan,
                        'Jenis_termin' => 'Pengiriman',
                        'Status_reminder' => 'Terjadwal',
                        'Tanggal_pengiriman' => $target->toDateString(),
                        'Tanggal_alarm_H2' => $data['tanggal_pengingat'],
                        'Termin_ke' => null,
                    ]);
                }

                foreach ($termin as $ke => $nominal) {
                    $jatuhTempo = Carbon::parse($data['termin_' . $ke . '_tanggal']);
                    Reminder::where('Id_pengadaan', $p->Id_pengadaan)->where('Termin_ke', $ke)->delete();
                    Reminder::create([
                        'Id_pengadaan' => $p->Id_pengadaan,
                        'Jenis_termin' => 'Pembayaran',
                        'Status_reminder' => 'Terjadwal',
                        'Tanggal_pengiriman' => $jatuhTempo->toDateString(),
                        'Tanggal_alarm_H2' => $jatuhTempo->copy()->subDays(2)->toDateString(),
                        'Termin_ke' => $ke,
                    ]);
                }

                $p->load('pengajuan', 'penugasanPPK');
                Alur::log('Kontrak', $baru ? 'Unggah Kontrak' : 'Ubah Kontrak', "{$data['jenis_dokumen']} {$data['nomor_dokumen']} paket {$p->kode()}, target pengiriman " . Format::tanggal($target) . ", {$jumlahTermin} termin.", $p->Id_pengajuan, $p->Id_pengadaan);

                if ($baru) {
                    Alur::notifikasiRole('Perlengkapan', 'Barang Akan Dikirim', "Kontrak {$data['nomor_dokumen']} ({$p->kode()}) terbit. Target pengiriman " . Format::tanggal($target, 'd F Y') . '.', [
                        'pengadaan' => $p->Id_pengadaan, 'pengajuan' => $p->Id_pengajuan, 'kategori' => 'Approval', 'icon' => 'kontrak',
                        'tautan' => route('penerimaan.dokumentasi.show', $p->Id_pengadaan),
                    ]);
                    Alur::notifikasi([$p->penugasanPPK?->Id_user_ppk, $p->pengajuan?->Id_user_pemohon], 'Kontrak/SPK Terbit', "Kontrak {$data['nomor_dokumen']} untuk {$p->pengajuan?->Judul_surat} telah terbit.", [
                        'pengadaan' => $p->Id_pengadaan, 'pengajuan' => $p->Id_pengajuan, 'icon' => 'kontrak',
                    ]);
                }

                return $p;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        return redirect()->route('ppbj.kontrak.show', $p->Id_pengadaan)->with('success', 'Data kontrak/SPK dan jadwal pengingat tersimpan.');
    }

    /** "Lihat Penerimaan": Dokumentasi Penerimaan versi hanya-baca */
    public function penerimaan(int $id)
    {
        $kontrak = DataPpbj::detailKontrak($id);
        abort_if($kontrak === null, 404);

        $penerimaan = DataDokumentasi::cari($id);

        if ($penerimaan === null) {
            return redirect()->route('ppbj.kontrak.show', $id)->with('info', 'Barang belum dalam tahap pengiriman.');
        }

        return view('penerimaan.dokumentasi.show', [
            'penerimaan' => $penerimaan,
            'bacaSaja'   => true,
            'layoutRole' => 'ppbj',
            'menuAktif'  => 'kontrak',
            'urlKembali' => route('ppbj.kontrak.show', $id),
        ]);
    }
}
