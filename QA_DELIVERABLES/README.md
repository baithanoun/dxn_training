: DXN Training App — QA Deliverables

This folder contains a complete QA audit and production-ready Playwright automation framework for the DXN Training App.

## Deliverables

| File / Folder | Description |
|---------------|-------------|
| `QA_AUDIT_REPORT.md` | Full screen-by-screen QA audit with findings, risk heatmap, and roadmap |
| `bugs.json` | Machine-readable bug list (JSON) |
| `bugs.csv` | Machine-readable bug list (CSV) for Jira/TestRail import |
| `TEST_PLAN.md` | QA strategy, test design techniques, entry/exit criteria, tooling |
| `dxn-playwright/` | Complete Playwright TypeScript automation framework |

## Quick Start — Playwright

```bash
cd dxn-playwright
cp .env.example .env        # defaults: http://localhost:5173 (dxn-admin-web)
npm install                 # prepare script installs Chromium
npx playwright install chromium
npm run test:smoke -- --project=chromium   # starts the Vite dev server itself
npm run report
```

Requires the sibling app installed once: `cd ../dxn-admin-web && npm install` (see `dxn-playwright/README.md`).

## Framework Highlights

- **Page Objects** — Login + Admin shell/Overview, using the app's real Arabic role/label names
- **Custom fixtures** — mocked admin session seeding (`dxn_admin_token` + `/api/auth/me`)
- **Tagged tests** — @smoke, @critical, @a11y, @perf, @real (opt-in)
- **Multi-browser** — Chromium, Firefox, WebKit
- **Mobile viewports** — Pixel 7, iPhone 14
- **Accessibility** — axe-core WCAG 2.1 AA scans
- **Performance** — LCP/CLS budgets via CDP
- **CI/CD** — GitHub Actions with sharding and artifact upload
- **Code quality** — ESLint + Prettier + TypeScript strict mode

## Assumptions

The audit above was performed against the **16 wireframes/screens generated earlier** for the DXN Training App, assuming a responsive web SPA target.

**Update — adapted to the real app:** the Playwright suite has since been
adapted to the actual web target in this repo, `dxn-admin-web` (Vite dev
server, basename `/admin`, Laravel API in `dxn-api`), with real Arabic
role/label selectors and deterministic `/api/**` mocks. The learner-flow
specs from the wireframe phase (lessons/quizzes/chat…) were removed: those
flows exist only in the Android app (`DXNTrainingApp`), not on the web.
An opt-in real-backend spec (`REAL_BACKEND=1`) verifies a genuine Laravel
login with no mocks. See `dxn-playwright/README.md`.

## Next Steps

1. Triage bugs from `bugs.json` / `bugs.csv`.
2. Keep `@smoke` + `@critical` green in CI.
3. Cover the Android learner flows with a mobile test strategy (separate
   from this web suite).
