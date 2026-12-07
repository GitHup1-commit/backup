<?php

namespace App\Support\Unit;

use App\Models\Pengadaan;
use App\Models\PengajuanSurat;
use App\Models\RiwayatApproval;
use App\Support\Alur;
use App\Support\Format;
use Illuminate\Support\Facades\Auth;

/**
 * Data halaman Tracking Permohonan (User Unit) dari database.
 * Hanya pengajuan milik pengguna yang sedang login yang dapat dilacak.
 */
class DataPermohonan
{
    /** Id pengajuan terbaru milik pengguna login (bukan draf bila ada) */
    public static function terbaru(): ?int
    {
        $query = PengajuanSurat::where('Id_user_pemohon', Auth::id());

        return (clone $query)->where('Status_surat', '<>', Alur::DRAFT)->max('Id_pengajuan')
            ?? $query->max('Id_pengajuan');
    }

    /** Pilihan pengajuan untuk dropdown tracking */
    public static function pilihan(): array
    {
        return PengajuanSurat::where('Id_user_pemohon', Auth::id())
            ->orderByDesc('Id_pengajuan')
            ->get(['Id_pengajuan', 'No_surat', 'Judul_surat'])
            ->map(fn ($p) => ['id' => $p->Id_pengajuan, 'label' => $p->No_surat . ' - ' . $p->Judul_surat])
            ->all();
    }

    /** Seluruh data tracking satu pengajuan; null jika bukan milik pengguna */
    public static function tracking(int $id): ?array
    {
        $pengajuan = PengajuanSurat::with(['pengadaan.penugasanPPK.petugas', 'pengadaan.mak', 'alokasiMak.mak', 'alokasiMak.pengadaan'])
            ->where('Id_user_pemohon', Auth::id())
            ->find($id);

        if ($pengajuan === null) {
            return null;
        }

        $paket = Alur::paketUtama($pengajuan);
        $ppk = $paket?->penugasanPPK?->petugas?->Nama_lengkap
            ?? Alur::approvalPengajuan($pengajuan, 'PPK')?->approver?->Nama_lengkap
            ?? '-';

        $target = $pengajuan->pengadaan->pluck('Target_pengiriman')->filter()->max();

        return [
            'permohonan' => [
                'id' => $pengajuan->Id_pengajuan,
                'no_surat' => $pengajuan->No_surat,
                'judul' => $pengajuan->Judul_surat,
                'status' => Alur::statusRingkas($pengajuan->Status_surat),
                'status_asli' => $pengajuan->Status_surat,
            ],
            'pilihanPermohonan' => self::pilihan(),
            'alur' => Alur::alur($pengajuan),
            'ringkasan' => [
                'pagu' => Format::rupiah($pengajuan->Nominal_pengadaan) . ',-',
                'pejabat' => $ppk,
                'target' => $target ? Format::tanggal($target, 'd F Y') . ' (Target Pengiriman)' : 'Belum ditetapkan',
            ],
            'kasus' => self::kasus(),
            'split' => self::split($pengajuan),
        ];
    }

    /** Ringkasan status khusus seluruh pengajuan milik pengguna */
    private static function kasus(): array
    {
        $milik = PengajuanSurat::where('Id_user_pemohon', Auth::id());
        $idMilik = (clone $milik)->pluck('Id_pengajuan');

        $catatanTerakhir = fn (string $status) => RiwayatApproval::whereIn('Id_pengajuan', $idMilik)
            ->where('Status_approval', $status)
            ->orderByDesc('Id_approval')
            ->value('Catatan');

        $terlambat = Pengadaan::whereIn('Id_pengajuan', $idMilik)
            ->whereIn('Status_pengadaan', [Alur::P_PENGIRIMAN])
            ->whereDate('Target_pengiriman', '<', now()->toDateString())
            ->get();

        return [
            [
                'label' => 'Ditolak', 'warna' => 'tolak',
                'jumlah' => (clone $milik)->where('Status_surat', Alur::DITOLAK)->count(),
                'judul' => 'Alasan penolakan',
                'keterangan' => $catatanTerakhir('Ditolak') ?? 'Tidak ada permohonan yang ditolak.',
            ],
            [
                'label' => 'Dibatalkan', 'warna' => 'tangguh',
                'jumlah' => (clone $milik)->where('Status_surat', Alur::DIBATALKAN)->count(),
                'judul' => 'Alasan pembatalan',
                'keterangan' => \App\Models\LogAktivitas::whereIn('Id_pengajuan', $idMilik)->where('Aksi', 'Batalkan Pengajuan')->orderByDesc('Id_log')->value('Keterangan')
                    ?? 'Tidak ada permohonan yang dibatalkan.',
            ],
            [
                'label' => 'Perlu Revisi', 'warna' => 'revisi',
                'jumlah' => (clone $milik)->where('Status_surat', Alur::REVISI)->count(),
                'judul' => 'Catatan reviewer',
                'keterangan' => $catatanTerakhir('Revisi') ?? 'Tidak ada permohonan yang perlu direvisi.',
            ],
            [
                'label' => 'Terlambat', 'warna' => 'terlambat',
                'jumlah' => $terlambat->count(),
                'judul' => 'Keterlambatan',
                'keterangan' => $terlambat->isNotEmpty()
                    ? 'Pengiriman melewati target ' . Format::tanggal($terlambat->min('Target_pengiriman')) . ' dan barang belum diterima.'
                    : 'Tidak ada pengiriman yang terlambat.',
            ],
        ];
    }

    /** Permohonan induk dan paket turunan hasil split MAK */
    private static function split(PengajuanSurat $pengajuan): array
    {
        $daftar = [['kode' => $pengajuan->No_surat, 'keterangan' => 'Permohonan induk']];

        foreach ($pengajuan->alokasiMak->sortBy('Urutan_alokasi') as $alokasi) {
            $paket = $alokasi->pengadaan;

            if ($paket->isEmpty()) {
                $daftar[] = [
                    'kode' => $pengajuan->No_surat . '-' . chr(64 + $alokasi->Urutan_alokasi),
                    'keterangan' => ($alokasi->mak?->Kode_MAK ?? 'MAK belum dipilih') . ' · ' . Format::rupiah($alokasi->Nominal_alokasi) . ' · belum berpaket',
                ];
                continue;
            }

            foreach ($paket as $p) {
                $daftar[] = [
                    'kode' => $p->kode(),
                    'keterangan' => ($alokasi->mak?->Kode_MAK ?? '-') . ' · ' . ($p->Jenis_pengadaan ?: '-') . ' · ' . $p->Status_pengadaan,
                ];
            }
        }

        $jumlahAnak = count($daftar) - 1;

        return [
            'jumlah' => $jumlahAnak,
            'judul' => $jumlahAnak > 0 ? 'Pembagian permohonan ' . $pengajuan->No_surat : 'Permohonan belum dibagi (split)',
            'daftar' => $daftar,
            'catatan' => 'Dokumen pengadaan child tetap terlacak ke permohonan induk dan dapat diikuti secara terpisah tanpa kehilangan konteks asal.',
        ];
    }
}
