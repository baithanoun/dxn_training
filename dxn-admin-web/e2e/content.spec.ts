import { expect, test, type Page } from "@playwright/test";

const ADMIN = { id: "1", fullName: "مدير", email: "admin@dxn.local", role: "ADMIN", tenantId: "1", tenantName: "حكاية تميّز", tenantCode: "dxn", tenantIsDefault: true, tenantLogoUrl: null };

const level = (id: string, title: string, extra: object = {}) => ({
  id, skillId: "k1", title, type: "lesson", passThreshold: 70, xpReward: 10, orderIndex: Number(id), isFinalQuiz: false, status: "draft", cardsCount: 1, roundsCount: 0, ...extra,
});

const TREE = [
  {
    id: "s1", title: "حقيبة التجويد", description: "", orderIndex: 1, bagId: null, certificateTitle: null, requiredSectionId: null, status: "draft",
    skills: [
      {
        id: "k1", sectionId: "s1", title: "أحكام النون", icon: null, orderIndex: 1, status: "draft",
        levels: [level("1", "الإظهار", { status: "published" }), level("2", "الإدغام"), level("3", "الإخفاء", { type: "quiz", cardsCount: 0 })],
      },
    ],
  },
  { id: "s2", title: "حقيبة المبيعات", description: "", orderIndex: 2, bagId: null, certificateTitle: null, requiredSectionId: null, status: "published", skills: [] },
];

const DETAIL = {
  ...level("2", "الإدغام"),
  cards: [
    { id: "c1", title: "البطاقة الأولى", body: "نص أول", tip: null, mediaUrl: null, media: [], orderIndex: 1 },
    { id: "c2", title: "البطاقة الثانية", body: "نص ثانٍ", tip: null, mediaUrl: null, media: [], orderIndex: 2 },
  ],
  rounds: [],
};

const option = (id: string, text: string, isCorrect: boolean) => ({ id, text, isCorrect, isNeutral: false, trustImpact: 0, feedback: isCorrect ? "أحسنت" : "راجع الدرس", xpBonus: 0, orderIndex: Number(id) });
const QUIZ = {
  ...level("3", "الإخفاء", { type: "quiz", cardsCount: 0, roundsCount: 1 }),
  cards: [],
  rounds: [{ id: "r1", title: null, prompt: "كم حرفاً للإخفاء؟", initialTrust: 50, orderIndex: 1, options: [option("1", "خمسة عشر", true), option("2", "ستة", false)] }],
};

async function open(page: Page, onPost?: (path: string, sent: unknown) => { status?: number; body: unknown } | undefined) {
  await page.route("**/api/**", async (route) => {
    const path = new URL(route.request().url()).pathname;
    const fulfill = (body: unknown, status = 200) => route.fulfill({ status, contentType: "application/json", body: JSON.stringify(body) });
    if (route.request().method() !== "GET") {
      const answer = onPost?.(path, route.request().postDataJSON());
      return fulfill(answer?.body ?? {}, answer?.status ?? 200);
    }
    if (path === "/api/auth/me") return fulfill({ data: ADMIN });
    if (path === "/api/admin/content/tree") return fulfill(TREE);
    if (path === "/api/admin/levels/2") return fulfill(DETAIL);
    if (path === "/api/admin/levels/3") return fulfill(QUIZ);
    return fulfill({ data: [] });
  });
  await page.goto("/admin/login");
  await page.evaluate(() => localStorage.setItem("dxn_admin_token", "test-token"));
  await page.goto("/admin/content");
  await expect(page.getByText("شجرة المحتوى")).toBeVisible();
}

const tree = (page: Page) => page.locator("#content-tree");
const details = (page: Page) => page.locator("#content-details");

test.describe("Content tree", () => {
  test("publishes a whole section and links to the skipped level", async ({ page }) => {
    const posts: string[] = [];
    await open(page, (path) => {
      posts.push(path);
      return { body: { publishedLevels: 6, skipped: [{ levelId: "3", title: "الإخفاء", reason: "بلا أسئلة" }] } };
    });

    await tree(page).getByText("حقيبة التجويد").click();
    await details(page).getByRole("button", { name: "نشر", exact: true }).click();

    await expect(details(page).getByText("مستويات نُشرت الآن: 6")).toBeVisible();
    expect(posts).toEqual(["/api/admin/sections/s1/publish"]);

    await details(page).getByRole("button", { name: "الإخفاء — بلا أسئلة" }).click();
    await expect(details(page).getByText("تفاصيل المستوى")).toBeVisible();
    await expect(details(page).getByPlaceholder("مثال: ما فائدة فطر الريشي؟")).toHaveValue("كم حرفاً للإخفاء؟");
  });

  test("warns that a published section still has draft levels", async ({ page }) => {
    TREE[0].status = "published";
    const posts: string[] = [];
    await open(page, (path) => {
      posts.push(path);
      return { body: { publishedLevels: 1, skipped: [] } };
    });
    await tree(page).getByText("حقيبة التجويد").click();
    await expect(details(page).getByRole("alert")).toContainText("مستويات ما زالت مسودة ولا يراها المتدربون: 2");
    await expect(details(page).getByText("3 مستويات · منها 2 مسودة")).toBeVisible();
    await expect(details(page).getByRole("button", { name: "إلغاء النشر" })).toBeVisible();
    await details(page).getByRole("button", { name: "نشر المسودات" }).click();
    await expect.poll(() => posts).toEqual(["/api/admin/sections/s1/publish"]);
    TREE[0].status = "draft";
  });

  test("a skill has the same publish button and publishes through its own path", async ({ page }) => {
    const posts: string[] = [];
    await open(page, (path) => {
      posts.push(path);
      return { body: { publishedLevels: 1, skipped: [] } };
    });
    await tree(page).getByText("حقيبة التجويد").click();
    await tree(page).getByText("أحكام النون").click();
    await details(page).getByRole("button", { name: "نشر", exact: true }).click();
    await expect.poll(() => posts).toEqual(["/api/admin/skills/k1/publish"]);
  });

  test("shows the server reason when nothing can be published", async ({ page }) => {
    await open(page, () => ({ status: 422, body: { message: "لا يوجد في الحقيبة أي مستوى فيه محتوى." } }));
    await tree(page).getByText("حقيبة التجويد").click();
    await details(page).getByRole("button", { name: "نشر", exact: true }).click();
    await expect(page.getByRole("alert").getByText("لا يوجد في الحقيبة أي مستوى فيه محتوى.")).toBeVisible();
  });

  test("filters levels by status and searches with their path", async ({ page }) => {
    await open(page);
    await tree(page).getByRole("button", { name: "مسودة", exact: true }).click();
    await expect(tree(page).getByText("الإدغام")).toBeVisible();
    await expect(tree(page).getByText("الإظهار")).toHaveCount(0);
    await expect(tree(page).getByText("حقيبة المبيعات")).toHaveCount(0);

    await tree(page).getByRole("button", { name: "فارغة", exact: true }).click();
    await expect(tree(page).getByText("الإخفاء")).toBeVisible();
    await expect(tree(page).getByText("الإدغام")).toHaveCount(0);

    await tree(page).getByRole("button", { name: "الكل", exact: true }).click();
    await tree(page).getByLabel("بحث في المحتوى").fill("إظهار");
    await expect(tree(page).getByText("حقيبة التجويد")).toBeVisible();
    await expect(tree(page).getByText("أحكام النون")).toBeVisible();
    await expect(tree(page).getByText("الإظهار")).toBeVisible();
    await expect(tree(page).getByText("الإدغام")).toHaveCount(0);

    await tree(page).getByLabel("بحث في المحتوى").fill("لا شيء كهذا");
    await expect(tree(page).getByText("لا نتائج مطابقة")).toBeVisible();
  });

  test("reordering is disabled while the list is filtered", async ({ page }) => {
    await open(page);
    const down = tree(page).getByRole("button", { name: "أسفل" }).first();
    await expect(down).toBeEnabled();
    await tree(page).getByLabel("بحث في المحتوى").fill("حقيبة");
    await expect(down).toBeDisabled();
  });

  test("searching keeps the open level and its unsaved text", async ({ page }) => {
    await open(page);
    await tree(page).getByText("حقيبة التجويد").click();
    await tree(page).getByText("أحكام النون").click();
    await tree(page).getByText("الإدغام").click();
    await details(page).getByPlaceholder("عنوان البطاقة").first().fill("عنوان لم يُحفظ");
    await tree(page).getByLabel("بحث في المحتوى").fill("المبيعات");
    await expect(tree(page).getByText("الإدغام")).toHaveCount(0);
    await expect(details(page).getByPlaceholder("عنوان البطاقة").first()).toHaveValue("عنوان لم يُحفظ");
  });
});

async function openLevel(page: Page, title: string) {
  await open(page);
  await tree(page).getByText("حقيبة التجويد").click();
  await tree(page).getByText("أحكام النون").click();
  await tree(page).getByText(title).click();
}

test("a draft level is published with one button and the tree follows", async ({ page }) => {
  await openLevel(page, "الإدغام");
  const puts: { path: string; body: Record<string, unknown> }[] = [];
  let status = "draft";
  const tree2 = () => [{ ...TREE[0], skills: [{ ...TREE[0].skills[0], levels: [level("2", "الإدغام", { status })] }] }];
  await page.route(/\/api\/admin\/(levels\/2|content\/tree)/, async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    if (request.method() === "PUT") {
      const body = request.postDataJSON();
      puts.push({ path, body });
      if (body.status) status = body.status;
    }
    const body = path.endsWith("/tree") ? tree2() : { ...DETAIL, status };
    // A slow refresh: "done" must not appear before the tree is up to date.
    if (path.endsWith("/tree")) await new Promise((resolve) => setTimeout(resolve, 2500));
    await route.fulfill({ contentType: "application/json", body: JSON.stringify(body) });
  });

  await details(page).getByRole("button", { name: "نشر", exact: true }).click();

  await expect(page.getByText("تم نشر المستوى").first()).toBeVisible();
  expect(await tree(page).getByText("الإدغام").textContent()).toContain("منشور");
  await expect(details(page).getByText("✔ المستوى منشور ويظهر للمتدربين.")).toBeVisible();
  // The content is saved before publishing, because the server checks it.
  expect(puts.map((p) => [p.path, p.body.status])).toEqual([
    ["/api/admin/levels/2", "draft"],
    ["/api/admin/levels/2/cards", undefined],
    ["/api/admin/levels/2", "published"],
  ]);
  await expect(tree(page).getByText("الإدغام")).toContainText("منشور");

  // The button stays and turns into "unpublish", without touching text that is not saved yet.
  await details(page).getByPlaceholder("عنوان البطاقة").first().fill("عنوان لم يُحفظ");
  await details(page).getByRole("button", { name: "إلغاء النشر" }).click();
  await expect(details(page).getByRole("button", { name: "نشر", exact: true })).toBeVisible();
  expect(puts.at(-1)).toEqual({ path: "/api/admin/levels/2", body: { status: "draft" } });
  await expect(details(page).getByPlaceholder("عنوان البطاقة").first()).toHaveValue("عنوان لم يُحفظ");
  await expect(details(page).getByText("لديك تعديلات غير محفوظة").or(details(page).getByText("تم إلغاء نشر المستوى"))).toBeVisible();
});

test.describe("Level preview", () => {
  test("shows unsaved card text and moves between cards", async ({ page }) => {
    await openLevel(page, "الإدغام");
    await details(page).getByPlaceholder("عنوان البطاقة").first().fill("عنوان لم يُحفظ");
    await details(page).getByRole("button", { name: "معاينة" }).click();

    const preview = page.getByRole("dialog", { name: "معاينة المستوى" });
    await expect(preview.getByText("عنوان لم يُحفظ")).toBeVisible();
    await expect(preview.getByText("معاينة تقريبية. الشكل النهائي في التطبيق.")).toBeVisible();
    await preview.getByRole("button", { name: "التالي" }).click();
    await expect(preview.getByText("البطاقة الثانية")).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(preview).toHaveCount(0);
  });

  test("hides the right answer until the answer is checked", async ({ page }) => {
    await openLevel(page, "الإخفاء");
    await details(page).getByRole("button", { name: "معاينة" }).click();

    const preview = page.getByRole("dialog", { name: "معاينة المستوى" });
    await expect(preview.getByText("كم حرفاً للإخفاء؟")).toBeVisible();
    await expect(preview.getByText("✔")).toHaveCount(0);
    await preview.getByRole("button", { name: "ستة" }).click();
    await expect(preview.getByText("✔")).toHaveCount(0);
    await preview.getByRole("button", { name: "تحقق" }).click();
    await expect(preview.getByRole("button", { name: "خمسة عشر ✔" })).toBeVisible();
    await expect(preview.getByText("راجع الدرس")).toBeVisible();
  });
});

test("login page keeps its phone illustration", async ({ page }) => {
  await page.goto("/admin/login");
  await expect(page.getByText("أكملت 12 من 18 درساً")).toBeVisible();
  await expect(page.getByText("سيناريوهات التدريب")).toBeVisible();
});

test.describe("Moving and ordering content", () => {
  test("drags a level above its sibling and saves the full order", async ({ page }) => {
    const sent: unknown[] = [];
    await open(page, (path, body) => {
      if (path === "/api/admin/reorder") sent.push(body);
      return undefined;
    });
    await tree(page).getByText("حقيبة التجويد").click();
    await tree(page).getByText("أحكام النون").click();
    await tree(page).getByText("الإخفاء").dragTo(tree(page).getByText("الإظهار"));
    await expect.poll(() => sent).toEqual([{ type: "levels", parentId: "k1", ids: ["3", "1", "2"] }]);

    // Dropping on another kind of item does nothing.
    await tree(page).getByText("الإدغام").dragTo(tree(page).getByText("حقيبة المبيعات"));
    expect(sent).toHaveLength(1);
  });

  test("drags a card by its grip without losing its text", async ({ page }) => {
    await openLevel(page, "الإدغام");
    await details(page).getByTitle("اسحب لتغيير الترتيب").nth(1).dragTo(details(page).getByPlaceholder("المحتوى").first());
    await expect(details(page).getByPlaceholder("عنوان البطاقة").first()).toHaveValue("البطاقة الثانية");
    await expect(details(page).getByPlaceholder("عنوان البطاقة").nth(1)).toHaveValue("البطاقة الأولى");
  });

  test("imports a file, opens the new section and lists dropped media", async ({ page }) => {
    const sent: unknown[] = [];
    await open(page, (path, body) => {
      sent.push([path, body]);
      return { status: 201, body: { sectionId: "s2", title: "حقيبة المبيعات", skippedMedia: [{ card: "بطاقة", url: "https://x.test/a.png" }] } };
    });
    const file = (text: string) => ({ name: "bag.json", mimeType: "application/json", buffer: Buffer.from(text) });
    await page.getByLabel("ملف الحقيبة").setInputFiles(file("not json"));
    await expect(page.getByRole("alert").getByText("الملف ليس ملف حقيبة صالحاً.")).toBeVisible();
    expect(sent).toEqual([]);

    await page.getByLabel("ملف الحقيبة").setInputFiles(file('{"formatVersion":1}'));
    await expect(details(page).getByRole("alert")).toContainText("https://x.test/a.png");
    await expect(details(page).getByRole("button", { name: "تصدير" })).toBeVisible();
    expect(sent).toEqual([["/api/admin/sections/import", { formatVersion: 1 }]]);
  });

  test("adds a template, exports a section and copies a skill", async ({ page }) => {
    const posts: string[] = [];
    await open(page, (path) => {
      posts.push(path);
      return { status: 201, body: path.includes("templates") ? { sectionId: "s1", title: "", skippedMedia: [] } : { id: "k1" } };
    });
    await page.route("**/api/admin/templates", (route) => route.fulfill({ contentType: "application/json", body: JSON.stringify([{ id: "starter", title: "قالب البداية", description: "", levels: 3 }]) }));
    await page.route("**/api/admin/sections/s1/export", (route) => route.fulfill({ contentType: "application/json", body: '{"formatVersion":1}' }));

    await page.getByRole("button", { name: "من قالب" }).click();
    await page.getByRole("dialog", { name: "القوالب الجاهزة" }).getByRole("button", { name: "إضافة" }).click();
    await expect(page.getByRole("dialog")).toHaveCount(0);

    const download = page.waitForEvent("download");
    await details(page).getByRole("button", { name: "تصدير" }).click();
    expect((await download).suggestedFilename()).toBe("حقيبة التجويد.json");

    await tree(page).getByText("أحكام النون").click();
    await details(page).getByRole("button", { name: "نسخ", exact: true }).click();
    await expect.poll(() => posts).toEqual(["/api/admin/templates/starter/use", "/api/admin/skills/k1/duplicate"]);
  });
});
