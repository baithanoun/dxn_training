import { Page, TestInfo } from '@playwright/test';
import { seedAdminSession } from '../utils/api-mocks';

/**
 * The real web app (dxn-admin-web) only supports ADMIN sessions; trainee and
 * leader accounts are rejected by the login flow itself
 * ("هذا الحساب لا يملك صلاحية الإدارة"). Both fixtures therefore seed the
 * same mocked admin session. `authenticatedPage` is kept as an alias for
 * specs written against the older generic name.
 */
export type AuthFixtures = {
  authenticatedPage: Page;
  authenticatedAsAdmin: Page;
};

type AuthFixtureContext = { page: Page };
type UseFn = (page: Page) => Promise<void>;

async function useSeededAdmin(
  { page }: AuthFixtureContext,
  use: UseFn,
  _testInfo: TestInfo,
): Promise<void> {
  await seedAdminSession(page);
  await use(page);
}

export const authFixture = {
  authenticatedPage: useSeededAdmin,
  authenticatedAsAdmin: useSeededAdmin,
};
