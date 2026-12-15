import { Page } from '@playwright/test';

/**
 * Network mocks for the real dxn-admin-web app (React SPA, basename /admin).
 *
 * The app calls the Laravel API via VITE_API_URL (http://127.0.0.1:8000 in dev).
 * These route handlers intercept every /api/ request regardless of origin,
 * mirroring the proven pattern in dxn-admin-web/e2e/login.spec.ts + session.spec.ts.
 *
 * A real-backend variant (no mocks) lives in tests/specs/real-backend.spec.ts
 * and only runs with REAL_BACKEND=1 against a live Laravel + MySQL.
 */

export const ADMIN_USER = {
  id: '1',
  fullName: 'مشرف QA',
  email: 'admin@dxn.local',
  phone: null,
  dxnId: null,
  role: 'ADMIN',
  gender: null,
  sponsorId: null,
  totalXp: 0,
  currentStreak: 0,
  hearts: 0,
  gems: 0,
  isActive: true,
} as const;

export const TRAINEE_USER = {
  ...ADMIN_USER,
  id: '2',
  fullName: 'متدرب QA',
  email: 'trainee@dxn.local',
  role: 'TRAINEE',
} as const;

export const OVERVIEW_MOCK = {
  stats: [
    { title: 'المستخدمون النشطون', value: 128, change: 5, changeType: 'up', icon: 'Users' },
    { title: 'نسبة الإكمال', value: '68%', change: 2, changeType: 'up', icon: 'BarChart3' },
  ],
  activity: [
    { date: '2026-12-01', sessions: 10, activeUsers: 7 },
    { date: '2026-12-02', sessions: 14, activeUsers: 9 },
  ],
  failedSkills: [{ name: 'مهارة الرسوب', failureRate: 42 }],
  inactiveUsers: [
    { id: '7', name: 'متدرب متوقف', lastActive: '2026-11-01', xp: 120, role: 'TRAINEE' },
  ],
  certificatesBySection: [{ sectionId: 's1', title: 'معرفة المنتج', issuedCount: 15 }],
  bagsProgress: [{ sectionId: 's1', title: 'معرفة المنتج', percent: 66 }],
} as const;

export type LoginScenario = 'success' | 'invalid' | 'non-admin';

export interface MockApiOptions {
  login?: LoginScenario;
  /** HTTP status for GET /api/auth/me (default 200). */
  meStatus?: number;
  /** HTTP status for GET /api/admin/dashboard/overview (default 200). */
  overviewStatus?: number;
  /** Fired once per intercepted POST /api/auth/login. */
  onLoginRequest?: () => void;
  meUser?: Record<string, unknown>;
}

function paginatedEmpty(): Record<string, unknown> {
  return {
    data: [],
    meta: { page: 1, perPage: 100, total: 0, lastPage: 1 },
    current_page: 1,
    last_page: 1,
    per_page: 100,
    total: 0,
  };
}

/**
 * Installs a single dispatching route handler for all /api/ requests.
 * Must be called before the first page.goto().
 */
export async function mockApi(page: Page, opts: MockApiOptions = {}): Promise<void> {
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = request.url();
    const method = request.method();
    const fulfill = (body: unknown, status = 200) =>
      route.fulfill({
        status,
        contentType: 'application/json',
        body: JSON.stringify(body),
      });

    if (url.includes('/api/app/config')) {
      return fulfill({ appDownloadUrl: null, appVersion: null });
    }

    if (url.includes('/api/auth/login') && method === 'POST') {
      opts.onLoginRequest?.();
      switch (opts.login ?? 'success') {
        case 'invalid':
          return fulfill({ message: 'بيانات الاعتماد غير صحيحة' }, 401);
        case 'non-admin':
          return fulfill({ token: 'trainee-token', user: { ...TRAINEE_USER } });
        default:
          return fulfill({ token: 'test-admin-token', user: { ...ADMIN_USER } });
      }
    }

    if (url.includes('/api/auth/logout')) {
      return fulfill({ message: 'تم تسجيل الخروج' });
    }

    if (url.includes('/api/auth/me')) {
      if ((opts.meStatus ?? 200) !== 200) {
        return fulfill({ message: 'Unauthenticated.' }, opts.meStatus ?? 401);
      }
      return fulfill({ data: opts.meUser ?? { ...ADMIN_USER } });
    }

    if (url.includes('/api/admin/dashboard/overview')) {
      if ((opts.overviewStatus ?? 200) !== 200) {
        return fulfill({ message: 'خطأ في الخادم' }, opts.overviewStatus ?? 500);
      }
      return fulfill(OVERVIEW_MOCK);
    }

    if (url.includes('/api/admin/content/tree')) return fulfill([]);
    if (url.includes('/api/admin/users')) return fulfill(paginatedEmpty());
    if (url.includes('/api/admin/teams')) return fulfill([]);
    if (url.includes('/api/admin/analytics')) {
      return fulfill({ summary: [], funnel: [], failedQuestions: [], retention: [] });
    }
    if (url.includes('/api/admin/settings')) {
      return method === 'GET' ? fulfill({}) : fulfill({ message: 'تم الحفظ' });
    }

    // Unknown API route: empty list for reads, ok for writes.
    return method === 'GET' ? fulfill({ data: [] }) : fulfill({ message: 'ok' });
  });
}

/**
 * Seeds an authenticated admin session exactly the way the app expects:
 * a token in localStorage (dxn_admin_token) makes AuthProvider call
 * GET /api/auth/me, which mockApi answers with the admin user.
 *
 * The token is planted once via evaluate on the login origin — NOT via
 * addInitScript, which would re-seed it after logout and break the
 * "protected page redirects to login" assertion (same pattern as
 * dxn-admin-web/e2e/session.spec.ts).
 */
export async function seedAdminSession(
  page: Page,
  opts: MockApiOptions = {},
  token = 'test-admin-token',
): Promise<void> {
  await mockApi(page, opts);
  await page.goto('/admin/login');
  await page.evaluate((t: string) => localStorage.setItem('dxn_admin_token', t), token);
}
