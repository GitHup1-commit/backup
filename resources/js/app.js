/**
 * Perilaku global SIMPATIK-PBJ (dimuat di semua halaman):
 * 1. Format titik ribuan otomatis pada isian nominal (mis. 10000000 -> 10.000.000)
 * 2. Pop up konfirmasi sebelum setiap form POST dikirim (pengganti alert/confirm bawaan browser)
 */

// ---------- 1. Format nominal Rupiah ----------
const POLA_NOMINAL = /(nominal|anggaran|nilai|jumlah_dibayar|bruto|netto|harga)/i;

/** True bila elemen adalah isian nominal rupiah (input[data-nominal]) yang perlu diformat ribuan. */
const isianNominal = (el) => el instanceof HTMLInputElement
    && el.type === 'text'
    && !el.readOnly
    && (el.hasAttribute('data-rupiah') || (el.inputMode === 'numeric' && POLA_NOMINAL.test(el.name || '')));

/** Format isi isian menjadi angka dengan pemisah ribuan (titik) sambil menjaga posisi kursor. */
const formatRibuan = (el) => {
    const angka = el.value.replace(/[^0-9]/g, '').replace(/^0+(?=\d)/, '');
    const baru = angka ? Number(angka).toLocaleString('id-ID') : '';
    if (baru !== el.value) {
        const dariKanan = el.value.length - (el.selectionEnd ?? el.value.length);
        el.value = baru;
        const posisi = Math.max(0, baru.length - dariKanan);
        try { el.setSelectionRange(posisi, posisi); } catch (_) { /* tipe input tidak mendukung seleksi */ }
    }
};

document.addEventListener('input', (e) => { if (isianNominal(e.target)) formatRibuan(e.target); });
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('input').forEach((el) => { if (isianNominal(el) && el.value) formatRibuan(el); });
});

// ---------- 2. Pop up konfirmasi form ----------
let modal = null;

/** Buat (sekali) elemen modal konfirmasi bersama yang dipakai semua formulir ber-data-konfirmasi. */
const buatModal = () => {
    modal = document.createElement('div');
    modal.id = 'modal-konfirmasi-global';
    modal.className = 'fixed inset-0 z-[100] hidden items-center justify-center bg-slate-900/45 px-4';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.innerHTML = `
        <div class="w-full max-w-[440px] rounded-2xl bg-white p-6 shadow-[0_20px_50px_rgba(15,23,42,0.25)]">
            <div class="flex items-start gap-3">
                <span data-ikon class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#e3f3f1] text-[#0f4c5c]">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z"/></svg>
                </span>
                <div class="min-w-0">
                    <h2 data-judul class="text-[17px] font-bold text-slate-900">Konfirmasi</h2>
                    <p data-pesan class="mt-1.5 text-[14px] leading-5 text-slate-600"></p>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-3">
                <button type="button" data-batal class="h-10 rounded-lg border border-gray-200 bg-white px-5 text-[13px] font-semibold text-gray-800 hover:bg-gray-50">Batal</button>
                <button type="button" data-ya class="h-10 rounded-lg bg-[#0f4c5c] px-5 text-[13px] font-semibold text-white hover:bg-[#127f89]">Ya, Lanjutkan</button>
            </div>
        </div>`;
    document.body.appendChild(modal);
    return modal;
};

/** Tampilkan modal konfirmasi; resolve true bila pengguna menekan tombol setuju, false bila batal/Esc/klik di luar. */
const tanyaKonfirmasi = ({ judul, pesan, label, bahaya }) => new Promise((selesai) => {
    const m = modal ?? buatModal();
    m.querySelector('[data-judul]').textContent = judul;
    m.querySelector('[data-pesan]').textContent = pesan;
    const ya = m.querySelector('[data-ya]');
    ya.textContent = label;
    ya.className = 'h-10 rounded-lg px-5 text-[13px] font-semibold text-white ' + (bahaya ? 'bg-[#dc2626] hover:bg-[#b91c1c]' : 'bg-[#0f4c5c] hover:bg-[#127f89]');
    m.querySelector('[data-ikon]').className = 'flex h-10 w-10 shrink-0 items-center justify-center rounded-full ' + (bahaya ? 'bg-[#fdecec] text-[#dc2626]' : 'bg-[#e3f3f1] text-[#0f4c5c]');
    m.classList.remove('hidden');
    m.classList.add('flex');
    document.body.classList.add('overflow-hidden');

    // Tutup modal, lepas semua pendengar event, lalu kembalikan hasil pilihan
    const tutup = (hasil) => {
        m.classList.add('hidden');
        m.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
        ya.removeEventListener('click', setuju);
        m.querySelector('[data-batal]').removeEventListener('click', batal);
        m.removeEventListener('click', luar);
        document.removeEventListener('keydown', esc);
        selesai(hasil);
    };
    // Pendengar tombol setuju/batal, klik di luar kotak, dan tombol Esc
    const setuju = () => tutup(true);
    const batal = () => tutup(false);
    const luar = (e) => { if (e.target === m) tutup(false); };
    const esc = (e) => { if (e.key === 'Escape') tutup(false); };
    ya.addEventListener('click', setuju);
    m.querySelector('[data-batal]').addEventListener('click', batal);
    m.addEventListener('click', luar);
    document.addEventListener('keydown', esc);
    ya.focus();
});

// Dapat dipakai skrip halaman lain: await window.konfirmasiSimpatik({ pesan, label, bahaya, judul })
window.konfirmasiSimpatik = ({ judul = 'Konfirmasi', pesan = '', label = 'Ya, Lanjutkan', bahaya = false } = {}) => tanyaKonfirmasi({ judul, pesan, label, bahaya });

// Listener di document berjalan SETELAH validasi milik halaman: bila halaman sudah membatalkan (preventDefault), lewati
document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || e.defaultPrevented) return;
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
    if (form.hasAttribute('data-tanpa-konfirmasi') || form.dataset.terkonfirmasi === '1') return;

    const tombol = e.submitter;
    // Tombol kirim yang berada di dalam pop up khusus halaman (sudah berupa konfirmasi) tidak ditanya ulang
    if (tombol && tombol.closest('[role="dialog"], [id^="modal"]')) return;

    e.preventDefault();
    const label = (tombol?.textContent || 'Simpan').trim().replace(/\s+/g, ' ') || 'Simpan';
    const bahaya = /hapus|tolak|batal|kembalikan/i.test(label + ' ' + (tombol?.value || ''));
    const pesan = tombol?.dataset.konfirmasi || form.dataset.konfirmasi
        || `Anda akan menjalankan "${label}". Pastikan data yang diisi sudah benar sebelum melanjutkan.`;

    const ok = await tanyaKonfirmasi({ judul: bahaya ? 'Yakin melanjutkan?' : 'Konfirmasi', pesan, label: bahaya ? label : 'Ya, ' + label, bahaya });
    if (!ok) return;

    form.dataset.terkonfirmasi = '1';
    if (tombol && typeof form.requestSubmit === 'function') form.requestSubmit(tombol);
    else form.submit();
    setTimeout(() => { delete form.dataset.terkonfirmasi; }, 1500);
});

/**
 * Baris tabel yang dapat diklik (tr[data-tautan]): klik di mana saja pada baris membuka halaman detail.
 * Klik pada tautan, tombol, atau isian di dalam baris tetap menjalankan fungsinya sendiri.
 * Ctrl/Cmd + klik atau klik tengah membuka detail di tab baru.
 */
document.addEventListener('click', (e) => {
    const baris = e.target.closest('tr[data-tautan]');
    if (!baris || e.target.closest('a, button, input, select, textarea, label, form')) return;
    if (e.ctrlKey || e.metaKey) window.open(baris.dataset.tautan, '_blank');
    else window.location.href = baris.dataset.tautan;
});
document.addEventListener('auxclick', (e) => {
    const baris = e.target.closest('tr[data-tautan]');
    if (e.button === 1 && baris && !e.target.closest('a, button')) window.open(baris.dataset.tautan, '_blank');
});
