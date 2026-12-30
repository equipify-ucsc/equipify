(function () {
  'use strict';
  var queue = document.getElementById('returnQueue');
  var list = document.querySelector('.assignment-list'), page = 1, status = '', busy = false, generation = 0, stopped = false;
  var previous = document.getElementById('deliveryPrevious'), next = document.getElementById('deliveryNext');
  var pageLabel = document.getElementById('deliveryPage'), summary = document.getElementById('deliverySummary');
  var refresh = document.getElementById('refreshBtn'), filters = document.querySelectorAll('.filter-tab');
  var failureSupported = false, assignmentSupported = false, dialog = null, dialogEpoch = 0, notice = null, serverTime = '';
  var queryForm = document.getElementById('deliveryFilters'), viewTabs = document.querySelectorAll('.delivery-view-tab');
  var liveStatus = document.getElementById('deliveryLiveStatus'), query = {}, pollTimer = null;
  var requestedView = new URLSearchParams(window.location.search).get('view');
  var view = ['all','active','history','returns'].includes(requestedView) ? requestedView : 'all';
  var requestedSearch = new URLSearchParams(window.location.search).get('q');
  if (requestedSearch && requestedSearch.length <= 100) { query.q = requestedSearch; if (queryForm) queryForm.elements.q.value = requestedSearch; }
  var statuses = {
    pending: 'Pending', assigned: 'Assigned', in_transit: 'In transit', delivered: 'Delivered', cancelled: 'Cancelled', failed: 'Failed'
  };
  function element(tag, className, text) {
    var node = document.createElement(tag); node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  }
  function icon(name) {
    var paths = {
      truck: 'M3 6h11v11H3zM14 10h4l3 4v3h-7M7 17a2 2 0 1 0 0 4 2 2 0 0 0 0-4m11 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4',
      pickup: 'M12 21s7-6 7-12a7 7 0 0 0-14 0c0 6 7 12 7 12ZM9 9h6m-3-3v6',
      dropoff: 'M12 21s7-6 7-12a7 7 0 0 0-14 0c0 6 7 12 7 12Zm-3-12 2 2 4-4',
      calendar: 'M4 5h16v16H4zM4 10h16M8 3v4m8-4v4',
      empty: 'M4 5h16v14H4zM4 13h4l2 3h4l2-3h4',
      error: 'M12 3 2 21h20L12 3ZM12 9v5m0 3v1'
    };
    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.8'); svg.setAttribute('stroke-linecap', 'round'); svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true'); svg.setAttribute('focusable', 'false');
    var path = document.createElementNS('http://www.w3.org/2000/svg', 'path'); path.setAttribute('d', paths[name]);
    svg.append(path); return svg;
  }
  function active() { return !stopped && !document.hidden && document.contains(list); }
  function clear() {
    queue.replaceChildren();
    closeDialog();
    if (notice) { notice.remove(); notice = null; }
    generation++; busy = false; list.replaceChildren(); list.setAttribute('aria-busy', 'false');
    previous.disabled = next.disabled = true;
    if (refresh) refresh.disabled = true;
    if (pageLabel) pageLabel.textContent = '';
    if (summary) summary.textContent = '';
    if (queryForm) {
      updateOptions(queryForm.elements.personnel_id, [], 'user_id', 'full_name', 'All personnel');
      updateOptions(queryForm.elements.vehicle_id, [], 'vehicle_id', 'plate_number', 'All vehicles');
    }
  }
  function stop() { stopped = true; clearInterval(pollTimer); clear(); if (queryForm) queryForm.reset(); if (liveStatus) liveStatus.textContent = ''; }
  EquipifyApi.onSessionChange(stop);
  document.addEventListener('visibilitychange', function () { clear(); if (active()) load(page); });
  window.addEventListener('pagehide', stop);
  window.addEventListener('pageshow', function (event) { if (event.persisted) window.location.reload(); });

  function setFilter(value) {
    if (busy || !active()) return;
    status = value;
    filters.forEach(function (tab) {
      var selected = tab.dataset.filter === (value || 'all');
      tab.classList.toggle('is-active', selected); tab.setAttribute('aria-pressed', String(selected));
    });
    return load(1);
  }
  function showState(kind, heading, message) {
    var row = element('li', 'delivery-state delivery-state--' + kind);
    row.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    var symbol = element('span', kind === 'loading' ? 'delivery-spinner' : 'delivery-state-icon');
    symbol.setAttribute('aria-hidden', 'true');
    if (kind !== 'loading') symbol.append(icon(kind === 'error' ? 'error' : 'empty'));
    row.append(symbol, element('h2', 'delivery-state-title', heading), element('p', 'delivery-state-description', message));
    if (kind === 'error' || (kind === 'empty' && status)) {
      var retry = element('button', 'delivery-state-button', kind === 'error' ? 'Try again' : 'View all deliveries');
      retry.type = 'button'; retry.onclick = function () { return kind === 'error' ? load(page) : setFilter(''); };
      row.append(retry);
    }
    list.replaceChildren(row);
  }
  function locationBlock(label, address, kind) {
    var block = element('div', 'delivery-location'), symbol = element('span', 'delivery-location-icon delivery-location-icon--' + kind);
    symbol.append(icon(kind));
    var text = element('div', 'delivery-location-text');
    text.append(element('p', 'delivery-label', label), element('p', 'delivery-address', address || 'Address not provided'));
    block.append(symbol, text); return block;
  }
  function deliveryCard(delivery) {
    var card = element('li', 'delivery-card'), header = element('div', 'delivery-card-header');
    var identity = element('div', 'delivery-identity'), symbol = element('span', 'delivery-truck');
    symbol.append(icon('truck'));
    var titles = element('div', 'delivery-titles');
    titles.append(element('h2', 'delivery-title', 'Delivery #' + delivery.delivery_id));
    titles.append(element('p', 'delivery-reference', delivery.related_reference ? 'Reference ' + delivery.related_reference : 'No reference provided'));
    identity.append(symbol, titles);
    var statusKey = Object.prototype.hasOwnProperty.call(statuses, delivery.status) ? delivery.status : 'unknown';
    var badge = element('span', 'delivery-status delivery-status--' + statusKey);
    var dot = element('span', 'delivery-status-dot'); dot.setAttribute('aria-hidden', 'true');
    badge.append(dot, element('span', '', statuses[statusKey] || 'Status unavailable'));
    header.append(identity, badge);
    var route = element('div', 'delivery-route');
    route.append(locationBlock('Pickup location', delivery.pickup_address, 'pickup'), locationBlock('Drop-off location', delivery.delivery_address, 'dropoff'));
    var schedule = element('div', 'delivery-schedule'), calendar = element('span', 'delivery-calendar');
    calendar.append(icon('calendar')); schedule.append(calendar, element('span', 'delivery-schedule-label', 'Scheduled'));
    if (delivery.scheduled_at) {
      var date = new Date(String(delivery.scheduled_at).replace(' ', 'T') + '+05:30'), time = element('time', 'delivery-scheduled-time');
      time.textContent = isNaN(date.getTime()) ? String(delivery.scheduled_at) : date.toLocaleString(undefined, {timeZone: 'Asia/Colombo', year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit'}) + ' (Sri Lanka)';
      if (!isNaN(date.getTime())) time.setAttribute('datetime', date.toISOString());
      schedule.append(time);
    } else schedule.append(element('span', 'delivery-unscheduled', 'Not scheduled'));
    card.append(header, route, schedule);
    var timestamps = element('div', 'delivery-resources');
    timestamps.append(element('p', '', 'Last updated: ' + (delivery.updated_at || 'Unknown') + (delivery.updated_at ? ' (Sri Lanka)' : '')));
    if (delivery.status === 'delivered') timestamps.append(element('p', '', 'Completed: ' + (delivery.completed_at || 'Unknown: legacy completion has no audit timestamp') + (delivery.completed_at ? ' (Sri Lanka)' : '')));
    card.append(timestamps);
    var deadline=element('div','delivery-resources');
    deadline.append(element('p','',delivery.completion_deadline ? 'Completion deadline: '+delivery.completion_deadline+' (Sri Lanka)' : 'Deadline unavailable'));
    if(delivery.late_at)deadline.append(element('p',delivery.is_late?'delivery-feedback--error':'',delivery.is_late ? 'Late: deadline and '+delivery.grace_minutes+'-minute grace elapsed.' : 'Late boundary: '+delivery.late_at+' (Sri Lanka; '+delivery.grace_minutes+'-minute grace).'));
    card.append(deadline);
    if (assignmentSupported) {
      var resources = element('div', 'delivery-resources');
      resources.append(element('p', '', 'Personnel: ' + (delivery.delivery_personnel_name || 'Not reserved')));
      resources.append(element('p', '', 'Vehicle: ' + (delivery.vehicle_plate || (delivery.vehicle_id ? '#' + delivery.vehicle_id : 'Not reserved'))));
      if (delivery.scheduled_end_at) resources.append(element('p', '', 'Scheduled end: ' + delivery.scheduled_end_at + ' (Sri Lanka)'));
      if (delivery.status === 'pending') resources.append(element('p', 'delivery-resource-note', delivery.delivery_personnel_id ? 'Personnel reserved · vehicle confirmation pending' : 'Personnel and vehicle confirmation pending'));
      card.append(resources);
      if (delivery.status === 'pending' || delivery.status === 'assigned') {
        var actions = element('div', 'delivery-assignment-actions');
        actions.append(actionButton(delivery.delivery_personnel_id ? 'Reassign / reschedule' : 'Reserve resources', function () { openDialog(delivery, false, this); }));
        actions.append(actionButton('Cancel delivery', function () { openDialog(delivery, true, this); }, 'delivery-action--danger'));
        card.append(actions);
      }
      if (delivery.status === 'assigned' || delivery.status === 'in_transit') {
        var lifecycleActions = element('div', 'delivery-assignment-actions');
        var targetStatus = delivery.status === 'assigned' ? 'in_transit' : 'delivered';
        lifecycleActions.append(actionButton(delivery.status === 'assigned' ? 'Start delivery' : 'Complete delivery', function () { openDialog(delivery, false, this, targetStatus); }));
        if (failureSupported && delivery.status === 'in_transit') {
          lifecycleActions.append(actionButton('Report failure', function () {
            openDialog(delivery, false, this, 'failed');
          }, 'delivery-action--danger'));
        }
        card.append(lifecycleActions);
      }
    }
    return card;
  }

  function actionButton(label, handler, extra) {
    var button = element('button', 'delivery-action ' + (extra || ''), label);
    button.type = 'button'; button.onclick = handler; return button;
  }
  function closeDialog() {
    dialogEpoch++;
    if (dialog) { var old = dialog; dialog = null; old.close(); old.remove(); }
  }
  function message(text, error) {
    if (!notice) { notice = element('p', 'delivery-feedback'); list.parentNode.insertBefore(notice, list); }
    notice.className = 'delivery-feedback' + (error ? ' delivery-feedback--error' : '');
    notice.setAttribute('role', error ? 'alert' : 'status'); notice.textContent = text;
  }
  function openDialog(delivery, cancelling, opener, lifecycle) {
    if (!active()) return;
    closeDialog();
    var epoch = dialogEpoch, pending = false, confirmed = false, lookupEpoch = 0;
    var panel = dialog = element('dialog', 'delivery-assignment-dialog');
    panel.setAttribute('aria-labelledby', 'delivery-assignment-title');
    var heading = element('h2', '', (lifecycle ? 'Update delivery #' : cancelling ? 'Cancel delivery #' : 'Reserve resources for #') + delivery.delivery_id);
    heading.id = 'delivery-assignment-title';
    var description = element('p', 'delivery-dialog-description', lifecycle ? 'Confirm the actual delivery progress. Starting is allowed only during the reserved window. Completion releases resources unless another reservation still needs them.' : cancelling ? 'Cancellation releases personnel and vehicle reservations and retains delivery history.' : 'Choose an explicit start and end in Sri Lanka time. Select a vehicle to assign both resources, or choose personnel only to keep the delivery pending. Choosing no vehicle also releases a previously reserved vehicle.');
    if (lifecycle) description.textContent += ' Reserved: ' + delivery.scheduled_at + ' to ' + delivery.scheduled_end_at + ' (Asia/Colombo, UTC+05:30).' + (serverTime ? ' Server time at last refresh: ' + serverTime + '.' : '');
    var feedback = element('p', 'delivery-dialog-feedback'); feedback.setAttribute('role', 'status');
    var content = element('div', 'delivery-dialog-fields'), footer = element('div', 'delivery-dialog-actions');
    var dismiss = actionButton('Close', function () { closeDialog(); if (active() && document.contains(opener)) opener.focus(); });
    var save = actionButton(lifecycle ? 'Review update' : cancelling ? 'Review cancellation' : 'Review reservation', submit);
    var start, end, select, find, reason, vehicle;
    function field(label, input) { var node = element('label', 'delivery-dialog-field', label); node.append(input); content.append(node); }
    function resetConfirmation() { confirmed = false; save.textContent = lifecycle ? 'Review update' : cancelling ? 'Review cancellation' : 'Review reservation'; feedback.textContent = ''; }
    function alive() { return epoch === dialogEpoch && dialog === panel && active(); }
    function feedbackText(text, error) { feedback.setAttribute('role', error ? 'alert' : 'status'); feedback.textContent = text; }
    if (lifecycle) {
      content.append(element('p', '', 'New status: ' + statuses[lifecycle]));
    } else if (cancelling) {
      reason = element('textarea', ''); reason.rows = 3; reason.maxLength = 500; reason.required = true;
      reason.oninput = resetConfirmation; field('Reason for cancellation', reason);
    } else {
      start = element('input', ''); end = element('input', '');
      start.type = end.type = 'datetime-local'; start.required = end.required = true;
      start.value = delivery.scheduled_at ? delivery.scheduled_at.replace(' ', 'T').slice(0, 16) : '';
      end.value = delivery.scheduled_end_at ? delivery.scheduled_end_at.replace(' ', 'T').slice(0, 16) : '';
      field('Start (Sri Lanka time)', start); field('End (Sri Lanka time)', end);
      select = element('select', ''); select.required = true; select.disabled = true;
      vehicle = element('select', ''); vehicle.className = 'delivery-vehicle-select'; vehicle.disabled = true;
      function clearVehicles() { var option = element('option', '', 'No vehicle · personnel only'); option.value = ''; vehicle.replaceChildren(option); vehicle.value = ''; vehicle.disabled = true; }
      function placeholder(text) { var option = element('option', '', text); option.value = ''; select.replaceChildren(option); select.value = ''; }
      function invalidate() { lookupEpoch++; resetConfirmation(); placeholder('Check availability for these times'); clearVehicles(); select.disabled = true; save.disabled = true; }
      start.oninput = end.oninput = invalidate; select.onchange = resetConfirmation;
      vehicle.onchange = resetConfirmation;
      find = actionButton('Check availability', async function () {
        if (pending) return;
        if (!start.value || !end.value || end.value <= start.value) { feedbackText('Enter a start and an end after the start.', true); return; }
        invalidate(); var lookup = lookupEpoch; find.disabled = true;
        feedbackText('Checking available personnel…', false);
        try {
          var responses = await Promise.all([
            EquipifyApi.query('/area-manager/deliveries/' + delivery.delivery_id + '/available-personnel', {scheduled_at: start.value, scheduled_end_at: end.value}),
            EquipifyApi.query('/area-manager/deliveries/' + delivery.delivery_id + '/available-vehicles', {scheduled_at: start.value, scheduled_end_at: end.value})
          ]);
          var res = responses[0], fleet = responses[1];
          if (!alive() || lookup !== lookupEpoch) return;
          if (!res.ok) { feedbackText(res.error, true); return; }
          if (!fleet.ok) { feedbackText(fleet.error, true); return; }
          placeholder(res.data.items.length ? 'Select delivery personnel' : 'No available personnel');
          res.data.items.forEach(function (person) { var option = element('option', '', person.full_name + ' · ' + person.license_class); option.value = String(person.user_id); select.append(option); });
          select.disabled = !res.data.items.length; save.disabled = !res.data.items.length;
          fleet.data.items.forEach(function (item) { var option = element('option', '', item.plate_number + ' · ' + item.vehicle_type + ' · ' + item.max_load_kg + ' kg'); option.value = String(item.vehicle_id); vehicle.append(option); });
          vehicle.disabled = false;
          if (delivery.vehicle_id && fleet.data.items.some(function (item) { return Number(item.vehicle_id) === Number(delivery.vehicle_id); })) vehicle.value = String(delivery.vehicle_id);
          feedbackText(res.data.items.length ? (fleet.data.items.length ? 'Availability is checked again when you confirm.' : 'No vehicles are available. You may reserve personnel only.') : 'No eligible personnel are available for this time window.', false);
        } finally { if (alive()) find.disabled = false; }
      });
      content.append(find); field('Available delivery personnel', select); field('Available vehicle (optional)', vehicle); invalidate();
    }
    async function submit() {
      if (pending || !alive()) return;
      if (!lifecycle && (cancelling ? !reason.value.trim() : (!select.value || select.disabled))) { feedbackText(cancelling ? 'Enter a cancellation reason.' : 'Select available personnel.', true); return; }
      if (!confirmed) {
        confirmed = true; save.textContent = lifecycle ? 'Confirm update' : cancelling ? 'Confirm cancellation' : 'Confirm reservation';
        feedbackText(lifecycle ? 'Confirm delivery #' + delivery.delivery_id + ' as ' + statuses[lifecycle] + '?' : cancelling ? 'Confirm cancellation of delivery #' + delivery.delivery_id + '?' : 'Confirm reservation for ' + select.selectedOptions[0].textContent + ', vehicle: ' + vehicle.selectedOptions[0].textContent + ', from ' + start.value.replace('T', ' ') + ' to ' + end.value.replace('T', ' ') + ' (Sri Lanka)?', false);
        save.focus(); return;
      }
      pending = true; save.disabled = true;
      if (find) { find.disabled = true; start.disabled = end.disabled = select.disabled = vehicle.disabled = true; } else if (reason) reason.disabled = true;
      feedbackText('Saving delivery update…', false);
      var body = {expected_version: Number(delivery.assignment_version)};
      if (lifecycle) body.status = lifecycle;
      else if (cancelling) body.reason = reason.value.trim();
      else { body.delivery_personnel_id = Number(select.value); body.scheduled_at = start.value; body.scheduled_end_at = end.value; body.vehicle_id = vehicle.value ? Number(vehicle.value) : null; }
      try {
        var res = await EquipifyApi.post('/area-manager/deliveries/' + delivery.delivery_id + (lifecycle ? '/status' : cancelling ? '/cancel' : '/assign'), body);
        if (!alive()) return;
        if (!res.ok) { feedbackText(res.error, true); confirmed = false; save.textContent = lifecycle ? 'Review update' : cancelling ? 'Review cancellation' : 'Review reservation'; return; }
        closeDialog(); await load(page);
        if (active()) { message(lifecycle ? 'Delivery updated and personnel notified.' : cancelling ? 'Delivery cancelled. Resources released and personnel notified.' : body.vehicle_id ? 'Personnel and vehicle assigned. Personnel notified.' : 'Personnel reserved and notified. Vehicle confirmation remains pending.', false); if (refresh) refresh.focus(); }
      } finally {
        pending = false;
        if (alive()) { save.disabled = false; if (find) { find.disabled = false; start.disabled = end.disabled = select.disabled = vehicle.disabled = false; } else if (reason) reason.disabled = false; }
      }
    }
    footer.append(dismiss, save); panel.append(heading, description, content, feedback, footer); document.body.append(panel);
    panel.addEventListener('cancel', function (event) { event.preventDefault(); dismiss.click(); });
    panel.showModal(); (reason || start || save).focus();
  }
  function updateOptions(select, rows, key, label, heading) {
    if (!select) return;
    var selected = select.value, first = element('option', '', heading); first.value = '';
    select.replaceChildren(first);
    rows.forEach(function (row) { var option = element('option', '', row[label]); option.value = String(row[key]); select.append(option); });
    if (selected && !Array.from(select.options).some(function (option) { return option.value === selected; })) {
      var missing = element('option', '', 'Unavailable selection'); missing.value = selected; select.append(missing);
    }
    select.value = selected;
  }
  function updateViewTabs() {
    viewTabs.forEach(function (tab) { tab.setAttribute('aria-pressed', String(tab.dataset.view === view)); });
  }
  async function load(target, quiet) {
    if (busy || !active()) return;
    queue.hidden = view !== 'returns';
    queue.replaceChildren();
    var version = generation;
    busy = true; list.setAttribute('aria-busy', 'true'); previous.disabled = next.disabled = true;
    if (refresh) refresh.disabled = true;
    if (summary) summary.textContent = 'Loading deliveries…';
    if (pageLabel) pageLabel.textContent = 'Loading';
    if (!quiet) showState('loading', 'Loading deliveries', 'Getting the latest delivery updates for your area.');
    try {
      var res = await EquipifyApi.query('/area-manager/deliveries', Object.assign({}, query, {page: target, per_page: query.per_page || 10, status: status, view: view}));
      if (version !== generation || !active()) return;
      if (!res.ok) {
        if (queryForm) {
          updateOptions(queryForm.elements.personnel_id, [], 'user_id', 'full_name', 'All personnel');
          updateOptions(queryForm.elements.vehicle_id, [], 'vehicle_id', 'plate_number', 'All vehicles');
        }
        var missingReturns = view === 'returns' && res.status === 409 && /contract/.test(res.error);
        showState('error', missingReturns ? 'Return assignments unavailable' : res.status === 409 ? 'Area access unavailable' : 'Unable to load deliveries', res.error);
        if (summary) summary.textContent = 'Deliveries unavailable';
        if (liveStatus) liveStatus.textContent = 'Refresh failed. Delivery information is unavailable; retry when access or connection is restored.';
        if (pageLabel) pageLabel.textContent = '—';
        return;
      }
      failureSupported = !!(res.data.capabilities && res.data.capabilities.failed_alerts);
      filters.forEach(function (tab) { if (tab.dataset.filter === 'failed') tab.hidden = !failureSupported; });
      if (view === 'returns') {
        var pending = await EquipifyApi.get('/area-manager/returns');
        if (version !== generation || !active()) return;
        queue.append(element('h2', 'type-headline-sm', 'Awaiting dispatch'));
        if (!pending.ok || !pending.data.length) queue.append(element('p', '', pending.error || 'No new pickup requests.'));
        if (pending.ok) pending.data.forEach(function (rental) {
          var row = element('article', 'assignment-card card');
          row.append(element('p', '', '#' + rental.rental_id + ' · ' + rental.title + ' · ' + rental.delivery_district + ' · Ends ' + rental.end_date));
          row.append(actionButton('Create return delivery', async function () {
            this.disabled = true;
            var result = await EquipifyApi.post('/area-manager/returns/' + rental.rental_id + '/dispatch', {});
            if (version !== generation || !active()) return;
            if (result.ok) load(1);
            else { this.disabled = false; row.append(element('p', '', result.error)); }
          }));
          queue.append(row);
        });
      }
      assignmentSupported = res.data.assignment_supported === true;
      serverTime = res.data.server_time || '';
      if (queryForm && res.data.filter_options) {
        updateOptions(queryForm.elements.personnel_id, res.data.filter_options.personnel, 'user_id', 'full_name', 'All personnel');
        updateOptions(queryForm.elements.vehicle_id, res.data.filter_options.vehicles, 'vehicle_id', 'plate_number', 'All vehicles');
      }
      if (liveStatus) liveStatus.textContent = 'Last refreshed: ' + serverTime + '. Refreshes every 30 seconds while visible; paused during delivery dialogs.';
      var mode = document.querySelector('.delivery-view-only');
      if (mode) mode.textContent = assignmentSupported ? 'Delivery reservations' : 'Read-only overview';
      page = res.data.page; list.replaceChildren();
      if (!res.data.items.length) showState('empty', status ? 'No ' + statuses[status].toLowerCase() + ' deliveries' : 'No deliveries in your area', status ? 'Try another status to see more deliveries.' : 'Delivery requests will appear here when they are available.');
      res.data.items.forEach(function (delivery) { list.append(deliveryCard(delivery)); });
      previous.disabled = page <= 1; next.disabled = page >= res.data.total_pages;
      if (pageLabel) pageLabel.textContent = res.data.total_pages ? 'Page ' + page + ' of ' + res.data.total_pages : 'No pages';
      if (summary) {
        var start = (page - 1) * res.data.per_page + 1, end = start + res.data.items.length - 1;
        summary.textContent = res.data.total ? 'Showing ' + start + '–' + end + ' of ' + res.data.total + (res.data.total === 1 ? ' delivery' : ' deliveries') : '0 deliveries';
      }
    } finally {
      if (version === generation) { busy = false; list.setAttribute('aria-busy', 'false'); if (refresh) refresh.disabled = false; }
    }
  }
  filters.forEach(function (tab) { tab.onclick = function () { return setFilter(tab.dataset.filter === 'all' ? '' : tab.dataset.filter); }; });
  previous.onclick = function () { return load(page - 1); }; next.onclick = function () { return load(page + 1); };
  if (refresh) refresh.onclick = function () { return load(page); };
  function applyFilters() {
    if (!active()) return;
    query = {};
    if (queryForm) new FormData(queryForm).forEach(function (value, key) { if (value) query[key] = value; });
    generation++; busy = false; closeDialog(); load(1);
  }
  if (queryForm) {
    queryForm.onsubmit = function (event) { event.preventDefault(); applyFilters(); };
    queryForm.onreset = function () { setTimeout(function () { if (!stopped) { status = ''; filters.forEach(function (tab) { tab.classList.toggle('is-active', tab.dataset.filter === 'all'); tab.setAttribute('aria-pressed', String(tab.dataset.filter === 'all')); }); applyFilters(); } }, 0); };
  }
  viewTabs.forEach(function (tab) { tab.onclick = function () { if (!active()) return; view = tab.dataset.view; status = ''; updateViewTabs(); filters.forEach(function (filter) { filter.classList.toggle('is-active', filter.dataset.filter === 'all'); filter.setAttribute('aria-pressed', String(filter.dataset.filter === 'all')); }); generation++; busy = false; closeDialog(); load(1); }; });
  updateViewTabs();
  pollTimer = setInterval(function () { if (active() && !busy && !dialog && !queue.contains(document.activeElement) && !list.contains(document.activeElement)) load(page, true); }, 30000);
  load(1);
})();
