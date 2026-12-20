import { expect, test } from "@playwright/test";

const ADMIN = { id: "1", fullName: "مدير", email: "admin@dxn.local", role: "ADMIN", tenantId: "1", tenantName: "حكاية تميّز", tenantCode: "dxn", tenantIsDefault: true, tenantLogoUrl: null };

test("switching review off disables its size and is saved", async ({ page }) => {
  let saved: Record<string, unknown> = {};
  await page.route("**/api/**", async (route) => {
    const path = new URL(route.request().url()).pathname;
    const fulfill = (body: unknown) => route.fulfill({ contentType: "application/json", body: JSON.stringify(body) });
    if (path === "/api/auth/me") return fulfill({ data: ADMIN });
    if (path === "/api/admin/settings") {
      if (route.request().method() === "PUT") saved = route.request().postDataJSON();
      return fulfill(route.request().method() === "PUT" ? {} : { review_enabled: true, review_session_size: 12 });
    }
    return fulfill({ data: [] });
  });
  await page.goto("/admin/login");
  await page.evaluate(() => localStorage.setItem("dxn_admin_token", "test-token"));
  await page.goto("/admin/settings");
  await page.getByRole("button", { name: "قواعد التلعيب" }).click();

  const size = page.getByLabel("عدد أسئلة الجلسة (من 3 إلى 20)");
  await expect(size).toHaveValue("12");
  await page.getByLabel("مراجعة الأسئلة الخاطئة").uncheck();
  await expect(size).toBeDisabled();
  await page.getByRole("button", { name: /حفظ/ }).click();

  await expect.poll(() => saved.review_enabled).toBe(false);
  expect(saved.review_session_size).toBe(12);
});
