{{--
    Rincian Split MAK: daftar Mata Anggaran Kegiatan terpilih + nilai anggaran permohonan (input User Unit).
    Perencanaan tidak membagi nominal per MAK; pembagian ke paket dilakukan PPBJ.
    Props: alokasi = [[mak, jenis], ...], total = string angka terformat (tanpa "Rp").
--}}
@props(['alokasi' => [], 'total' => '0'])

<div class="mt-[14px]">
    <p class="mb-[6px] text-[12px] font-semibold text-gray-800">Split MAK ({{ count($alokasi) }} MAK)</p>
    <div class="overflow-hidden rounded-lg border border-[#e5e7eb]">
        <table class="tabel-simpatik w-full text-left text-[13px]">
            <thead class="bg-[#064f5e] text-[12px] font-bold uppercase text-[#f9fafb]">
                <tr>
                    <th class="w-8 px-3 py-2.5">No</th>
                    <th class="px-3 py-2.5">Mata Anggaran Kegiatan</th>
                    <th class="px-3 py-2.5">Jenis Anggaran</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($alokasi as $i => $baris)
                    <tr class="border-t border-[#f3f4f6] {{ $i % 2 ? 'bg-[#fdfeff]' : 'bg-white' }}">
                        <td class="px-3 py-2.5 text-gray-500">{{ $i + 1 }}</td>
                        <td class="px-3 py-2.5 font-semibold text-[#172034]">{{ $baris['mak'] }}</td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-[#172034]">{{ $baris['jenis'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-3 py-4 text-center text-gray-500">MAK belum ditetapkan Perencanaan.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="border-t border-[#e5e7eb] bg-[#f0fbfa]">
                    <td colspan="2" class="px-3 py-2.5 text-[12px] font-bold uppercase text-tosca-900">Nilai Anggaran Permohonan</td>
                    <td class="whitespace-nowrap px-3 py-2.5 text-right font-bold text-tosca-900">Rp {{ $total }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
