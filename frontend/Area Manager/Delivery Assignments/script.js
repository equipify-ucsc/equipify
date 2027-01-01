/* ==========================================================================
   Equipify — Delivery Assignments (Area Manager)
   The deliveries of this manager's area, and who makes each one with which
   vehicle. Mobile navigation lives in ../../shared/script.js.

   GET  /area-manager/deliveries?status=&q=&trip_type=&person=&vehicle=&from=&to=&page=
   GET  /area-manager/deliveries/{id}/options?scheduled_at=&scheduled_end_at=
   POST /area-manager/deliveries/{id}/assign
        {vehicle_id, delivery_personnel_id, scheduled_at, scheduled_end_at}
   POST /area-manager/deliveries/{id}/cancel  {reason}

   The server says which vehicles and people are free in a time window, and
   checks again when one is assigned; this page only draws that.

   A notification links here with ?q=<reference> or ?status=<status>.
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;

  // status -> [label, badge style]
  var STATUSES = {
    pending: ['Pending', 'pending'],
    assigned: ['Assigned', 'active'],
    picked_up: ['Picked Up', 'active'],
    in_transit: ['In Transit', 'active'],
    delivered: ['Delivered', 'completed'],
    failed: ['Failed', 'rejected'],
    cancelled: ['Cancelled', 'draft']
  };
  var VEHICLE_TYPES = {
    van: 'Van', pickup: 'Pickup', lorry: 'Lorry', truck: 'Truck', flatbed: 'Flatbed', low_bed_trailer: 'Low-bed trailer'
  };
  var fieldId = 0; // makes each form field's id unique

  // ---------- Small builders ----------
  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function icon(name, className) {
    var span = el('span', className || 'icon', name);
    span.setAttribute('aria-hidden', 'true');
    return span;
  }

  function button(className, text, onClick) {
    var btn = el('button', className, text);
    btn.type = onClick ? 'button' : 'submit';
    if (onClick) btn.addEventListener('click', onClick);
    return btn;
  }

  function badge(text, style) {
    return el('span', 'badge-status badge-status--' + style, text);
  }

  /** A labelled control with a line for its error. */
  function field(labelText, control, className) {
    var wrap = el('div', 'form-field' + (className ? ' ' + className : ''));
    control.id = 'field-' + (++fieldId);
    var label = el('label', null, labelText);
    label.htmlFor = control.id;
    var error = el('span', 'field-error');
    error.id = control.id + '-error';
    control.setAttribute('aria-describedby', error.id);
    wrap.appendChild(label);
    wrap.appendChild(control);
    wrap.appendChild(error);
    return { wrap: wrap, control: control, error: error };
  }

  function input(type, value) {
    var node = el('input', 'select-field');
    node.type = type;
    node.value = value;
    return node;
  }

  /** '2026-11-04 08:00:00' -> '8:00 AM' */
  function clock(timestamp) {
    var hour = Number(timestamp.slice(11, 13));
    return (hour % 12 || 12) + timestamp.slice(13, 16) + (hour < 12 ? ' AM' : ' PM');
  }

  function windowText(delivery) {
    var from = delivery.scheduled_at;
    var to = delivery.scheduled_end_at;
    var sameDay = from.slice(0, 10) === to.slice(0, 10);
    return Timing.formatDate(from.slice(0, 10)) + ', ' + clock(from) + ' to ' +
      (sameDay ? '' : Timing.formatDate(to.slice(0, 10)) + ', ') + clock(to);
  }

  var toastTimer;
  function toast(message) {
    var box = document.getElementById('toast');
    box.textContent = message;
    box.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { box.classList.remove('is-visible'); }, 2600);
  }

  // ---------- Cards ----------
  function routeItem(term, lines) {
    var wrap = el('div');
    wrap.appendChild(el('dt', null, term));
    lines.forEach(function (line) { wrap.appendChild(el('dd', null, line)); });
    return wrap;
  }

  function summaryText(delivery) {
    var line = el('p', 'assignment-summary-text');
    var isReturn = delivery.trip_type === 'return';
    if (delivery.status === 'pending') {
      line.textContent = 'Nobody is assigned yet.';
    } else if (delivery.status === 'cancelled') {
      line.textContent = 'Cancelled: ' + delivery.cancel_reason;
    } else if (delivery.status === 'failed') {
      line.textContent = delivery.delivery_person.name + (isReturn ? ' could not bring it back: ' : ' could not deliver it: ') + delivery.failure_reason;
    } else {
      line.appendChild(el('strong', null, delivery.delivery_person.name));
      line.appendChild(document.createTextNode(' with vehicle '));
      line.appendChild(el('strong', null, delivery.vehicle.plate_number));
      line.appendChild(document.createTextNode(' · ' + windowText(delivery)));
    }
    return line;
  }

  function renderCard(delivery) {
    var status = STATUSES[delivery.status];
    var card = el('article', 'assignment-card card');

    var head = el('div', 'assignment-head');
    var symbol = el('div', 'assignment-icon');
    symbol.appendChild(icon('local_shipping'));
    head.appendChild(symbol);
    var info = el('div', 'assignment-info');
    info.appendChild(el('h3', 'assignment-title', delivery.delivery_ref + ' · ' + delivery.equipment +
      (delivery.units > 1 ? ' × ' + delivery.units : '') + ' for ' + delivery.customer_name));
    var ended = delivery[delivery.status + '_at']; // only delivered, failed and cancelled have one
    info.appendChild(el('p', 'assignment-meta', (delivery.trip_type === 'return' ? 'Return' : 'Delivery') + ' for rental ' +
      delivery.rental_ref + ' · due ' + Timing.formatDate(delivery.due_date) +
      (ended ? ' · ' + status[0].toLowerCase() + ' ' + Timing.formatDate(ended.slice(0, 10)) : '')));
    head.appendChild(info);
    var badges = el('div', 'assignment-badges');
    if (delivery.is_late) badges.appendChild(badge('Late', 'rejected'));
    badges.appendChild(badge(status[0], status[1]));
    head.appendChild(badges);
    card.appendChild(head);

    var body = el('div', 'assignment-body');
    var route = el('dl', 'assignment-route');
    route.appendChild(routeItem('Pick up', [delivery.pickup_name, delivery.pickup_address + ', ' + delivery.pickup_district]));
    route.appendChild(routeItem('Drop off', [delivery.dropoff_name, delivery.dropoff_address + ', ' + delivery.dropoff_district]));
    route.appendChild(routeItem('Contact on site', [delivery.contact_name, delivery.contact_phone]));
    body.appendChild(route);

    var summary = el('div', 'assignment-summary');
    summary.appendChild(summaryText(delivery));
    body.appendChild(summary);

    var panel = el('div', 'assignment-panel');
    panel.hidden = true;
    var actions = el('div', 'form-actions');
    if (delivery.actions.can_assign) {
      actions.appendChild(button(delivery.status === 'assigned' ? 'btn-outline btn-sm' : 'btn-primary btn-sm',
        { pending: 'Assign', assigned: 'Reassign' }[delivery.status] || 'Plan Again',
        function () { openPanel(panel, assignForm(delivery, panel)); }));
    }
    if (delivery.actions.can_cancel) {
      actions.appendChild(button('btn-outline btn-sm', 'Cancel Delivery',
        function () { openPanel(panel, cancelForm(delivery, panel)); }));
    }
    if (actions.childNodes.length) summary.appendChild(actions);
    body.appendChild(panel);
    card.appendChild(body);
    return card;
  }

  // ---------- Forms, opened inside the card ----------
  function openPanel(panel, form) {
    panel.replaceChildren(form);
    panel.hidden = false;
    form.querySelector('input, select').focus();
  }

  function closePanel(panel) {
    panel.replaceChildren();
    panel.hidden = true;
  }

  function assignForm(delivery, panel) {
    var today = Timing.toISODate(new Date());
    var planned = delivery.status === 'assigned';
    var form = el('form', 'assignment-form');
    form.noValidate = true;

    var date = field('Date', input('date', planned
      ? delivery.scheduled_at.slice(0, 10)
      : (delivery.due_date > today ? delivery.due_date : today)), 'form-field--short');
    var from = field('From', input('time', planned ? delivery.scheduled_at.slice(11, 16) : '08:00'), 'form-field--short');
    var to = field('To', input('time', planned ? delivery.scheduled_end_at.slice(11, 16) : '12:00'), 'form-field--short');
    var person = field('Delivery person', el('select', 'select-field'));
    var vehicle = field('Vehicle', el('select', 'select-field'));
    [date, from, to, person, vehicle].forEach(function (f) { form.appendChild(f.wrap); });

    var error = el('p', 'field-error');
    error.setAttribute('role', 'alert');
    var submit = button('btn-primary btn-sm', planned ? 'Save Changes' : 'Assign');
    var actions = el('div', 'form-actions');
    actions.appendChild(submit);
    actions.appendChild(button('btn-outline btn-sm', 'Close', function () { closePanel(panel); }));
    form.appendChild(error);
    form.appendChild(actions);

    function plan() {
      return {
        scheduled_at: date.control.value + ' ' + from.control.value,
        scheduled_end_at: date.control.value + ' ' + to.control.value
      };
    }

    function showErrors(res) {
      from.error.textContent = res.fields.scheduled_at || '';
      to.error.textContent = res.fields.scheduled_end_at || '';
      person.error.textContent = res.fields.delivery_personnel_id || '';
      vehicle.error.textContent = res.fields.vehicle_id || '';
      error.textContent = !res.ok && !Object.keys(res.fields).length ? res.error : '';
    }

    /** Fills a select, keeping what was chosen if it is still free. */
    function fill(select, items, emptyText, idOf, labelOf, wanted) {
      var free = 0;
      select.replaceChildren();
      items.forEach(function (item) {
        var option = el('option', null, labelOf(item) + (item.problem ? ' (' + item.problem.toLowerCase() + ')' : ''));
        option.value = idOf(item);
        option.disabled = item.problem !== null;
        if (!option.disabled) free++;
        select.appendChild(option);
      });
      var first = el('option', null, free ? 'Choose…' : emptyText);
      first.value = '';
      select.insertBefore(first, select.firstChild);
      select.value = String(wanted || '');
      if (!select.value || select.selectedOptions[0].disabled) select.value = '';
    }

    // Only the reply for the window now in the form may fill the lists.
    var asked = 0;
    function loadOptions() {
      var id = ++asked;
      submit.disabled = true;
      EquipifyApi.query('/area-manager/deliveries/' + delivery.delivery_id + '/options', plan()).then(function (res) {
        if (id !== asked) return;
        showErrors(res);
        var data = res.ok ? res.data : { people: [], vehicles: [] };
        fill(person.control, data.people, 'Nobody is free then',
          function (p) { return p.user_id; },
          function (p) { return p.name + ' · licence ' + p.license_class; },
          person.control.value || (planned && delivery.delivery_person.user_id));
        fill(vehicle.control, data.vehicles, 'No vehicle is free then',
          function (v) { return v.vehicle_id; },
          function (v) { return v.plate_number + ' · ' + VEHICLE_TYPES[v.vehicle_type] + ', ' + v.max_load_kg.toLocaleString('en-LK') + ' kg'; },
          vehicle.control.value || (planned && delivery.vehicle.vehicle_id));
        submit.disabled = !res.ok;
      });
    }
    [date, from, to].forEach(function (f) { f.control.addEventListener('change', loadOptions); });
    loadOptions();

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (submit.disabled) return;
      submit.disabled = true;
      var body = plan();
      body.vehicle_id = Number(vehicle.control.value);
      body.delivery_personnel_id = Number(person.control.value);
      EquipifyApi.post('/area-manager/deliveries/' + delivery.delivery_id + '/assign', body).then(function (res) {
        submit.disabled = false;
        if (res.ok) {
          toast(res.data.delivery_ref + ' is assigned to ' + res.data.delivery_person.name + '.');
          list.reload();
          return;
        }
        showErrors(res);
        if (res.status === 409 && !Object.keys(res.fields).length) {
          toast(res.error); // it has moved on: nothing left to assign here
          list.reload();
        }
      });
    });
    return form;
  }

  function cancelForm(delivery, panel) {
    var form = el('form', 'assignment-form');
    form.noValidate = true;
    var reason = field('Why are you cancelling it? The customer is told.', input('text', ''));
    reason.control.maxLength = 255;
    reason.error.setAttribute('role', 'alert');
    form.appendChild(reason.wrap);
    var submit = button('btn-danger btn-sm', 'Cancel Delivery');
    var actions = el('div', 'form-actions');
    actions.appendChild(submit);
    actions.appendChild(button('btn-outline btn-sm', 'Keep It', function () { closePanel(panel); }));
    form.appendChild(actions);

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (submit.disabled) return;
      submit.disabled = true;
      EquipifyApi.post('/area-manager/deliveries/' + delivery.delivery_id + '/cancel', { reason: reason.control.value }).then(function (res) {
        submit.disabled = false;
        if (!res.ok && res.status !== 409) {
          reason.error.textContent = res.fields.reason || res.error;
          return;
        }
        toast(res.ok ? res.data.delivery_ref + ' is cancelled.' : res.error);
        list.reload();
      });
    });
    return form;
  }

  // ---------- List and filter ----------
  var tabs = document.querySelectorAll('.filter-tab');

  function markTab(status) {
    tabs.forEach(function (tab) {
      var active = tab.getAttribute('data-filter') === status;
      tab.classList.toggle('is-active', active);
      tab.setAttribute('aria-selected', String(active));
    });
  }

  var link = new URLSearchParams(window.location.search);
  var wanted = link.get('status') || '';
  if (!STATUSES[wanted]) wanted = '';
  markTab(wanted);

  var searchInput = document.getElementById('filterSearch');
  var filters = {
    person: document.getElementById('filterPerson'),
    vehicle: document.getElementById('filterVehicle'),
    trip_type: document.getElementById('filterTrip'),
    from: document.getElementById('filterFrom'),
    to: document.getElementById('filterTo')
  };
  searchInput.value = link.get('q') || '';

  /** Everybody and everything in the area, whoever has made a trip and who has not. */
  function fillFilter(select, path, valueOf, labelOf) {
    EquipifyApi.get(path).then(function (res) {
      (res.ok ? res.data : []).forEach(function (item) {
        var option = el('option', null, labelOf(item));
        option.value = valueOf(item);
        select.appendChild(option);
      });
    });
  }
  fillFilter(filters.person, '/area-manager/delivery-personnel',
    function (p) { return p.user_id; }, function (p) { return p.full_name; });
  fillFilter(filters.vehicle, '/area-manager/vehicles',
    function (v) { return v.vehicle_id; }, function (v) { return v.plate_number + (v.retired ? ' (retired)' : ''); });

  var list = EquipifyList.create({
    endpoint: '/area-manager/deliveries',
    container: document.getElementById('assignmentList'),
    pager: document.getElementById('assignmentPager'),
    extraParams: { status: wanted },
    searchInput: searchInput,
    filters: filters,
    emptyMessage: 'No deliveries here.',
    renderItem: renderCard,
    onLoad: function (data) {
      document.getElementById('areaNote').hidden = data.area !== null;
      tabs.forEach(function (tab) {
        var n = data.counts[tab.getAttribute('data-filter') || 'all'];
        tab.querySelector('.filter-tab__count').textContent = n ? '(' + n + ')' : '';
      });
    }
  });

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      var status = tab.getAttribute('data-filter');
      markTab(status);
      list.setParam('status', status);
    });
  });

  var filterBar = document.getElementById('filterBar');
  filterBar.addEventListener('submit', function (event) { event.preventDefault(); }); // it filters as you type
  filterBar.addEventListener('reset', function () {
    Object.keys(filters).forEach(function (name) { list.setFilter(name, '', true); });
    searchInput.value = '';
    searchInput.dispatchEvent(new Event('input')); // loads the list once, with everything cleared
  });

  document.getElementById('refreshBtn').addEventListener('click', function () {
    list.reload().then(function () { toast('Deliveries refreshed.'); });
  });

  // ---------- Stub links (sections not built yet) ----------
  document.querySelectorAll('.is-stub').forEach(function (link) {
    link.addEventListener('click', function (event) {
      event.preventDefault();
      toast((link.getAttribute('data-stub-label') || 'This section') + ' is coming soon.');
    });
  });
})();
