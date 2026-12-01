import { defineConfig } from '@playwright/test';

const port = process.env.E2E_PORT || '8001';

export default defineConfig({
    testDir: 'tests/e2e',
    testMatch: '**/*.spec.js',
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        trace: 'off',
    },
    webServer: {
        command: 'bash tests/e2e/serve.sh',
        url: `http://127.0.0.1:${port}/up`,
        reuseExistingServer: !process.env.CI,
        timeout: 120_000,
    },
});
