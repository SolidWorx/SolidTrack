import { defineConfig, devices } from '@playwright/test';

const port = Number(process.env.E2E_PORT ?? 8765);
const baseURL = `http://127.0.0.1:${port}`;

// The app runs against its own SQLite file so the browser tests never touch the development or
// PHPUnit databases. `tests/e2e/global-setup.ts` rebuilds it from the migrations before each run.
export const e2eDatabaseUrl = 'sqlite:///%kernel.project_dir%/var/e2e.db';

export default defineConfig({
    testDir: './tests/e2e',
    globalSetup: './tests/e2e/global-setup.ts',
    fullyParallel: false,
    workers: 1,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL,
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
    webServer: {
        command: `php -d variables_order=EGPCS -S 127.0.0.1:${port} -t public`,
        url: `${baseURL}/login`,
        reuseExistingServer: !process.env.CI,
        timeout: 60_000,
        env: {
            APP_ENV: 'dev',
            APP_DEBUG: '0',
            DATABASE_URL: e2eDatabaseUrl,
        },
    },
});
