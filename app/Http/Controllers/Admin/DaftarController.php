<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\DaftarAdmin;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Support\Admin\DataAdmin;
use Illuminate\Http\Request;
use App\Models\Mak;
use App\Models\Unit;
use App\Models\PengajuanSurat;
use App\Models\Pengadaan;
use Illuminate\Support\Facades\DB;
use App\Models\DokumenFile;

class DaftarController extends Controller
{
    use DaftarAdmin;

    /** Halaman daftar satu bagian Data Admin (mis. pengguna, MAK, referensi) dengan pencarian, filter, dan paginasi. */
    public function index(Request $request, string $bagian)
    {
        $data = DataAdmin::bagian($bagian);

        abort_if($data === null, 404);

        // Khusus Pengajuan Surat: ambil data langsung dari PostgreSQL.
        if ($bagian === 'pengajuan') {

            $pengajuan = PengajuanSurat::with(['pemohon.unit'])
                ->orderBy('Id_pengajuan')
                ->get();

            // Memetakan pengajuan aktual untuk tabel.
            $data['baris'] = $pengajuan->map(function (PengajuanSurat $item) {

                $unit = $item->pemohon?->unit?->Nama_unit
                    ?? $item->pemohon?->Asal_unit
                    ?? '-';

                $nominal = is_numeric($item->Nominal_pengadaan)
                    ? 'Rp ' . number_format(
                        (float) $item->Nominal_pengadaan,
                        0,
                        ',',
                        '.'
                    )
                    : ($item->Nominal_pengadaan ?: '-');

                return [
                    'id' => $item->Id_pengajuan,
                    'no_surat' => $item->No_surat,
                    'keterangan' => '',
                    'unit' => $unit,
                    'judul' => $item->Judul_surat,
                    'nilai' => $nominal,
                    'status' => $item->Status_surat,
                ];
            })->all();

            // Menghitung ringkasan berdasarkan status aktual.
            $data['kartu'] = [
                [
                    'jumlah' => $pengajuan->count(),
                    'label' => 'Total Pengajuan',
                ],
                [
                    'jumlah' => $pengajuan->where(
                        'Status_surat',
                        'Draft'
                    )->count(),
                    'label' => 'Draft',
                ],
                [
                    'jumlah' => $pengajuan->where(
                        'Status_surat',
                        'Menunggu Persetujuan Awal'
                    )->count(),
                    'label' => 'Menunggu Persetujuan Awal',
                ],
                [
                    'jumlah' => $pengajuan->where(
                        'Status_surat',
                        'Disetujui Wadir 2 & PPK'
                    )->count(),
                    'label' => 'Disetujui Wadir 2 & PPK',
                ],
            ];
        }

        
// Khusus Data Pengadaan: ambil data langsung dari PostgreSQL.
elseif ($bagian === 'pengadaan') {

    $pengadaan = Pengadaan::with('pengajuan')
        ->orderBy('Id_pengadaan')
        ->get();

    // Memetakan data paket pengadaan aktual.
    $data['baris'] = $pengadaan->map(function (Pengadaan $item) {

        $nominal = is_numeric($item->Nominal_anggaran)
            ? 'Rp ' . number_format(
                (float) $item->Nominal_anggaran,
                0,
                ',',
                '.'
            )
            : ($item->Nominal_anggaran ?: '-');

        return [
            'id' => $item->Id_pengadaan,
            'kode' => $item->kode(),
            'no_surat' => $item->pengajuan?->No_surat ?? '-',
            'nama' => $item->pengajuan?->Judul_surat ?? '-',
            'metode' => $item->Metode_pengadaan ?: '-',
            'nilai' => $nominal,
            'status' => $item->Status_pengadaan ?: '-',
        ];
    })->all();

    // Menghitung jumlah paket berdasarkan status aktual.
    $data['kartu'] = [
        [
            'jumlah' => $pengadaan->count(),
            'label' => 'Total Paket',
        ],
        [
            'jumlah' => $pengadaan->whereNotIn(
                'Status_pengadaan',
                [\App\Support\Alur::P_SELESAI, \App\Support\Alur::P_DIBATALKAN]
            )->count(),
            'label' => 'Sedang Berjalan',
        ],
        [
            'jumlah' => DB::table('penerimaan_barang')
                ->distinct()
                ->count('Id_pengadaan'),
            'label' => 'Barang Diterima',
        ],
        [
            'jumlah' => $pengadaan->where(
                'Status_pengadaan',
                \App\Support\Alur::P_SELESAI
            )->count(),
            'label' => 'Selesai',
        ],
    ];

    // Kolom tabel Data Pengadaan.
    $data['kolom'] = [
        [
            'label' => 'ID Pengadaan',
            'tipe' => 'utama',
            'kunci' => 'kode',
        ],
        [
            'label' => 'Nomor Surat',
            'tipe' => 'teks',
            'kunci' => 'no_surat',
        ],
        [
            'label' => 'Nama Paket',
            'tipe' => 'teks',
            'kunci' => 'nama',
        ],
        [
            'label' => 'Metode',
            'tipe' => 'teks',
            'kunci' => 'metode',
        ],
        [
            'label' => 'Nilai',
            'tipe' => 'teks',
            'kunci' => 'nilai',
        ],
        [
            'label' => 'Status',
            'tipe' => 'pil',
            'kunci' => 'status',
            'huruf' => false,
            'pil' => [
                'Draft PPBJ' => 'abu',
                'Review PP' => 'kuning',
                'Review PPK' => 'kuning',
                'Revisi' => 'merah',
                'Menunggu Kontrak' => 'biru',
                'Menunggu Pengiriman' => 'biru',
                'Barang Diterima' => 'biru',
                'Persetujuan Pembayaran' => 'kuning',
                'Siap Perintah Bayar' => 'kuning',
                'Proses Pembayaran' => 'kuning',
                'Selesai' => 'hijau',
                'Dibatalkan' => 'merah',
            ],
        ],
    ];
}

        // Khusus Data Pengadaan: ambil data langsung dari PostgreSQL.
        
        // Khusus Dokumen & Lampiran: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'dokumen') {

            $dokumen = DokumenFile::with('pengajuan')
                ->orderBy('Id_dokumen')
                ->get();

            // Memetakan dokumen aktual untuk ditampilkan pada tabel.
            $data['baris'] = $dokumen->map(function (DokumenFile $item) {

                return [
                    'id' => $item->Id_dokumen,
                    'kode' => $item->Id_dokumen,
                    'keterangan' => $item->pengajuan?->Judul_surat ?? '-',
                    'no_surat' => $item->pengajuan?->No_surat ?? '-',
                    'kategori' => $item->Kategori_dokumen ?: '-',
                    'file' => $item->File_path
                        ? basename($item->File_path)
                        : '-',
                    'tanggal' => $item->Tanggal_dokumen
                        ? $item->Tanggal_dokumen->format('d M Y')
                        : '-',
                ];
            })->all();

            // Menghitung statistik berdasarkan kategori dokumen aktual.
            $data['kartu'] = [
                [
                    'jumlah' => $dokumen->count(),
                    'label' => 'Total Dokumen',
                ],
                [
                    'jumlah' => $dokumen->where(
                        'Kategori_dokumen',
                        'KAK'
                    )->count(),
                    'label' => 'Dokumen KAK',
                ],
                [
                    'jumlah' => $dokumen->where(
                        'Kategori_dokumen',
                        'RAB'
                    )->count(),
                    'label' => 'Dokumen RAB',
                ],
                [
                    'jumlah' => $dokumen->where(
                        'Kategori_dokumen',
                        'Spesifikasi'
                    )->count(),
                    'label' => 'Dokumen Spesifikasi',
                ],
            ];

            // Konfigurasi kolom tabel Dokumen & Lampiran.
            $data['kolom'] = [
                [
                    'label' => 'ID Dokumen',
                    'tipe' => 'utama',
                    'kunci' => 'kode',
                ],
                [
                    'label' => 'Nomor Surat',
                    'tipe' => 'teks',
                    'kunci' => 'no_surat',
                ],
                [
                    'label' => 'Kategori',
                    'tipe' => 'pil',
                    'kunci' => 'kategori',
                    'pil' => [
                        'KAK' => 'biru',
                        'RAB' => 'hijau',
                        'Spesifikasi' => 'kuning',
                    ],
                    'huruf' => false,
                ],
                [
                    'label' => 'Nama File',
                    'tipe' => 'teks',
                    'kunci' => 'file',
                ],
                [
                    'label' => 'Tanggal Dokumen',
                    'tipe' => 'teks',
                    'kunci' => 'tanggal',
                ],
            ];
        }


        // Khusus Riwayat Approval: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'approval') {

            $approval = DB::table('riwayat_approval as ra')
                ->leftJoin(
                    'pengajuan_surat as ps',
                    'ra.Id_pengajuan',
                    '=',
                    'ps.Id_pengajuan'
                )
                ->leftJoin(
                    'pengadaan as p',
                    'ra.Id_pengadaan',
                    '=',
                    'p.Id_pengadaan'
                )
                ->leftJoin(
                    'pengajuan_surat as ps_pengadaan',
                    'p.Id_pengajuan',
                    '=',
                    'ps_pengadaan.Id_pengajuan'
                )
                ->leftJoin(
                    'users as approver',
                    'ra.Id_user_approver',
                    '=',
                    'approver.Id_user'
                )
                ->select(
                    'ra.Id_approval',
                    'ra.Id_pengajuan',
                    'ra.Id_pengadaan',
                    'ra.Versi_pengajuan',
                    'ra.Versi_pengadaan',
                    'ra.Tahapan_approval',
                    'ra.Status_approval',
                    'ra.Tanggal_approval',
                    'ra.Catatan',
                    'approver.Nama_lengkap',
                    DB::raw('COALESCE(ps."No_surat", ps_pengadaan."No_surat") as "No_surat"')
                )
                ->orderByDesc('ra.Tanggal_approval')
                ->orderByDesc('ra.Id_approval')
                ->get();

            // Memetakan riwayat approval aktual untuk tabel.
            $data['baris'] = $approval->map(function ($item) {
                return [
                    'id' => $item->Id_approval,
                    'referensi' => $item->No_surat ?: '-',
                    'tahap' => $item->Tahapan_approval ?: '-',
                    'pelaku' => $item->Nama_lengkap ?: '-',
                    'keputusan' => $item->Status_approval ?: '-',
                    'tanggal' => $item->Tanggal_approval
                        ? \Carbon\Carbon::parse($item->Tanggal_approval)->format('d M Y')
                        : '-',
                    'catatan' => $item->Catatan ?: '-',

                    // Informasi tambahan untuk kebutuhan detail.
                    'versi_pengajuan' => $item->Versi_pengajuan ?? '-',
                    'versi_pengadaan' => $item->Versi_pengadaan ?? '-',
                    'id_pengajuan' => $item->Id_pengajuan ?? '-',
                    'id_pengadaan' => $item->Id_pengadaan ?? '-',
                ];
            })->all();

            
// Menghitung statistik berdasarkan keputusan aktual.
$data['kartu'] = [
    [
        'jumlah' => $approval->count(),
        'label' => 'Total Approval',
    ],
    [
        'jumlah' => $approval->where(
            'Status_approval',
            'Disetujui'
        )->count(),
        'label' => 'Disetujui',
    ],
    [
        'jumlah' => $approval->where(
            'Status_approval',
            'Revisi'
        )->count(),
        'label' => 'Revisi',
    ],
    [
        'jumlah' => $approval->where(
            'Status_approval',
            'Ditolak'
        )->count(),
        'label' => 'Ditolak',
    ],
];
        }


        // Khusus Manajemen Pengguna: ambil data langsung dari PostgreSQL.
        elseif ($bagian === 'pengguna') {

            $pengguna = User::with(['role', 'unit'])
                ->orderBy('Id_user')
                ->get();

            // Memetakan data pengguna untuk ditampilkan pada tabel.
            $data['baris'] = $pengguna->map(function (User $user) {
                return [
                    'id' => $user->Id_user,
                    'nama' => $user->Nama_lengkap,
                    'keterangan' => $user->NIP ?: 'NIP belum tersedia',
                    'email' => $user->Email_user,
                    'nip' => $user->NIP ?? '',
                    'unit' => $user->unit?->Nama_unit ?? '-',
                    'Id_unit' => $user->Id_unit,
                    'role' => $user->role?->Nama_role ?? '-',
                    'role_id' => $user->Id_role,
                    'status' => $user->Status_user ?? 'Nonaktif',
                ];
            })->all();

            // Menghitung kartu ringkasan pengguna.
            $data['kartu'] = [
                [
                    'jumlah' => $pengguna->count(),
                    'label' => 'Total Pengguna',
                ],
                [
                    'jumlah' => $pengguna->where('Status_user', 'Aktif')->count(),
                    'label' => 'Akun Aktif',
                ],
                [
                    'jumlah' => $pengguna->where('Status_user', 'Nonaktif')->count(),
                    'label' => 'Nonaktif',
                ],
                [
                    'jumlah' => Role::count(),
                    'label' => 'Role Terdaftar',
                ],
            ];

            // Mengambil pilihan Role langsung dari tabel roles.
            $pilihanRole = Role::orderBy('Id_role')
                ->get(['Id_role', 'Nama_role'])
                ->map(function (Role $role) {
                    return [
                        'value' => (string) $role->Id_role,
                        'label' => $role->Nama_role,
                    ];
                })
                ->all();

            $pilihanUnit = Unit::orderBy('Nama_unit')
                ->get(['Id_unit', 'Nama_unit'])
                ->map(fn ($unit) => [
                    'value' => (string) $unit->Id_unit,
                    'label' => $unit->Nama_unit,
                ])
                ->all();

            // Mengirim pilihan Role dan Unit ke dropdown modal.
            foreach ($data['detail'] as &$field) {
                if ($field['kunci'] === 'role_id') {
                    $field['opsi'] = $pilihanRole;
                }

                if ($field['kunci'] === 'Id_unit') {
                    $field['opsi'] = $pilihanUnit;
                }
            }
            unset($field);
        }

        elseif ($bagian === 'mak') {

            $mak = Mak::orderBy('Kode_MAK')
                ->get();

            // Mengambil data MAK langsung dari PostgreSQL.
            $data['baris'] = $mak->map(function (Mak $item) {
                return [
                    'id' => $item->Id_MAK,
                    'kode' => $item->Kode_MAK,
                    'nama' => $item->Nama_MAK,
                    'jenis' => $item->Jenis_anggaran,
                    'keterangan' => '',
                ];
            })->all();

            // Isian modal: jenis anggaran dipilih dari master referensi (FR-05).
            $data['detail'] = [
                ['label' => 'Kode MAK', 'kunci' => 'kode', 'nama' => 'kode'],
                ['label' => 'Nama Mata Anggaran', 'kunci' => 'nama', 'nama' => 'nama'],
                ['label' => 'Jenis Anggaran', 'kunci' => 'jenis', 'nama' => 'jenis', 'opsi' => \App\Models\Referensi::opsi('Jenis Anggaran')],
            ];

            // Ringkasan jumlah MAK aktual.
            $data['kartu'] = [
                [
                    'jumlah' => $mak->count(),
                    'label' => 'Total MAK',
                ],
            ];
        }

        elseif ($bagian === 'unit') {

            $units = Unit::withCount('users')
                ->orderBy('Nama_unit')
                ->get();

            // Data Unit aktual dari PostgreSQL.
            $data['baris'] = $units->map(function (Unit $unit) {
                return [
                    'id' => $unit->Id_unit,
                    'nama' => $unit->Nama_unit,
                    'keterangan' => 'ID Unit: ' . $unit->Id_unit,
                ];
            })->all();

            // Ringkasan jumlah Unit.
            $data['kartu'] = [
                [
                    'jumlah' => $units->count(),
                    'label' => 'Total Unit',
                ],
            ];

            // Kolom tabel Unit.
            $data['kolom'] = [
                [
                    'label' => 'Nama Unit / Fakultas',
                    'tipe' => 'utama',
                    'kunci' => 'nama',
                ],
            ];

            // Isian modal Detail dan Edit.
            $data['detail'] = [
                [
                    'label' => 'ID Unit',
                    'kunci' => 'id',
                    'tetap' => true,
                ],
                [
                    'label' => 'Nama Unit / Fakultas',
                    'kunci' => 'nama',
                    'nama' => 'nama',
                ],
            ];
        }

        elseif ($bagian === 'role') {

            $roles = Role::orderBy('Id_role')->get();

            $data['baris'] = $roles->map(function ($role) {
                return [
                    'id' => $role->Id_role,
                    'nama' => $role->Nama_role,
                    'hak_akses' => $role->Hak_akses ?? '-',
                    'keterangan' => 'ID Role: ' . $role->Id_role,
                ];
            })->all();

            $data['kartu'] = [
                [
                    'jumlah' => $roles->count(),
                    'label' => 'Total Role',
                ],
            ];

            $data['kolom'] = [
                [
                    'label' => 'Nama Role',
                    'tipe' => 'utama',
                    'kunci' => 'nama',
                ],
                [
                    'label' => 'Hak Akses',
                    'tipe' => 'teks',
                    'kunci' => 'hak_akses',
                ],
            ];
        }


        elseif ($bagian === 'referensi') {
            $ref = \App\Models\Referensi::orderBy('Kategori')->orderBy('Nilai')->get();
            $data['baris'] = $ref->map(fn ($r) => [
                'id' => $r->Id_referensi,
                'nilai' => $r->Nilai,
                'kategori' => $r->Kategori,
                'status' => $r->Aktif ? 'Aktif' : 'Nonaktif',
                'keterangan' => '',
            ])->all();
            $data['kartu'] = collect(\App\Models\Referensi::KATEGORI)
                ->map(fn ($k) => ['jumlah' => $ref->where('Kategori', $k)->count(), 'label' => $k])
                ->prepend(['jumlah' => $ref->count(), 'label' => 'Total Referensi'])
                ->all();
        }
        elseif ($bagian === 'alokasi') {
            $alokasi = \App\Models\AlokasiMak::with(['pengajuan', 'mak', 'pengadaan'])->orderByDesc('Id_pengajuan')->orderBy('Urutan_alokasi')->get();
            $data['baris'] = $alokasi->map(function ($a) {
                $paket = $a->pengadaan->where('Status_pengadaan', '<>', \App\Support\Alur::P_DIBATALKAN)->count();

                return [
                    'id' => $a->Id_alokasi,
                    'no_surat' => $a->pengajuan?->No_surat ?? '-',
                    'keterangan' => $a->pengajuan?->Judul_surat ?? '',
                    'mak' => $a->mak ? $a->mak->Kode_MAK . ' - ' . $a->mak->Nama_MAK : '-',
                    'jenis' => $a->mak?->Jenis_anggaran ?? '-',
                    'urutan' => $a->Urutan_alokasi,
                    'paket' => $paket . ' paket',
                    'status' => $paket > 0 ? 'Berpaket' : ($a->tidakDipakai() ? 'Tidak Dipakai' : 'Belum Dipaketkan'),
                ];
            })->all();
            $data['kolom'][5]['huruf'] = false;
            $hitung = collect($data['baris'])->countBy('status');
            $data['kartu'] = [
                ['jumlah' => count($data['baris']), 'label' => 'Total Alokasi'],
                ['jumlah' => $hitung['Berpaket'] ?? 0, 'label' => 'Berpaket'],
                ['jumlah' => $hitung['Belum Dipaketkan'] ?? 0, 'label' => 'Belum Dipaketkan'],
                ['jumlah' => $hitung['Tidak Dipakai'] ?? 0, 'label' => 'Tidak Dipakai'],
            ];
        }
        elseif ($bagian === 'termin') {
            $termin = \App\Models\TerminPengadaan::with('pengadaan.pengajuan')->orderByDesc('Id_pengadaan')->orderBy('Termin_ke')->get();
            $bayar = \App\Models\Pembayaran::get(['Id_pengadaan', 'Termin_ke', 'Status_bayar'])->keyBy(fn ($b) => $b->Id_pengadaan . '-' . $b->Termin_ke);
            $tempo = \App\Models\Reminder::where('Jenis_termin', 'Pembayaran')->get()->keyBy(fn ($r) => $r->Id_pengadaan . '-' . $r->Termin_ke);
            $data['baris'] = $termin->map(function ($t) use ($bayar, $tempo) {
                $b = $bayar->get($t->Id_pengadaan . '-' . $t->Termin_ke);

                return [
                    'id' => $t->Id_termin_pengadaan,
                    'paket' => $t->pengadaan?->kode() ?? '-',
                    'keterangan' => $t->pengadaan?->pengajuan?->No_surat ?? '',
                    'termin' => 'Termin ' . $t->Termin_ke,
                    'nilai' => \App\Support\Format::rupiah($t->Nominal_termin),
                    'jatuh_tempo' => ($r = $tempo->get($t->Id_pengadaan . '-' . $t->Termin_ke)) ? \App\Support\Format::tanggal($r->Tanggal_pengiriman) : '-',
                    'status' => $b === null ? 'Belum Ditagih' : ($b->Status_bayar === 'Lunas' ? 'Lunas' : 'Diproses'),
                ];
            })->all();
            $data['kolom'][4]['huruf'] = false;
            $hitung = collect($data['baris'])->countBy('status');
            $data['kartu'] = [
                ['jumlah' => count($data['baris']), 'label' => 'Total Termin'],
                ['jumlah' => $hitung['Belum Ditagih'] ?? 0, 'label' => 'Belum Ditagih'],
                ['jumlah' => $hitung['Diproses'] ?? 0, 'label' => 'Diproses'],
                ['jumlah' => $hitung['Lunas'] ?? 0, 'label' => 'Lunas'],
            ];
        }
        elseif ($bagian === 'reminder') {
            $reminder = \App\Models\Reminder::with('pengadaan.pengajuan')->orderByDesc('Tanggal_alarm_H2')->get();
            $data['baris'] = $reminder->map(fn ($r) => [
                'id' => $r->Id_reminder,
                'referensi' => $r->pengadaan?->kode() ?? '-',
                'keterangan' => $r->pengadaan?->pengajuan?->No_surat ?? '',
                'judul' => $r->Jenis_termin === 'Pembayaran'
                    ? 'Jatuh tempo pembayaran termin ' . $r->Termin_ke . ' (' . \App\Support\Format::tanggal($r->Tanggal_pengiriman) . ')'
                    : 'Target pengiriman barang (' . \App\Support\Format::tanggal($r->Tanggal_pengiriman) . ')',
                'tanggal' => \App\Support\Format::tanggal($r->Tanggal_alarm_H2),
                'penerima' => $r->Jenis_termin === 'Pembayaran' ? 'PPBJ, PPK, Keuangan' : 'PPBJ, PPK, Keuangan, Perlengkapan',
                'jenis' => 'H-2 ' . $r->Jenis_termin,
                'status' => $r->Status_reminder,
            ])->all();
            $data['kolom'][5]['pil'] = ['Terjadwal' => 'kuning', 'Terkirim' => 'hijau', 'Selesai' => 'abu', 'Dibatalkan' => 'merah'];
            $data['kolom'][5]['huruf'] = false;
            $data['kartu'] = [
                ['jumlah' => $reminder->count(), 'label' => 'Total Pengingat'],
                ['jumlah' => $reminder->where('Status_reminder', 'Terjadwal')->count(), 'label' => 'Terjadwal'],
                ['jumlah' => $reminder->where('Status_reminder', 'Terkirim')->count(), 'label' => 'Terkirim'],
                ['jumlah' => $reminder->where('Status_reminder', 'Selesai')->count(), 'label' => 'Selesai'],
            ];
        }
        elseif ($bagian === 'penerimaan') {
            $terima = \App\Models\PenerimaanBarang::with(['pengadaan.pengajuan', 'petugas'])->orderByDesc('Id_penerimaan')->get();
            $data['baris'] = $terima->map(fn ($t) => [
                'id' => $t->Id_penerimaan,
                'referensi' => $t->Nomor_penerimaan ?? ('PB-' . $t->Id_penerimaan),
                'keterangan' => $t->pengadaan?->kode() ?? '',
                'barang' => $t->pengadaan?->pengajuan?->Judul_surat ?? '-',
                'tanggal' => \App\Support\Format::tanggal($t->Tanggal_terima),
                'petugas' => $t->Nama_penerima ?? $t->petugas?->Nama_lengkap ?? '-',
                'kondisi' => $t->Catatan_terima ?: 'Sesuai',
                'status' => $t->Status_terima,
            ])->all();
            $data['kolom'][5]['pil'] = ['Diterima' => 'hijau'];
            $data['kartu'] = [
                ['jumlah' => $terima->count(), 'label' => 'Total Penerimaan'],
                ['jumlah' => \App\Models\Pengadaan::where('Status_pengadaan', \App\Support\Alur::P_PENGIRIMAN)->count(), 'label' => 'Menunggu Penerimaan'],
                ['jumlah' => $terima->filter(fn ($t) => $t->pengadaan?->Target_pengiriman && $t->Tanggal_terima->gt($t->pengadaan->Target_pengiriman))->count(), 'label' => 'Terlambat'],
                ['jumlah' => \App\Models\DokumenFile::where('Kategori_dokumen', 'Foto Barang')->count(), 'label' => 'Foto Bukti'],
            ];
        }
        elseif ($bagian === 'pembayaran') {
            $bayar = \App\Models\Pembayaran::with('pengadaan.pengajuan')->orderByDesc('Id_pembayaran')->get();
            $data['baris'] = $bayar->map(fn ($b) => [
                'id' => $b->Id_pembayaran,
                'referensi' => $b->Nomor_perintah ?? (($b->pengadaan?->kode() ?? '-') . ' / T' . $b->Termin_ke),
                'keterangan' => $b->pengadaan?->pengajuan?->No_surat ?? '',
                'penyedia' => $b->pengadaan?->Vendor ?? '-',
                'nilai' => \App\Support\Format::rupiah($b->Nominal_dibayar),
                'tanggal' => \App\Support\Format::tanggal($b->Tanggal_perintah ?? $b->Tanggal_kirim_dokumen),
                'metode' => 'Transfer Bank · Termin ' . $b->Termin_ke,
                'status' => $b->Status_bayar,
            ])->all();
            $data['kolom'][5]['pil'] = ['Draft' => 'abu', 'Menunggu Persetujuan' => 'kuning', 'Revisi' => 'merah', 'Disetujui' => 'biru', 'Menunggu Pembayaran' => 'kuning', 'Lunas' => 'hijau'];
            $data['kolom'][5]['huruf'] = false;
            $data['kartu'] = [
                ['jumlah' => $bayar->count(), 'label' => 'Total Tagihan'],
                ['jumlah' => $bayar->where('Status_bayar', 'Menunggu Persetujuan')->count(), 'label' => 'Menunggu Persetujuan'],
                ['jumlah' => $bayar->where('Status_bayar', 'Menunggu Pembayaran')->count(), 'label' => 'Menunggu Pembayaran'],
                ['jumlah' => $bayar->where('Status_bayar', 'Lunas')->count(), 'label' => 'Lunas'],
            ];
        }
        elseif ($bagian === 'notifikasi') {
            $notif = \App\Models\Notifikasi::with('penerima.role')->orderByDesc('created_at')->limit(1000)->get();
            $data['baris'] = $notif->map(fn ($n) => [
                'id' => $n->Id_notifikasi,
                'judul' => $n->Judul,
                'keterangan' => \Illuminate\Support\Str::limit($n->Pesan, 70),
                'penerima' => ($n->penerima?->Nama_lengkap ?? '-') . ' (' . ($n->penerima?->role?->Nama_role ?? '-') . ')',
                'kategori' => $n->Kategori,
                'tanggal' => \App\Support\Format::tanggal($n->created_at, 'd M Y, H:i'),
                'status' => $n->Dibaca_pada ? 'Dibaca' : 'Belum dibaca',
            ])->all();
            $data['kolom'][4]['pil'] = ['Dibaca' => 'hijau', 'Belum dibaca' => 'kuning'];
            $data['kolom'][4]['huruf'] = false;
            $data['kartu'] = [
                ['jumlah' => $notif->count(), 'label' => 'Total Notifikasi'],
                ['jumlah' => $notif->whereNull('Dibaca_pada')->count(), 'label' => 'Belum Dibaca'],
                ['jumlah' => $notif->where('Kategori', 'Approval')->count(), 'label' => 'Approval'],
                ['jumlah' => $notif->where('Kategori', 'Reminder')->count(), 'label' => 'Reminder'],
            ];
        }
        elseif ($bagian === 'audit') {
            $log = \App\Models\LogAktivitas::with('user.role')->orderByDesc('Waktu')->orderByDesc('Id_log')->limit(2000)->get();
            $data['baris'] = $log->map(fn ($l) => [
                'id' => $l->Id_log,
                'waktu' => \App\Support\Format::tanggal($l->Waktu, 'd M Y, H:i:s'),
                'keterangan' => $l->Keterangan ? \Illuminate\Support\Str::limit($l->Keterangan, 80) : '',
                'pengguna' => $l->user?->Nama_lengkap ?? 'Sistem',
                'role' => $l->user?->role?->Nama_role ?? 'Sistem',
                'aktivitas' => $l->Aksi,
                'modul' => $l->Modul,
                'hasil' => 'Berhasil',
            ])->all();
            $data['filter'] = 'modul';
            $data['kartu'] = [
                ['jumlah' => \App\Models\LogAktivitas::count(), 'label' => 'Total Aktivitas'],
                ['jumlah' => \App\Models\LogAktivitas::where('Waktu', '>=', now()->startOfDay())->count(), 'label' => 'Aktivitas Hari Ini'],
                ['jumlah' => \App\Models\LogAktivitas::distinct()->count('Id_user'), 'label' => 'Pengguna Aktif'],
                ['jumlah' => \App\Models\LogAktivitas::where('Aksi', 'Batalkan Pengajuan')->count(), 'label' => 'Pembatalan'],
            ];
        }
        // Bagian transaksi: aktifkan Tambah/Edit/Hapus dengan isian dari skema KelolaData (terhubung langsung ke database)
        $data = \App\Support\Admin\KelolaData::lengkapi($bagian, $data);

        return view(
            'admin.daftar',
            $this->susunDaftar($request, $data) + [
                'kelola' => \App\Support\Admin\KelolaData::skema($bagian) ? $bagian : null,
                // Pengajuan membuka Detail Tracking (dengan aksi Force Cancel); bagian lain memakai modal detail.
                'ruteDetail' => $bagian === 'pengajuan' ? 'admin.dashboard.show' : null,
                'segarkanOtomatis' => $bagian === 'audit',
            ]
        );
    }
}
