import { defineConfig, devices } from '@playwright/test';

// Clean-install checks run by tests/wporg/run.sh against a fresh Playground site.
export default defineConfig({
    testDir: __dirname,
    testMatch: /.*\.spec\.ts$/,
    workers: 1,
    retries: 0,
    timeout: 180_000,
    reporter: process.env.CI ? [['github'], ['list']] : [['list']],
    outputDir: (process.env.WPORG_OUT || `${__dirname}/out`) + '/results',
    use: {
        ...devices['Desktop Chrome'],
        // Locally, WPORG_CHANNEL=chrome uses the installed Chrome instead of Playwright's download.
        channel: process.env.WPORG_CHANNEL || undefined,
        baseURL: process.env.WPORG_URL || 'http://127.0.0.1:9400',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
});
