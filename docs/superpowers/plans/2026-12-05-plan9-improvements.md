# Plan 9 — خطة تحسينية بعد فحص التطبيق (2026-12-05)

> **الغرض:** خطة تحسين مبنية على فحص فعلي للمستودع (API + لوحة الإدارة + تطبيق أندرويد + النشر)، تكمّل Plan 8 (UI/UX) ولا تكرّرها. لا تنفيذ في هذا الملف — هذه خطة مقترحة بانتظار موافقة المالك.

## 0. منهجية الفحص والأدلة

| الفحص | الأمر | النتيجة |
|---|---|---|
| اختبارات API | `php artisan test --compact` داخل `dxn-api` | **172 ناجح / 756 تأكيد** |
| بناء اللوحة | `npm run build` داخل `dxn-admin-web` | **PASS** — الحزمة `820.67 kB` (gzip `235.45 kB`) مع تحذير > 500 kB |
| فحص اللوحة | `npm run lint` | **0 أخطاء، 14 تحذيراً** (set-state-in-effect × 11، fast-refresh × 3) |
| أندرويد | `.\gradlew.bat :app:testDebugUnitTest :app:assembleDebug` | **BUILD SUCCESSFUL** — تحذيران (statusBarColor مهجور، اسم مظلّل في RegisterScreen) |
| Playwright | `npx playwright test --list` | **4 اختبارات** في ملفين — غير مشغّلة في CI |
| تحليل ساكن | قراءة موجّهة | النتائج أدناه |

**حدود الفحص:** لم يُشغَّل Docker ولا النشر الحي في هذه الجولة؛ فحوص المتصفح/المحاكي اليدوية تبقى مسؤولية المالك. كل ما لم يُنفَّذ مُعلَّم صراحةً.

---

## 1. ملخص الحالة

**قوي بالفعل:** الاحتساب على الخادم (النقاط/النجاح/XP/الشهادات)، تشفير `dxn_id` + HMAC للبحث، رؤوس أمان + CSP للوحة، حذف حساب ذاتي، حدود معدّل للدخول/الأحداث/الإكمال، 172 اختبار API، R8 + إلزام keystore للإصدار، فحص عميق للدعوة عبر رابط، صفحات قانونية، شهادات PDF، بذر محتوى idempotent، وفحص أدوار صارم.

**مخاطر أساسية اكتُشفت:** خطأ صياغة في سكربت النسخ الاحتياطي، غياب نسخ احتياطي/استعادة مؤتمتة، توكنات موبايل بلا انتهاء، لوحة تحليلات تُجمّع في الذاكرة مع استعلامات N+1، غياب تدقيق إداري، نمو غير محدود لجدول الأحداث، حزمة لوحة كبيرة بلا تقسيم، وغياب مراقبة الأعطال في التطبيق.

---

## 2. النتائج مصنّفة

### P0 — أمان/بيانات/تشغيل (تمنع الاعتماد الإنتاجي)

| # | النتيجة | الدليل | الأثر |
|---|---|---|---|
| P0-1 | `deploy/backup.sh` ينتهي بسطر ` ``` ` حرفي (بايتات `60 60 60`) → فشل صياغة عند التشغيل | `Get-Content deploy\backup.sh` + فحص البايتات | النسخ الاحتياطي المزعوم لا يعمل |
| P0-2 | لا نسخ احتياطي تلقائي/مجدول، ولا اختبار استعادة، ولا نسخة قبل `migrate --force` | `deploy/entrypoint.sh`، `routes/console.php` بلا schedule | فقدان بيانات عند ترحيل خاطئ |
| P0-3 | توكنات الموبايل بلا انتهاء (`sanctum.expiration = null`) | `dxn-api/config/sanctum.php` | توكن مسروق صالح للأبد |
| P0-4 | لا سجل تدقيق لتغييرات الأدمن (محتوى، أدوار، تعطيل، إعدادات، شهادات) | لا جدول/خدمة audit في `app/` | لا يمكن تتبّع تلاعب أو استعادة |
| P0-5 | `analytics_events` بلا سياسة احتفاظ/تقليم، والتحليلات تُحمّل كل الأحداث في الذاكرة | `DashboardController::baseEvents()` + لا أمر prune | نمو DB وذاكرة مع الوقت |
| P0-6 | `EventController` يقبل `payload` مصفوفة بلا حد للحجم/المفاتيح (حتى 100 حدث) | `app/Http/Controllers/Mobile/EventController.php` | إساءة استخدام/تضخيم تخزين |
| P0-7 | كلمة مرور المدير الأولية تُعاد كتابتها كل إقلاع ما دام `ADMIN_PASSWORD` موجوداً، ونموذجها الافتراضي في `.env.example`/`deploy/.env.production.example` | `deploy/entrypoint.sh`, `AdminSeeder` | خطر بقاء كلمة مرور معروفة |

### P1 — أداء وموثوقية

| # | النتيجة | الدليل |
|---|---|---|
| P1-1 | `DashboardController::overview()`: تحميل كل المتدربين + `completionPercent` لكل متدرب (استعلامان)، واستعلامان لكل يوم × 30، واستعلامات لكل مهارة/قسم | `DashboardController.php:28-135` |
| P1-2 | `analyticsData()` و`retention()` يحمّلان كل أحداث النافذة إلى الذاكرة ويجمّعان في PHP | `DashboardController.php:286-420` |
| P1-3 | `Setting::get()` يستعلم DB عند كل نداء؛ `BlockWhenMaintenance` يستدعيها لكل طلب؛ `SettingsController::index` = 21 استعلاماً | `app/Models/Setting.php`, `BlockWhenMaintenance.php`, `SettingsController.php` |
| P1-4 | حزمة اللوحة 820 kB بلا تقسيم مسارات (كل الصفحات + Recharts في حزمة واحدة) | `vite build` + `src/App.tsx` (استيراد ثابت) |
| P1-5 | لا Error Boundary في SPA — أي خطأ عرض يبيّض الصفحة | `src/App.tsx` |
| P1-6 | لا تقارير أعطال/تحليلات للإنتاج في أندرويد | لا Crashlytics/Sentry في `build.gradle.kts` |
| P1-7 | البديل عند انقطاع الشبكة هو `MockData` ثابت (محتوى تجريبي) لا آخر استجابة ناجحة | `ContentRepository.kt:51`, `MockData.kt` |
| P1-8 | `ApiClient` يقرأ التوكن بـ `runBlocking` من DataStore في كل طلب | `ApiClient.kt:46` |
| P1-9 | CI: أندرويد يبني فقط (`assembleDebug`) بلا اختبارات وحدة؛ اللوحة تبني وتlint فقط بلا Playwright؛ لا Pint/تغطية | `.github/workflows/ci.yml` |

### P2 — جودة/منتج/صيانة

| # | النتيجة | الدليل |
|---|---|---|
| P2-1 | إعدادات `notify_streak/notify_reengage/notify_leagues/notify_leaders` موجودة لكن لا بنية إشعارات (FCM) — مفاتيح ميتة | `Setting::DEFAULTS` + لا استخدام |
| P2-2 | `Setting::DEFAULTS['app_version'] = '1.0.0'` بينما الإصدار الحالي 1.2.2 (يُستخدم فقط عند غياب `latest.json`) | `app/Models/Setting.php` |
| P2-3 | Compose BOM `2024.05.00` وAGP 8.7/Kotlin قديمة نسبياً؛ `statusBarColor` مهجور؛ `targetSdk 36` مع AGP غير مختبر عليه | `app/build.gradle.kts` + تحذيرات البناء |
| P2-4 | 14 تحذير lint في اللوحة (set-state-in-effect، fast-refresh) | `npm run lint` |
| P2-5 | `RegisterScreen.kt:137` اسم مظلّل (تحذير Kotlin) | بناء أندرويد |
| P2-6 | لا فهارس مركّبة للتحليلات `(user_id, created_at)` و`(event_name, created_at)` | migration `analytics_events` |
| P2-7 | لا توثيق OpenAPI/عقد API ولا إصدار مسار (`/api/v1`) | `routes/api.php` |
| P2-8 | لا تدقيق وصول (a11y) منهجي (TalkBack، تنقّل لوحة المفاتيح، مصيدة تركيز للدرج) | خطة Plan 8 جزئية |
| P2-9 | الوسائط: حد 5MB بلا حد أبعاد/توليد مصغّرات، وتخزين محلي يتطلب وحدة دائمة | `MediaController.php`, `deploy/README.md` |
| P2-10 | لا حد معدّل لكل حساب على الدخول (فقط 5/دقيقة لكل IP)، ولا 2FA للأدمن | `routes/api.php` |
| P2-11 | بقايا مستودع: `deepseek_markdown_*.md`، ملفات SRS متعددة، صور PNG في الجذر، `QA_DELIVERABLES/` غير موثّقة | جذر المستودع |
| P2-12 | `backup.sh` غير مُختبَر (shellcheck) ولا يوجد `restore.sh` | `deploy/` |

---

## 3. خطة التنفيذ المقترحة

> كل مهمة = commit واحد. الترتيب مقصود: إيقاف النزيف أولاً، ثم الأمان، ثم الأداء، ثم المتانة، ثم الجودة. كل مرحلة تنتهي باختبارات خضراء وتقرير تحقق.

### المرحلة 0 — إصلاحات فورية (S، يوم واحد)
1. **إصلاح `deploy/backup.sh`**: احذف سطر ` ``` `، أضف `set -euo pipefail` (موجود)، تحقق بـ `shellcheck`، وأضف `deploy/restore.sh` + فقرة استخدام.
2. **إضافة Schedule للنسخ/التقليم**: `routes/console.php` → `Schedule::command('analytics:prune')->daily()` و`Schedule::command('backup:db')` إن توفر mysqldump في الصورة (وإلا توثيق cron المضيف).
3. **`analytics:prune` Artisan command**: حذف أحداث أقدم من N يوماً (إعداد `analytics_retention_days`، افتراضي 180) + اختبار feature.
4. **تقييد `EventController`**: `payload` بحد مفاتيح/حجم (مثلاً `max:20` مفاتيح، قيم عددية/نصية ≤ 500 حرف) + رفض المفاتيح غير المعروفة، مع اختبارات 422.
5. **CI سريع**: أضف `./gradlew :app:testDebugUnitTest` لأندرويد، و`npx playwright test` للوحة (مع تثبيت Chromium)، و`vendor/bin/pint --test` للـ API.

**معيار القبول:** `shellcheck deploy/*.sh` نظيف؛ `php artisan test` أخضر؛ CI أخضر.

### المرحلة 1 — أمان وتشغيل (M، 2–3 أيام)
1. **دورة حياة التوكن**: قرار مدة (30/60/90 يوماً) لتوكنات الموبايل؛ عند الانتهاء يعيد التطبيق تسجيل الدخول. أضف `expires_at` واختباراً. أبقِ إلغاء التوكنات عند تغيير كلمة المرور (موجود).
2. **تقوية bootstrap الأدمن**: لا تُعد كتابة كلمة المرور إن كانت قد تغيّرت يدوياً (بصمة/`password_changed_at`)، أو اجعل `ADMIN_PASSWORD` يُستخدم مرة واحدة فقط؛ سجّل `[bootstrap]` بلا كلمة المرور. (جزء منه منفّذ في `1f7844b` — أكمله.)
3. **سجل تدقيق إداري**: جدول `audit_logs` (actor, action, target_type/id, before/after مختصر, ip, created_at) + خدمة `AuditLogger` تُستدعى في CRUD المحتوى/المستخدمين/الإعدادات + صفحة عرض بسيطة للأدمن أو API للتصدير.
4. **حماية آخر أدمن**: منع تعطيل/تخفيض آخر حساب `admin` نشط (اختبار).
5. **حد معدّل لكل حساب**: عدّاد محاولات فاشلة لكل بريد/هاتف (Cache) مع تأخير تصاعدي، فوق حد IP الحالي.
6. **تشديد CSP**: أضف `object-src 'none'; frame-src 'none'; upgrade-insecure-requests` (مع التحقق من عدم كسر Recharts).
7. **نسخ احتياطي/استعادة**: جدولة على المضيف + اختبار استعادة على `dxn_restore_test` + توثيق RPO/RTO.

**معيار القبول:** اختبارات جديدة للتوكن/آخر أدمن/التدقيق؛ سكربت استعادة مجرّب (يدوياً على قاعدة اختبار)؛ تقرير.

### المرحلة 2 — أداء (M، 2–3 أيام)
1. **تجميع لوحة التحكم في SQL**: استبدل حلقات `overview()` باستعلامات مجمّعة (`groupBy`)، وأزل `completionPercent` لكل متدرب (استخدم `UserLevelProgress` مجمّعاً / نسبة عامة). اختبر التكافؤ مع `DashboardTest`.
2. **كاش قصير**: `Cache::remember("dashboard:overview:{from}:{to}", 120s, ...)` و`analytics` (60s) مع مسح عند تعديل المحتوى/الإعدادات.
3. **كاش الإعدادات**: `SettingsRepository` يقرأ مرة ويخزّن في Cache، ويُبطل في `SettingsController::update`؛ استخدمه في `BlockWhenMaintenance` و`AppConfigController` و`AuthController`.
4. **تقسيم حزمة اللوحة**: `React.lazy` لكل صفحة + `Suspense` + `manualChunks` لـ React/Recharts. الهدف: الحزمة الأولية < 300 kB.
5. **فهارس**: `(user_id, created_at)` و`(event_name, created_at)` على `analytics_events` عبر migration.
6. **تجميع استعلامات القائد** (اختياري): إن كبر الفريق، استبدل 2–3 استعلامات لكل عضو باستعلام مجمّع.

**معيار القبول:** زمن `/api/admin/dashboard/overview` ينخفض قياساً (سجّل قبل/بعد بعدد الاستعلامات عبر `DB::listen` في اختبار)؛ `npm run build` بلا تحذير 500kB؛ الاختبارات خضراء.

### المرحلة 3 — متانة التطبيق (M، 2–3 أيام)
1. **تقارير الأعطال**: اختر Sentry أو Crashlytics (قرار مالك)، أضف DSN عبر `local.properties`/env، ولا تضع مفتاحاً في git.
2. **بديل أوفلاين حقيقي**: خزّن آخر شجرة محتوى/تقدّم ناجحة (Room أو JSON في DataStore) واعرضها مع لافتة «آخر تحديث»؛ أبقِ `MockData` للتطوير فقط أو أزلها من الإصدار.
3. **كاش التوكن في الذاكرة**: استبدل `runBlocking` بعيّنة محفوظة تُحدَّث من التدفق.
4. **ترقية Compose/AGP** (H3): BOM حديث + Kotlin/AGP متوافقان مع `compileSdk 36`؛ أعد `LifecycleResumeEffect` واستبدل `statusBarColor` المهجور.
5. **مفاتيح الإشعارات الميتة**: إمّا إزالتها من الإعدادات ولوحة التحكم، أو تنفيذ FCM (قرار مالك).
6. **توحيد `app_version`** مع `latest.json`/الإصدار الفعلي.
7. **تصحيح التحذير** في `RegisterScreen.kt:137`.

**معيار القبول:** `assembleDebug` بلا تحذيرات جديدة؛ اختبار يدوي للوضع غير المتصل؛ قرار الإشعارات موثّق.

### المرحلة 4 — جودة/تجربة/توثيق (M، 2–3 أيام)
1. **Error Boundary** في اللوحة + شاشة خطأ عربية + إعادة محاولة.
2. **تنظيف تحذيرات lint** (set-state-in-effect → derive/refresh من الحدث؛ fast-refresh → افصل الثوابت).
3. **a11y**: TalkBack على الشاشات الرئيسية، مصيدة تركيز + `aria-*` للدرج، تباين ≥ 4.5:1، أهداف لمس ≥ 48dp/40px.
4. **Playwright في CI** + اختبارات إضافية: محتوى، مستخدمون، إعدادات (mock API).
5. **عقد API**: OpenAPI (Scramble أو ملف يدوي) + اصطلاح أخطاء موحّد `{message, errors}` موثّق + إصدار `/api/v1` (اختياري، بتوافق خلفي).
6. **تنظيف المستودع**: انقل ملفات SRS/الصور إلى `docs/archive/` أو `.gitignore`، وثّق `QA_DELIVERABLES/`.
7. **تشغيل اختبارات أندرويد الآلية في CI** (emulator action) للاختبارات الأربعة الموجودة.

**معيار القبول:** CI يشغّل API + Web E2E + Android unit؛ تقرير a11y؛ دليل OpenAPI.

---

## 4. ما لا نوصي بفعله الآن (خارج النطاق)
- إعادة كتابة الواجهة أو تغيير الهوية (Plan 4/8 مكتملة).
- إضافة مكتبات جديدة بلا حاجة (الالتزام بالحالي).
- ميزات «تذكير جماعي» أو إشعارات قبل قرار المالك.
- تغيير توقيع APK أو بنية قاعدة البيانات الكبيرة بلا نسخة احتياطية.

---

## 5. قرارات مطلوبة من المالك
1. **الإشعارات:** تنفيذ FCM أم إزالة المفاتيح الميتة؟
2. **تقارير الأعطال:** Sentry أم Crashlytics أم تأجيل؟
3. **انتهاء توكن الموبايل:** 30 / 60 / 90 يوماً؟
4. **2FA للأدمن:** مطلوب الآن أم لاحقاً؟
5. **الأوفلاين:** كاش آخر استجابة (موصى به) أم الاكتفاء بحالة «غير متصل» بلا محتوى؟
6. **الأولوية:** الأداء أم جاهزية Play (Internal testing) أولاً؟

---

## 6. أولويات مقترحة (إن أردت التنفيذ فوراً)
1. المرحلة 0 كاملة (إصلاح النسخ + التقليم + تقييد الأحداث + CI).
2. P0-3 (انتهاء التوكن) + P0-4 (سجل التدقيق) + P0-7 (bootstrap).
3. المرحلة 2 (أداء اللوحة + تقسيم الحزمة + كاش الإعدادات).
4. المرحلة 3 (أعطال + أوفلاين + ترقية Compose).
5. المرحلة 4 (Error Boundary + lint + a11y + CI E2E).

---

## 7. تحقق موحّد بعد كل مرحلة
```powershell
cd dxn-api; php artisan test --compact; vendor/bin/pint --test
cd ..\dxn-admin-web; npm run build; npm run lint; npx playwright test --list
cd ..\DXNTrainingApp; $env:JAVA_HOME='<jdk17>'; .\gradlew.bat :app:testDebugUnitTest :app:assembleDebug
```
> أي فحص يدوي (متصفح/محاكي/جهاز حقيقي) يُسجَّل **NOT RUN** إن لم يُنفَّذ فعلاً.
