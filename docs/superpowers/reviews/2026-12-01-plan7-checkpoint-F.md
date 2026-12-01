# Plan 7 — تقرير نقطة توقف المرحلة F

**التاريخ:** 2026-12-01  
**الفرع:** `feat/plan6-trainer-notes`  
**الحالة:** المرحلة F مكتملة؛ التوقف قبل المرحلة S بانتظار موافقة المالك الصريحة على الدمج/النشر.

## 1. Commits المرحلة F

| # | Commit | الموضوع |
|---|---|---|
| F1 | `5833f94` | `test(api): isolate app config tests from the published APK` |
| F2 | `f668959` | `refactor(api): join page reuses the published-APK lookup` |
| F3 | `f0b6a3e` | `fix(api): escape join page values once` |
| F4 | `20f90e9` | `fix(api): always send absolute lesson image URLs` |
| F5 | `9040a31` | `perf(api): compute leader team summaries with fewer queries` |

كل Commit يحوي trailer: `Co-Authored-By: Big Pickle <noreply@anthropic.com>`.

## 2. التحقق المنفَّذ فعلياً

| الفحص | النتيجة |
|---|---|
| وجود `dxn-api/public/downloads/latest.json` الحقيقي قبل الاختبارات وبعدها | **موجود** (183 بايت، لم يُحذف أو يُعدَّل) |
| `php artisan test --compact` داخل `dxn-api` | **PASS — 165 tests, 740 assertions** |
| `php artisan test --compact --filter=JoinPageTest` | **PASS — 3 tests, 11 assertions** |
| `php artisan test --compact --filter=TreeTest` | **PASS — 5 tests, 31 assertions** |
| `php artisan test --compact --filter=LeaderTeamTest` | **PASS — 6 tests, 23 assertions** |
| `vendor/bin/pint --dirty --format agent` | **PASS** |
| `php artisan route:cache` ثم `route:clear` (F2) | **PASS** |
| `npm run build` داخل `dxn-admin-web` | **PASS** (`tsc -b && vite build`)؛ تحذير حجم chunk فقط، لا خطأ |
| `$env:JAVA_HOME=...; .\gradlew.bat :app:testDebugUnitTest --console=plain` داخل `DXNTrainingApp` | **BUILD SUCCESSFUL** (UP-TO-DATE: لا تغييرات Android في F1–F5) |

## 3. Review Focus بعد المرحلة F

| البند | الحالة |
|---|---|
| 1. اختبارات API خضراء مع `latest.json` الحقيقي | **PASS** (F1) |
| 2. `/join/...` يهرب مرة واحدة و `?a=1&b=2` يعمل | **PASS** محلياً عبر `JoinPageTest::test_join_page_escapes_once` (F3) |
| 3. `media_url` نسبي → `mediaUrl` مطلق في `/api/sections/tree` | **PASS** عبر `TreeTest`؛ `url()` ينتج `https://` عند تشغيل الخادم خلف HTTPS في الإنتاج (F4) |
| 4. ترقية 1.0.0 → 1.2.x مع بقاء الدخول | **NOT RUN** — مرتبط بالنشر الحي في المرحلة S2 |
| 5. أيقونة المشغّل تظهر الشعار | **NOT RUN** — مرتبط بالنشر/الجهاز في المرحلة S2 |

## 4. ملاحظات
- لم تحدث أي تغييرات تحت `DXNTrainingApp/` في F1–F5؛ لذلك إصدار `1.2.0` (`versionCode 6`) لا يزال صالحاً ولا حاجة لإعادة بناء APK (S1).
- لم يُنفَّذ أي merge أو push إلى `main`.
- لم تُنفَّذ أي فحوص حية على الإنتاج؛ كل ما سبق محلي.
- لم تُرسل ملفات `correct.ogg` أو صور المحتوى بعد؛ مهام المالك O3/O4 ما زالت مفتوحة.

## 5. NEXT
الانتظار عند ⏸: لا تُبدأ المرحلة S إلا بعد موافقة المالك الصريحة على:
1. الدمج ff-only إلى `main`،
2. الدفع إلى `origin/main` (ينشر DockHosting تلقائياً)،
3. فحوص الترقية الحية على جهاز/محاكي.

ثم تُنفَّذ مهام H/O بحسب جاهزية المالك.
