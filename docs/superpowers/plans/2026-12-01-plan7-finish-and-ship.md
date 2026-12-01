# Plan 7 — إنهاء Plan 6 ونشره للمستخدمين

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. خطوات `- [ ]`. **commit واحد لكل مهمة** على الفرع `feat/plan6-trainer-notes` في `D:\webserver\appp-plan6`. لا merge ولا push إلى `main` إلا في المهمة S بعد موافقة المالك. توقّف عند ⏸.

**Goal:** إصلاح ملاحظات المراجعة، ثم دمج Plan 6 ونشره (الخادم + إصدار 1.2.x)، والتحقق من آلية التحديث الفعلية على جهاز، وتجهيز ما يحتاجه المالك (المحتوى، الصوت، دخول المدير، تنظيف المستودع).

**Spec / Review:** `docs/superpowers/reviews/2026-12-01-plan6-review.md` (رموز I-/M- تشير إليها) + `docs/superpowers/plans/2026-11-28-plan6-trainer-notes.md`.

## 0. قبل البدء
- اعمل في `D:\webserver\appp-plan6` على `feat/plan6-trainer-notes` (مرفوع إلى `origin`، متطابق).
- أوامر البناء والقواعد كما في Plan 6 §0 (JDK، gradle، `php artisan test`، npm).
- كل فحص لم يُشغَّل فعلاً → **NOT RUN** مع السبب.

## Review Focus
1. `php artisan test` أخضر **مع وجود** `public/downloads/latest.json` الحقيقي (لا حذف مؤقت). *(F1)*
2. صفحة `/join/...` تعرض `&` و`"` في اسم الفريق كما هي، ورابط تحميل فيه `?a=1&b=2` يعمل. *(F3)*
3. بطاقة درس `media_url` نسبي (`/content-images/x.png`) → `mediaUrl` في `/api/sections/tree` يبدأ بـ `https://`. *(F4)*
4. جهاز عليه 1.0.0 المنشور حالياً → بعد النشر تظهر «يتوفر تحديث جديد» → يُثبَّت 1.2.x فوقه → يبقى الدخول. *(S2)*
5. أيقونة التطبيق تظهر الشعار في المشغّل. *(S2)*

---

## المرحلة F — إصلاحات المراجعة (قبل الدمج)

### F1: عزل اختبار الإعدادات عن مجلد التنزيلات (I-1)
**Files:** `dxn-api/tests/Feature/AppConfigTest.php`.
- [ ] في `test_download_link_defaults_to_null` (وأي اختبار في الملف يفترض عدم وجود APK): قبل الطلب `$this->app->usePublicPath($tmp)` حيث `$tmp` مجلد مؤقت فارغ يُحذف في النهاية (نفس نمط `tests/Feature/AppLatestApkTest.php::setUp/tearDown`).
- [ ] تحقق: `php artisan test` → **161/161** و`dxn-api/public/downloads/latest.json` موجود ولم يُلمس.
- [ ] Commit `test(api): isolate app config tests from the published APK`

### F2: مصدر واحد لقراءة الـ APK المنشور + متحكّم للدعوة (I-2)
**Files:** `dxn-api/app/Http/Controllers/AppConfigController.php`، Create `dxn-api/app/Http/Controllers/JoinController.php`، `dxn-api/routes/web.php`، `dxn-api/tests/Feature/JoinPageTest.php`.
- [ ] `AppConfigController::latestApk()` → `public static function latestApk(): ?array` (نفس المنطق، بلا تغيير).
- [ ] `JoinController::show(string $dxnId)`: نفس سلوك الـ closure الحالي، يستخدم `AppConfigController::latestApk()` لرابط التحميل عند غياب `app_download_url`. احذف الـ closure من `web.php` واستبدله بـ `Route::get('/join/{dxnId}', [JoinController::class, 'show'])`.
- [ ] تحقق: `JoinPageTest` يمر؛ `php artisan route:cache` محلياً بلا أخطاء ثم `route:clear`.
- [ ] Commit `refactor(api): join page reuses the published-APK lookup`

### F3: إزالة التهريب المزدوج في صفحة الدعوة (I-3)
**Files:** `dxn-api/resources/views/join.blade.php`، `dxn-api/tests/Feature/JoinPageTest.php`.
- [ ] استبدل كل `{{ e($x) }}` بـ `{{ $x }}` (الأسطر 6، 22، 24، 31، 35).
- [ ] اختبار جديد `test_join_page_escapes_once`: اضبط `team_name = 'A & B "C"'` و`app_download_url = 'https://example.org/app?a=1&b=2'` → الاستجابة تحتوي `A &amp; B &quot;C&quot;` (مرة واحدة) و`href="https://example.org/app?a=1&amp;b=2"`، ولا تحتوي `&amp;amp;`.
- [ ] Commit `fix(api): escape join page values once`

### F4: روابط صور مطلقة من الـ API (I-4، قرار المالك 7)
**Files:** `dxn-api/app/Http/Controllers/Mobile/TreeController.php` (`'mediaUrl' => $c->media_url`)، و`dxn-api/app/Http/Resources/Admin/LevelDetailResource.php` إن كانت اللوحة تعرض المعاينة من نفس القيمة (verify)، اختبار في `dxn-api/tests/Feature/Mobile/TreeTest.php`.
- [ ] دالة صغيرة واحدة (مثلاً في `MediaService`): `public static function absoluteUrl(?string $value): ?string` — `null`/فارغ → `null`؛ يبدأ بـ `http://` أو `https://` → كما هو؛ غير ذلك → `url('/'.ltrim($value, '/'))`.
- [ ] `TreeController` يستخدمها لـ `mediaUrl`.
- [ ] Tests: `test_tree_media_url_relative_becomes_absolute` (`/content-images/x.png` → يبدأ بـ `http` وينتهي بالمسار)، `test_tree_media_url_absolute_unchanged`، `test_tree_media_url_null_stays_null`.
- [ ] Commit `fix(api): always send absolute lesson image URLs`

### F5 (اختياري، Minor M-1): تقليل استعلامات لوحة القائد
- [ ] فقط إن كان سهلاً: احسب الأقسام والمستويات المنشورة مرة واحدة خارج الحلقة في `LeaderTeamController` ومرّرها لـ `memberSummary`. اختبارات `LeaderTeamTest` تبقى خضراء.
- [ ] Commit `perf(api): compute leader team summaries with fewer queries`

### ⏸ نقطة توقف F
تقرير `docs/superpowers/reviews/2026-12-01-plan7-checkpoint-F.md`: commits، نتيجة `php artisan test` (161+ مع وجود `latest.json`)، `gradlew :app:testDebugUnitTest`، `npm run build`.

---

## المرحلة S — الدمج والنشر (بموافقة المالك فقط)

### S1: هل يلزم إصدار APK جديد؟
- [ ] المراحل F لا تمس Android ⇒ **1.2.0 الحالي صالح**، لا حاجة لإعادة البناء. إن تغيّر أي ملف تحت `DXNTrainingApp/` بعد `929c2c4`: ارفع `versionCode` إلى 7 و`versionName` إلى `1.2.1` وشغّل `scripts/release-android.ps1` (المفتاح في `D:\webserver\appp\DXNTrainingApp\`، انسخه مؤقتاً ثم احذفه).

### S2: الدمج والنشر والتحقق الحي **[بعد موافقة المالك الصريحة]**
- [ ] `git checkout main && git merge --ff-only feat/plan6-trainer-notes` (الفرع مبني على رأس `main` الحالي `aacbb35`؛ إن رُفض الـ ff أبلغ المالك ولا تفرضه).
- [ ] `git push origin main` → DockHosting ينشر تلقائياً. انتظر **Ready**.
- [ ] فحوص حية (كلها مع `Accept: application/json` للـ API):
  - `GET /up` → 200؛ `GET /` → 302 إلى `/admin/login`.
  - `GET /api/app/config` → `appVersionCode: 6`، `appVersion: "1.2.0"`، رابط `…/hikaya-tamayoz-1.2.0.apk`.
  - تنزيل الـ APK كاملاً ومطابقة SHA-256 مع `latest.json`.
  - `GET /join/TEST123` → 200 والرقم ظاهر؛ `GET /join/bad!!` → 404.
- [ ] **ترقية فعلية (Review Focus 4، 5):** على محاكي أو جهاز: ثبّت `hikaya-tamayoz-1.0.0.apk` (من تاريخ git: `git show aacbb35:dxn-api/public/downloads/hikaya-tamayoz-1.0.0.apk > 1.0.0.apk`)، سجّل الدخول بحساب متدرب تجريبي، افتح التطبيق → رسالة التحديث → «تحديث الآن» → ثبّت → تحقق من بقاء الدخول وأن «ملفي» يفتح وأن الأيقونة تظهر الشعار. لقطات شاشة.
- [ ] أعد اختبار بنود notes.pdf الثمانية على الإصدار المنشور وسجّل «مُصلح / لا يزال» في `docs/superpowers/plans/2026-11-24-pilot-checklist.md`.
- [ ] Commit (docs) `docs: plan6 live verification`

### ⏸ نقطة توقف S

---

## المرحلة O — مهام المالك (لا ينفّذها الوكيل)
| # | المهمة | ملاحظة |
|---|---|---|
| O1 | **دخول المدير على الإنتاج** | إن ما زالت «Invalid credentials»: نفّذ SQL إعادة الضبط المرسَل سابقاً، أو تأكد أن `ADMIN_EMAIL`/`ADMIN_PASSWORD` بلا مسافات أو علامات اقتباس ثم Redeploy. بعد الدخول: غيّر كلمة المرور، **احذف `ADMIN_PASSWORD`** من Variables، عطّل أي حساب بريده يحتوي `<`. |
| O2 | فحص Health check | في Settings → Health check: `/up`. |
| O3 | المحتوى (S2/C2) | الصور والنصوص حسب `docs/superpowers/plans/2026-11-28-plan6-content-needs.md`؛ تُوضع في `dxn-api/public/content-images/` (بعد F4) أو تُرفع من اللوحة. |
| O4 | الصوت | ملف `correct.ogg` قصير ومرخّص → `DXNTrainingApp/app/src/main/res/raw/correct.ogg` ثم إصدار 1.2.1. |
| O5 | نسخة احتياطية للمفتاح | `dxn-release.jks` + كلمة المرور خارج الجهاز. |
| O6 | جهاز حقيقي | تثبيت 1.2.0 على جوال فعلي وتجربة: الشهادة PDF (حفظ ومشاركة واتساب)، القصاصات والاهتزاز، رابط الدعوة من واتساب. |

---

## المرحلة H — تنظيف وتقوية (بعد النشر)

### H1: تقوية إنشاء المدير عند الإقلاع
**Files:** `dxn-api/database/seeders/AdminSeeder.php`، `deploy/entrypoint.sh`، اختبار `dxn-api/tests/Feature/AdminSeederTest.php`.
- [ ] `trim` للبريد وكلمة المرور، وإزالة علامات اقتباس محيطة؛ رفض قيم تحتوي `<` أو بريد غير صالح أو كلمة مرور < 8 → رسالة تحذير في السجل **دون** إيقاف الإقلاع.
- [ ] الإنشاء فقط إن لم يوجد الحساب؛ إعادة ضبط كلمة المرور فقط إن `ADMIN_RESET_PASSWORD=true` (يمنع إعادة الكتابة الصامتة عند كل نشر).
- [ ] سطر في السجل: `[bootstrap] admin <masked-email>: created|unchanged|password reset` (بلا كلمة المرور).
- [ ] Tests للحالات: إنشاء، موجود دون reset، reset، قيمة placeholder مرفوضة.
- [ ] Commit `fix(api): safer admin bootstrap on container start`

### H2: Dockerfile واحد
- [ ] احذف `deploy/Dockerfile` وأبقِ `Dockerfile` في الجذر؛ حدّث `deploy/README.md` و`.github/workflows/ci.yml` (verify المسار المستخدم) ليشيرا للجذر.
- [ ] Commit `build: single root Dockerfile`

### H3: ترقية Compose BOM (M-3)
- [ ] BOM ≥ `2024.09.00` + توافق Kotlin compiler extension (verify)، إعادة `LifecycleResumeEffect` في «ملفي» وحذف الـ `shortcut`. اختبارات + فحص «ملفي» 5 مرات على المحاكي. إصدار 1.2.x جديد.
- [ ] Commit `build(android): compose 1.7 and restore LifecycleResumeEffect`

### H4: تنظيف المستودع المحلي **[قرار المالك]**
- [ ] الفرع `chore/docs-and-ci-fixes` في `D:\webserver\appp`: متأخر عن `main` وفيه 4 commits محلية — `15dd1f1` (صفحة دخول «Society Mgmt» خاطئة → **تُهمل**)، و`6e5cf15`، `8df55d5`، `b221eeb` (توثيق → تُنقل بـ cherry-pick إن أرادها المالك) — وتعديلات غير محفوظة قديمة (`LoginPage.jsx`، `vitest`، `playwright` …). اعرض القائمة على المالك، ولا تحذف شيئاً دون موافقته.

## ترتيب التنفيذ
F1 → F2 → F3 → F4 → (F5) → ⏸ → S1 → S2 → ⏸ → H1 → H2 → H3 → H4
(مهام O بالتوازي حسب جاهزية المالك.)
