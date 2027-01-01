/* ==========================================================================
   Equipify — Admin Dashboard
   How the platform is now, and what happened over the chosen period. Mobile
   navigation lives in ../../shared/script.js, the charts in ../../shared/charts.js.

   GET /admin/dashboard?period=7d|30d|12m
   ========================================================================== */

(function () {
  'use strict';

  var ROLES = {
    customer: 'Customers',
    renting_party: 'Renting parties',
    freelance_worker: 'Freelance workers',
    maintenance_tech: 'Technicians',
    delivery_personnel: 'Delivery personnel',
    area_manager: 'Area managers',
    admin: 'Admins'
  };
  var RENTALS = {
    requested: 'Requested',
    accepted: 'Accepted',
    agreement_signed: 'Agreement signed',
    paid: 'Paid, not handed over',
    active: 'Active',
    overdue: 'Overdue',
    returned: 'Returned',
    closed: 'Closed',
    rejected: 'Rejected',
    cancelled: 'Cancelled',
    expired: 'Expired'
  };
  var DOCUMENTS = {
    nic: 'NIC',
    driving_license: 'Driving licence',
    business_registration: 'Business registration',
    professional_certificate: 'Professional certificate',
    other: 'Other document'
  };
  // what happened -> its wording, and status -> [label, badge style]
  var ACTIVITY = {
    document: {
      text: function (row) { return 'Document submitted: ' + DOCUMENTS[row.about]; },
      statuses: { pending: ['Pending', 'pending'], verified: ['Verified', 'active'], rejected: ['Rejected', 'rejected'] }
    },
    complaint: {
      text: function (row) { return 'Complaint filed: ' + row.about; },
      statuses: {
        submitted: ['Submitted', 'pending'], under_review: ['Under review', 'completed'], escalated: ['Escalated', 'rejected'],
        resolved: ['Resolved', 'active'], dismissed: ['Dismissed', 'draft']
      }
    },
    rental: {
      text: function (row) { return 'Rental ' + row.about; },
      statuses: { requested: ['Requested', 'pending'], paid: ['Paid', 'active'], closed: ['Closed', 'completed'] }
    },
    user: {
      text: function (row) { return 'New account: ' + ROLES[row.about].replace(/ies$/, 'y').replace(/s$/, '').toLowerCase(); },
      statuses: {
        active: ['Active', 'active'], suspended: ['Suspended', 'pending'],
        banned: ['Banned', 'rejected'], deactivated: ['Deactivated', 'rejected']
      }
    }
  };

  var status = document.getElementById('dashboardStatus');
  var content = document.getElementById('dashboardContent');
  var period = document.getElementById('periodSelect');

  function $(id) { return document.getElementById(id); }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function count(value) { return value.toLocaleString('en-LK'); }

  function lkr(value) {
    return 'LKR ' + value.toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function dateTime(timestamp) {
    return new Date(timestamp.replace(' ', 'T')).toLocaleString('en-GB', {
      day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit'
    });
  }

  /** One labelled bar for each entry, all on the scale of the largest. */
  function bars(box, totals, labels) {
    var keys = Object.keys(labels);
    var most = Math.max.apply(null, keys.map(function (key) { return totals[key]; }).concat(1));
    box.textContent = '';
    keys.forEach(function (key) {
      var row = el('li', 'progress-row');
      var head = el('div', 'progress-row-head');
      head.appendChild(el('span', null, labels[key]));
      head.appendChild(el('strong', null, count(totals[key])));
      row.appendChild(head);
      var track = el('div', 'progress');
      var fill = el('span');
      fill.style.width = (totals[key] / most * 100) + '%';
      track.appendChild(fill);
      row.appendChild(track);
      box.appendChild(row);
    });
  }

  function activityRow(row) {
    var kind = ACTIVITY[row.kind];
    var tr = el('tr');
    tr.appendChild(el('td', null, kind.text(row)));
    tr.appendChild(el('td', null, row.who));
    tr.appendChild(el('td', null, dateTime(row.happened_at)));
    var cell = el('td');
    cell.appendChild(el('span', 'badge-status badge-status--' + kind.statuses[row.status][1], kind.statuses[row.status][0]));
    tr.appendChild(cell);
    return tr;
  }

  function render(data) {
    $('statUsers').textContent = count(data.users.total);
    $('statRentals').textContent = count(data.rentals.on_rent);
    $('noteRentals').textContent = count(data.rentals.awaiting_handover) + ' paid and waiting for handover';
    $('statDocuments').textContent = count(data.pending_documents);
    $('statComplaints').textContent = count(data.complaints.open);
    $('noteComplaints').textContent = count(data.complaints.high) + ' high priority';
    bars($('usersByRole'), data.users.by_role, ROLES);
    bars($('rentalsByStatus'), data.rentals.by_status, RENTALS);

    $('moneyFees').textContent = lkr(data.money.fees_lkr);
    $('moneyCommission').textContent = lkr(data.money.commission_lkr);
    $('moneyDelivery').textContent = lkr(data.money.delivery_fees_lkr);
    EquipifyCharts.columns($('chartIncome'), { label: 'Equipify income', points: data.trends.income, format: lkr });
    EquipifyCharts.columns($('chartRentals'), { label: 'New rental requests', points: data.trends.rentals, format: count });
    EquipifyCharts.columns($('chartUsers'), { label: 'New accounts', points: data.trends.users, format: count });
    EquipifyCharts.columns($('chartComplaints'), { label: 'New complaints', points: data.trends.complaints, format: count });

    $('activityRows').replaceChildren.apply($('activityRows'), data.activity.map(activityRow));
  }

  // Only the reply for the period now chosen may fill the page.
  var asked = 0;
  function load() {
    var id = ++asked;
    content.classList.add('is-loading');
    return EquipifyApi.query('/admin/dashboard', { period: period.value }).then(function (res) {
      if (id !== asked) return false;
      content.classList.remove('is-loading');
      status.hidden = res.ok;
      status.textContent = res.error;
      if (!res.ok) return false;
      content.hidden = false;
      render(res.data);
      return true;
    });
  }

  var toastTimer;
  function toast(text) {
    var box = $('toast');
    box.textContent = text;
    box.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { box.classList.remove('is-visible'); }, 2600);
  }

  period.addEventListener('change', load);
  $('refreshBtn').addEventListener('click', function () {
    load().then(function (done) { if (done) toast('Dashboard refreshed.'); });
  });
  load();
})();
