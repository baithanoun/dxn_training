import { expect, test, type Page } from "@playwright/test";

const SUPER_USER = {
  id: "9",
  fullName: "مدير المنصة",
  email: "super@dxn.local",
  phone: null,
  dxnId: null,
  role: "SUPER_ADMIN",
  gender: null,
  sponsorId: null,
  totalXp: 0,
  currentStreak: 0,
  hearts: 0,
  gems: 0,
  isActive: true,
  tenantId: null,
  tenantName: null,
  tenantCode: null,
  tenantIsDefault: false,
  tenantLogoUrl: null,
};

const ADMIN_USER = {
  ...SUPER_USER,
  id: "1",
  fullName: "مدير DXN",
  email: "admin@dxn.local",
  role: "ADMIN",
  tenantId: "1",
  tenantName: "حكاية تميّز",
  tenantCode: "dxn",
  tenantIsDefault: true,
};

const DEFAULT_TENANT = {
  id: "1",
  name: "حكاية تميّز",
  code: "dxn",
  status: "active",
  isDefault: true,
  usersCount: 12,
  createdAt: "2026-01-01T00:00:00+00:00",
};

async function mockApi(page: Page, user: object, tenants: object[]) {
  await page.route("**/api/**", async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const method = request.method();

    const fulfill = (body: unknown, status = 200) =>
      route.fulfill({ status, contentType: "application/json", body: JSON.stringify(body) });

    if (path === "/api/auth/me") return fulfill({ data: user });
    if (path === "/api/super/tenants" && method === "GET") return fulfill(tenants);
    if (path === "/api/admin/dashboard/overview") {
      return fulfill({
        stats: [],
        activity: [],
        failedSkills: [],
        inactiveUsers: [],
        certificatesBySection: [],
        bagsProgress: [],
      });
    }
    return fulfill({ data: [] });
  });
}

async function signInAs(page: Page, user: object) {
  await page.goto("/admin/login");
  await page.evaluate(() => localStorage.setItem("dxn_admin_token", "test-token"));
  void user;
}

test.describe("Tenants (super admin)", () => {
  test("super admin sees only tenants nav and creates a tenant", async ({ page }) => {
    const tenants: object[] = [{ ...DEFAULT_TENANT }];
    let postedBody: unknown = null;

    await mockApi(page, SUPER_USER, tenants);
    await page.route("**/api/super/tenants", async (route) => {
      if (route.request().method() === "POST") {
        postedBody = route.request().postDataJSON();
        const created = {
          id: "2",
          name: (postedBody as { name: string }).name,
          code: (postedBody as { code: string }).code,
          status: "active",
          isDefault: false,
          usersCount: 0,
          createdAt: "2026-12-13T00:00:00+00:00",
        };
        tenants.push(created);
        await route.fulfill({
          status: 201,
          contentType: "application/json",
          body: JSON.stringify(created),
        });
        return;
      }
      await route.fallback();
    });

    await signInAs(page, SUPER_USER);
    await page.goto("/admin/");

    await expect(page).toHaveURL(/\/admin\/tenants\/?$/);
    await expect(page.getByRole("link", { name: "الجهات" })).toBeVisible();
    await expect(page.getByRole("link", { name: "المحتوى التدريبي" })).toHaveCount(0);

    await page.getByLabel("اسم الجهة").fill("دار التجويد");
    await page.getByLabel("كود الجهة (اختياري)").fill("tajweed");
    await page.getByRole("button", { name: "إنشاء الجهة" }).click();

    await expect.poll(() => postedBody).toEqual({ name: "دار التجويد", code: "tajweed" });
    await expect(page.getByRole("row", { name: /دار التجويد/ })).toBeVisible();
  });

  test("admin cannot open tenants page", async ({ page }) => {
    await mockApi(page, ADMIN_USER, [{ ...DEFAULT_TENANT }]);
    await signInAs(page, ADMIN_USER);

    await page.goto("/admin/tenants");

    await expect(page).toHaveURL(/\/admin\/?$/);
    await expect(page.getByRole("link", { name: "المحتوى التدريبي" })).toBeVisible();
    await expect(page.getByRole("link", { name: "الجهات" })).toHaveCount(0);
  });
});
