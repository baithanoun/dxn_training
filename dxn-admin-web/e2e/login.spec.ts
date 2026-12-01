import { expect, test } from "@playwright/test";

const ADMIN_USER = {
  id: "1",
  name: "Admin",
  email: "admin@dxn.local",
  role: "ADMIN",
};

test.describe("Login page", () => {
  test.beforeEach(async ({ page }) => {
    await page.route("**/api/app/config", async (route) => {
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({ appDownloadUrl: null, appVersion: null }),
      });
    });
  });

  test("renders in Arabic RTL with email/password fields and a submit button", async ({ page }) => {
    await page.goto("/admin/login");

    await expect(page.locator("html")).toHaveAttribute("dir", "rtl");
    await expect(page.locator("html")).toHaveAttribute("lang", "ar");

    await expect(page.getByLabel("البريد الإلكتروني أو الهاتف")).toBeVisible();
    await expect(page.getByLabel("كلمة المرور")).toBeVisible();
    await expect(page.getByRole("button", { name: "تسجيل الدخول" })).toBeVisible();
  });

  test("client-side validation blocks empty/invalid input", async ({ page }) => {
    let loginRequests = 0;
    await page.route("**/api/auth/login", async (route) => {
      loginRequests += 1;
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({ token: "should-not-be-issued", user: ADMIN_USER }),
      });
    });

    await page.goto("/admin/login");

    const emailInput = page.getByLabel("البريد الإلكتروني أو الهاتف");
    const passwordInput = page.getByLabel("كلمة المرور");
    const submitButton = page.getByRole("button", { name: "تسجيل الدخول" });

    await submitButton.click();

    await expect(emailInput).toHaveJSProperty("validity.valueMissing", true);
    await expect(passwordInput).toHaveJSProperty("validity.valueMissing", true);
    expect(loginRequests).toBe(0);
    await expect(page).toHaveURL(/\/admin\/login\/?$/);

    await emailInput.fill("admin@dxn.local");
    await submitButton.click();

    await expect(emailInput).toHaveJSProperty("validity.valid", true);
    await expect(passwordInput).toHaveJSProperty("validity.valueMissing", true);
    expect(loginRequests).toBe(0);
  });

  test("successful login stores dxn_admin_token and navigates to the dashboard", async ({ page }) => {
    await page.route("**/api/auth/login", async (route) => {
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({ token: "test-admin-token", user: ADMIN_USER }),
      });
    });

    await page.route("**/api/**", async (route) => {
      const request = route.request();
      if (request.url().includes("/api/auth/login")) {
        await route.fallback();
        return;
      }
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({ data: [] }),
      });
    });

    await page.goto("/admin/login");

    await page.getByLabel("البريد الإلكتروني أو الهاتف").fill("admin@dxn.local");
    await page.getByLabel("كلمة المرور").fill("password123");
    await page.getByRole("button", { name: "تسجيل الدخول" }).click();

    await expect(page).toHaveURL(/\/admin\/?$/);
    await expect.poll(async () => page.evaluate(() => localStorage.getItem("dxn_admin_token"))).toBe(
      "test-admin-token",
    );
  });
});
