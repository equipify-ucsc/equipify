/* ==========================================================================
   Equipify — Area Manager Dashboard
   The trips, staff and vehicles of the manager's area as they are now, and the
   deliveries completed over the chosen period. Mobile navigation lives in
   ../../shared/script.js, the chart in ../../shared/charts.js.

   GET /area-manager/dashboard?period=7d|30d|12m
   ========================================================================== */

(function () {
  'use strict';

  var status = document.getElementById('dashboardStatus');
  var content = document.getElementById('dashboardContent');
  var period = document.getElementById('periodSelect');

  function $(id) { return document.getElementById(id); }

  function count(value) { return value.toLocaleString('en-LK'); }

  function toast(text) {
    var box = $('toast');
    box.textContent = text;
    box.classList.add('is-visible');
    clearTimeout(toast.timer);
    toast.timer = setTimeout(function () { box.classList.remove('is-visible'); }, 2600);
  }

  /** "3 of 4" and its bar. */
  function meter(name, part, whole, note) {
    $(name + 'Count').textContent = count(part) + ' of ' + count(whole);
    $(name + 'Bar').style.width = (whole ? part / whole * 100 : 0) + '%';
    if (note !== undefined) $(name + 'Note').textContent = note;
  }

  function render(data) {
    $('areaNote').hidden = data.area !== null;
    $('areaName').textContent = data.area === null ? 'Your staff and vehicles.' : data.area + ': deliveries, staff and vehicles.';
    ['today', 'active', 'late', 'pending', 'failed'].forEach(function (name) {
      $(name + 'Trips').textContent = count(data.deliveries[name]);
    });
    meter('people', data.people.available, data.people.total, count(data.people.out) + ' out with a delivery now');
    meter('technicians', data.technicians.available, data.technicians.total);
    meter('vehicles', data.vehicles.available, data.vehicles.total,
      count(data.vehicles.in_use) + ' in use, ' + count(data.vehicles.maintenance) + ' in maintenance');
    EquipifyCharts.columns($('chartDelivered'), { label: 'Deliveries completed', points: data.delivered, format: count });
  }

  // Only the reply for the period now chosen may fill the page.
  var asked = 0;
  function load() {
    var id = ++asked;
    content.classList.add('is-loading');
    return EquipifyApi.query('/area-manager/dashboard', { period: period.value }).then(function (res) {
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

  period.addEventListener('change', load);
  $('refreshBtn').addEventListener('click', function () {
    load().then(function (done) { if (done) toast('Dashboard refreshed.'); });
  });
  load();

  // ---------- Stub links (sections not built yet) ----------
  document.querySelectorAll('.is-stub').forEach(function (link) {
    link.addEventListener('click', function (event) {
      event.preventDefault();
      toast((link.getAttribute('data-stub-label') || 'This section') + ' is coming soon.');
    });
  });
})();
