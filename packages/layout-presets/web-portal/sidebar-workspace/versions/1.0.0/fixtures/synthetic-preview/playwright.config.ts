import { defineConfig } from '@playwright/test';
import { fileURLToPath, URL } from 'node:url';

const fixtureRoot = fileURLToPath(new URL('.', import.meta.url));

export default defineConfig({
    testDir: fixtureRoot,
    testMatch: 'browser.test.ts',
    outputDir: '/tmp/tor2build-sidebar-workspace-playwright',
    fullyParallel: false,
    workers: 1,
    reporter: 'line',
    use: {
        baseURL: 'http://127.0.0.1:4180',
        browserName: 'chromium',
        channel: 'chrome',
        headless: true,
        colorScheme: 'light',
        locale: 'en-US',
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
    },
    projects: [
        { name: 'desktop', use: { viewport: { width: 1440, height: 1000 } } },
        { name: 'tablet', use: { viewport: { width: 834, height: 1112 } } },
        { name: 'phone', use: { viewport: { width: 390, height: 844 } } },
    ],
    webServer: {
        command: `${process.cwd()}/node_modules/.bin/vp dev . --host 127.0.0.1 --port 4180`,
        cwd: fixtureRoot,
        url: 'http://127.0.0.1:4180',
        reuseExistingServer: false,
        timeout: 30_000,
    },
});
