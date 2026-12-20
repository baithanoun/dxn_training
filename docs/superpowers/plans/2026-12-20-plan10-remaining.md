# الخطة 10 — مراجعة التنفيذ وخطة إكمال المتبقي

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans (recommended) or superpowers:subagent-driven-development to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** رفع الدفعة أ المكتملة، ثم إكمال الدفعات ب وج ود على أساس سليم.

**Architecture:** العمل على الفرع `feat/plan10-rest` المتفرع من `f76f1d1` (آخر نقطة سليمة). لا يُبنى على `87dad92` و`fb8f892` ولا على التعديلات غير المحفوظة، ولا يُحذف أي منها.

**Tech Stack:** Laravel 13 / PHP 8.3 / MySQL 8.4 · React 19 / Vite / Playwright · Kotlin / Compose

**Spec:** `2026-12-20-plan10-execution.md` (تسمى هنا «الأصل»). كل مهمة أدناه تنفَّذ بخطوات مهمتها في الأصل **مع التصحيحات المذكورة هنا**، وعند التعارض تغلب هذه الوثيقة.

## Global Constraints

قيود الأصل وقراراته سارية كلها. ويضاف:

- **كاتب واحد لكل مجلد.** لا تعمل أداتان على `D:\webserver\appp` معاً. هذا العمل في `D:\webserver\appp-pw`.
- **بوابة كل commit:** في الـ API ‏`vendor/bin/pint --test` و`php artisan test`؛ وفي اللوحة `npm run build` و`npm run lint` و`npx playwright test`؛ وفي التطبيق `:app:testDebugUnitTest :app:assembleDebug`. لا commit إن فشل أحدها.
- لا `markTestSkipped`، ولا تغيير توقع في اختبار ليوافق الكود، ولا ملفات تجريب داخل المستودع.

---

## 1. نتيجة المراجعة (2026-12-20)

### الدفعة أ: مكتملة ومتحقق منها عند `f76f1d1`

| الفحص | النتيجة |
|---|---|
| `pint --test` | ناجح |
| PHPUnit على SQLite | 318 / 318 |
| PHPUnit على MySQL 8.4 | 318 / 318 |
| بناء اللوحة وlint | ناجح (تحذيرات فقط) |
| Playwright | 9 / 9 |
| Android: اختبارات وبناء | ناجح |
| تشغيل CI نفسه على GitHub | **NOT RUN** — الفرع لم يُرفع |
| أ5 خطوة 7، الفحص في المتصفح | مؤشَّر منجزاً، ولم يُعَد هنا |

وفيها إصلاح إضافي كشفه MySQL: آخر رسالة في المحادثة عند تساوي الوقت (`388a158`).

### الدفعة ب: عليها commits لكنها غير صالحة

| المهمة | الحالة | الدليل |
|---|---|---|
| ب1 `87dad92` | **معطوبة** | المستوى يصبح `published`، والمهارة والقسم يبقيان `draft`، فلا يرى المتدرب شيئاً. بلا transaction. القسم الفارغ يعيد 200 بدل 422، والاختبار كُتب ليوافق ذلك |
| ب1، تراجع جديد | **خطأ** | إنشاء مستوى فارغ بحالة `published` صار مقبولاً (201). قبلها كان 422 |
| ب1، اختبار العزل | **صوري** | `test_other_tenant_section_is_404` يطلب معرّفاً غير موجود، ولا ينشئ جهة ثانية |
| ب2 | **ناقصة** | لا زر نشر. `contentFilter.ts` غير محفوظ في git وبلا استيراد أنواعه. أزرار بالإنجليزية |
| ب3 `fb8f892` | **لا تُبنى** | 48 خطأ TypeScript: أيقونات غير موجودة ومتغيرات خارج نطاقها. المعاينة تُظهر الإجابة الصحيحة وتقرأ المحفوظ لا المكتوب. وصفحة الدخول فقدت صورة الهاتف وظهر فيها «لوحةministration» |

**رفع `feat/plan10-improvements` كما هو يفشل بناء صورة Docker.**

### الدفعتان ج ود: محاولات غير محفوظة

| المهمة | الحالة | أبرز المشكلات |
|---|---|---|
| ج1 | جزئية | رسائل الـ controllers معربة في الغالب. ملف اللغة ينقصه 54 مفتاحاً منها `unique` و`exists` و`confirmed` و`attributes`، وفيه مفاتيح مكررة ومتغيرات خاطئة (`:value` بدل `:max`) ونص صيني. اختبار التحقق متخطى |
| ج2 | غير صالحة | ملفات العقد مخترعة ولا تطابق طلبات التطبيق (`isCorrect`، `timeSpent`، `participants`). الاختبار يفشل ويستدعي مسارات غير موجودة. لا اختبار Kotlin |
| ج3 | لم تبدأ | أضيف بدلها مسار خادم غير مطلوب يشير إلى دالة غير موجودة |
| د1 | جزئية | migration والنموذج صالحان. `ReviewService` فيه خطأ صياغة، ولا يفحص الموعد، وبلا قفل |
| د2 | غير صالحة | التسجيل في ثلاثة أماكن، فيُحسب الخطأ مرتين. يشمل `chat_battle`، ويتجاهل أخطاء الناجحين. إكمال مستوى بخطأ يعيد 500 |
| د3 | غير صالحة | `GET /review/due` **يرسل الإجابات الصحيحة قبل الحل**. المسار خارج `tenant`. لا نص سؤال ولا خيارات |
| د4 | غير صالحة | يكرر بطاقة «قواعد التلعيب»، والملف لا يُبنى |
| د5، د6 | لم تبدأ | — |

## 2. ما يُعاد استخدامه

| من المحاولة | القرار |
|---|---|
| migration وموديل `review_items` | يؤخذان، وتاريخ الـ migration يُصحَّح إلى `2026_12_20` |
| `Level::hasContent()` | يؤخذ |
| قواعد الإعدادين في `SettingsController` و`Setting::DEFAULTS` | تؤخذ بلا التكرار |
| ترجمات الـ controllers | تُراجع جملةً جملة |
| `PublishSectionTest` (دوال الإعداد فقط) | تؤخذ، وتُكتب التوقعات من الأصل |
| الباقي | يُكتب من جديد |

## Review Focus

بنود الأصل الخمسة سارية في مهامها. وهذه تضاف لأن المحاولة الأولى وقعت فيها:

1. **مستوى منشور تحت مهارة أو قسم مسودة:** النشر ينشر الثلاثة ← ر2.
2. **إنشاء مستوى فارغ بحالة منشور:** 422 ← ر2.
3. **متدرب نجح وأخطأ في سؤال واحد:** السؤال يدخل المراجعة ← ر9.
4. **خطأ واحد يُحسب مرة واحدة:** `error_count = 1` بعد إكمال واحد ← ر9.
5. **تسرّب الإجابة قبل الحل:** فحص تكراري لكل مفاتيح رد `due` ← ر10.

---

## 3. المهام

### Task ر0: فصل المحاولة السابقة (قرار المالك)

- [ ] **Step 1:** المالك يوقف أي أداة أخرى تعمل على `D:\webserver\appp` (كان `opencode-cli` يعمل وقت المراجعة، وتغيرت ملفات أثناءها).
- [ ] **Step 2:** بموافقته: حفظ التعديلات غير المحفوظة في فرع `wip/plan10-attempt`، بعد استبعاد الملفات المؤقتة (`check_*`، `find_english*`، `debug*`، `fix_usercontroller.py`، `*.txt`، `dxn-api/dxn_training`، `test_class.php`). لا حذف قبل موافقته.

### Task ر1: رفع الدفعة أ

حذف الحساب معطّل في الإنتاج اليوم، وإصلاحه جاهز في `0365ef6`.

- [ ] **Step 1:** بموافقة المالك: رفع `f76f1d1` إلى فرع `feat/plan10-batch-a`.
- [ ] **Step 2:** انتظار نجاح وظائف CI الخمس. `api-mysql` تعمل هناك أول مرة.
- [ ] **Step 3:** بموافقة ثانية: الدمج في `main` ورفعه، ثم التحقق من أن الموقع يعمل.

### Task ر2: نشر الحقيبة (API) — الأصل ب1

**Files:** كما في الأصل: `PublishSectionController.php` جديد، و`Level.php`، و`LevelRequest.php`، و`routes/api.php`، و`PublishSectionTest.php`.

**Interfaces:** Produces: ‏`Level::hasContent(): bool`، و`POST /api/admin/sections/{id}/publish` بالشكل المحدد في الأصل.

- [ ] **Step 1:** اختبارات الأصل الستة، مع هذه التوقعات:
  - بعد النشر: حالة المستوى والمهارة والقسم `published` معاً.
  - مهارة كل مستوياتها فارغة تبقى `draft`، بينما تُنشر أختها.
  - قسم بلا محتوى ← 422 برسالة الأصل، والكل `draft`.
  - اختبار العزل ينشئ `Tenant` ثانية وقسماً فيها ← 404، وقسمها لم يتغير.
  - جديد: `test_creating_an_empty_published_level_is_422`.
- [ ] **Step 2:** `php artisan test --filter=PublishSectionTest` ← يفشل.
- [ ] **Step 3:** التنفيذ في transaction. في `LevelRequest`: المستوى الجديد (بلا سجل) يُعدّ بلا محتوى، فيبقى رفضه كما كان. المسار داخل مجموعة `admin`، فلا يُعاد ذكر الـ middleware.
- [ ] **Step 4:** البوابة ← ناجحة. commit: `feat(api): publish a whole section in one call`

### Task ر3: زر النشر والفلتر والبحث — الأصل ب2

**Files:** `contentFilter.ts`، و`Content.tsx`، و`e2e/content.spec.ts`.

**Interfaces:** Consumes: مسار ر2. Produces: ‏`filterTree` بتوقيع الأصل.

- [ ] **Step 1:** اختبارات Playwright الثلاثة من الأصل.
- [ ] **Step 2:** `npx playwright test e2e/content.spec.ts` ← يفشل.
- [ ] **Step 3:** التنفيذ بهذه القيود:
  - الفلتر يُطبَّق على **المستويات**؛ القسم أو المهارة يظهران إن بقي تحتهما مستوى، أو إن طابق عنوانهما البحث. «فارغة» = `cardsCount` أو `roundsCount` يساوي صفراً حسب النوع.
  - العنصر المحدد يُقرأ من الشجرة **غير المفلترة**، حتى لا يُغلق المحرر وتضيع الكتابة عند البحث.
  - الأزرار: «الكل»، «مسودة»، «منشور»، «فارغة». وخانة البحث RTL ولها `aria-label`.
- [ ] **Step 4:** البوابة ← ناجحة. commit: `feat(admin-web): publish a section, filter and search the tree`

### Task ر4: معاينة المستوى — الأصل ب3

**Files:** `PhoneFrame.tsx`، و`LevelPreview.tsx`، و`Login.tsx`، و`Content.tsx`، و`lib/types.ts`.

**Interfaces:** Produces: ‏`<PhoneFrame>{children}</PhoneFrame>` (الإطار فقط)، و`<LevelPreview type title cards questions />`.

- [ ] **Step 1:** اختبار الأصل، ومعه: صفحة الدخول ما زالت تعرض محتوى الهاتف الأصلي.
- [ ] **Step 2:** التنفيذ: زر «معاينة» وحالته داخل `LevelPanel`، حيث توجد `cards` و`questions` غير المحفوظة؛ بلا طلب للخادم. `PhoneMockup` يبقى بمحتواه ويستخدم `PhoneFrame`.
- [ ] **Step 3:** البوابة ← ناجحة. لقطة للمعاينة ولصفحة الدخول. commit: `feat(admin-web): preview a level before saving`

**توقف للمراجعة:** المالك ينشئ حقيبة وينشرها.

### Task ر5: تعريب الرسائل — الأصل ج1

**Files:** كما في الأصل.

- [ ] **Step 1:** اختبارات الأصل الثلاثة دون تخطي، ومعها:
  - `test_arabic_validation_file_covers_every_framework_key`: مفاتيح ملف `en/validation.php` في الإطار كلها موجودة في العربي، والمتغيرات (`:min`، `:max`، `:values`…) في كل رسالة هي نفسها.
  - الفحص النصي يشمل `errors()->add(` ومصفوفات `errors`، لا `message` فقط.
- [ ] **Step 2:** `php artisan test --filter=ArabicMessagesTest` ← يفشل.
- [ ] **Step 3:** الملف يُكتب من نسخة الإطار مفتاحاً بمفتاح، وأسماء الحقول تحت `attributes` فقط. المواضع المتبقية بالإنجليزية: `RoundsRequest` (5) و`TenantController:224` و`ReorderController`. وتُصحح جمل ركيكة مثل «لا يمكن تغيير role» إلى «لا يمكنك تغيير دورك».
- [ ] **Step 4:** البوابة ← ناجحة. commit: `feat(api): Arabic messages for every user-facing error`

### Task ر6: العقد المشترك — الأصل ج2

**Files:** كما في الأصل.

- [ ] **Step 1:** الملفات تُكتب من كائنات `ApiService.kt`، لا من التخمين:
  - `level-complete`: ‏`{"answers":[{"roundId","optionId"}]}`
  - `meeting-create`: ‏`{"title","scheduledAt","meetUrl"}`
  - `conversation-start`: ‏`{"participantId"}`
  - `sections-tree`: رد `GET /api/sections/tree` الفعلي (مسار التطبيق لا مسار الإدارة)، فيه مستوى من كل نوع.
- [ ] **Step 2:** الاختباران وإثبات الكشف كما في الأصل، على المسارات الفعلية: `/api/levels/{id}/complete` و`/api/team/meetings` و`/api/team/conversations`.
- [ ] **Step 3:** البوابة في الـ API والتطبيق ← ناجحة. commit: `test: shared API contract for the app and the server`

### Task ر7: كود الجهة وتقدّم المهارة — الأصل ج3

تنفَّذ كما في الأصل بلا تعديل. الحساب داخل التطبيق، ولا مسار جديداً في الخادم.

### Task ر8: جدول المراجعة وخدمتها — الأصل د1

**Interfaces:** Produces: ‏`ReviewService::record(User $user, GameRound $round, bool $correct): ?ReviewItem` (دالة كائن، تُحقن)، و`INTERVALS`.

- [ ] **Step 1:** اختبارات الأصل الخمسة مع تثبيت الوقت بـ `Carbon::setTestNow`. التسلسل المتوقع، وكل إجابة صحيحة في يوم الاستحقاق:

| الحدث | `box` | الاستحقاق التالي بعد |
|---|---|---|
| خطأ | 0 | 1 يوم |
| صواب 1 | 1 | 3 أيام |
| صواب 2 | 2 | 7 أيام |
| صواب 3 | 3 | 14 يوماً |
| صواب 4 | 4 | `null` (متقن) |

  وصواب قبل الموعد ← `box` و`next_review_at` لا يتغيران.
- [ ] **Step 2:** التنفيذ بـ `lockForUpdate`. ومستخدم يخطئ في السؤال نفسه من جهازين معاً ← صف واحد: عند تعارض القيد الفريد يُعاد قراءة الصف وتحديثه.
- [ ] **Step 3:** البوابة، ثم الاختبارات على MySQL ← ناجحة. commit: `feat(api): spaced review items`

### Task ر9: تسجيل الأخطاء عند الإكمال — الأصل د2

**Interfaces:** Consumes: ر8. Produces: ‏`ScoringService::roundCorrect(string $levelType, GameRound $round, array $answer): bool` (حساب فقط، لا يكتب في القاعدة)، و`User::touchStreak(): void`، والإعدادان.

- [ ] **Step 1:** اختبارات الأصل، مع:
  - ناجح أخطأ في سؤال ← عنصر واحد، و`error_count = 1`.
  - إعادة المستوى بإجابة صحيحة قبل الموعد ← العنصر لا يتغير.
  - يُحذف من الأصل اختبار «سؤال بلا إجابة»: `CompletionRequest` يرفضه بـ 422 أصلاً.
- [ ] **Step 2:** التنفيذ: موضع تسجيل **واحد** داخل transaction الإكمال بعد فحص القفل، لكل أسئلة الأنواع الثلاثة، نجح المتدرب أم لا. رد الإكمال لا يتغير.
- [ ] **Step 3:** البوابة ← ناجحة، واختبارات الدرجات القائمة بلا تعديل. commit: `feat(api): collect missed questions for review`

### Task ر10: مسارات المراجعة — الأصل د3

**Interfaces:** كما في الأصل حرفياً (شكل الطلب والرد).

- [ ] **Step 1:** اختبارات الأصل، وفحص التسرّب يمر على كل المفاتيح تكرارياً ويرفض `isCorrect` و`correctOptionIds` و`feedback` و`trustImpact`.
- [ ] **Step 2:** التنفيذ في `Mobile/ReviewController` داخل مجموعة `tenant` + `maintenance`.
- [ ] **Step 3:** ملفا العقد يضافان إلى ر6.
- [ ] **Step 4:** البوابة ← ناجحة. commit: `feat(api): review endpoints`

**توقف للمراجعة.**

### Task ر11: إعدادات المراجعة — الأصل د4

- [ ] **Step 1:** إضافة المفتاح والحقل إلى بطاقة «قواعد التلعيب» **الموجودة**، وإلى `DEFAULTS` في `Settings.tsx`، وإلى `AppSettings`.
- [ ] **Step 2:** اختبار Playwright: إيقاف المفتاح يعطّل الحقل، والحفظ يرسل `review_enabled: false`.
- [ ] **Step 3:** البوابة ← ناجحة. commit: `feat(admin-web): review settings`

### Task ر12 ور13: التطبيق — الأصل د5 ثم د6

تنفَّذان كما في الأصل بلا تعديل، وآخرهما الجلسة الكاملة على المحاكي.

---

## 4. الترتيب

ر0 ور1 أولاً. بعدهما: ر2 ← ر3 ← ر4، ثم ر5 ← ر6 ← ر7، ثم ر8 ← ر9 ← ر10 ← ر11 ← ر12 ← ر13.
المهام ر2–ر13 لا تنتظر ر0 ولا ر1، لأنها في مجلد وفرع مستقلين.

الإصدار بعد كل دفعة كما في الأصل، وكل رفع أو إصدار بموافقة مستقلة.
