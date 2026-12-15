// Uji perilaku tampilan yang berjalan di browser: login, format nominal, pop-up konfirmasi,
// unggah banyak berkas, dan modal Admin. Uji ini tidak mengubah data (semua kiriman dibatalkan atau gagal validasi).
import { test, expect } from '@playwright/test';

const SANDI = {
    'uji.userunit@example.test': process.env.SANDI_UNIT || 'UserUnit_Uji2026!',
    'uji.ppbj@example.test': process.env.SANDI_PPBJ || 'PPBJ_Uji2026!',
    'uji.admin@example.test': process.env.SANDI_ADMIN || 'Admin_Uji2026!',
};

async function masuk(page, email) {
    await page.goto('/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', SANDI[email]);
    await page.click('button[type=submit]');
    await expect(page).not.toHaveURL(/\/login/);
}

test('halaman login: tanpa SSO, helpdesk berupa teks, login tanpa pop-up konfirmasi', async ({ page }) => {
    await page.goto('/login');
    await expect(page.getByText('SSO', { exact: false })).toHaveCount(0);
    await expect(page.locator('a', { hasText: 'Layanan IT Helpdesk' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Lupa Password?' })).toBeVisible();
    await expect(page.getByText('PR-2024-089')).toHaveCount(0);
    await masuk(page, 'uji.ppbj@example.test');
    await expect(page.locator('#modal-konfirmasi-global:not(.hidden)')).toHaveCount(0);
});

test('isian nominal otomatis memakai titik ribuan', async ({ page }) => {
    await masuk(page, 'uji.userunit@example.test');
    await page.goto('/unit/permohonan/buat');
    const nominal = page.locator('#nilai_anggaran_display');
    await nominal.fill('');
    await nominal.pressSequentially('10000000');
    await expect(nominal).toHaveValue('10.000.000');
    await expect(page.locator('#nilai_anggaran')).toHaveValue('10000000');
});

test('unggah berkas: bisa lebih dari satu, pilihan berikutnya ditambahkan, dan bisa dihapus', async ({ page }) => {
    await masuk(page, 'uji.userunit@example.test');
    await page.goto('/unit/permohonan/buat');
    const wadah = page.locator('[data-unggah-berkas]').first();
    const input = wadah.locator('input[type=file]');
    const pdf = (nama) => ({ name: nama, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 ' + nama) });
    await input.setInputFiles([pdf('KAK.pdf'), pdf('RAB.pdf')]);
    await expect(wadah.locator('[data-daftar] li')).toHaveCount(2);
    await input.setInputFiles([pdf('Spesifikasi.pdf')]);
    await expect(wadah.locator('[data-daftar] li')).toHaveCount(3);
    await wadah.locator('[data-daftar] li', { hasText: 'RAB.pdf' }).getByRole('button', { name: 'Hapus' }).click();
    await expect(wadah.locator('[data-daftar] li')).toHaveCount(2);
    expect(await input.evaluate((el) => el.files.length)).toBe(2);
});

test('pop-up konfirmasi menampilkan pesan spesifik dan Batal tidak mengirim data', async ({ page }) => {
    await masuk(page, 'uji.ppbj@example.test');
    await page.goto('/ppbj/pengadaan?status=belum');
    await page.getByRole('link', { name: 'Split Paket' }).first().click();
    await expect(page).toHaveURL(/\/ppbj\/paket\/alokasi\/\d+/);
    const alamat = page.url();

    await page.locator('select[name="paket[0][jenis]"]').selectOption({ index: 1 });
    const nominal = page.locator('input[name="paket[0][nominal]"]');
    await nominal.fill('');
    await nominal.pressSequentially('1000000');
    await expect(nominal).toHaveValue('1.000.000');
    await page.click('#simpan-split');

    const popup = page.locator('#modal-konfirmasi-global');
    await expect(popup).toBeVisible();
    await expect(popup).toContainText('Paket baru akan dibuat untuk MAK');
    await popup.locator('[data-batal]').click();
    await expect(popup).toBeHidden();
    await expect(page).toHaveURL(alamat);
});

test('modal Admin: validasi gagal membuka kembali modal dengan pesan berbahasa Indonesia', async ({ page }) => {
    await masuk(page, 'uji.admin@example.test');
    await page.goto('/admin/reminder');
    await page.click('[data-tambah-detail-admin]');
    await page.locator('select[name=jenis]').selectOption('Pembayaran');
    await page.click('[data-edit-detail-admin]');
    const popup = page.locator('#modal-konfirmasi-global');
    await expect(popup).toContainText('akan disimpan langsung ke database');
    await popup.locator('[data-ya]').click();
    await page.waitForLoadState('networkidle');
    const modal = page.locator('[role=dialog]', { hasText: 'Data belum tersimpan' });
    await expect(modal).toBeVisible();
    await expect(modal).toContainText('Paket wajib diisi.');
    await expect(page.locator('select[name=jenis]')).toHaveValue('Pembayaran');
});
