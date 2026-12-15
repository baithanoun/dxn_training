import { test, expect } from '../fixtures/base';
import { mockApi, seedAdminSession } from '../utils/api-mocks';
import { config } from '../utils/config';

/**
 * Performance budgets against the Vite dev server with a mocked API.
 * Dev-mode numbers are indicative only; the budgets are a release gate for
 * the production build served by Laravel at /admin/ (see READMEs).
 */
test.describe('Performance Budgets @perf', () => {
  // Serial within the file; run standalone with --workers=1 (npm run
  // test:perf) for measurements free of parallel contention.
  test.describe.configure({ mode: 'serial' });

  test.beforeEach(({}, testInfo) => {
    if (!config.featureFlags.perf) {
      testInfo.skip();
    }
  });

  test('login page LCP stays within budget', async ({ page }) => {
    await mockApi(page);
    // Collect LCP entries from before navigation. (CDP Performance.getMetrics
    // does not reliably surface LargestContentfulPaint in headless Chromium.)
    await page.addInitScript(() => {
      const w = window as unknown as { __lcp?: number[] };
      w.__lcp = [];
      new PerformanceObserver((list) => {
        for (const entry of list.getEntries()) w.__lcp?.push(entry.startTime);
      }).observe({ type: 'largest-contentful-paint', buffered: true });
    });

    await page.goto('/admin/login');
    await expect(
      page.getByRole('heading', { name: 'مرحباً بك عضو فريق حكاية تميّز' }),
    ).toBeVisible();

    await expect
      .poll(
        () =>
          page.evaluate(
            () => ((window as unknown as { __lcp?: number[] }).__lcp?.length ?? 0) > 0,
          ),
        { timeout: 15000, intervals: [250, 500] },
      )
      .toBe(true);

    const lcpMs = await page.evaluate(() => {
      const entries = (window as unknown as { __lcp?: number[] }).__lcp ?? [];
      return entries.length ? Math.max(...entries) : 0;
    });
    expect(lcpMs).toBeLessThan(config.performance.maxLCP);
  });

  test('login page layout shift stays within CLS budget', async ({ page }) => {
    await mockApi(page);
    await page.goto('/admin/login');
    await expect(
      page.getByRole('heading', { name: 'مرحباً بك عضو فريق حكاية تميّز' }),
    ).toBeVisible();

    const cls = await page.evaluate(() => {
      return new Promise<number>((resolve) => {
        let value = 0;
        const observer = new PerformanceObserver((list) => {
          for (const entry of list.getEntries()) {
            if (!(entry as unknown as { hadRecentInput: boolean }).hadRecentInput) {
              value += (entry as unknown as { value: number }).value;
            }
          }
        });
        observer.observe({ entryTypes: ['layout-shift'] });
        setTimeout(() => {
          observer.disconnect();
          resolve(value);
        }, 2000);
      });
    });

    expect(cls).toBeLessThan(config.performance.maxCLS);
  });

  test('overview API responds within budget and renders KPIs', async ({ page, adminPage }) => {
    await seedAdminSession(page);
    const responsePromise = page.waitForResponse(/\/api\/admin\/dashboard\/overview/, {
      timeout: config.timeouts.api,
    });
    await adminPage.goto();
    const response = await responsePromise;
    expect(response.status()).toBe(200);
    await adminPage.expectOverviewLoaded();
  });
});
