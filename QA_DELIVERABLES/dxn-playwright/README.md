# DXN Admin Web — Playwright Automation Framework

## Overview

Production-ready end-to-end test automation for the **real** web target:
`dxn-admin-web` (React 19 + Vite, router basename `/admin`), backed by the
Laravel API in `dxn-api`. Built with TypeScript, Playwright, axe-core, and
the Page Object Model.

> Scope note: the learner flows (lessons, quizzes, chat battles, …) exist
> only in the Android app (`DXNTrainingApp`), not on the web. An earlier
> version of this suite targeted hypothetical web screens for those flows;
> they were removed during the real-app adaptation. The web suite covers
> what the web app actually has: login, session handling, and the admin
> shell (overview, content, scenario builder, users, teams, analytics,
> settings).

## How it works

- Playwright starts the real Vite dev server (`webServer` in
  `playwright.config.ts`, sibling directory `../../dxn-admin-web`) at
  `http://localhost:5173` — `localhost`, not `127.0.0.1`, because Laravel's
  CORS config allows the `localhost` origin for dev.
- Most specs intercept `/api/**` with deterministic mocks
  (`tests/utils/api-mocks.ts`), mirroring the proven pattern already used in
  `dxn-admin-web/e2e/`. No backend or database is needed for those runs.
- `tests/specs/real-backend.spec.ts` is the exception: with `REAL_BACKEND=1`
  it performs a genuine UI login against Laravel + MySQL (no mocks). It is
  skipped by default. Login is rate-limited (`5/min`), so avoid hammering
  it with back-to-back runs/retries.
- Authenticated fixtures seed the admin session the way the app expects:
  `localStorage['dxn_admin_token']` + a mocked `GET /api/auth/me`.

## Quick Start

```bash
# 0. One-time: the app under test must be installed (sibling directory)
cd ../dxn-admin-web        # ../../dxn-admin-web from this folder
npm install
cp .env.example .env.local # must set VITE_API_URL=http://127.0.0.1:8000

# 1. This suite
cd ../../QA_DELIVERABLES/dxn-playwright
cp .env.example .env       # defaults already point at localhost:5173 / :8000
npm install                # prepare script installs Chromium
npx playwright install chromium

# 2. Run tests (Vite dev server starts automatically)
npm run test:smoke -- --project=chromium
npm run test:a11y -- --project=chromium
npm run test:perf -- --project=chromium
npm test -- --project=chromium   # everything; real-backend stays skipped

# 3. Optional: real Laravel login (needs MySQL + `php artisan serve` on 8000,
#    ADMIN_EMAIL/ADMIN_PASSWORD in .env matching dxn-api/.env)
$env:REAL_BACKEND='1'; npm run test:real

# 4. Report
npm run report
```

Verified result (Chromium): smoke 17/17, a11y 3/3, perf 3/3,
real-backend 1/1 (against Laravel on a throwaway database).

## Scripts

| Script | Purpose |
|--------|---------|
| `npm test` | Run all tests across projects |
| `npm run test:smoke` | Smoke + critical gate |
| `npm run test:critical` | Critical priority tests |
| `npm run test:a11y` | Accessibility scans |
| `npm run test:perf` | Performance budgets |
| `npm run test:real` | Real-backend login (needs `REAL_BACKEND=1`) |
| `npm run test:ui` | Interactive UI mode |
| `npm run lint` | ESLint check |
| `npm run format` | Prettier format |
| `npm run typecheck` | TypeScript check |

## Project Structure

```
dxn-playwright/
├── playwright.config.ts       # Multi-browser config + Vite webServer
├── tests/
│   ├── fixtures/
│   │   ├── base.ts            # POM + auth fixtures
│   │   └── auth.ts            # Mocked admin session seeding
│   ├── pages/
│   │   ├── LoginPage.ts       # /admin/login (real labels/roles)
│   │   └── AdminPage.ts       # Admin shell + Overview /admin/
│   ├── specs/
│   │   ├── auth.spec.ts       # Login, validation, session/401 handling
│   │   ├── admin.spec.ts      # Overview KPIs, period filter, nav, logout
│   │   ├── accessibility.spec.ts
│   │   ├── performance.spec.ts
│   │   └── real-backend.spec.ts  # Opt-in, REAL_BACKEND=1
│   └── utils/
│       ├── api-mocks.ts       # /api/** dispatch mocks + session seeding
│       ├── config.ts          # Environment config
│       ├── logger.ts          # Console logger
│       ├── test-data.ts       # Test data helpers
│       ├── global-setup.ts / global-teardown.ts
│       └── ...
└── .github/workflows/playwright.yml
```

## Environment Variables

See `.env.example`. Key variables:

- `BASE_URL` — app under test (default `http://localhost:5173`)
- `API_BASE_URL` — Laravel API (default `http://127.0.0.1:8000`)
- `ADMIN_EMAIL` / `ADMIN_PASSWORD` — seeded local admin (real-backend spec only)
- `REAL_BACKEND=1` — enable the no-mocks login spec
- `PLAYWRIGHT_EXTERNAL_SERVER=1` — don't auto-start Vite (external/prod build)
- `ENABLE_A11Y_TESTS`, `ENABLE_PERF_TESTS`

## Writing Tests

```typescript
import { test, expect } from '../fixtures/base';
import { mockApi } from '../utils/api-mocks';

test('shows server error for invalid credentials', async ({ page, loginPage }) => {
  await mockApi(page, { login: 'invalid' });
  await loginPage.goto();
  await loginPage.fillEmail('admin@dxn.local');
  await loginPage.fillPassword('wrong-password');
  await loginPage.clickSubmit();
  await loginPage.expectError('بيانات الاعتماد غير صحيحة');
});
```

For authenticated screens, request the `authenticatedAsAdmin` fixture and
drive the real UI via `adminPage` — the session (token + mocked `/me` +
overview payload) is seeded for you.

## Selectors Strategy

The app has no `data-testid` attributes, by design. Use, in order:

- `getByRole` with the app's real Arabic accessible names
  (e.g. button `تسجيل الدخول`, nav links `المحتوى التدريبي`, …)
- `getByLabel` for inputs (`البريد الإلكتروني أو الهاتف`, `كلمة المرور`)
- `getByText` for headings/cards asserted verbatim from the app

No hard-coded `page.waitForTimeout`; use Playwright auto-waiting,
`expect.poll`, and `waitForRequest`/`waitForResponse`.

## CI / GitHub Actions

The workflow installs the suite, lints/typechecks, installs browsers,
checks out the sibling `dxn-admin-web` (same repo), and runs the mocked
suite — no database needed. The real-backend spec stays skipped in CI
unless a Laravel + MySQL service is added.

## Tags

- `@smoke` — fast, must-pass gate
- `@critical` — business-critical paths
- `@a11y` — accessibility checks
- `@perf` — performance budgets
- `@real` — opt-in real-backend login

## Maintenance Tips

1. Login is throttled by the API (5/min): don't add specs that really log
   in repeatedly; mock instead, and keep at most one real-login spec.
2. Update POMs when the app's Arabic labels change; keep selectors in POMs.
3. Run `npm run test:smoke` before merging; review failures in
   `playwright-report/` (screenshots/videos retained on failure).
