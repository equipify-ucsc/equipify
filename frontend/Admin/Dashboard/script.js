/* Admin-only existing APIs; responses are scoped to the current session/view. */
(function () {
  'use strict';
  var revision = 0, stopped = false;
  var button = document.getElementById('refreshBtn');
  function text(id, value) { var el = document.getElementById(id); if (el) el.textContent = value; }
  function unavailable() {
    ['totalUsers', 'pendingDocs', 'openComplaints', 'documentSummary', 'unresolvedComplaints', 'rangeSummary'].forEach(function (id) { text(id, 'Unavailable'); });
    ['userRoles','registrationTrend','complaintTrend','documentTrend'].forEach(function (id) { var el=document.getElementById(id); if(el) el.replaceChildren(); });
    var list = document.getElementById('recentAlerts'); if (list) list.replaceChildren();
  }
  function clear() { revision++; stopped = true; unavailable(); text('dashboardStatus', 'Session or view changed. Reload to continue.'); }
  EquipifyApi.onSessionChange(clear);
  window.addEventListener('pagehide', clear);
  window.addEventListener('pageshow', function (event) { if(event.persisted) window.location.reload(); });
  async function load() {
    var current = ++revision;
    button.disabled = true;
    unavailable();
    text('dashboardStatus', 'Loading dashboard…');
    try {
      var me = await EquipifyApi.get('/auth/me');
      if (stopped || current !== revision) return;
      if (!me.ok) {
        if(me.status===401 || me.status===403) { clear(); return; }
        throw new Error('Unable to load dashboard. Try Refresh.');
      }
      if (me.data.role !== 'admin') { clear(); return; }
      var form=document.getElementById('analyticsFilters');
      var query=form ? '?from='+encodeURIComponent(form.elements.from.value)+'&to='+encodeURIComponent(form.elements.to.value) : '';
      if(form && !form.elements.from.value && !form.elements.to.value) query='';
      var results = await Promise.all([
        EquipifyApi.get('/admin/dashboard'+query), EquipifyApi.get('/notifications?per_page=5')
      ]);
      if (stopped || current !== revision) return;
      if (results.some(function (r) { return !r.ok; })) throw new Error(results[0].status===422 ? results[0].error : 'Unable to load dashboard. Try Refresh.');
      text('totalUsers', results[0].data.total_users.toLocaleString());
      var summary = results[0].data.documents;
      text('pendingDocs', summary.pending.toLocaleString());
      text('openComplaints', results[0].data.open_complaints.toLocaleString());
      var data=results[0].data, roles=document.getElementById('userRoles');
      text('unresolvedComplaints',(data.unresolved_complaints || 0).toLocaleString());
      if(roles) Object.keys(data.users_by_role).forEach(function(role) {
        var item=document.createElement('li'), name=document.createElement('span'), count=document.createElement('strong');
        name.textContent=role.replace(/_/g,' '); count.textContent=data.users_by_role[role].toLocaleString();
        item.appendChild(name); item.appendChild(count); roles.appendChild(item);
      });
      if(data.range) {
        form.elements.from.value=data.range.from; form.elements.to.value=data.range.to;
        text('rangeSummary',data.range.from+' to '+data.range.to+' inclusive, Asia/Colombo. Filters affect trends only.');
        EquipifyDashboardChart(document.getElementById('registrationTrend'),'New accounts',data.trends.registrations);
        EquipifyDashboardChart(document.getElementById('complaintTrend'),'Complaints submitted',data.trends.complaints);
        EquipifyDashboardChart(document.getElementById('documentTrend'),'Documents submitted',data.trends.documents);
      }
      text('documentSummary', summary.pending + ' pending; ' + summary.verified_today + ' verified today; ' + summary.rejected + ' rejected.');
      var list = document.getElementById('recentAlerts'); list.replaceChildren();
      results[1].data.items.forEach(function (notice) {
        var item = document.createElement('li'); item.textContent = notice.title + ' — ' + notice.created_at; list.appendChild(item);
      });
      if (!list.children.length) { var empty = document.createElement('li'); empty.textContent = 'No notifications yet.'; list.appendChild(empty); }
      text('dashboardStatus', 'Loaded current database values.');
    } catch (error) {
      if (stopped || current !== revision) return;
      unavailable(); text('dashboardStatus', error.message || 'Unable to load dashboard. Try Refresh.');
    } finally { if (!stopped && current === revision) button.disabled = false; }
  }
  button.addEventListener('click', load);
  var form=document.getElementById('analyticsFilters');
  if(form) form.addEventListener('submit',function(event) { event.preventDefault(); load(); });
  load();
})();
