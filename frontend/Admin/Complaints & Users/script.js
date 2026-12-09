/* Real operational users. The established GET /admin/users array is retained.
 * Incoming search/filter/business presentation is applied to the complete real
 * result before paging. Account changes use only the audited sanction endpoints.
 */
(function () {
  'use strict';
  var table = document.getElementById('usersTable');
  if (!table) return;
  var message = document.getElementById('usersMessage');
  var roles = {customer:'Customer', renting_party:'Renting Party', freelance_worker:'Freelance Worker',
    delivery_personnel:'Delivery Personnel', maintenance_tech:'Technician'};
  var paused = false, generation = 0, list;
  function node(tag, text, className) {
    var el = document.createElement(tag);
    if (text !== undefined && text !== null) el.textContent = text;
    if (className) el.className = className;
    return el;
  }
  function clear() { generation++; message.textContent = ''; }
  EquipifyApi.onSessionChange(function () { paused = true; clear(); });
  document.addEventListener('visibilitychange', function () { if (document.hidden) clear(); });
  window.addEventListener('pagehide', clear);
  function source(params) {
    var current = generation;
    return EquipifyApi.get('/admin/users').then(function (res) {
      if (paused || current !== generation || document.hidden) return {ok:false, error:'Session or view changed. Reload to continue.'};
      if (!res.ok) return res;
      if (!Array.isArray(res.data)) return {ok:false, error:'Unexpected user-list response. Reload to continue.'};
      var rows = res.data.filter(function (u) {
        // Read restrictions mirror the approved operational target policy.
        return Object.prototype.hasOwnProperty.call(roles, u.role)
          && (!params.role || u.role === params.role) && (!params.status || u.account_status === params.status)
          && [u.full_name,u.business_name,u.email,u.user_id].join(' ').toLowerCase().includes(String(params.q || '').toLowerCase());
      });
      var sort = ['full_name','email','role','account_status','user_id'].includes(params.sort) ? params.sort : 'user_id';
      var direction = params.direction === 'desc' ? -1 : 1;
      rows.sort(function (a, b) {
        var order = sort === 'user_id' ? Number(a.user_id) - Number(b.user_id)
          : String(a[sort] || '').localeCompare(String(b[sort] || ''), undefined, {numeric:true, sensitivity:'base'});
        return direction * (order || Number(a.user_id) - Number(b.user_id));
      });
      var size = Number(params.per_page) || 10, total = rows.length;
      var page = Math.max(1, Math.min(Number(params.page) || 1, Math.max(1, Math.ceil(total / size))));
      return {ok:true, data:{items:rows.slice((page-1)*size,page*size),page:page,per_page:size,total:total,total_pages:Math.ceil(total/size)}};
    });
  }
  function row(user) {
    var tr = node('tr'), name = node('td');
    name.appendChild(node('strong', user.business_name || user.full_name));
    if (user.business_name) name.appendChild(node('span', user.full_name, 'cell-muted'));
    tr.appendChild(name);
    [user.email, roles[user.role], user.account_status, user.user_id].forEach(function (value) { tr.appendChild(node('td', value)); });
    var actions = node('td', undefined, 'table-actions'); tr.appendChild(actions);
    ['suspend','ban'].forEach(function (action) {
      var button = node('button', action === 'ban' ? 'Ban' : 'Suspend', 'btn-outline btn-sm'); button.type = 'button';
      button.disabled = user.account_status === 'banned' || (action === 'suspend' && user.account_status === 'suspended');
      button.addEventListener('click', async function () {
        if (paused || document.hidden || button.disabled) return;
        var current = generation;
        var reason = window.prompt('Reason to ' + action + ' ' + user.full_name + ' (maximum 255 characters):');
        if (reason === null) return;
        reason = reason.trim();
        if (!reason || Array.from(reason).length > 255) { message.textContent = 'Enter a reason of 1 to 255 characters.'; return; }
        if (!window.confirm('Confirm ' + action + ' for user #' + user.user_id + '?')) return;
        if (paused || current !== generation || document.hidden) return;
        actions.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
        message.textContent = 'Saving account status...';
        var res = await EquipifyApi.post('/admin/users/' + encodeURIComponent(user.user_id) + '/' + action, {reason:reason});
        if (paused || current !== generation || document.hidden) return;
        message.textContent = res.ok ? 'Account status saved.' : res.error;
        // Reload authoritative status even on conflict; never invent a local status.
        list.reload();
      });
      actions.appendChild(button);
    });
    return tr;
  }
  list = EquipifyList.create({source:source,container:table.querySelector('tbody'),
    searchInput:document.getElementById('userSearch'),
    filters:{role:document.getElementById('userRoleFilter'),status:document.getElementById('userStatusFilter')},
    pager:document.getElementById('userPager'),countLabel:document.getElementById('userCount'),
    columns:6,perPage:10,sessionScoped:true,emptyMessage:'No operational users match these filters.',renderItem:row});
  table.querySelectorAll('[data-user-sort]').forEach(function (button) {
    button.addEventListener('click', function () {
      var direction = button.dataset.direction === 'asc' ? 'desc' : 'asc';
      table.querySelectorAll('[data-user-sort]').forEach(function (other) { delete other.dataset.direction; other.closest('th').setAttribute('aria-sort','none'); });
      button.dataset.direction = direction; button.closest('th').setAttribute('aria-sort',direction === 'asc' ? 'ascending' : 'descending');
      list.setParam('sort',button.dataset.userSort,true); list.setParam('direction',direction);
    });
  });
})();
