import { test as base, expect } from '@playwright/test';
import { LoginPage } from '../pages/LoginPage';
import { AdminPage } from '../pages/AdminPage';
import { authFixture, AuthFixtures } from './auth';
import { attachConsoleLogger } from '../utils/logger';

type POMFixtures = {
  loginPage: LoginPage;
  adminPage: AdminPage;
};

export type TestFixtures = POMFixtures & AuthFixtures;

export const test = base.extend<TestFixtures>({
  ...authFixture,

  loginPage: async ({ page }, use) => await use(new LoginPage(page)),
  adminPage: async ({ page }, use) => await use(new AdminPage(page)),

  page: async ({ page }, use) => {
    page.on('console', attachConsoleLogger);
    await use(page);
  },
});

export { expect };
