// Uji browser SIMPATIK-PBJ (Playwright).
// Persiapan sekali:  npm install  &&  npx playwright install chromium
// Database lokal harus berisi akun uji + data demo:  php artisan migrate:fresh --seed  (APP_ENV=local)
// Jalankan:          npm run test:browser          (server `php artisan serve` dinyalakan otomatis)
import { defineConfig } from '@playwright/test';

const port = process.env.UJI_PORT || '8123';

export default defineConfig({
    testDir: './tests/Browser',
    timeout: 30_000,
    fullyParallel: false,
    workers: 1,
    reporter: [['list']],
    use: {
        baseURL: process.env.UJI_URL || `http://127.0.0.1:${port}`,
        locale: 'id-ID',
        timezoneId: 'Asia/Jakarta',
        screenshot: 'only-on-failure',
        launchOptions: process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {},
    },
    webServer: process.env.UJI_URL ? undefined : {
        command: `php artisan serve --port=${port}`,
        url: `http://127.0.0.1:${port}/login`,
        reuseExistingServer: true,
        timeout: 60_000,
    },
});
