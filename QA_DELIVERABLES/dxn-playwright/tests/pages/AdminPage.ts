import { Page, Locator, expect } from '@playwright/test';

/**
 * Real dxn-admin-web shell (src/layouts/AdminLayout.tsx, basename /admin)
 * plus the Overview dashboard (src/pages/Overview.tsx, route /admin/).
 *
 * Sidebar labels are the app's own Arabic strings; there are no data-testid
 * attributes in the app, so role/text locators are the stable choice.
 */
export class AdminPage {
  readonly page: Page;
  readonly heading: Locator;
  readonly subtitle: Locator;
  readonly periodSelect: Locator;
  readonly sidebar: Locator;
  readonly logoutButton: Locator;

  constructor(page: Page) {
    this.page = page;
    this.heading = page.getByRole('heading', { name: 'نظرة عامة', exact: true });
    this.subtitle = page.getByText('ملخص أداء التطبيق والمتدربين');
    this.periodSelect = page.getByLabel('الفترة الزمنية');
    this.sidebar = page.locator('aside');
    this.logoutButton = page.getByRole('button', { name: 'تسجيل الخروج' });
  }

  async goto(): Promise<void> {
    await this.page.goto('/admin/');
  }

  navLink(label: string): Locator {
    return this.page.getByRole('link', { name: label });
  }

  async logout(): Promise<void> {
    await this.logoutButton.click();
    await this.page.waitForURL(/\/admin\/login\/?$/);
  }

  async expectOverviewLoaded(): Promise<void> {
    await expect(this.heading).toBeVisible();
    await expect(this.subtitle).toBeVisible();
    await expect(this.periodSelect).toBeVisible();
    // KPI card title + section cards come from the mocked overview payload.
    await expect(this.page.getByText('المستخدمون النشطون')).toBeVisible();
    await expect(this.page.getByText('تقدم الحقائب الخمس')).toBeVisible();
    await expect(this.page.getByText('أكثر المهارات رسوباً')).toBeVisible();
    await expect(this.page.getByText('متدرب متوقف')).toBeVisible();
  }

  async expectNavVisible(): Promise<void> {
    for (const label of [
      'نظرة عامة',
      'المحتوى التدريبي',
      'منشئ السيناريوهات',
      'المستخدمون',
      'الفرق',
      'التحليلات',
      'الإعدادات',
    ]) {
      await expect(this.navLink(label)).toBeVisible();
    }
    // The notifications button exists on the main branch's layout but not
    // on the release branch's; assert it only where the app renders it.
    const notifications = this.page.getByRole('button', { name: 'الإشعارات' });
    if ((await notifications.count()) > 0) {
      await expect(notifications.first()).toBeVisible();
    }
    await expect(this.logoutButton).toBeVisible();
  }
}
