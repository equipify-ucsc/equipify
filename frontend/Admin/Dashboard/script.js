/* Admin-only existing APIs; responses are scoped to the current session/view. */
(function () {
  'use strict';
  var revision = 0, stopped = false;
  var button = document.getElementById('refreshBtn');
  function text(id, value) { var el = document.getElementById(id); if (el) el.textContent = value; }
  function unavailable() {
    ['totalUsers', 'pendingDocs', 'openComplaints', 'documentSummary'].forEach(function (id) { text(id, 'Unavailable'); });
    var list = document.getElementById('recentAlerts'); if (list) list.replaceChildren();
  }
  function clear() { revision++; stopped = true; unavailable(); text('dashboardStatus', 'Session or view changed. Reload to continue.'); }
  EquipifyApi.onSessionChange(clear);
  window.addEventListener('pagehide', clear);
  async function load() {
    var current = ++revision;
    button.disabled = true;
    text('dashboardStatus', 'Loading dashboard…');
    try {
      var me = await EquipifyApi.get('/auth/me');
      if (stopped || current !== revision) return;
      if (!me.ok || me.data.role !== 'admin') { clear(); return; }
      var results = await Promise.all([
        EquipifyApi.get('/admin/dashboard'), EquipifyApi.get('/notifications?per_page=5')
      ]);
      if (stopped || current !== revision) return;
      if (results.some(function (r) { return !r.ok; })) throw new Error('Dashboard request failed');
      text('totalUsers', results[0].data.total_users.toLocaleString());
      var summary = results[0].data.documents;
      text('pendingDocs', summary.pending.toLocaleString());
      text('openComplaints', results[0].data.open_complaints.toLocaleString());
      text('documentSummary', summary.pending + ' pending; ' + summary.verified_today + ' verified today; ' + summary.rejected + ' rejected.');
      var list = document.getElementById('recentAlerts'); list.replaceChildren();
      results[1].data.items.forEach(function (notice) {
        var item = document.createElement('li'); item.textContent = notice.title + ' — ' + notice.created_at; list.appendChild(item);
      });
      if (!list.children.length) { var empty = document.createElement('li'); empty.textContent = 'No notifications yet.'; list.appendChild(empty); }
      text('dashboardStatus', 'Loaded current database values.');
    } catch (error) {
      if (stopped || current !== revision) return;
      unavailable(); text('dashboardStatus', 'Unable to load dashboard. Try Refresh.');
    } finally { if (!stopped && current === revision) button.disabled = false; }
  }
  button.addEventListener('click', load);
  load();
})();
