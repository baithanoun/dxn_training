import { Page, Locator, expect } from '@playwright/test';

/**
 * Real dxn-admin-web login screen (src/pages/Login.tsx, route /admin/login).
 * The app has no register or forgot-password UI; those flows live in the
 * Android app, not the admin web.
 */
export class LoginPage {
  readonly page: Page;
  readonly heading: Locator;
  readonly emailInput: Locator;
  readonly passwordInput: Locator;
  readonly submitButton: Locator;
  readonly errorMessage: Locator;

  constructor(page: Page) {
    this.page = page;
    // Greeting text differs by branch ("…عضو فريق حكاية تميّز" on main,
    // "…في لوحة الإدارة" on release); match the stable prefix.
    this.heading = page.getByRole('heading', { name: /مرحباً بك/ });
    this.emailInput = page.getByLabel('البريد الإلكتروني أو الهاتف');
    this.passwordInput = page.getByLabel('كلمة المرور');
    this.submitButton = page.getByRole('button', { name: 'تسجيل الدخول' });
    this.errorMessage = page.getByRole('alert');
  }

  async goto(): Promise<void> {
    await this.page.goto('/admin/login');
  }

  async fillEmail(email: string): Promise<void> {
    await this.emailInput.fill(email);
  }

  async fillPassword(password: string): Promise<void> {
    await this.passwordInput.fill(password);
  }

  async clickSubmit(): Promise<void> {
    await this.submitButton.click();
  }

  /** Fills the form and submits; on success the router lands on /admin/. */
  async login(email: string, password: string): Promise<void> {
    await this.goto();
    await this.fillEmail(email);
    await this.fillPassword(password);
    await this.clickSubmit();
    await this.page.waitForURL(/\/admin\/?$/);
  }

  async expectError(message: string | RegExp): Promise<void> {
    await expect(this.errorMessage).toContainText(message);
  }

  async storedToken(): Promise<string | null> {
    return this.page.evaluate(() => localStorage.getItem('dxn_admin_token'));
  }
}
