# Plan 8 (UI/UX) — checkpoint 1

Branch `feat/plan8-ui-ux` (worktree `D:\webserver\appp-plan8`), based on local `main` 4cda39a. Not pushed, not merged.

## Done
| Task | Result |
|---|---|
| A1 | Back after a result returns home; "review" reopens the lesson |
| A2 | Game headers show the real streak |
| A3 | Progress card = completed / total levels, streak, XP (unit-tested) |
| A4 | Login scrolls with keyboard; fake "Google / Apple" text removed |
| A5 | App always light, even in system dark mode (dark scheme removed) |
| A6, A8, A13 | Vector icons replace glyphs/emoji; streak chip uses Arabic day plural (`daysLabel`, tested) with 16dp edge; avatar shows name initial; "Streak" → "أيام متتالية" |
| A7 | Section card: one white background, status border, 2-line description |
| A9 | No "DXN" placeholder when a lesson card has no image; images 16:9 |
| A10 | Onboarding: no duplicated name, round icon art, "لديّ حساب — تسجيل الدخول" on every page |
| A11 | Password show/hide, IME Next/Done, server 422 errors under the matching field, whole consent row toggles, centered gender choices |
| A12 | Result: score shown once + bar; centered title |
| W1 | Sidebar becomes a drawer under `lg` (menu button, backdrop, Esc, aria); all pages fit 375px (padding/header wrap, Settings tabs scroll) |
| W2 | Removed dead buttons: bulk reminder, notifications, content search/filter (filtering would break reorder arrows) |
| W3 | Removed made-up "الإصدار 2.5.0" |
| W4 | Latin digits everywhere (`ar-SA-u-nu-latn`, `formatNumber`) |
| W5 | Filters labelled "كل الأدوار/الحالات/الأجناس"; admins show "—" not "متوقف" |
| W6, W7 | Tree titles wrap to 2 lines with tooltip; tree/details stack on phones; empty state with icon + "إضافة قسم" |

## Checks
- Android: `:app:testDebugUnitTest :app:assembleDebug` — pass.
- Admin web: `npm run build` pass; `npm run lint` — no new warnings (pre-existing set-state-in-effect warnings in Users/Content remain).
- API: no changes in this branch; suite not re-run.
- Browser (local Vite + local API, SQLite scratch DB): 375px — no horizontal scroll on Overview, Content, Scenario, Users, Teams, Analytics, Settings; drawer opens/closes on navigation. 1024px — fixed sidebar, no top bar.
- Emulator (2026-12-02, system dark mode on, local API): onboarding, login (keyboard scroll, eye toggle), home, lesson without image, quiz, result, Back → home, profile — all light and correct. Found and fixed a bidi bug in the progress line (d2cfa8d). Registration form and gesture vs 3-button nav: NOT RUN.

## Waiting on owner
- Release 1.2.2 (versionCode 8) built and committed (9f526a4): same signing cert as 1.2.1; upgrade from 1.2.1 installs on the emulator. Goes live only after push + DockHosting redeploy.
- Push/merge of this branch and of local main commits 1f7844b, 4cda39a.
