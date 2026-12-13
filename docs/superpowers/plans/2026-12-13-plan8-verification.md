# Plan 8 (Multi-tenant) — Verification Record

Branch: `feat/plan8-multi-tenant` (not pushed, per plan). Date: 2026-12-13.
Plan: `docs/superpowers/plans/2026-12-13-plan8-multi-tenant.md` (source copy in the `appp` checkout).

Backups taken before any MySQL migration in this task:
`backup-before-plan8.sql` and `backup-before-plan8-t11.sql` (local temp, 202,974 bytes each).

## Manual checks on local MySQL 8.4 (`dxn_training`)

| # | Check | Result | Evidence |
|---|---|---|---|
| 1 | All pre-existing rows land on tenant `dxn` | **PASS** | Before: sections=5, skills=11, levels=11, analytics=38, users=6. After migrate: `tenant_id IS NULL` counts = 0 for sections/skills/levels/analytics_events/users; `tenants` = 1 row (`dxn`, default). |
| 2 | `settings` copied completely | **PASS** | 19 rows before, 19 after (and still 19 after rollback + remigrate). |
| 3 | Rollback then re-migrate without errors or data loss | **PASS** | The four plan migrations were applied individually (4 batches), then `migrate:rollback --step=4` removed them (settings stayed 19 on the old schema, `sections.tenant_id` column gone), then `migrate` re-applied cleanly. A second cycle on the combined batch (`--step=5`, incl. `team_meetings`) also passed; final null counts all 0. |
| 4 | Create tenant «دار التجويد» + its admin + Arabic section; trainee of that tenant reads the exact title from `/api/sections/tree` | **PASS** | End-to-end scripted run against the real MySQL DB through the HTTP kernel: create tenant (201, code `tajweed`), create admin (201), admin login (`tenantCode=tajweed`), create section «أحكام النون الساكنة» (201), trainee registers with `joinCode=tajweed` and no `dxnId` (201, `dxnId=null`), tree returns the exact Arabic title string. |
| 5 | DXN admin and DXN trainee do not see the Tajweed section | **PASS** | Same run: DXN trainee tree and DXN admin content tree both lack the title. |
| 6 | Android app: DXN register without code; register via `/t/<code>`; suspended tenant → 403 → back to login | **NOT RUN** (app part) / **PASS** (API part) | No emulator AVDs configured (`emulator -list-avds` empty) and no attached devices (`adb devices` empty) in this environment. API side verified in check 4's run: suspending the tenant revokes its tokens (old token → 401) and login returns 403 «تم إيقاف هذه الجهة». |

### Dev-DB inconsistency found and repaired during check 3

`team_conversations` existed in the local DB without a migration record (pre-existing, unrelated to Plan 8), which broke re-migration after rollback. Verified its schema matches the (nullable-fixed) migration, then marked `2026_12_07_103705_create_team_conversations_table` as ran (batch 5) in the local DB only. No code change.

## Automated suites (final run)

| Command | Result |
|---|---|
| `php artisan test` (dxn-api) | **PASS** — 277 tests |
| `npm run build` (dxn-admin-web) | **PASS** (`tsc -b && vite build`) |
| `npm run lint` (dxn-admin-web) | **PASS** — no errors (pre-existing warnings only) |
| `npm run test:e2e` (dxn-admin-web) | **PASS** — 8/8 (login, session, tenants, tenant-branding) |
| `gradlew :app:testDebugUnitTest :app:assembleDebug` (JAVA_HOME = `D:\webserver\appp\jdk17\extracted\jdk-17.0.12+7`) | **PASS** — 33 unit tests |

## Notes / deviations

- `AppConfigResponse.requiresMemberId` is `Boolean?` (null = required): Gson allocates old-cache JSON without the field as `false`, so a primitive default of `true` would silently flip old installs to "not required". Null is treated as required everywhere in the app.
- T8 checkpoint screenshots were captured with Playwright mocks (not a real backend); T10/emulator screenshots remain **NOT RUN** (see check 6).
- `SettingsTest.test_defaults_returned` count updated 18 → 20 and `AppConfigTest` whitelist extended — both are additive-key consequences, assertions otherwise unchanged.

## Commits on this branch

- `20a4eb3` T1 tenants table + tenant_id columns
- `58fbcc0` T2 tenant scope + middleware + route guard
- `a55aef9` T3 per-tenant settings
- `6e50a42` T4 cross-tenant validation/media gaps
- `dac0cd3` T5 super admin tenant management
- `a0d9dfb` T6 register/app-config/join by tenant code
- `25769eb` T7 admin-web super admin tenants page
- `f22f6f3` T8 admin-web tenant branding and settings
- `5925999` T9 android tenant code/config/optional member id
- `fbe98ee` T10 android tenant-aware register and branding
- (this commit) T11 docs + this record

Interleaved commits not part of the plan tasks: `b13aea0` (Android 1.2.4 version bump) and `9f958a3` (review fixes) landed on `main`-derived history during execution.
