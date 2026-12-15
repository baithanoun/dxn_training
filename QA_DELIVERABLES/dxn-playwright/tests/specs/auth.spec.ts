import { test, expect } from '../fixtures/base';
import { mockApi } from '../utils/api-mocks';
import { config } from '../utils/config';

test.describe('Authentication @smoke @critical', () => {
  test.beforeEach(async ({ page }) => {
    await mockApi(page);
  });

  test('renders Arabic RTL login form with email, password and submit', async ({
    loginPage,
    page,
  }) => {
    await loginPage.goto();

    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.locator('html')).toHaveAttribute('lang', 'ar');
    await expect(loginPage.heading).toBeVisible();
    await expect(loginPage.emailInput).toBeVisible();
    await expect(loginPage.passwordInput).toBeVisible();
    await expect(loginPage.submitButton).toBeVisible();
  });

  test('blocks empty submission client-side without calling the API @critical', async ({
    page,
    loginPage,
  }) => {
    let loginRequests = 0;
    await mockApi(page, {
      onLoginRequest: () => {
        loginRequests += 1;
      },
    });

    await loginPage.goto();
    await loginPage.clickSubmit();

    await expect(loginPage.emailInput).toHaveJSProperty('validity.valueMissing', true);
    await expect(loginPage.passwordInput).toHaveJSProperty('validity.valueMissing', true);
    expect(loginRequests).toBe(0);
    await expect(page).toHaveURL(/\/admin\/login\/?$/);
  });

  test('shows server error for invalid credentials', async ({ page, loginPage }) => {
    await mockApi(page, { login: 'invalid' });
    await loginPage.goto();
    await loginPage.fillEmail(config.users.admin.email);
    await loginPage.fillPassword('wrong-password');
    await loginPage.clickSubmit();

    await loginPage.expectError('بيانات الاعتماد غير صحيحة');
    await expect(page).toHaveURL(/\/admin\/login\/?$/);
    expect(await loginPage.storedToken()).toBeNull();
  });

  test('successful admin login stores token and lands on the dashboard @critical', async ({
    page,
    loginPage,
  }) => {
    await loginPage.login(config.users.admin.email, config.users.admin.password);

    await expect(page).toHaveURL(/\/admin\/?$/);
    await expect.poll(() => loginPage.storedToken()).toBe('test-admin-token');
    await expect(
      page.getByRole('heading', { name: 'نظرة عامة', exact: true }),
    ).toBeVisible();
  });

  test('rejects non-admin accounts and stores no token @critical', async ({ page, loginPage }) => {
    await mockApi(page, { login: 'non-admin' });
    await loginPage.goto();
    await loginPage.fillEmail('trainee@dxn.local');
    await loginPage.fillPassword('password123');
    await loginPage.clickSubmit();

    await loginPage.expectError('هذا الحساب لا يملك صلاحية الإدارة');
    expect(await loginPage.storedToken()).toBeNull();
    await expect(page).toHaveURL(/\/admin\/login\/?$/);
  });

  test('redirects unauthenticated visits to the login page @smoke', async ({ page }) => {
    await page.goto('/admin/');
    await page.waitForURL(/\/admin\/login\/?$/);
    await expect(page).toHaveURL(/\/admin\/login\/?$/);
  });

  test('clears the token and redirects to login when /me returns 401', async ({ page }) => {
    await mockApi(page, { meStatus: 401 });
    await page.goto('/admin/login');
    await page.evaluate(() => localStorage.setItem('dxn_admin_token', 'stale-token'));
    await page.goto('/admin/');

    // api.ts performs a full-page assign() on 401, which can abort a
    // waitForURL (ERR_ABORTED); poll the URL string instead.
    await expect.poll(() => page.url(), { timeout: 15000 }).toMatch(/\/admin\/login\/?$/);
    // An evaluate can still race the reload; treat a destroyed context as
    // "not settled yet".
    await expect
      .poll(
        async () => {
          try {
            return await page.evaluate(() => localStorage.getItem('dxn_admin_token'));
          } catch {
            return 'navigating';
          }
        },
        { timeout: 15000, intervals: [500, 1000] },
      )
      .toBeNull();
  });
});
