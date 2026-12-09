'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('frontend/shared/api.js', 'utf8');
const response = (identity, data, status = 200) => ({
  ok: status < 400, status,
  headers: {get: key => key === 'X-Equipify-Identity' ? identity : null},
  json: async () => ({success: status < 400, data})
});
(async () => {
  let checks = 0;
  for (const endpoint of ['/auth/register', '/auth/register/renting-party', '/auth/register/freelance-worker']) {
    const pending = [];
    const window = {addEventListener() {}};
    vm.runInNewContext(source, {window, localStorage: {setItem() {}}, fetch: () => new Promise(resolve => pending.push(resolve))});
    const api = window.EquipifyApi;
    const initial = api.get('/auth/me');
    pending.shift()(response('anonymous', null, 401));
    await initial;
    const delayed = api.get('/profile');
    const registration = api.post(endpoint, {synthetic: true});
    const oldResolve = pending.shift();
    pending.shift()(response('42:customer', {user_id: 42}, 201));
    const result = await registration;
    assert.equal(result.status, 201); checks++;
    assert.equal(result.data.user_id, 42); checks++;
    oldResolve(response('anonymous', {private: 'old response'}));
    const stale = await delayed;
    assert.equal(stale.status, 401); checks++;
    assert.equal(stale.data, null); checks++;
  }
  console.log(`PASS: ${checks} registration identity-change and delayed-response checks`);
})().catch(error => {console.error(error); process.exitCode = 1;});
