import { expect, test, type Page } from "@playwright/test";

const ADMIN = { id: "1", fullName: "مدير", email: "admin@dxn.local", role: "ADMIN", tenantId: "1", tenantName: "حكاية تميّز", tenantCode: "dxn", tenantIsDefault: true, tenantLogoUrl: null };

async function open(page: Page, path: string, answers: Record<string, unknown>, onRequest?: (url: URL, method: string, body: unknown) => void) {
  await page.route("**/api/**", async (route) => {
    const url = new URL(route.request().url());
    onRequest?.(url, route.request().method(), route.request().postDataJSON());
    const body = url.pathname === "/api/auth/me" ? { data: ADMIN } : (answers[url.pathname] ?? { data: [] });
    await route.fulfill({ contentType: "application/json", body: JSON.stringify(body) });
  });
  await page.goto("/admin/login");
  await page.evaluate(() => localStorage.setItem("dxn_admin_token", "test-token"));
  await page.goto(path);
}

test("audit log reads in plain Arabic and filters by user", async ({ page }) => {
  const entry = (id: string, method: string, route: string, status = 200) => ({ id, actorId: "1", actorName: "سماح", method, path: route.replace("{id}", "7"), route, targetId: "7", payload: { title: "النون" }, status, ip: null, createdAt: "2026-12-20T10:00:00+00:00" });
  const asked: string[] = [];
  await open(page, "/admin/audit", {
    "/api/admin/audit-logs": { data: [entry("1", "POST", "api/admin/sections/{id}/publish"), entry("2", "PUT", "api/admin/levels/{id}/rounds"), entry("3", "DELETE", "api/admin/users/{id}", 422)], meta: { page: 1, perPage: 25, total: 3, lastPage: 1 } },
    "/api/admin/users": { data: [{ id: "1", fullName: "سماح" }] },
  }, (url) => url.pathname.endsWith("audit-logs") && asked.push(url.search));

  await expect(page.getByRole("row", { name: /نشر قسم/ })).toContainText("تمت");
  await expect(page.getByRole("row", { name: /حفظ أسئلة مستوى/ })).toBeVisible();
  await expect(page.getByRole("row", { name: /حذف مستخدم/ })).toContainText("رُفضت");
  await page.getByLabel("تصفية حسب المستخدم").selectOption("1");
  await expect.poll(() => asked.at(-1)).toContain("actorId=1");
});

test("missed questions show their skill and skip questions with few answers", async ({ page }) => {
  const question = (id: string, text: string, attempts: number, errorRate: number) => ({ id, question: text, attempts, errorRate, avgTime: "5 ث", skillTitle: "أحكام النون" });
  await open(page, "/admin/analytics", {
    "/api/admin/analytics": { summary: [], funnel: [], retention: [], failedQuestions: [question("1", "سؤال صعب", 9, 80), question("2", "سؤال نادر", 2, 100), question("3", "سؤال سهل", 12, 0)] },
    "/api/admin/content/tree": [],
  });
  const row = page.getByRole("row", { name: /سؤال صعب/ });
  await expect(row).toContainText("أحكام النون");
  await expect(row).toContainText("80%");
  await expect(page.getByRole("row", { name: /سؤال نادر|سؤال سهل/ })).toHaveCount(0);
});

test("free level order is saved from the settings", async ({ page }) => {
  let saved: Record<string, unknown> = {};
  await open(page, "/admin/settings", { "/api/admin/settings": { unlock_mode: "sequential" } }, (url, method, body) => {
    if (method === "PUT") saved = body as Record<string, unknown>;
  });
  await page.getByRole("button", { name: "قواعد التلعيب" }).click();
  await page.getByLabel("ترتيب فتح المستويات").selectOption("free");
  await page.getByRole("button", { name: /حفظ/ }).click();
  await expect.poll(() => saved.unlock_mode).toBe("free");
});
