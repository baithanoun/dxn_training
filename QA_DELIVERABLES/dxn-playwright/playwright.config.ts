import { defineConfig, devices } from '@playwright/test';
import dotenv from 'dotenv';
import path from 'path';

// Load environment variables from .env file in project root
dotenv.config({ path: path.resolve(__dirname, '.env') });

// Real target: dxn-admin-web (Vite dev server), router basename /admin.
// Use the `localhost` origin (not 127.0.0.1): Laravel's CORS config allows
// http://localhost:5173 for the dev API, which the real-backend spec needs.
// Set PLAYWRIGHT_EXTERNAL_SERVER=1 when pointing BASE_URL at an already
// running server (e.g. the Laravel-served build on http://127.0.0.1:8000).
const baseURL = process.env.BASE_URL || 'http://localhost:5173';
const isCI = !!process.env.CI;
const useExternalServer = !!process.env.PLAYWRIGHT_EXTERNAL_SERVER;
const adminWebDir = path.resolve(__dirname, '../../dxn-admin-web');

export default defineConfig({
  /* Per-test timeout: the Vite dev server under full parallel load needs
     more than the 30s default on this class of machine. */
  timeout: 60_000,
  testDir: './tests/specs',
  outputDir: './test-results',
  snapshotDir: './tests/snapshots',

  /* Run tests in files in parallel */
  fullyParallel: true,

  /* Fail the build on CI if you accidentally left test.only */
  forbidOnly: isCI,

  /* One local retry absorbs dev-server/network transients; CI gets two.
     A test that fails both attempts still fails the run. */
  retries: isCI ? 2 : 1,

  /* Web-first assertions get 10s (default 5s) for slow dev-server paints. */
  expect: { timeout: 10_000 },

  /* Cap workers (CI_WORKERS overrides): the Vite dev server is sensitive to
     heavy browser parallelism — beyond ~4 workers, timings and even test
     timeouts degrade measurably on a typical dev machine. */
  workers: parseInt(process.env.CI_WORKERS || '4', 10),

  /* Reporter configuration: HTML, JUnit for CI, Allure compatible JSON */
  reporter: [
    ['html', { open: 'never', outputFolder: 'playwright-report' }],
    ['junit', { outputFile: 'playwright-report/results.xml' }],
    ['list'],
  ],

  /* Shared settings for all projects */
  use: {
    baseURL,
    trace: (process.env.TRACE_ON_FAILURE as 'on' | 'off' | 'retain-on-failure') || 'retain-on-failure',
    video: (process.env.VIDEO_ON_FAILURE as 'on' | 'off' | 'retain-on-failure') || 'retain-on-failure',
    screenshot: 'only-on-failure',

    /* Browser context defaults */
    viewport: { width: 1280, height: 720 },
    actionTimeout: 10000,
    navigationTimeout: 15000,

    /* Locale and timezone to match target users */
    locale: 'ar-SA',
    timezoneId: 'Asia/Riyadh',
    colorScheme: 'light',
  },

  /* Auth is seeded per-test by tests/fixtures/auth.ts (mocked admin session),
     so there are no setup/teardown projects or storageState files. */
  projects: [
    {
      name: 'chromium',
      use: {
        ...devices['Desktop Chrome'],
        channel: 'chromium',
      },
    },
    {
      name: 'firefox',
      use: { ...devices['Desktop Firefox'] },
    },
    {
      name: 'webkit',
      use: { ...devices['Desktop Safari'] },
    },
    /* Mobile viewports */
    {
      name: 'mobile-chrome',
      use: { ...devices['Pixel 7'] },
    },
    {
      name: 'mobile-safari',
      use: { ...devices['iPhone 14'] },
    },
  ],

  /* Start the real dxn-admin-web Vite dev server unless told not to.
     Its .env.local must set VITE_API_URL=http://127.0.0.1:8000; mocked specs
     intercept API calls, the real-backend spec needs Laravel on 8000. */
  webServer: useExternalServer
    ? undefined
    : {
        command: 'npm run dev -- --host 127.0.0.1 --port 5173',
        cwd: adminWebDir,
        url: 'http://127.0.0.1:5173/admin/login',
        reuseExistingServer: !isCI,
        timeout: 120000,
      },

  /* Global setup / teardown hooks */
  globalSetup: require.resolve('./tests/utils/global-setup'),
  globalTeardown: require.resolve('./tests/utils/global-teardown'),
});
