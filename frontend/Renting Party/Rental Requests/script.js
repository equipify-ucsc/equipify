/* ==========================================================================
   Equipify — Renting Party Rental Requests
   Incoming rental requests with their response / payment deadlines, the
   status filter, and the details / accept / reject dialogs. A customer who
   wants another end date for a running rental is answered here too. Vanilla JS.
   Mobile navigation drawer behavior lives in ../../shared/script.js; deadline
   helpers in ../../shared/rental-timing.js.

   GET  /renting-party/rentals?status=       the table and its counts
   GET  /renting-party/rentals/{id}          one request (?rental= in the URL)
   POST /renting-party/rentals/{id}/accept
   POST /renting-party/rentals/{id}/reject   {reason, message}
   GET  /renting-party/rentals/{id}/change-requests
   POST /renting-party/rentals/{id}/change-requests/{id}/approve  {note}
   POST /renting-party/rentals/{id}/change-requests/{id}/reject   {note}
   The server sorts requests into filters, says why one ended and which actions
   are allowed; this page only draws that.
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;

  // status -> [label, badge style]
  var STATUSES = {
    requested: ['Awaiting Response', 'pending'],
    accepted: ['Awaiting Signature', 'completed'],
    agreement_signed: ['Awaiting Payment', 'completed'],
    paid: ['Confirmed', 'active'],
    active: ['On Rent', 'active'],
    overdue: ['Overdue', 'rejected'],
    returned: ['Returned', 'completed'],
    closed: ['Completed', 'draft'],
    rejected: ['Rejected', 'rejected'],
    cancelled: ['Cancelled', 'draft'],
    expired: ['Expired', 'draft']
  };

  /* ---------------- Helpers ---------------- */

  function $(id) { return document.getElementById(id); }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function icon(name) {
    var span = el('span', 'icon', name);
    span.setAttribute('aria-hidden', 'true');
    return span;
  }

  function formatLKR(amount) {
    return 'LKR ' + Number(amount).toLocaleString('en-LK', { maximumFractionDigits: 2 });
  }

  var shortDate = Timing.formatShortDate;

  function initials(name) {
    return name.replace(/\(.*?\)/g, '').split(/\s+/).filter(Boolean)
      .map(function (w) { return w.charAt(0); }).join('').slice(0, 2).toUpperCase();
  }

  function plural(n, word) { return n + ' ' + word + (n === 1 ? '' : 's'); }

  function isDelivery(rental) { return rental.logistics === 'platform_delivery'; }

  function handoverText(rental) {
    return (isDelivery(rental) ? 'Platform delivery ' : 'Customer pickup ') + shortDate(rental.handover_date);
  }

  /** When the current step runs out: the owner's response, or the customer's payment. */
  function deadline(rental) {
    if (rental.tab !== 'response' && rental.tab !== 'payment') return null;
    return Timing.parseServerTime(rental.tab === 'response' ? rental.respond_by : rental.pay_by);
  }

  /* ---------------- Table ---------------- */

  var tbody = $('requestsBody');

  function badge(rental) {
    var meta = STATUSES[rental.status];
    return el('span', 'badge-status badge-status--' + meta[1], meta[0]);
  }

  // The line under the status badge: a live deadline or the outcome.
  function statusSub(rental) {
    var due = deadline(rental);
    if (!due) {
      var isOut = rental.status === 'active' || rental.status === 'overdue';
      return el('span', 'status-sub', rental.outcome || changeText(rental) ||
        (isOut ? 'Due back ' + shortDate(rental.end_date) : returnText(rental)) || handoverText(rental));
    }

    var line = el('span', 'status-sub deadline-inline');
    line.setAttribute('data-deadline', due.toISOString());
    line.setAttribute('data-rental-id', rental.rental_id);
    line.appendChild(icon(rental.tab === 'response' ? 'hourglass_top' : 'schedule'));
    var text = el('span', null, rental.tab === 'response' ? 'Respond within ' : 'Customer pays within ');
    var remaining = el('strong');
    remaining.setAttribute('data-countdown-remaining', '');
    text.appendChild(remaining);
    line.appendChild(text);
    line.title = 'Deadline: ' + Timing.formatDateTime(due);
    return line;
  }

  function actionButton(iconName, label, extraClass, onClick) {
    var btn = el('button', 'action-btn' + (extraClass ? ' ' + extraClass : ''));
    btn.type = 'button';
    btn.title = label;
    btn.setAttribute('aria-label', label);
    btn.appendChild(icon(iconName));
    btn.addEventListener('click', function () { onClick(btn); });
    return btn;
  }

  function twoLines(wrapClass, mainClass, main, subClass, sub) {
    var td = el('td');
    var wrap = el('div', wrapClass);
    wrap.appendChild(el('span', mainClass, main));
    wrap.appendChild(el('span', subClass, sub));
    td.appendChild(wrap);
    return td;
  }

  /** Before the handover: ../Condition Check, where the customer's code is entered too. */
  function checkUrl(rental) { return '../Condition Check/index.html?rental=' + rental.rental_id; }

  function checkLabel(rental) {
    if (rental.actions.can_inspect) return 'Record Condition';
    return rental.actions.can_hand_over ? 'Enter Handover Code' : 'View Condition Check';
  }

  /** From the return on: the same page, for the check afterwards. */
  function returnUrl(rental) { return checkUrl(rental) + '&stage=return'; }

  /** What the return page is for now, or '' before there is anything on it. */
  function returnLabel(rental) {
    if (rental.actions.can_take_back) return 'Enter Return Code';
    if (rental.actions.can_inspect_return) return 'Inspect Return';
    return rental.return_check ? 'View Return Check' : '';
  }

  /** Who the customer's claim answer and the deposit are waiting for; '' without a claim. */
  function claimText(rental) {
    var claim = rental.damage_claim;
    if (!claim) return '';
    if (claim.status === 'submitted') return 'You claimed ' + formatLKR(claim.estimated_cost_lkr) + '. The customer has to answer it.';
    if (claim.status === 'settled') return 'Equipify settled your claim: ' + formatLKR(claim.awarded_lkr) + ' of the deposit is paid to you.';
    return 'The customer ' + claim.status + ' your claim of ' + formatLKR(claim.estimated_cost_lkr) + '. Equipify decides next.';
  }

  /** A customer who wants another end date, until that is settled; '' otherwise. */
  function changeText(rental) {
    var change = rental.change_request;
    if (!change || rental.status !== 'active') return '';
    var until = shortDate(change.requested_end_date);
    if (change.status === 'pending') {
      return change.type === 'extension' ? 'Asks to keep it until ' + until : 'Asks to return it on ' + until;
    }
    if (change.status === 'approved' && !change.applied_at) {
      return 'You agreed to ' + until + '. The customer pays by ' + shortDate(Timing.parseServerTime(change.pay_by));
    }
    return '';
  }

  /** Once the customer has it: when it comes back, and how. '' before that. */
  function returnText(rental) {
    if (claimText(rental)) return claimText(rental);
    if (rental.status === 'closed') return 'Returned without new damage.';
    if (rental.status === 'returned') {
      return rental.actions.can_inspect_return ? 'It is back. Inspect it to close the rental.' : 'Equipify is bringing it back to you.';
    }
    if (rental.status !== 'active' && rental.status !== 'overdue') return '';
    return 'Due back on ' + shortDate(rental.end_date) + '. ' + ({
      self_return: 'The customer brings it back: ask for their return code.',
      platform_return: 'Equipify collects it and brings it to you.'
    }[rental.return_logistics] || 'The customer has not chosen how yet.');
  }

  function renderRow(rental) {
    var tr = el('tr', rental.tab === 'response' ? 'needs-response' : '');

    var customer = el('td');
    var cell = el('div', 'customer-cell');
    cell.appendChild(el('div', 'avatar-circle', initials(rental.counterparty.name)));
    var info = el('div', 'customer-info');
    info.appendChild(el('span', 'company-name', rental.counterparty.name));
    info.appendChild(el('span', 'contact-name', rental.counterparty.district));
    cell.appendChild(info);
    customer.appendChild(cell);
    tr.appendChild(customer);

    tr.appendChild(twoLines('equipment-info', 'equipment-title', rental.equipment.title, 'equipment-id',
      rental.rental_ref + (rental.units > 1 ? ' · ' + rental.units + ' units' : '')));
    tr.appendChild(twoLines('period-info', 'date-range', shortDate(rental.start_date) + ' - ' + shortDate(rental.end_date),
      'days-count', plural(rental.days, 'day')));
    tr.appendChild(el('td', 'amount-cell', formatLKR(rental.price.rental_fee_lkr)));

    var status = el('td');
    var statusWrap = el('div', 'status-cell');
    statusWrap.appendChild(badge(rental));
    statusWrap.appendChild(statusSub(rental));
    status.appendChild(statusWrap);
    tr.appendChild(status);

    var actions = el('td', 'actions-cell');
    var wrap = el('div', 'row-actions');
    wrap.appendChild(actionButton('visibility', 'View request ' + rental.rental_ref, '', function (btn) { showDetails(rental, btn); }));
    if (rental.actions.can_accept) {
      wrap.appendChild(actionButton('check', 'Accept request ' + rental.rental_ref, 'approve', function (btn) { showAccept(rental, btn); }));
    }
    if (rental.actions.can_reject) {
      wrap.appendChild(actionButton('close', 'Reject request ' + rental.rental_ref, 'decline', function (btn) { showReject(rental, btn); }));
    }
    if (rental.actions.can_answer_change) {
      wrap.appendChild(actionButton('edit_calendar', 'Answer date change for ' + rental.rental_ref, 'approve', function (btn) { showChange(rental, btn); }));
    }
    if (rental.actions.can_inspect || rental.actions.can_hand_over) {
      wrap.appendChild(actionButton(rental.actions.can_inspect ? 'fact_check' : 'key', checkLabel(rental) + ' for ' + rental.rental_ref,
        'approve', function () { window.location.href = checkUrl(rental); }));
    }
    if (rental.actions.can_take_back || rental.actions.can_inspect_return) {
      wrap.appendChild(actionButton(rental.actions.can_take_back ? 'key' : 'fact_check', returnLabel(rental) + ' for ' + rental.rental_ref,
        'approve', function () { window.location.href = returnUrl(rental); }));
    }
    actions.appendChild(wrap);
    tr.appendChild(actions);
    return tr;
  }

  var refreshCountdowns = null;

  // Not list.js's `filters`: the select's "all" has to be sent as no filter.
  var list = EquipifyList.create({
    endpoint: '/renting-party/rentals',
    container: tbody,
    pager: $('requestsPager'),
    countLabel: $('requestsCount'),
    columns: 6,
    extraParams: { status: '' },
    emptyMessage: 'No requests match this filter.',
    renderItem: renderRow,
    onLoad: function (data) {
      var waiting = data.counts.response;
      $('attentionChip').hidden = waiting === 0;
      $('attentionText').textContent = waiting + (waiting === 1 ? ' request needs' : ' requests need') + ' your response';
      if (refreshCountdowns) refreshCountdowns();
    }
  });

  var statusFilter = $('statusFilter');

  function applyFilter() {
    list.setParam('status', statusFilter.value === 'all' ? '' : statusFilter.value);
  }

  statusFilter.addEventListener('change', applyFilter);
  $('attentionChip').addEventListener('click', function () {
    statusFilter.value = 'response';
    applyFilter();
  });

  // At zero, load the list again: only the server decides that a request has
  // expired. Once per rental, so a fast browser clock can't reload forever.
  var reloadedFor = {};
  refreshCountdowns = Timing.startCountdowns(tbody, function (line) {
    var id = line.getAttribute('data-rental-id');
    if (reloadedFor[id]) return;
    reloadedFor[id] = true;
    window.setTimeout(list.reload, 1000);
  });

  /* ---------------- Dialogs ---------------- */

  var lastTrigger = null;
  var current = null;

  function openModal(modal, trigger) {
    if (trigger) lastTrigger = trigger;
    modal.classList.add('is-open');
    var focusTarget = modal.querySelector('select, .modal-actions .btn-primary, .modal-actions .btn-danger, .modal-close');
    if (focusTarget) focusTarget.focus();
  }

  function closeModal(modal) {
    modal.classList.remove('is-open');
    if (!document.querySelector('.modal-backdrop.is-open') && lastTrigger && document.body.contains(lastTrigger)) {
      lastTrigger.focus();
    }
  }

  function closeAll() {
    document.querySelectorAll('.modal-backdrop.is-open').forEach(function (m) { m.classList.remove('is-open'); });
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
    var open = document.querySelectorAll('.modal-backdrop.is-open');
    if (open.length) closeModal(open[open.length - 1]);
  });

  function subtitle(rental) {
    return rental.rental_ref + ' · ' + rental.counterparty.name + ' · ' + rental.equipment.title;
  }

  function showModalError(id, text) {
    $(id).textContent = text;
    $(id).hidden = text === '';
  }

  // Details
  function statusText(rental) {
    var due = deadline(rental);
    if (rental.status === 'requested') return 'Respond by ' + Timing.formatDateTime(due) + ', or the request expires.';
    if (rental.status === 'accepted') return 'The customer must sign the agreement and pay by ' + Timing.formatDateTime(due) + '.';
    if (rental.status === 'agreement_signed') return 'The customer signed the agreement and must pay by ' + Timing.formatDateTime(due) + '.';
    return rental.outcome || (changeText(rental) && changeText(rental) + '. ') + returnText(rental) || handoverText(rental) + '.';
  }

  function showDetails(rental, trigger) {
    current = rental;
    $('detailsSubtitle').textContent = subtitle(rental);

    var statusBox = $('detailsStatus');
    statusBox.textContent = '';
    statusBox.appendChild(badge(rental));
    statusBox.appendChild(el('span', null, statusText(rental)));

    var delivery = isDelivery(rental);
    $('dCustomer').textContent = rental.counterparty.name;
    $('dDistrict').textContent = rental.counterparty.district || '-';
    $('dSiteContact').textContent = rental.onsite_contact_name + ' · ' + rental.onsite_contact_phone;
    $('dEquipment').textContent = rental.equipment.title + (rental.equipment.serial_no ? ' (' + rental.equipment.serial_no + ')' : '');
    $('dDates').textContent = Timing.formatDate(rental.start_date) + ' – ' + Timing.formatDate(rental.end_date) +
      ' (' + plural(rental.days, 'day') + ')';
    $('dUnits').textContent = String(rental.units);
    $('dHandover').textContent = delivery ? 'Equipify platform delivery' : 'Customer pickup';
    $('dPlaceLabel').textContent = delivery ? 'Deliver to' : 'Pickup';
    $('dPlace').textContent = delivery ? rental.delivery_address + ', ' + rental.delivery_district : 'Collected from your yard';
    $('dHandoverDate').textContent = Timing.formatDate(rental.handover_date);
    $('dFee').textContent = formatLKR(rental.price.rental_fee_lkr) + ' (' + formatLKR(rental.price.daily_rate_lkr) + ' x ' +
      plural(rental.days, 'day') + (rental.units > 1 ? ' x ' + rental.units + ' units' : '') + ')';
    $('dDeposit').textContent = formatLKR(rental.price.deposit_lkr);
    $('dNotes').textContent = rental.notes || 'No notes.';
    $('dNotes').classList.toggle('is-empty', !rental.notes);

    $('detailsAcceptBtn').hidden = !rental.actions.can_accept;
    $('detailsRejectBtn').hidden = !rental.actions.can_reject;
    $('detailsChangeBtn').hidden = !rental.actions.can_answer_change;
    var checkLink = $('detailsCheckLink');
    checkLink.hidden = !rental.actions.can_inspect && !rental.condition_check;
    checkLink.textContent = checkLabel(rental);
    checkLink.href = checkUrl(rental);
    var returnLink = $('detailsReturnLink');
    returnLink.hidden = returnLabel(rental) === '';
    returnLink.textContent = returnLabel(rental);
    returnLink.href = returnUrl(rental);
    // Only what has to be done now stands out.
    checkLink.className = returnLink.hidden && !rental.actions.can_answer_change ? 'btn-primary' : 'btn-outline';
    openModal($('detailsModal'), trigger);
  }

  /** Sends the decision. On failure the dialog stays open and says why. */
  function decide(action, body, button, errorId) {
    button.disabled = true;
    showModalError(errorId, '');
    EquipifyApi.post('/renting-party/rentals/' + current.rental_id + '/' + action, body).then(function (res) {
      button.disabled = false;
      if (res.ok) closeAll();
      else showModalError(errorId, res.fields.reason || res.fields.message || res.fields.note || res.error);
      // 409: it was decided, cancelled or expired meanwhile, so the row is old.
      if (res.ok || res.status === 409) list.reload();
    });
  }

  // Accept
  function showAccept(rental, trigger) {
    current = rental;
    $('acceptSubtitle').textContent = subtitle(rental);
    $('acceptPayBy').textContent = Timing.formatDateTime(Timing.deadlineFrom(new Date(), Timing.PAYMENT_DAYS));
    showModalError('acceptError', '');
    openModal($('acceptModal'), trigger);
  }

  $('acceptConfirmBtn').addEventListener('click', function () {
    decide('accept', {}, $('acceptConfirmBtn'), 'acceptError');
  });

  // Reject
  var rejectReason = $('rejectReason');

  function markReason(missing) {
    $('rejectReasonError').classList.toggle('is-visible', missing);
    rejectReason.classList.toggle('input-error', missing);
  }

  function showReject(rental, trigger) {
    current = rental;
    $('rejectSubtitle').textContent = subtitle(rental);
    $('rejectForm').reset();
    markReason(false);
    showModalError('rejectError', '');
    openModal($('rejectModal'), trigger);
  }

  rejectReason.addEventListener('change', function () {
    if (rejectReason.value) markReason(false);
  });

  $('rejectForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if ($('rejectConfirmBtn').disabled) return;
    if (!rejectReason.value) {
      markReason(true);
      rejectReason.focus();
      return;
    }
    decide('reject', { reason: rejectReason.value, message: $('rejectMessage').value }, $('rejectConfirmBtn'), 'rejectError');
  });

  // Answer a request for another end date
  var change = null; // the one in the dialog

  function renderChange(rental) {
    var extend = change.type === 'extension';
    $('changeTitle').textContent = extend ? 'Extend this rental?' : 'End this rental early?';
    $('cNow').textContent = Timing.formatDate(change.original_end_date);
    $('cNew').textContent = Timing.formatDate(change.requested_end_date) + ' (' +
      plural(Timing.daysBetween(extend ? change.original_end_date : change.requested_end_date,
        extend ? change.requested_end_date : change.original_end_date), 'day') + (extend ? ' longer)' : ' less)');
    $('cAmountLabel').textContent = extend ? 'Customer pays' : 'Refund to customer';
    $('cAmount').textContent = formatLKR(Math.abs(change.amount_lkr));
    $('cEarningRow').hidden = !extend;
    $('cEarning').textContent = extend ? formatLKR(change.earning_lkr) : '';
    $('cReason').textContent = change.reason || 'No reason given.';
    $('changeText').textContent = !change.available
      ? 'The equipment is already booked or blocked on the extra days, so you can only decline this.'
      : (extend
        ? 'If you approve, the extra days are held for ' + rental.counterparty.name + ' until the end of tomorrow. The rental is extended once they have paid.'
        : 'If you approve, the rental ends on the new date straight away.');
    $('changeApproveBtn').disabled = !change.available;
  }

  function showChange(rental, trigger) {
    current = rental;
    EquipifyApi.get('/renting-party/rentals/' + rental.rental_id + '/change-requests').then(function (res) {
      change = res.ok ? res.data.filter(function (item) { return item.actions.can_answer; })[0] : null;
      // Withdrawn or expired since the table was drawn: show how it stands now.
      if (!change) return list.reload();
      $('changeSubtitle').textContent = subtitle(rental);
      $('changeNote').value = '';
      showModalError('changeError', '');
      renderChange(rental);
      closeAll();
      openModal($('changeModal'), trigger);
    });
  }

  function answerChange(answer, button) {
    decide('change-requests/' + change.change_request_id + '/' + answer, { note: $('changeNote').value }, button, 'changeError');
  }

  $('changeApproveBtn').addEventListener('click', function () { answerChange('approve', this); });
  $('changeRejectBtn').addEventListener('click', function () {
    if (!$('changeNote').value.trim()) {
      showModalError('changeError', 'Tell the customer why.');
      return $('changeNote').focus();
    }
    answerChange('reject', this);
  });

  $('detailsChangeBtn').addEventListener('click', function () { showChange(current); });
  $('detailsAcceptBtn').addEventListener('click', function () { showAccept(current); });
  $('detailsRejectBtn').addEventListener('click', function () { showReject(current); });

  // A notification links here with ?rental=<rental_id>: open that request.
  var linkedId = new URLSearchParams(window.location.search).get('rental') || '';
  if (/^\d+$/.test(linkedId)) {
    EquipifyApi.get('/renting-party/rentals/' + linkedId).then(function (res) {
      if (res.ok) showDetails(res.data);
    });
  }
})();
