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

    /** Daftar paket pada tahap Kontrak & SPK (menunggu kontrak, pengiriman, selesai). */
    public function index(Request $request)
    {
        $semua = DataPpbj::kontrak();
        $daftar = $this->paginasiDaftar($request, $semua, ['tinjauan', 'diproses', 'selesai']);

        return view('ppbj.kontrak.index', [
            'ringkasan' => [
                ['jumlah' => $semua->where('status', 'tinjauan')->count(), 'status' => 'tinjauan', 'label' => "Perlu\nUnggah"],
                ['jumlah' => $semua->where('status', 'diproses')->count(), 'status' => 'diproses', 'label' => "Kontrak\nAktif"],
                ['jumlah' => $semua->where('status', 'selesai')->count(), 'status' => 'selesai', 'label' => "Kontrak\nSelesai"],
            ],
        ] + $daftar);
    }

    /** Detail kontrak/SPK satu paket (hanya-baca). */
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

    /** Formulir unggah atau ubah kontrak/SPK; hanya sebelum barang diterima. */
    public function edit(int $id)
    {
        $kontrak = DataPpbj::detailKontrak($id);
        abort_if($kontrak === null || ! in_array($kontrak['status'], ['tinjauan', 'diproses'], true), 404);

        return view('ppbj.kontrak.edit', ['kontrak' => $kontrak, 'form' => DataPpbj::formKontrak(Pengadaan::findOrFail($id))]);
    }

    /** Simpan kontrak/SPK dan jadwal termin; validasi nilai <= pagu dan jumlah termin = nilai kontrak, lalu paket masuk tahap pengiriman. */
    public function update(Request $request, int $id)
    {
        $pengadaan = Pengadaan::with('dokumen')->findOrFail($id);
        $adaDokumen = $pengadaan->dokumen->whereIn('Kategori_dokumen', \App\Models\Referensi::semuaNilai('Jenis Dokumen Kontrak'))->isNotEmpty();

        $data = $request->validate([
            'dokumen_resmi' => [$adaDokumen ? 'nullable' : 'required', 'array', 'max:10'],
            'dokumen_resmi.*' => ['file', 'mimes:pdf,xlsx,jpg,jpeg', 'max:10240'],
            'nomor_dokumen' => ['required', 'string', 'max:255'],
            'jenis_dokumen' => ['required', Rule::in(\App\Models\Referensi::opsi('Jenis Dokumen Kontrak'))],
            'tanggal_terbit' => ['required', 'date'],
            'target_pengiriman' => ['required', 'date', 'after_or_equal:tanggal_terbit'],
            'tanggal_pengingat' => ['required', 'date', 'before_or_equal:target_pengiriman'],
            // Termin pembayaran: satu atau lebih baris (nominal + jatuh tempo)
            'termin' => ['required', 'array', 'min:1', 'max:12'],
            'termin.*.nominal' => ['required', 'string', 'max:30'],
            'termin.*.tanggal' => ['required', 'date', 'after_or_equal:tanggal_terbit'],
        ], [
            'termin.*.nominal.required' => 'Nominal setiap termin wajib diisi.',
            'termin.*.tanggal.required' => 'Jatuh tempo setiap termin wajib diisi.',
            'termin.*.tanggal.after_or_equal' => 'Jatuh tempo termin tidak boleh sebelum tanggal terbit.',
            'dokumen_resmi.required' => 'Dokumen kontrak/SPK wajib diunggah.',
            'tanggal_pengingat.before_or_equal' => 'Tanggal pengingat tidak boleh melewati target pengiriman.',
        ]);

        // Nilai kontrak = nilai paket; status kontrak otomatis
        $nilai = (int) round((float) ($pengadaan->Nominal_harga_akhir ?? $pengadaan->Nominal_anggaran));
        $daftarTermin = array_values($data['termin']);
        $jumlahTermin = count($daftarTermin);
        $termin = [];
        foreach ($daftarTermin as $i => $t) {
            $termin[$i + 1] = Format::angka($t['nominal']);
        }
        $jatuhTempoTermin = collect($daftarTermin)->mapWithKeys(fn ($t, $i) => [$i + 1 => $t['tanggal']])->all();
        for ($ke = 2; $ke <= $jumlahTermin; $ke++) {
            if ($jatuhTempoTermin[$ke] < $jatuhTempoTermin[$ke - 1]) {
                throw ValidationException::withMessages(['termin' => "Jatuh tempo termin {$ke} tidak boleh sebelum termin " . ($ke - 1) . '.']);
            }
        }

        if ($nilai <= 0 || $nilai > (float) $pengadaan->Nominal_anggaran) {
            throw ValidationException::withMessages(['nilai' => 'Nilai kontrak harus lebih dari nol dan tidak melebihi pagu paket (' . Format::rupiah($pengadaan->Nominal_anggaran) . ').']);
        }

        if (min($termin) <= 0 || array_sum($termin) !== $nilai) {
            throw ValidationException::withMessages(['termin' => 'Jumlah nominal termin harus sama dengan nilai kontrak (' . Format::rupiah($nilai) . ').']);
        }

        $daftarPath = \App\Support\Unggah::simpanSemua($request, 'dokumen_resmi', 'dokumen/kontrak');
        $path = $daftarPath[0] ?? null;

        try {
            $p = DB::transaction(function () use ($id, $data, $nilai, $termin, $jumlahTermin, $jatuhTempoTermin, $path, $daftarPath) {
                $p = Alur::kunciPaket($id);

                if (! in_array($p->Status_pengadaan, [Alur::P_KONTRAK, Alur::P_PENGIRIMAN], true)) {
                    throw ValidationException::withMessages(['nomor_dokumen' => 'Kontrak hanya dapat diunggah/diubah sebelum barang diterima.']);
                }

                $baru = $p->Status_pengadaan === Alur::P_KONTRAK;

                $p->update([
                    'Nomor_kontrak' => $data['nomor_dokumen'],
                    'Jenis_dokumen_kontrak' => $data['jenis_dokumen'],
                    'Nominal_harga_akhir' => $nilai,
                    'Status_kontrak' => 'Kontrak Terbit',
                    'Tanggal_terbit_kontrak' => $data['tanggal_terbit'],
                    // Nomor pengadaan berurut (angka) diberikan otomatis oleh sistem
                    'Nomor_pengadaan' => $p->Nomor_pengadaan ?: \App\Support\Ppbj\DataPpbj::nomorPengadaanBerikutnya(),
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
                    foreach ($daftarPath as $path) {
                        DokumenFile::create([
                            'Id_pengadaan' => $p->Id_pengadaan,
                            'Id_pengajuan' => $p->Id_pengajuan,
                            'Tanggal_dokumen' => now()->toDateString(),
                            'File_path' => $path,
                            'Kategori_dokumen' => $data['jenis_dokumen'],
                        ]);
                    }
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
                    $jatuhTempo = Carbon::parse($jatuhTempoTermin[$ke]);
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
                Storage::disk('public')->delete($daftarPath);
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
