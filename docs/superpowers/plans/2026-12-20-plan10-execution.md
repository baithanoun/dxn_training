# الخطة 10 التنفيذية: أساس سليم، نشر أسرع، رسائل عربية، مراجعة ذكية

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** إصلاح الأعطال القائمة وإعادة CI إلى الأخضر، ثم نشر الحقيبة بضغطة واحدة مع معاينة، ثم رسائل خطأ عربية، ثم مراجعة متباعدة للأسئلة التي أخطأ فيها المتدرب.

**Architecture:** كل المنطق في الخادم (Laravel)، ولوحة الإدارة والتطبيق يعرضان النتيجة. المراجعة الذكية جدول واحد `review_items` وخدمة `ReviewService`، تُغذّى من مسار إكمال المستوى الموجود، وبلا مهام خلفية. الدفعات الأربع مستقلة في النشر، إلا أن الدفعة د تعتمد على المهمة أ5.

**Tech Stack:** Laravel 13 / PHP 8.3 / MySQL 8.4 · React 19 / Vite / Tailwind 3 / Playwright · Kotlin / Compose / Retrofit · GitHub Actions

**Spec:** `docs/superpowers/plans/2026-12-20-plan10-improvements.md`

**الأساس:** `origin/main` على `0e26c90`.

## Global Constraints

- مفاتيح JSON بصيغة camelCase، وكل معرّف **نص**. الـ endpoints الجديدة تعيد JSON بلا غلاف `data`.
- كل مسار `auth:sanctum` جديد يمر عبر middleware `tenant`، وله اختبار PHPUnit. `TenantRouteGuardTest` يفرض الأول.
- الخادم وحده يقرر الصواب والدرجة وXP والسلسلة والشهادة.
- لا حزم جديدة في أي تطبيق. لا Redis ولا عمّال خلفية.
- تغييرات الـ API إضافة فقط: نسخ التطبيق حتى 1.3.0 تبقى تعمل.
- كل migration يعمل على MySQL 8.4 فوق مخطط `origin/main`.
- نصوص المستخدم بالعربية.
- commit واحد لكل مهمة مع `Co-Authored-By: <model> <noreply@anthropic.com>`. **لا push ولا إصدار دون موافقة المالك.**
- قبل كل commit في `dxn-api`: ‏`vendor/bin/pint --test` ناجح (بعد أ2).
- فحص يدوي لم يُنفَّذ يُكتب **NOT RUN**.

## القرارات المعتمدة

| القرار | القيمة |
|---|---|
| المراجعة تمنح XP | لا. تُحسب نشاطاً يومياً للسلسلة |
| فواصل المراجعة بالأيام | 1 ثم 3 ثم 7 ثم 14، ثم «متقن» |
| حجم الجلسة الافتراضي | 8 (المسموح 3 إلى 20) |
| أنواع المستويات المشمولة | `quiz`، `match_pairs`، `order_sequence` |
| مقارنة الزملاء، Sentry، Google Play | خارج هذه الخطة |
| الدفعات هـ، و، ز | لكل منها خطة تنفيذية عند بدئها، لأن الكود الذي تبني عليه يتغير هنا |

## Review Focus

1. **إرسال الإجابة نفسها مرتين** (شبكة بطيئة أو ضغطتان): لا تقفز المراجعة صندوقين ← اختبار في د1.
2. **حفظ مستوى من نسخة لوحة إدارة قديمة مفتوحة في المتصفح** لا ترسل معرّفات: يُحفظ كما كان، بلا خطأ ← اختبار في أ5.
3. **سؤال حُذف أو أُلغي نشر مستواه أو مهارته أو قسمه بعد الخطأ فيه:** يختفي من المراجعة ولا يظهر خطأ ← اختبار في د3.
4. **نشر حقيبة كل محتواها فارغ:** 422 ولا يتغير شيء، لا حقيبة منشورة فارغة ← اختبار في ب1.
5. **استيراد ملف JSON في المحرر المتقدم من مستوى آخر:** معرّفاته لا تُرسل، فلا 422 ولا تعديل لأسئلة المستوى الأصلي ← خطوة تحقق في أ5.

---

## الدفعة أ — أساس سليم

### Task أ1: إصلاح حذف الحساب (عطل قائم في الإنتاج)

`AccountController::destroy` يحذف من `team_messages` بشرط `recipient_id`، وهذا العمود غير موجود منذ الانتقال إلى `team_conversations`. تم التحقق على MySQL 8.4: ‏`Unknown column 'recipient_id'`، فتفشل العملية ويتراجع كل شيء. SQLite يعامل الاسم كنص، فتنجح الاختبارات خطأً.

**Files:**
- Modify: `dxn-api/app/Http/Controllers/AccountController.php`
- Test: `dxn-api/tests/Feature/AccountDeletionTest.php`

- [ ] **Step 1: اختبار فاشل** `test_deleting_account_removes_its_conversations_and_messages`
  - قائد وعضوه، محادثة بينهما فيها رسالة من كل طرف، ومحادثة أخرى للقائد مع عضو ثانٍ.
  - بعد حذف العضو الأول (204): ‏`TeamConversation::count() === 1`، و`TeamMessage::count()` يساوي عدد رسائل المحادثة الثانية فقط.
- [ ] **Step 2:** `php artisan test --filter=AccountDeletionTest` ← يفشل: رسائل الطرف الآخر باقية.
- [ ] **Step 3:** استبدال سطر `team_messages` بحذف المحادثات التي يكون المستخدم أحد طرفيها (`participant_a_id` أو `participant_b_id`، مع تجميع الشرطين). الرسائل تُحذف بـ cascade.
- [ ] **Step 4:** الأمر نفسه ← ينجح.
- [ ] **Step 5:** commit: `fix(api): delete conversations instead of a dropped column on account deletion`

### Task أ2: إعادة CI إلى الأخضر

الأسباب المؤكدة: (1) `pint --test`، وهو يوقف الوظيفة قبل الاختبارات؛ (2) 3 اختبارات Playwright تجد النص مرتين بعد إضافة `Toaster` واسم الجهة في القائمة؛ (3) `test_admin_spa_has_csp` يحتاج `public/admin/index.html` غير الموجود في CI، وسيظهر بعد حل الأول.

**Files:**
- Modify: ملفات PHP التي يعدّلها Pint (commit مستقل للتنسيق فقط)
- Modify: `dxn-admin-web/e2e/tenant-branding.spec.ts:69,86`، `dxn-admin-web/e2e/tenants.spec.ts:180`
- Modify: `dxn-api/tests/Feature/SecurityHeadersTest.php`

- [ ] **Step 1:** `cd dxn-api && vendor/bin/pint && php artisan test` ← لا تغيّر في عدد الناجح. commit: `style(api): apply pint`
- [ ] **Step 2:** إضافة `{ exact: true }` إلى `getByText` في المواضع الثلاثة.
- [ ] **Step 3:** `npx playwright test` ← ‏`9 passed`. (إن كان المنفذ 5173 محجوزاً على Windows: خادم على منفذ آخر و`E2E_BASE_URL`.)
- [ ] **Step 4:** في `test_admin_spa_has_csp`: إنشاء `public/admin/index.html` مؤقت إن لم يوجد، وحذفه في `finally` فقط إن أنشأه الاختبار.
- [ ] **Step 5:** إعادة تسمية `public/admin` مؤقتاً ثم `php artisan test` ← كل الاختبارات تنجح؛ ثم إعادته.
- [ ] **Step 6:** commit: `test: make CI assertions unambiguous and independent of a built SPA`

### Task أ3: CI على MySQL

**Files:**
- Modify: `.github/workflows/ci.yml` (وظيفة جديدة `api-mysql`)

- [ ] **Step 1:** وظيفة بخدمة `mysql:8.4` وقاعدتين، وامتداد `pdo_mysql`، و`actions/checkout` مع `fetch-depth: 0`:
  1. **الترقية:** `git worktree` لكود `origin/main` (وعند push على `main` نفسه: `HEAD^1`)، ثم `migrate --force` به على القاعدة الأولى، ثم `migrate --force` بكود الفرع عليها.
  2. **الاختبارات:** `php artisan test` بمتغيرات `DB_CONNECTION=mysql` وبيانات القاعدة الثانية. متغيرات البيئة تغلب قيم `phpunit.xml` لأنها بلا `force`.
- [ ] **Step 2:** تشغيل الاختبارات محلياً على MySQL 8.4 مؤقت بالمتغيرات نفسها. كل فشل جديد هنا عطل محتمل في الإنتاج: يُصلح في commit مستقل مع اختباره.
- [ ] **Step 3: إثبات أن الوظيفة تكشف:** تراجع محلي عن أ1 ← يفشل `AccountDeletionTest` بخطأ 1054 على MySQL؛ ثم إعادته.
- [ ] **Step 4:** commit: `ci: run migrations and the suite on MySQL 8.4`

### Task أ4: منع نسخ التوكن احتياطياً

**Files:**
- Modify: `DXNTrainingApp/app/src/main/AndroidManifest.xml:10`

- [ ] **Step 1:** `android:allowBackup="false"`. الأثر: بعد نقل الهاتف يسجّل المستخدم دخوله من جديد؛ التقدم محفوظ على الخادم.
- [ ] **Step 2:** `.\gradlew.bat :app:testDebugUnitTest :app:assembleDebug` ← ‏`BUILD SUCCESSFUL`
- [ ] **Step 3:** commit: `fix(android): keep the session token out of cloud backups`

### Task أ5: حفظ الأسئلة بمعرّفات ثابتة

**Files:**
- Modify: `dxn-api/app/Http/Requests/Admin/RoundsRequest.php`
- Modify: `dxn-api/app/Http/Controllers/Admin/RoundsController.php`
- Modify: `dxn-admin-web/src/components/LevelQuestions.tsx`، `dxn-admin-web/src/pages/ScenarioBuilder.tsx`
- Test: `dxn-api/tests/Feature/Admin/RoundsTest.php`

**Interfaces:**
- Produces: ‏`PUT /api/admin/levels/{id}/rounds` يقبل `rounds.*.id` و`rounds.*.options.*.id` (نص، اختياري). المعرّف المُرسَل يبقى كما هو بعد الحفظ.

- [ ] **Step 1: اختبارات فاشلة**
  - `test_saving_with_ids_keeps_round_and_option_ids`: تعديل نص سؤال وخيار ← المعرّفان لا يتغيران والنص يتغير.
  - `test_omitted_round_is_deleted_and_new_one_created`: إرسال الأول بمعرّفه مع سؤال جديد ← الأول باقٍ، والثاني القديم محذوف، والعدد 2.
  - `test_round_id_of_another_level_is_rejected`: ← 422 على `rounds.0.id`، وسؤال المستوى الآخر لم يتغير.
  - `test_option_id_of_another_round_is_rejected` و`test_duplicate_round_id_is_rejected` ← 422.
  - `test_payload_without_ids_still_replaces_everything` (Review Focus 2): ← 200، والعدد يساوي المُرسَل.
  - `test_reordering_options_by_id_updates_order_index`.
- [ ] **Step 2:** `php artisan test --filter=RoundsTest` ← الجديدة تفشل.
- [ ] **Step 3:** القواعد: `rounds.*.id` نص اختياري و`distinct`؛ فحص الملكية في `after()` الموجود.
- [ ] **Step 4:** الحفظ داخل transaction واحدة: حذف ما غاب، ثم تحديث أو إنشاء، و`order_index` = الموضع + 1.
- [ ] **Step 5:** `php artisan test --filter=RoundsTest` ← ينجح.
- [ ] **Step 6:** في الواجهة:
  - `Question.id?: string` و`QOption.id?: string`، تُملأ في `questionsFromRounds` وتُرسل في `roundsPayload` إن وُجدت.
  - `toApiRound(r, serverIds: Set<string>)` في `ScenarioBuilder`: يرسل المعرّف فقط إن جاء من المستوى المحمَّل. المعرّفات المحلية (`r…`، `o…`) والمستوردة من ملف لا تُرسل. بعد الحفظ تُحدَّث المجموعة من رد الخادم.
- [ ] **Step 7:** `npm run build && npm run lint` ← بلا أخطاء. ثم في المتصفح: حفظ اختبار مرتين والتأكد من ثبات `id` في طلبات الشبكة؛ واستيراد ملف من مستوى آخر ثم الحفظ ← نجاح (Review Focus 5).
- [ ] **Step 8:** commit: `fix(api): keep round and option ids when a level is saved`

**توقف للمراجعة:** CI أخضر بوظائفه الخمس، وقائمة الـ commits.

---

## الدفعة ب — نشر أسرع

### Task ب1: نشر الحقيبة كاملة (API)

**Files:**
- Create: `dxn-api/app/Http/Controllers/Admin/PublishSectionController.php`
- Modify: `dxn-api/app/Models/Level.php`، `dxn-api/app/Http/Requests/Admin/LevelRequest.php`، `dxn-api/routes/api.php`
- Test: `dxn-api/tests/Feature/Admin/PublishSectionTest.php`

**Interfaces:**
- Produces: ‏`Level::hasContent(): bool` (بطاقة واحدة على الأقل للدرس، وسؤال واحد لغيره).
- Produces: ‏`POST /api/admin/sections/{id}/publish` ← ‏200 بالشكل:

```json
{ "publishedLevels": 6, "skipped": [{ "levelId": "14", "title": "أحكام الميم", "reason": "بلا أسئلة" }] }
```

- [ ] **Step 1: اختبارات فاشلة**
  - `test_publishes_section_skills_and_levels_with_content`: كل المستويات ذات المحتوى ومهاراتها والقسم = `published`.
  - `test_skips_empty_levels_and_reports_them`: السبب «بلا بطاقات» للدرس و«بلا أسئلة» لغيره، والمستوى يبقى مسودة.
  - `test_skill_without_publishable_levels_keeps_its_status`.
  - `test_section_with_no_content_is_422_and_unchanged` (Review Focus 4): الرسالة «لا يوجد في الحقيبة أي مستوى فيه محتوى. أضف بطاقة أو سؤالاً أولاً.».
  - `test_already_published_section_returns_zero`: ‏200 و`publishedLevels: 0`.
  - `test_other_tenant_section_is_404`.
- [ ] **Step 2:** `php artisan test --filter=PublishSectionTest` ← يفشل بـ 404 لغياب المسار.
- [ ] **Step 3:** التنفيذ في transaction. `publishedLevels` يعدّ ما تحوّل من مسودة فقط. `LevelRequest` يستخدم `hasContent()` بدل العدّ المكرر.
- [ ] **Step 4:** `php artisan test` ← كله ينجح.
- [ ] **Step 5:** commit: `feat(api): publish a whole section in one call`

### Task ب2: زر النشر، والفلتر، والبحث

**Files:**
- Create: `dxn-admin-web/src/lib/contentFilter.ts`
- Modify: `dxn-admin-web/src/pages/Content.tsx`
- Test: `dxn-admin-web/e2e/content.spec.ts`

**Interfaces:**
- Consumes: مسار ب1.
- Produces: ‏`type ContentFilter = "all" | "draft" | "published" | "empty"` و`filterTree(tree: Section[], filter: ContentFilter, query: string): Section[]`. يُبقي آباء كل مستوى مطابق؛ والبحث يطابق عنوان القسم أو المهارة أو المستوى، ومطابقة الأب تُبقي أبناءه.

- [ ] **Step 1: اختبارات Playwright فاشلة** بردود API وهمية كما في `tenants.spec.ts`
  - «نشر الحقيبة» يرسل POST إلى المسار الصحيح، وتظهر «نُشر 6 مستويات» واسم المستوى المتخطى.
  - فلتر «مسودة» يخفي المنشور، والبحث بجزء من عنوان مستوى يُظهره مع مساره.
  - عند تفعيل فلتر أو بحث تكون أسهم الترتيب معطّلة، لأن `POST /admin/reorder` يشترط القائمة كاملة.
- [ ] **Step 2:** `npx playwright test e2e/content.spec.ts` ← يفشل.
- [ ] **Step 3:** التنفيذ. زر القسم الأساسي «نشر الحقيبة»، و«إلغاء النشر» الحالي ثانوي. المتخطى قائمة أزرار يفتح كل منها مستواه.
- [ ] **Step 4:** الأمر نفسه ← ينجح، ثم `npm run build && npm run lint`.
- [ ] **Step 5:** commit: `feat(admin-web): publish a section, filter and search the tree`

### Task ب3: معاينة المستوى

**Files:**
- Create: `dxn-admin-web/src/components/PhoneFrame.tsx` (الإطار المستخرج من `Login.tsx:30-48`)
- Create: `dxn-admin-web/src/components/LevelPreview.tsx`
- Modify: `dxn-admin-web/src/pages/Login.tsx`، `dxn-admin-web/src/pages/Content.tsx`
- Test: `dxn-admin-web/e2e/content.spec.ts`

**Interfaces:**
- Consumes: ‏`CardRow[]` و`Question[]` من حالة `LevelPanel`. `CardRow` معرّف داخل `Content.tsx:967` وغير مُصدَّر: يُنقل إلى `lib/types.ts`.
- Produces: ‏`<LevelPreview type={LevelType} title={string} cards={CardRow[]} questions={Question[]} />`

- [ ] **Step 1: اختبار فاشل:** كتابة عنوان بطاقة **دون حفظ** ثم «معاينة» ← العنوان ظاهر داخل الإطار؛ و«التالي» ينتقل للبطاقة الثانية؛ وفي الاختبار تظهر الخيارات بلا إشارة للصحيح قبل الضغط على «تحقق».
- [ ] **Step 2:** التنفيذ: لوحة جانبية على الشاشات العريضة ونافذة كاملة على الهاتف. الصوت والفيديو بعناصر المتصفح، وPDF وWord ويوتيوب بطاقة باسم النوع. نص ثابت أسفلها: «معاينة تقريبية. الشكل النهائي في التطبيق.».
- [ ] **Step 3:** `npx playwright test` و`npm run build && npm run lint` ← ينجح، وصفحة الدخول لم تتغير بصرياً.
- [ ] **Step 4:** commit: `feat(admin-web): preview a level before saving`

**توقف للمراجعة:** المالك ينشئ حقيبة وينشرها.

---

## الدفعة ج — رسائل عربية وعقد ثابت

### Task ج1: تعريب رسائل الخادم

**Files:**
- Create: `dxn-api/lang/ar/validation.php`
- Modify: `dxn-api/config/app.php:85` (الافتراضي `ar`)، `dxn-api/.env.example`
- Modify: 22 موضع `'message' => '[A-Z]…'` و4 مواضع في `RoundsRequest` و`ReorderController`
- Test: `dxn-api/tests/Feature/ArabicMessagesTest.php`

- [ ] **Step 1: اختبارات فاشلة**
  - `test_no_english_user_messages_in_controllers_and_requests`: يمسح `app/Http` بالنمط `/'message' => '[A-Za-z]/` ويتوقع صفر نتائج.
  - `test_validation_errors_are_arabic`: طلب فارغ إلى تسجيل الدخول، وإنشاء مستخدم، وإنشاء قسم، وحفظ أسئلة ← كل رسالة تطابق `/\p{Arabic}/u` ولا تطابق `/\bfield\b/`.
  - `test_login_failure_is_arabic`: ‏401 و«بيانات الدخول غير صحيحة».
- [ ] **Step 2:** `php artisan test --filter=ArabicMessagesTest` ← يفشل.
- [ ] **Step 3:** ملف اللغة يغطي كل مفاتيح `validation.php` في Laravel، و`attributes` لكل حقل يرسله التطبيق أو اللوحة. رموز الحالة ومفاتيح `errors` لا تتغير.
- [ ] **Step 4:** التأكد من متغيرات الاستضافة: إن كان `APP_LOCALE=en` مضبوطاً في DockHosting فهو يغلب الافتراضي، ويحذفه المالك.
- [ ] **Step 5:** `php artisan test` ← كله ينجح. commit: `feat(api): Arabic messages for every user-facing error`

### Task ج2: عقد مشترك بين التطبيق والخادم

**Files:**
- Create: `contracts/sections-tree.json`، `contracts/level-complete.request.json`، `contracts/meeting-create.request.json`، `contracts/conversation-start.request.json`
- Create: `dxn-api/tests/Feature/ContractTest.php`
- Create: `DXNTrainingApp/app/src/test/java/com/dxn/training/data/ContractTest.kt`

- [ ] **Step 1:** PHPUnit: كل ملف طلب يُرسل كما هو (بعد استبدال المعرّفات) ويُقبل بـ 2xx. مفاتيح كل مستوى في رد الشجرة = مفاتيح `sections-tree.json`، بلا زيادة ولا نقص.
- [ ] **Step 2:** Kotlin: ‏`sections-tree.json` يتحول بـ Gson ثم `toDomain()` بلا استثناء؛ وGson لكل كائن طلب (`LevelCompletionRequest`، `CreateTeamMeetingRequest`، `StartConversationRequest`) ينتج مفاتيح ملفه. الملفات تُقرأ من `../../contracts` نسبةً إلى مجلد الوحدة `app`.
- [ ] **Step 3: إثبات الكشف:** تغيير `scheduledAt` إلى `scheduled_at` في كائن Kotlin ← يفشل؛ ثم إعادته.
- [ ] **Step 4:** commit: `test: shared API contract for the app and the server`

### Task ج3: توضيح كود الجهة وتقدّم المهارة (تطبيق)

**Files:**
- Modify: `RegisterScreen.kt`، `HomeScreen.kt` في `DXNTrainingApp/app/src/main/java/com/dxn/training/ui/screens/`
- Modify: `HomeViewModel.kt:123` (بجانب `completedLevelCount`)
- Test: `CompletedLevelCountTest.kt`

**Interfaces:**
- Produces: ‏`fun skillProgress(skill: Skill, progress: Map<String, UserProgress>): Pair<Int, Int>` (المكتمل، الكلي)

- [ ] **Step 1: اختبار فاشل** لـ `skillProgress`: مهارة بثلاثة مستويات واحد مكتمل ← `1 to 3`؛ مهارة فارغة ← `0 to 0`.
- [ ] **Step 2:** التنفيذ، وشريط «1 من 3» تحت اسم كل مهارة فيها مستويات.
- [ ] **Step 3:** تحت خانة الكود: «اطلب الكود من مدير جهتك، أو افتح رابط الدعوة ليُملأ تلقائياً. مثال: dxn».
- [ ] **Step 4:** `.\gradlew.bat :app:testDebugUnitTest :app:assembleDebug` ← ينجح، ثم لقطة لكل شاشة من المحاكي.
- [ ] **Step 5:** commit: `feat(android): explain the tenant code and show skill progress`

---

## الدفعة د — المراجعة الذكية

### Task د1: الجدول والخدمة

**Files:**
- Create: `dxn-api/database/migrations/2026_12_21_000000_create_review_items_table.php`
- Create: `dxn-api/app/Models/ReviewItem.php`، `dxn-api/app/Services/ReviewService.php`
- Test: `dxn-api/tests/Feature/ReviewServiceTest.php`

**Interfaces:**
- Produces: ‏`ReviewService::INTERVALS = [1, 3, 7, 14]`
- Produces: ‏`ReviewService::record(User $user, GameRound $round, bool $correct): ?ReviewItem`. يعيد `null` إن كانت الإجابة صحيحة ولا عنصر سابق.
- Produces: أعمدة `review_items`: ‏`user_id`، `round_id` (كلاهما cascade)، `error_count` (افتراضي 1)، `box` (افتراضي 0)، `next_review_at` (`null` = متقن)، فريد على (`user_id`,`round_id`)، وفهرس (`user_id`,`next_review_at`).

قاعدة الانتقال، والموعد دائماً `now()->startOfDay()->addDays($n)` حتى لا يتأخر المستحق بسبب ساعة المراجعة:

| الحالة | النتيجة |
|---|---|
| خطأ | `error_count + 1`، `box = 0`، بعد يوم |
| صواب والعنصر مستحق | `box + 1`؛ إن صار 4 ← `next_review_at = null`، وإلا بعد `INTERVALS[box]` |
| صواب قبل الموعد، أو العنصر متقن | لا تغيير |

- [ ] **Step 1: اختبارات فاشلة** بـ `Carbon::setTestNow`
  - `test_wrong_answer_creates_one_item_due_tomorrow`؛ والتكرار ← صف واحد و`error_count = 2`.
  - `test_correct_answers_on_time_go_1_3_7_14_then_mastered`.
  - `test_same_correct_answer_twice_advances_once` (Review Focus 1).
  - `test_wrong_answer_on_mastered_item_restarts_it`.
  - `test_correct_answer_without_item_records_nothing`.
- [ ] **Step 2:** `php artisan test --filter=ReviewServiceTest` ← يفشل.
- [ ] **Step 3:** التنفيذ داخل transaction مع `lockForUpdate` على الصف.
- [ ] **Step 4:** الأمر نفسه ← ينجح على SQLite ثم على MySQL.
- [ ] **Step 5:** commit: `feat(api): spaced review items`

### Task د2: تسجيل الأخطاء عند إكمال مستوى

**Files:**
- Modify: `dxn-api/app/Services/ScoringService.php`، `dxn-api/app/Http/Controllers/Mobile/CompletionController.php`، `dxn-api/app/Models/User.php`
- Modify: `dxn-api/app/Models/Setting.php` و`SettingsController.php` (المفتاحان أدناه)
- Test: `dxn-api/tests/Feature/Mobile/CompletionTest.php`

**Interfaces:**
- Consumes: ‏`ReviewService::record`.
- Produces: ‏`ScoringService::roundCorrect(string $levelType, GameRound $round, array $answer): bool`، ويستخدمه `score()` للأنواع الثلاثة.
- Produces: ‏`User::touchStreak(): void`، منقول حرفياً من `CompletionController`، ولا يحفظ.
- Produces: إعدادا الجهة `review_enabled` (bool، افتراضي `true`) و`review_session_size` (عدد 3–20، افتراضي 8).

- [ ] **Step 1: اختبارات فاشلة**
  - اختبار بسؤالين أحدهما خطأ ← عنصر واحد للسؤال الخاطئ.
  - `order_sequence` بترتيب معكوس ← عنصر؛ و`chat_battle` بأسوأ ردود ← لا عناصر.
  - سؤال بلا إجابة في الطلب ← لا عنصر، والدرجة تحسبه خطأ كما اليوم.
  - `review_enabled = false` ← لا عناصر.
  - مستوى مقفل (409) ← لا عناصر.
- [ ] **Step 2:** `php artisan test --filter=CompletionTest` ← الجديدة تفشل.
- [ ] **Step 3:** التنفيذ: التسجيل داخل transaction الإكمال بعد فحص القفل.
- [ ] **Step 4:** `php artisan test` ← كله ينجح، واختبارات الدرجات الحالية **بلا أي تعديل**.
- [ ] **Step 5:** commit: `feat(api): collect missed questions for review`

### Task د3: مسارات المراجعة

**Files:**
- Create: `dxn-api/app/Http/Controllers/Mobile/ReviewController.php`
- Modify: `dxn-api/routes/api.php` (مجموعة `tenant` + `maintenance`)، `dxn-api/app/Http/Controllers/Super/UserController.php`، `dxn-api/app/Http/Controllers/AccountController.php`
- Test: `dxn-api/tests/Feature/Mobile/ReviewTest.php`

**Interfaces:**
- Produces: ‏`GET /api/review/due`:

```json
{ "dueCount": 12, "items": [ { "roundId": "31", "levelType": "quiz", "skillTitle": "أحكام النون", "prompt": "…", "options": [ { "id": "90", "text": "…" } ] } ] }
```

- Produces: ‏`POST /api/review/answers`، ‏`throttle:60,1`. الطلب `{ "roundId": "31", "optionId": "90" }` أو `{ "roundId": "31", "orderedOptionIds": ["…"] }`. الرد:

```json
{ "correct": false, "correctOptionIds": ["91"], "feedback": "…", "nextReviewAt": "2026-12-21T00:00:00+00:00" }
```

`correctOptionIds`: الخيارات الصحيحة، أو الترتيب الصحيح كاملاً في `order_sequence`. `nextReviewAt = null` يعني متقن.

- [ ] **Step 1: اختبارات فاشلة**
  - المستحق فقط، الأقدم ثم الأكثر خطأً، بحد `review_session_size`؛ و`dueCount` هو العدد الكلي.
  - **الرد لا يحتوي `isCorrect` ولا `feedback` ولا `trustImpact`**؛ وخيارات `order_sequence` لا تأتي بالترتيب الصحيح أبداً (إن طابقه الخلط يُنقل أول عنصر إلى الآخر).
  - مستوى أو مهارة أو قسم غير منشور أو محذوف ← لا يظهر ولا يُعدّ، والإجابة عليه 404 (Review Focus 3).
  - سؤال ليس في قائمة المستخدم، أو لمستخدم آخر، أو لجهة أخرى ← 404.
  - خيار من سؤال آخر ← 422.
  - إجابة تحدّث السلسلة، ولا تغيّر `total_xp`، وتنشئ حدث `review_answered` بحمولة `roundId` و`correct`.
  - `review_enabled = false` ← ‏`dueCount: 0`، والإجابة 404.
  - نقل المستخدم إلى جهة أخرى وحذف حسابه يحذفان عناصره.
- [ ] **Step 2:** `php artisan test --filter=ReviewTest` ← يفشل.
- [ ] **Step 3:** التنفيذ. العزل عبر `round.level.skill.section`، وكلها مقيّدة بالجهة تلقائياً.
- [ ] **Step 4:** `php artisan test` ← كله ينجح، ومنه `TenantRouteGuardTest`.
- [ ] **Step 5:** إضافة `contracts/review-due.json` و`contracts/review-answer.request.json` إلى اختبار العقد في ج2.
- [ ] **Step 6:** commit: `feat(api): review endpoints`

**توقف للمراجعة** قبل واجهة التطبيق.

### Task د4: إعدادات المراجعة في اللوحة

**Files:**
- Modify: `dxn-admin-web/src/pages/Settings.tsx`، ونوع `AppSettings` في `dxn-admin-web/src/lib/types.ts`

- [ ] **Step 1:** في تبويب «قواعد التلعيب» (`gamification`): مفتاح «مراجعة الأسئلة الخاطئة» مع الشرح «يعيد على المتدرب الأسئلة التي أخطأ فيها بعد يوم، ثم 3، ثم 7، ثم 14 يوماً.»، وحقل «عدد الأسئلة في الجلسة» من 3 إلى 20، معطّل عند إيقاف المفتاح.
- [ ] **Step 2:** `npm run build && npm run lint`، ثم حفظ وإعادة تحميل في المتصفح ← القيمتان باقيتان.
- [ ] **Step 3:** commit: `feat(admin-web): review settings`

### Task د5: بيانات المراجعة في التطبيق

**Files** (تحت `DXNTrainingApp/app/src/main/java/com/dxn/training/`):
- Modify: `data/remote/ApiService.kt`
- Create: `data/repository/ReviewRepository.kt`، `ui/viewmodel/ReviewViewModel.kt`
- Test: `DXNTrainingApp/app/src/test/java/com/dxn/training/ui/viewmodel/ReviewSessionTest.kt`

**Interfaces:**
- Consumes: مسارا د3.
- Produces: ‏`ReviewRepository.loadDue(): Result<ReviewDueResponse>` و`answer(request: ReviewAnswerRequest): Result<ReviewAnswerResponse>`.
- Produces: حالة الجلسة ككائن نقي قابل للاختبار بلا coroutines، لأن المشروع لا يملك إلا JUnit:
  `data class ReviewSession(val items: List<ReviewItemResponse>, val index: Int = 0, val result: ReviewAnswerResponse? = null, val correctCount: Int = 0)` مع `val finished: Boolean` و`fun answered(r: ReviewAnswerResponse): ReviewSession` و`fun next(): ReviewSession`.
- Produces: ‏`ReviewViewModel` بـ `dueCount: StateFlow<Int>` و`session: StateFlow<ReviewSession?>` و`error: StateFlow<String?>`، والدوال `refreshDue()` و`start()` و`submit(optionId: String?, orderedOptionIds: List<String>?)` و`next()`.

- [ ] **Step 1: اختبارات فاشلة** لـ `ReviewSession`: صواب يزيد العدّاد؛ خطأ لا يزيده؛ `answered` مرة ثانية على السؤال نفسه لا تغيّر شيئاً؛ `next` بعد الأخير ← `finished`؛ قائمة فارغة ← `finished`.
- [ ] **Step 2:** التنفيذ. فشل الشبكة في `submit` يُبقي السؤال مع «تعذّر الإرسال. أعد المحاولة.»؛ والنتيجة من الخادم فقط.
- [ ] **Step 3:** `.\gradlew.bat :app:testDebugUnitTest` ← ينجح.
- [ ] **Step 4:** commit: `feat(android): review session state and API`

### Task د6: شاشة المراجعة والتذكير

**Files** (تحت المسار نفسه):
- Create: `ui/screens/ReviewScreen.kt`
- Modify: `ui/screens/HomeScreen.kt`، `ui/navigation/Screen.kt`، `ui/navigation/AppNavigation.kt`، `notify/Reminders.kt`

**Interfaces:**
- Consumes: ‏`ReviewViewModel` من د5.
- Produces: ‏`Screen.Review("review")`، و`Reminders.setDueReviews(count: Int)` يُحفظ في `SharedPreferences` الموجودة.

- [ ] **Step 1:** بطاقة في الرئيسية فوق «مسار التدريب»: «لديك {n} أسئلة للمراجعة» وزر «ابدأ المراجعة». لا تظهر عند صفر ولا دون اتصال.
- [ ] **Step 2:** الشاشة: اسم المهارة، «2 من 8»، السؤال، الخيارات أو الأسهم للترتيب، «تحقق»، ثم الصواب بلونه مع الشرح، ثم «التالي». الملخص: «أجبت صحيحاً عن 6 من 8» وزر «تم» يعود ويحدّث العدّاد.
- [ ] **Step 3:** نص التذكير اليومي عند وجود مستحق: «لديك {n} أسئلة للمراجعة» و«دقائق قليلة تثبّت ما تعلمته.»؛ وإلا النص الحالي.
- [ ] **Step 4:** `.\gradlew.bat :app:testDebugUnitTest :app:assembleDebug` ← ينجح.
- [ ] **Step 5: على المحاكي بخادم محلي:** خطأ في اختبار ← تقديم `next_review_at` في القاعدة المحلية ← ظهور البطاقة ← جلسة كاملة فيها سؤال اختيار وسؤال ترتيب ← الملخص ← اختفاء البطاقة. لقطة لكل خطوة.
- [ ] **Step 6:** commit: `feat(android): review screen, home card and reminder`

---

## الإصدار بعد كل دفعة (بموافقة المالك فقط)

1. نسخة احتياطية من قاعدة الإنتاج قبل أ وقبل د.
2. CI أخضر على الفرع، ثم الدمج والرفع.
3. إصدار تطبيق بعد ج وبعد د بـ `scripts/release-android.ps1`. تعديلات التطبيق في `cd33d39` و`0e26c90` لم تصدر بعد، وستدخل في أول إصدار.
4. التحقق من الموقع: `latest.json` وبصمة APK والمسار الجديد.

المهمة أ1 تستحق رفعاً مستقلاً عاجلاً: حذف الحساب معطّل اليوم، وهو متطلب أساسي في Google Play لاحقاً.

## ما يحتاج المالك قبل البدء بالرفع

- تأكيد أن قاعدة الإنتاج ومجلد `storage` دائمان في خطة DockHosting.
- حذف `APP_LOCALE=en` من Variables إن وُجد (ج1).
