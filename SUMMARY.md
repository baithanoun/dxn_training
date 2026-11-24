# DXN Interactive Training — Technical Overview

> **المصدر المعتمد للحقيقة (Single Source of Truth).**
> أي وثيقة تتعارض مع هذا الملف تُعتبر قديمة (راجع `docs/archive/`).

---

## 1. ما هو النظام؟

نظام تدريب تفاعلي بأسلوب Duolingo، مع Gamification (XP، Streak، شارات، قلوب).
يتكوّن من ثلاثة تطبيقات مستقلة تتخاطب عبر REST API واحد.

---

## 2. المعمارية

- **Android App** — تطبيق أصلي (Kotlin + Jetpack Compose) يستخدمه المتعلم.
- **Admin Web** — لوحة تحكم SPA (React + TypeScript) لإدارة المحتوى والمستخدمين والتحليلات.
- **DXN API** — خادم Laravel يوفّر REST API ويستخدم Sanctum للمصادقة.

```
Android App  ──┐
               ├──► DXN API (Laravel/PHP) ──► MySQL
Admin Web ─────┘
```

---

## 3. التقنيات

| المكوّن | التقنيات |
|---|---|
| Backend API | PHP 8.3, Laravel 13, Laravel Sanctum, PHPUnit |
| Database | MySQL 8.4 (تطوير و CI واختبار) |
| Admin Web | React 19, TypeScript, Vite, Tailwind CSS, Recharts, oxlint |
| Android | Kotlin 1.9, Jetpack Compose (Material3), Retrofit, Gson, OkHttp |
| CI/CD | GitHub Actions, Docker |

---

## 4. التشغيل السريع (Quick Start)

### المتطلبات الأساسية
- PHP 8.3 + Composer
- MySQL 8.4
- Node.js 20+ و npm
- JDK 17 (مضبوط عبر `JAVA_HOME` أو Gradle Toolchain)
- Android Studio (للتطبيق المحمول)

### أ) Backend API
```bash
cd dxn-api
composer install
cp .env.example .env
php artisan key:generate
# أنشئ قاعدة بيانات MySQL باسم dxn_training
php artisan migrate --seed
php artisan serve --host=0.0.0.0 --port=8000
# اختبارات:
php artisan test
```

### ب) Admin Web
```bash
cd dxn-admin-web
npm ci
cp .env.example .env.local
# اضبط VITE_API_URL=http://127.0.0.1:8000
npm run dev        # http://127.0.0.1:5173
npm run build
npm run lint
```

### ج) Android
```bash
cd DXNTrainingApp
# افتح المشروع في Android Studio
# تأكد أن JAVA_HOME يشير إلى JDK 17
# في وضع debug يتصل التطبيق بـ http://10.0.2.2:8000
./gradlew :app:assembleDebug
./gradlew :app:testDebugUnitTest
```

ملاحظة: لا تُدرج مسارات مطلقة في أي ملف. استخدم متغيرات البيئة
(`JAVA_HOME`, `VITE_API_URL`, `DB_*`) بدلًا من مسارات محلية.

---

## 5. الميزات

- إدارة المحتوى: الأقسام، الحقائب، المهارات، المستويات.
- باني السيناريوهات المرئي: إنشاء الدروس/الاختبارات مع معاينة حية.
- أنواع الألعاب: MCQ، Chat Battle، Match Pairs، Order Sequence.
- إدارة المستخدمين والفرق: تتبع التقدّم والشهادات.
- التحليلات: مؤشرات KPIs وأداء المتعلمين.
- Gamification: XP، Streak، شهادات رقمية، نظام Hearts.
- الخصوصية: سياسة خصوصية/شروط، حذف الحساب (anonymize).

---

## 6. استراتيجية المنصات (Platform Strategy)

- Android: منفَّذ أصليًا (Kotlin).
- iOS: قرار مؤجَّل. عند الحاجة، يُطرح خياران: تطبيق iOS أصلي (SwiftUI) أو إطار متعدد المنصات.
  لا يُفترض دعم iOS حتى اعتماد القرار.

---

## 7. الاختبارات والجودة

| الطبقة | الأداة | الحالة |
|---|---|---|
| API | PHPUnit على MySQL/SQLite | ✅ مفعّل |
| Admin Web | Vitest (مخطط) | 🔜 |
| Android | Unit (JUnit) | ✅ في CI |
| CI | GitHub Actions | ✅ |

---

## 8. وثائق مؤرشفة

- `docs/archive/التطبيق-مهجور.md` — تصميم أولي (Flutter/NestJS/PostgreSQL) لا يطابق الواقع.
- `docs/superpowers/` — خطط ومواصفات المشروع (binding).
- `deploy/README.md` — دليل النشر.

---

## 9. متطلبات Google Play (2026)

- new apps must target API 36+ (Android 16). `targetSdk=36`, `compileSdk=36`.
- حذف الحساب: رابط ويب `/account/delete` متوفر.
- سياسة الخصوصية: `/privacy`.
```