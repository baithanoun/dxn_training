import { test, expect } from '../fixtures/base';
import { config } from '../utils/config';

/**
 * Optional end-to-end check against the REAL Laravel API + MySQL
 * (no route mocks). Skipped unless REAL_BACKEND=1 because it needs:
 *   - mysqld running with the dxn_training database migrated/seeded
 *   - `php artisan serve --host=0.0.0.0 --port=8000` in dxn-api
 *   - ADMIN_EMAIL / ADMIN_PASSWORD in .env matching the seeded admin
 *   - dxn-admin-web dev server on 127.0.0.1:5173 (started by webServer)
 *
 * Run:  $env:REAL_BACKEND="1"; npm run test:real
 */
test.describe('Real Laravel backend @real @critical', () => {
  test.beforeEach(({}, testInfo) => {
    if (process.env.REAL_BACKEND !== '1') {
      testInfo.skip(true, 'Set REAL_BACKEND=1 with Laravel (8000) + MySQL running to enable.');
    }
  });

  test('admin can really log in and see the overview', async ({ loginPage, adminPage }) => {
    await loginPage.login(config.users.admin.email, config.users.admin.password);

    await expect.poll(() => loginPage.storedToken()).not.toBeNull();
    await expect(adminPage.heading).toBeVisible();
    await expect(adminPage.periodSelect).toBeVisible();
  });
});
