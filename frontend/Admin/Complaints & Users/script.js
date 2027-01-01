/* ==========================================================================
   Equipify — Complaints & Users
   Two paged lists, each with search, Role and Status filters and sortable
   Role / Status headers:

     Complaints       every complaint filed on the platform, from
                      GET /admin/complaints. Opening one shows the whole case:
                      assess it, decide on it, and suspend or ban the account
                      complained about. A notification links here with
                      ?complaint=<complaint_id>.
     Platform users   every non-admin account, live from GET /admin/users;
                      Change status goes through shared/account-status.js
                      (POST /admin/users/{id}/status).

   Needs shared/api.js, shared/list.js, shared/complaints-api.js and
   shared/account-status.js. Rows are built with createElement/textContent.
   ========================================================================== */

(function () {
  'use strict';

  var C = window.EquipifyComplaints;

  var ROLE_LABELS = {
    customer: 'Customer',
    renting_party: 'Renting party',
    freelance_worker: 'Freelance worker',
    maintenance_tech: 'Technician',
    delivery_personnel: 'Delivery personnel',
    area_manager: 'Area manager'
  };

  // ---------- Toast helper ----------
  var toastTimer;
  window.showToast = function (message) {
    var toast = document.getElementById('toast');
    if (!toast) return;
    toast.textContent = message;
    toast.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      toast.classList.remove('is-visible');
    }, 2600);
  };

  // ---------- Modal close ----------
  function closeModal(modal) {
    if (modal) modal.classList.remove('is-open');
  }
  document.querySelectorAll('[data-modal-close]').forEach(function (btn) {
    btn.addEventListener('click', function () { closeModal(btn.closest('.modal-backdrop')); });
  });
  document.querySelectorAll('.modal-backdrop').forEach(function (modal) {
    modal.addEventListener('click', function (event) {
      if (event.target === modal) closeModal(modal);
    });
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('.modal-backdrop.is-open').forEach(closeModal);
  });

  // ---------- Small DOM helpers ----------
  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function td(text, className) {
    return el('td', className, text);
  }

  /** A cell with a bold first line and a muted second line. */
  function twoLineCell(main, sub) {
    var cell = el('td');
    cell.appendChild(el('strong', null, main));
    if (sub) cell.appendChild(el('span', 'cell-muted', sub));
    return cell;
  }

  function badge(tone, label) {
    return el('span', 'badge-status badge-status--' + tone, label);
  }

  function formatDate(value) {
    if (!value) return '';
    var parsed = new Date(String(value).replace(' ', 'T'));
    if (isNaN(parsed.getTime())) return String(value);
    return parsed.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
  }

  function option(value, label) {
    var opt = document.createElement('option');
    opt.value = value;
    opt.textContent = label;
    return opt;
  }

  /**
   * Makes a table's [data-sort] header buttons drive a list's sort/dir params.
   * Clicking a column sorts it ascending, clicking it again flips the order.
   */
  function wireSortHeaders(table, getList) {
    var state = { sort: '', dir: 'asc' };
    table.querySelectorAll('[data-sort]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var key = btn.dataset.sort;
        state.dir = state.sort === key && state.dir === 'asc' ? 'desc' : 'asc';
        state.sort = key;

        table.querySelectorAll('[data-sort]').forEach(function (other) {
          var th = other.closest('th');
          var iconEl = other.querySelector('.icon');
          var active = other === btn;
          th.setAttribute('aria-sort', active ? (state.dir === 'asc' ? 'ascending' : 'descending') : 'none');
          iconEl.textContent = active ? (state.dir === 'asc' ? 'arrow_upward' : 'arrow_downward') : 'unfold_more';
        });

        var list = getList();
        if (!list) return;
        list.setParam('sort', state.sort, true);
        list.setParam('dir', state.dir);
      });
    });
  }

  // ======================================================================
  // Complaints: GET /admin/complaints
  // ======================================================================
  var complaintsTable = document.getElementById('complaintsTable');

  function fillOptions(select, choices) {
    Object.keys(choices).forEach(function (key) { select.appendChild(option(key, choices[key].label)); });
    return select;
  }

  var categoryFilter = document.getElementById('complaintCategoryFilter');
  C.CATEGORIES.forEach(function (c) { categoryFilter.appendChild(option(c.value, c.label)); });

  var complaintList = EquipifyList.create({
    endpoint: '/admin/complaints',
    container: complaintsTable.querySelector('tbody'),
    searchInput: document.getElementById('complaintSearch'),
    filters: {
      role: document.getElementById('complaintRoleFilter'),
      category: categoryFilter,
      status: fillOptions(document.getElementById('complaintStatusFilter'), C.STATUSES),
      priority: fillOptions(document.getElementById('complaintPriorityFilter'), C.PRIORITIES),
      severity: fillOptions(document.getElementById('complaintSeverityFilter'), C.SEVERITIES)
    },
    pager: document.getElementById('complaintPager'),
    countLabel: document.getElementById('complaintCount'),
    perPage: 10,
    columns: 11,
    emptyMessage: 'No complaints match these filters.',
    renderItem: complaintRow
  });
  wireSortHeaders(complaintsTable, function () { return complaintList; });

  function badgeCell(entry) {
    var cell = el('td');
    if (entry) cell.appendChild(badge(entry.tone, entry.label));
    else cell.appendChild(el('span', 'cell-muted', 'Not assessed'));
    return cell;
  }

  function complaintRow(c) {
    var tr = document.createElement('tr');
    tr.appendChild(td(c.reference));
    tr.appendChild(twoLineCell(c.complainant_name));
    tr.appendChild(td(C.ROLE_LABELS[c.complainant_role]));
    tr.appendChild(twoLineCell(c.against_name,
      C.ROLE_LABELS[c.against_role] + (c.related_ref ? ' · ' + c.related_ref : '')));
    tr.appendChild(td(C.categoryLabel(c.category)));
    tr.appendChild(td(c.subject));
    tr.appendChild(badgeCell(C.PRIORITIES[c.priority]));
    tr.appendChild(badgeCell(C.SEVERITIES[c.severity]));
    tr.appendChild(badgeCell(C.STATUSES[c.status]));
    tr.appendChild(td(formatDate(c.submitted_at)));

    var action = el('td');
    var closed = c.status === 'resolved' || c.status === 'dismissed';
    var btn = el('button', 'btn-outline btn-sm', closed ? 'View' : 'Review');
    btn.type = 'button';
    btn.addEventListener('click', function () { openCase(c.complaint_id); });
    action.appendChild(btn);
    tr.appendChild(action);
    return tr;
  }

  // ---------- One case ----------
  var complaintModal = document.getElementById('complaintModal');
  var assessForm = document.getElementById('assessForm');
  var accountForm = document.getElementById('accountForm');
  var priorityInput = fillOptions(document.getElementById('casePriority'), C.PRIORITIES);
  var severityInput = fillOptions(document.getElementById('caseSeverity'), C.SEVERITIES);
  var noteInput = document.getElementById('caseNote');
  var accountStatusInput = document.getElementById('accountStatus');
  var reasonInput = document.getElementById('accountReason');
  var caseError = document.getElementById('caseError');
  var currentId = null;

  // status -> [button, its style, the toast]
  var DECISIONS = {
    under_review: ['Mark under review', 'btn-solid', 'Complaint marked under review.'],
    escalated: ['Escalate', 'btn-outline', 'Complaint escalated.'],
    dismissed: ['Dismiss', 'btn-danger', 'Complaint dismissed.'],
    resolved: ['Resolve', 'btn-primary', 'Complaint resolved.']
  };
  var ACTIONS = {
    submitted: 'Complaint submitted',
    assessed: 'Assessment changed',
    note: 'Note added',
    contacted: 'Parties contacted',
    account_actioned: 'Account changed'
  };

  function $(id) { return document.getElementById(id); }

  function dateTime(value) {
    var parsed = new Date(String(value).replace(' ', 'T'));
    return formatDate(value) + ', ' + parsed.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
  }

  function words(status) {
    return status.replace(/_/g, ' ');
  }

  function showCaseError(text) {
    caseError.textContent = text;
    caseError.hidden = !text;
    if (text) caseError.scrollIntoView({ block: 'nearest' });
  }

  function openCase(id) {
    EquipifyApi.get('/admin/complaints/' + encodeURIComponent(id)).then(function (res) {
      if (!res.ok) {
        window.showToast(res.error);
        return;
      }
      noteInput.value = '';
      reasonInput.value = '';
      renderCase(res.data);
      complaintModal.classList.add('is-open');
      complaintModal.querySelector('.modal').scrollTop = 0;
    });
  }

  function renderCase(c) {
    currentId = c.complaint_id;
    showCaseError('');
    $('complaintModalTitle').textContent = c.reference + ' · ' + C.STATUSES[c.status].label;
    $('caseMeta').textContent = c.complainant_name + ' (' + C.ROLE_LABELS[c.complainant_role] + ') · ' +
      c.complainant_email + ' · ' + dateTime(c.submitted_at) + (c.handled_by ? ' · Handled by ' + c.handled_by : '');
    $('caseSubject').textContent = c.subject + ' · ' + C.categoryLabel(c.category);
    $('caseDetails').textContent = c.details;
    $('caseAgainst').textContent = 'Against: ' + c.against_name + ' (' + C.ROLE_LABELS[c.against_role] + ')' +
      (c.related_ref ? ' · ' + c.related_ref : '');
    $('caseEvidence').hidden = !c.has_evidence;
    $('caseEvidence').firstElementChild.href = EquipifyApi.url('/admin/complaints/' + c.complaint_id + '/evidence');
    $('caseResolution').hidden = !c.resolution;
    $('caseResolution').textContent = c.resolution ? 'Outcome: ' + c.resolution : '';

    $('caseRelatedSection').hidden = !c.related.length;
    $('caseRelated').textContent = '';
    c.related.forEach(function (work) {
      var item = el('li');
      item.appendChild(el('strong', null, work.reference));
      item.appendChild(document.createTextNode(' ' + work.title + ' · ' + words(work.status)));
      $('caseRelated').appendChild(item);
    });

    priorityInput.value = c.priority;
    severityInput.value = c.severity || '';

    $('caseActions').textContent = '';
    Object.keys(DECISIONS).forEach(function (status) {
      if (c.next_statuses.indexOf(status) === -1) return;
      var closed = c.status === 'resolved' || c.status === 'dismissed';
      var btn = el('button', DECISIONS[status][1], closed ? 'Open again' : DECISIONS[status][0]);
      btn.type = 'button';
      btn.addEventListener('click', function () { decide(status); });
      $('caseActions').appendChild(btn);
    });

    renderAccount(c);

    $('caseHistory').textContent = '';
    c.history.forEach(function (entry) {
      var item = el('li');
      item.appendChild(el('strong', null, entry.action_type === 'status_changed'
        ? C.STATUSES[entry.from_status].label + ' → ' + C.STATUSES[entry.to_status].label
        : ACTIONS[entry.action_type]));
      item.appendChild(el('span', 'cell-muted', entry.actor_name + ' · ' + dateTime(entry.created_at)));
      if (entry.note) item.appendChild(el('p', 'case-text', entry.note));
      $('caseHistory').appendChild(item);
    });
  }

  function renderAccount(c) {
    var line = $('caseAccount');
    line.textContent = '';
    accountForm.hidden = !c.sanctions.length;
    if (!c.target) {
      line.textContent = 'Not matched to an account, because the complaint has no reference that names one. ' +
        'You can still look them up under Platform users on this page.';
      return;
    }
    line.appendChild(el('strong', null, c.target.name));
    line.appendChild(document.createTextNode(' ' + c.target.email + ' '));
    line.appendChild(EquipifyAccountStatus.badge(c.target.account_status));
    if (c.status === 'submitted') {
      line.appendChild(el('span', 'case-hint', 'Mark the complaint under review first to change this account.'));
    }
    accountStatusInput.textContent = '';
    c.sanctions.forEach(function (status) {
      accountStatusInput.appendChild(option(status, EquipifyAccountStatus.label(status)));
    });
  }

  /** Sends one change, then shows the case as it is now and refreshes the lists behind it. */
  function saveCase(method, path, body, message, onSaved) {
    var buttons = complaintModal.querySelectorAll('.modal-actions button, form button');
    buttons.forEach(function (btn) { btn.disabled = true; });
    showCaseError('');
    EquipifyApi.request(method, '/admin/complaints/' + currentId + path, body).then(function (res) {
      buttons.forEach(function (btn) { btn.disabled = false; });
      if (!res.ok) {
        var details = Object.keys(res.fields).map(function (key) { return res.fields[key]; });
        showCaseError(details.length ? details.join(' ') : res.error);
        return;
      }
      if (onSaved) onSaved();
      renderCase(res.data);
      window.showToast(message);
      complaintList.reload();
    });
  }

  function decide(status) {
    var note = noteInput.value.trim();
    if (status !== 'under_review' && !note) {
      showCaseError('Write a note first.');
      noteInput.focus();
      return;
    }
    saveCase('POST', '/status', { status: status, note: note }, DECISIONS[status][2], function () { noteInput.value = ''; });
  }

  assessForm.addEventListener('submit', function (event) {
    event.preventDefault();
    saveCase('PUT', '/assessment', { priority: priorityInput.value, severity: severityInput.value || null }, 'Assessment saved.');
  });

  accountForm.addEventListener('submit', function (event) {
    event.preventDefault();
    var status = accountStatusInput.value;
    if (!reasonInput.value.trim()) {
      showCaseError('Give a reason for changing this account.');
      reasonInput.focus();
      return;
    }
    saveCase('POST', '/account', { status: status, reason: reasonInput.value },
      'The account is now ' + EquipifyAccountStatus.label(status).toLowerCase() + '.', function () {
        reasonInput.value = '';
        userList.reload();
      });
  });

  var linked = new URLSearchParams(window.location.search).get('complaint') || '';
  if (/^[1-9]\d*$/.test(linked)) openCase(linked);
  // ======================================================================
  // Platform users (real: GET /admin/users)
  // ======================================================================
  var usersTable = document.getElementById('usersTable');

  var userList = EquipifyList.create({
    endpoint: '/admin/users',
    container: usersTable.querySelector('tbody'),
    searchInput: document.getElementById('userSearch'),
    filters: {
      role: document.getElementById('userRoleFilter'),
      status: document.getElementById('userStatusFilter')
    },
    pager: document.getElementById('userPager'),
    countLabel: document.getElementById('userCount'),
    perPage: 10,
    columns: 6,
    emptyMessage: 'No users match these filters.',
    renderItem: userRow
  });
  wireSortHeaders(usersTable, function () { return userList; });

  function userRow(u) {
    var tr = document.createElement('tr');
    // A renting party is known by its business; the person is the contact.
    tr.appendChild(u.business_name
      ? twoLineCell(u.business_name, u.full_name)
      : twoLineCell(u.full_name));
    tr.appendChild(td(u.email));
    tr.appendChild(td(ROLE_LABELS[u.role] || u.role));

    var status = el('td');
    status.appendChild(EquipifyAccountStatus.badge(u.account_status));
    if (u.status_reason) status.appendChild(el('span', 'cell-muted', u.status_reason));
    tr.appendChild(status);

    tr.appendChild(td(formatDate(u.created_at)));

    var action = el('td');
    var btn = el('button', 'btn-outline btn-sm', 'Change status');
    btn.type = 'button';
    btn.addEventListener('click', function () {
      EquipifyAccountStatus.open(u, function () { userList.reload(); });
    });
    action.appendChild(btn);
    tr.appendChild(action);
    return tr;
  }
})();
