// Run once per fresh operations_test.php fixture served by isolated_router.php.
'use strict';
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const base = 'http://127.0.0.1:18090';
const database = process.env.EQUIPIFY_DB_NAME;
assert.match(database, /^equipify_week4_test_[a-z0-9_]+$/);

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
  const errors = [];
  try {
    for (const role of ['area_manager', 'admin', 'customer']) {
      const page = await browser.newPage();
      page.setDefaultTimeout(12000);
      await page.route('https://**', route => route.abort());
      page.on('pageerror', error => errors.push(error.message));
      const api = base + '/backend/api';
      const probe = await page.request.get(base + '/frontend/shared/api.js');
      assert.equal(probe.headers()['x-equipify-test-database'], database);
      const login = await page.request.post(api + '/auth/login', { data: {
        email: role + '@week4.test', password: 'Week4-Test-Only!42', portal: role
      } });
      assert.equal(login.status(), 200);
      const open = path => page.goto(base + '/frontend/' + path + '/index.html', { waitUntil: 'domcontentloaded' });
      const see = text => page.getByText(text, { exact: false }).first().waitFor();
      const click = name => page.getByRole('button', { name, exact: true }).first().click();
      if (role !== 'admin') {
        assert.equal((await page.request.get(api + '/admin/area-districts')).status(), 403);
        assert.equal((await page.request.post(api + '/admin/complaints/1/area',
          { data: { previous: 1, area_id: 2 } })).status(), 403);
      }
      if (role !== 'area_manager') {
        for (const path of ['maintenance', 'returns', 'complaints']) {
          assert.equal((await page.request.get(api + '/area-manager/' + path)).status(), 403);
        }
      }
      if (role === 'area_manager') {
        assert.equal((await page.request.get(api + '/complaints/1')).status(), 403);
        await open('Area Manager/Maintenance Assignments');
        await see('Inspect motor');
        await page.getByLabel('Technician for request 2').selectOption({ index: 1 });
        await click('Assign');
        await see('Assigned.');
        await open('Area Manager/Complaints');
        await see('Test issue');
        assert.equal(await page.getByText('Private details').count(), 0);
        await open('Area Manager/Delivery Assignments');
        await see('Return #1');
        await page.locator('[data-view=active]').click();
        for (const action of ['Start delivery', 'Report failure']) {
          await click(action);
          await click('Review update');
          await click('Confirm update');
          await page.locator('dialog[open]').waitFor({state:'detached'});
        }
        await page.locator('[data-view=returns]').click();
        await click('Create return delivery');
        await see('Return #2');
        await page.locator('[data-view=history]').click();
        await page.locator('[data-filter=failed]').click();
        await see('Return #1');
        await page.locator('.delivery-card').filter({hasText:'SYNTHETIC-W4'}).first().waitFor();
        await open('Area Manager/Notifications');
        await page.locator('#notificationFeed').getByText('Delivery failed', {exact:true}).nth(1).waitFor();
      }
      if (role === 'admin') {
        await open('Admin/Area Managers');
        await click('Districts');
        await see('Remove Colombo');
        await page.locator('dialog select').selectOption('Galle');
        await click('Add district');
        await page.locator('dialog.card').waitFor({state:'detached'});
        await click('Districts');
        await see('Remove Galle');
        await open('Admin/Complaints & Users');
        await see('Test issue');
        await click('View Details');
        await page.getByLabel('Share complaint summary with area').selectOption('0');
        await click('Update area access');
        await see('Complaint updated successfully.');
        const routing = await page.request.get(api + '/admin/complaints/1/area');
        assert.equal((await routing.json()).data.review_area_id, null);
      }
      await page.close();
    }
    assert.deepEqual(errors, []);
    console.log('PASS Admin and manager workflows and role boundaries');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
