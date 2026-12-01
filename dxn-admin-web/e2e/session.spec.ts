import { expect, test } from "@playwright/test";

test.describe("Session handling", () => {
  test("a 401 from a mocked API call clears the token and redirects back to /admin/login", async ({
    page,
  }) => {
    await page.route("**/api/auth/me", async (route) => {
      await route.fulfill({
        status: 401,
        contentType: "application/json",
        body: JSON.stringify({ message: "Unauthenticated." }),
      });
    });

    await page.route("**/api/**", async (route) => {
      if (route.request().url().includes("/api/auth/me")) {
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
    await page.evaluate(() => localStorage.setItem("dxn_admin_token", "stale-token"));
    await page.goto("/admin/");

    await expect(page).toHaveURL(/\/admin\/login\/?$/);
    await expect.poll(async () => page.evaluate(() => localStorage.getItem("dxn_admin_token"))).toBeNull();
  });
});
