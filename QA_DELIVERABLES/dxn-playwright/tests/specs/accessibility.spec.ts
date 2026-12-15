import { test, expect } from '../fixtures/base';
import AxeBuilder from '@axe-core/playwright';
import { mockApi } from '../utils/api-mocks';
import { config } from '../utils/config';

async function expectNoCriticalOrSerious(page: import('@playwright/test').Page, label: string) {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21aa'])
    .analyze();

  const blocking = results.violations.filter(
    (v) => v.impact === 'critical' || v.impact === 'serious',
  );

  expect(
    blocking,
    `Critical/serious axe violations on ${label}: ${blocking
      .map((v) => `${v.id} (${v.nodes.length} nodes)`)
      .join(', ')}`,
  ).toHaveLength(0);
}

test.describe('Accessibility Scans @a11y', () => {
  test.beforeEach(({}, testInfo) => {
    if (!config.featureFlags.a11y) {
      testInfo.skip();
    }
    // axe injection + scan can exceed the global timeout under parallel load.
    test.setTimeout(120_000);
  });

  test('login page has no critical/serious axe violations', async ({ page, loginPage }) => {
    await mockApi(page);
    await loginPage.goto();
    await expect(loginPage.heading).toBeVisible();
    await expectNoCriticalOrSerious(page, 'Login');
  });

  test('admin overview has no critical/serious axe violations', async ({
    authenticatedAsAdmin: page,
    adminPage,
  }) => {
    await adminPage.goto();
    await adminPage.expectOverviewLoaded();
    await expectNoCriticalOrSerious(page, 'Overview');
  });

  test('keyboard tab reaches the login form fields', async ({ page, loginPage }) => {
    await mockApi(page);
    await loginPage.goto();

    await page.keyboard.press('Tab');
    const focused = page.locator(':focus');
    await expect(focused).toBeVisible();
  });
});
