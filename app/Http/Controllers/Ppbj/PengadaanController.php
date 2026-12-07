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

    public function show(int $id)
    {
        $pengadaan = DataPpbj::detailPengadaan($id);
        abort_if($pengadaan === null, 404);

        return view('ppbj.pengadaan.show', ['pengadaan' => $pengadaan]);
    }

    public function update(Request $request, int $id)
    {
        $pengadaan = Pengadaan::with('dokumen')->findOrFail($id);

        if (! in_array($pengadaan->Status_pengadaan, [Alur::P_DRAFT, Alur::P_REVISI], true)) {
            return back()->withErrors(['metode_pengadaan' => 'Paket sedang/sudah direviu sehingga tidak dapat diubah.']);
        }

        $kirim = $request->input('aksi', 'kirim') === 'kirim';
        $dokumenLama = $pengadaan->dokumen->where('Kategori_dokumen', self::KATEGORI_DOKUMEN)->isNotEmpty();
        $wajib = $kirim ? 'required' : 'nullable';

        $validated = $request->validate([
            'jenis_pengadaan' => [$wajib, Rule::in(Referensi::opsi('Jenis Pengadaan'))],
            'anggaran_akhir' => ['nullable', 'string', 'max:30'],
            'vendor' => [$wajib, 'nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'id_ppk' => [$wajib, 'nullable', 'integer', Rule::exists('users', 'Id_user')],
            'id_pp' => ['nullable', 'integer', Rule::exists('users', 'Id_user')],
            'dokumen_resmi' => [($kirim && ! $dokumenLama) ? 'required' : 'nullable', 'file', 'mimes:pdf,xlsx,jpg,jpeg', 'max:10240'],
        ], [
            'dokumen_resmi.required' => 'Dokumen resmi wajib diunggah sebelum paket dikirim untuk review.',
            'id_ppk.required' => 'PPK penanggung jawab wajib dipilih.',
        ]);

        $this->pastikanRole($validated['id_ppk'] ?? null, 'PPK', 'id_ppk');
        $this->pastikanRole($validated['id_pp'] ?? null, 'PP', 'id_pp');

        $akhir = Format::angka($validated['anggaran_akhir'] ?? null);
        if ($akhir > 0 && $akhir > (float) $pengadaan->Nominal_anggaran) {
            throw ValidationException::withMessages(['anggaran_akhir' => 'Anggaran akhir tidak boleh melebihi pagu paket (' . Format::rupiah($pengadaan->Nominal_anggaran) . ').']);
        }

        // Routing reviu otomatis berdasarkan nilai pengadaan (anggaran akhir, bila kosong pagu paket)
        $routing = \App\Support\MetodePengadaan::routing($akhir > 0 ? $akhir : (float) $pengadaan->Nominal_anggaran);
        if ($kirim && $routing === 'PP' && empty($validated['id_pp'])) {
            throw ValidationException::withMessages(['id_pp' => 'Nilai pengadaan Rp50 juta s.d. Rp200 juta wajib direviu PP. Pilih PP sebelum mengirim.']);
        }
        if ($routing !== 'PP') {
            $validated['id_pp'] = null; // PP hanya meninjau rentang Rp50-200 juta
        }

        $pathDokumen = $request->hasFile('dokumen_resmi') ? \App\Support\Unggah::simpan($request->file('dokumen_resmi'), 'dokumen/pengadaan') : null;

        try {
            $p = DB::transaction(function () use ($id, $validated, $pathDokumen, $kirim, $akhir, $routing) {
                $p = Alur::kunciPaket($id);
                $dariRevisi = $p->Status_pengadaan === Alur::P_REVISI;

                $p->fill([
                    'Jenis_pengadaan' => $validated['jenis_pengadaan'] ?? $p->Jenis_pengadaan,
                    'Nominal_harga_akhir' => $akhir > 0 ? $akhir : null,
                    'Vendor' => $validated['vendor'] ?? $p->Vendor,
                    'Catatan_pengadaan' => $validated['catatan'] ?? null,
                    'Id_user_ppbj' => $p->Id_user_ppbj ?: Auth::id(),
                    'Diperbarui_pada' => now(),
                ]);

                // Metode pengadaan ditentukan otomatis dari nilai paket & jenis (Perpres 46/2025)
                $p->Metode_pengadaan = \App\Support\MetodePengadaan::tentukan($akhir > 0 ? $akhir : (float) $p->Nominal_anggaran, $p->Jenis_pengadaan);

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
                    DokumenFile::create([
                        'Id_pengadaan' => $p->Id_pengadaan,
                        'Id_pengajuan' => $p->Id_pengajuan,
                        'Tanggal_dokumen' => now()->toDateString(),
                        'File_path' => $pathDokumen,
                        'Kategori_dokumen' => self::KATEGORI_DOKUMEN,
                    ]);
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
                Storage::disk('public')->delete($pathDokumen);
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

    private function pastikanRole(?int $idUser, string $role, string $field): void
    {
        if ($idUser && User::where('Id_user', $idUser)->first()?->namaRole() !== $role) {
            throw ValidationException::withMessages([$field => "Pengguna yang dipilih bukan {$role}."]);
        }
    }
}
