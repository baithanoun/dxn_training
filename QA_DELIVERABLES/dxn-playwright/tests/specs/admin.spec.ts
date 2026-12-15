import { test, expect } from '../fixtures/base';
import { mockApi } from '../utils/api-mocks';

const ADMIN_PAGES: Array<{ label: string; path: RegExp; heading: string }> = [
  { label: 'المحتوى التدريبي', path: /\/admin\/content\/?$/, heading: 'المحتوى التدريبي' },
  { label: 'المستخدمون', path: /\/admin\/users\/?$/, heading: 'المستخدمون' },
  { label: 'الفرق', path: /\/admin\/teams\/?$/, heading: 'الفرق' },
  { label: 'التحليلات', path: /\/admin\/analytics\/?$/, heading: 'التحليلات' },
  { label: 'الإعدادات', path: /\/admin\/settings\/?$/, heading: 'الإعدادات' },
  { label: 'منشئ السيناريوهات', path: /\/admin\/scenario\/?$/, heading: 'منشئ السيناريوهات' },
];

test.describe('Admin Panel @smoke @critical', () => {
  test('loads the overview with KPIs, sections and inactive trainees @critical', async ({
    authenticatedAsAdmin: page,
    adminPage,
  }) => {
    await adminPage.goto();

    await adminPage.expectNavVisible();
    await adminPage.expectOverviewLoaded();
    await expect(page.getByText('الشهادات الصادرة')).toBeVisible();
    // Sidebar identity comes from the mocked /api/auth/me user.
    await expect(adminPage.sidebar.getByText('مشرف QA')).toBeVisible();
    await expect(adminPage.sidebar.getByText('مدير', { exact: true })).toBeVisible();
  });

  test('refetches the overview when the period filter changes', async ({
    authenticatedAsAdmin: page,
    adminPage,
  }) => {
    await adminPage.goto();
    await adminPage.expectOverviewLoaded();

    const requestPromise = page.waitForRequest(/\/api\/admin\/dashboard\/overview/);
    await adminPage.periodSelect.selectOption('7');
    const request = await requestPromise;

    const url = new URL(request.url());
    expect(url.searchParams.get('from')).toBeTruthy();
    expect(url.searchParams.get('to')).toBeTruthy();
    await expect(page.getByText(/النشاط خلال آخر 7 يوماً/)).toBeVisible();
  });

  for (const { label, path, heading } of ADMIN_PAGES) {
    test(`navigates from the sidebar to ${label}`, async ({ authenticatedAsAdmin: page, adminPage }) => {
      await adminPage.goto();
      await adminPage.expectOverviewLoaded();

      await adminPage.navLink(label).click();
      await page.waitForURL(path);
      await expect(page.getByRole('heading', { name: heading, exact: true })).toBeVisible();
    });
  }

  test('shows an error state with retry when the overview API fails', async ({
    authenticatedAsAdmin: page,
    adminPage,
  }) => {
    await mockApi(page, { overviewStatus: 500 });
    await adminPage.goto();

    await expect(page.getByText('خطأ في الخادم')).toBeVisible();
    await expect(page.getByRole('button', { name: 'إعادة المحاولة' })).toBeVisible();
  });

  test('logout clears the token and returns to the login page @critical', async ({
    authenticatedAsAdmin: page,
    adminPage,
  }) => {
    await adminPage.goto();
    await adminPage.expectOverviewLoaded();

    await adminPage.logout();
    await expect
      .poll(async () => page.evaluate(() => localStorage.getItem('dxn_admin_token')))
      .toBeNull();

    // And the protected shell is no longer reachable.
    await page.goto('/admin/');
    await page.waitForURL(/\/admin\/login\/?$/);
  });
});
