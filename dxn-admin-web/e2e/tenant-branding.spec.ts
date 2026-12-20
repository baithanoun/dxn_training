import { expect, test, type Page } from "@playwright/test";

function baseUser(overrides: object) {
  return {
    id: "1",
    fullName: "مدير",
    email: "admin@example.local",
    phone: null,
    dxnId: null,
    role: "ADMIN",
    gender: null,
    sponsorId: null,
    totalXp: 0,
    currentStreak: 0,
    hearts: 0,
    gems: 0,
    isActive: true,
    tenantId: "1",
    tenantName: "حكاية تميّز",
    tenantCode: "dxn",
    tenantIsDefault: true,
    tenantLogoUrl: null,
    ...overrides,
  };
}

async function mockApi(page: Page, user: object, settings: object) {
  await page.route("**/api/**", async (route) => {
    const path = new URL(route.request().url()).pathname;
    const fulfill = (body: unknown, status = 200) =>
      route.fulfill({ status, contentType: "application/json", body: JSON.stringify(body) });

    if (path === "/api/auth/me") return fulfill({ data: user });
    if (path === "/api/admin/settings") return fulfill(settings);
    if (path === "/api/admin/users") {
      return fulfill({ data: [], meta: { page: 1, perPage: 20, total: 0, lastPage: 1 } });
    }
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

async function signIn(page: Page) {
  await page.goto("/admin/login");
  await page.evaluate(() => localStorage.setItem("dxn_admin_token", "test-token"));
}

test.describe("Tenant branding", () => {
  test("non-default tenant shows its own name and hides DXN fields", async ({ page }) => {
    const user = baseUser({
      tenantId: "2",
      tenantName: "دار التجويد",
      tenantCode: "tajweed",
      tenantIsDefault: false,
    });
    await mockApi(page, user, { requires_member_id: false, logo_url: null });
    await signIn(page);

    await page.goto("/admin/users");
    await expect(page.locator("aside").getByText("دار التجويد", { exact: true })).toBeVisible();
    await expect(page.getByText("DXN", { exact: true })).toHaveCount(0);

    await page.getByRole("button", { name: "إضافة مستخدم" }).click();
    await expect(page.getByText("رقم العضوية DXN")).toHaveCount(0);

    await page.goto("/admin/settings");
    await expect(page.getByText("تحميل التطبيق")).toHaveCount(0);
    await expect(page.getByLabel("يتطلب رقم عضوية")).toBeVisible();
    await expect(page.getByLabel("يتطلب رقم عضوية")).not.toBeChecked();
  });

  test("default tenant unchanged", async ({ page }) => {
    await mockApi(page, baseUser({}), { requires_member_id: true, logo_url: null });
    await signIn(page);

    await page.goto("/admin/users");
    await expect(page.locator("aside").getByText("حكاية تميّز", { exact: true })).toBeVisible();
    await expect(page.locator("aside").getByText("DXN", { exact: true })).toBeVisible();

    await page.getByRole("button", { name: "إضافة مستخدم" }).click();
    await expect(page.getByText("رقم العضوية DXN")).toBeVisible();
  });
});
