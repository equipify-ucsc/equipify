/* ==========================================================================
   Equipify — Customer Rental History
   Status filter tabs over GET /customer/rentals, live request deadlines and
   the cancel-request dialog. Mobile navigation drawer behavior lives in
   ../../shared/script.js; deadline helpers in ../../shared/rental-timing.js.

   The server sorts rentals into tabs, says why one ended and which actions are
   allowed; this page only draws that. Payment Due covers signing the agreement
   (../Agreement) and then paying (../Payment): one deadline for both. Upcoming
   & Active starts once it is paid, and says what happens next and when: confirm
   the condition check (../Inspection), then read out the handover code shown on
   the card. An active rental can end later or earlier through ../Change Dates, and
   goes back through ../Return: how, the return code, the inspection and any damage
   claim. Completed says what became of the deposit. Whoever did their part, the
   owner or a delivery person, can be rated from the card (shared/reviews.js).
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;
  var tabs = document.querySelectorAll('.filter-tab');
  var grid = document.getElementById('rental-history-grid');
  var countLabel = document.getElementById('rental-history-count');

  // status -> [badge text, badge style, line under the title]
  var STATUSES = {
    requested: ['Awaiting Response', 'pending', 'Requested from '],
    accepted: ['Sign Agreement', 'pending', 'Accepted by '],
    agreement_signed: ['Payment Due', 'pending', 'Accepted by '],
    paid: ['Confirmed', 'completed', 'Rented from '],
    active: ['Active', 'active', 'Rented from '],
    overdue: ['Overdue', 'rejected', 'Rented from '],
    returned: ['Returned', 'completed', 'Rented from '],
    closed: ['Completed', 'draft', 'Rented from '],
    rejected: ['Rejected', 'rejected', 'Requested from '],
    cancelled: ['Cancelled', 'rejected', 'Requested from '],
    expired: ['Expired', 'rejected', 'Requested from ']
  };
  var OUTCOME_ICONS = { rejected: 'block', cancelled: 'cancel', expired: 'timer_off' };

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function icon(name, className) {
    var span = el('span', className || 'icon icon-sm', name);
    span.setAttribute('aria-hidden', 'true');
    return span;
  }

  function formatLKR(amount) {
    return 'LKR ' + amount.toLocaleString('en-LK', { maximumFractionDigits: 2 });
  }

  /* ---- Cards ---- */

  function detailCell(label, value) {
    var cell = el('div', 'detail-cell');
    cell.appendChild(el('div', 'detail-cell-label', label));
    cell.appendChild(el('div', 'detail-cell-value', value));
    return cell;
  }

  /** "The owner must respond by <time> (<countdown> left)." */
  function deadlineNote(rental, iconName, before, after) {
    var deadline = rental.status === 'requested' ? rental.respond_by : rental.pay_by;
    var note = el('div', 'deadline-note');
    note.setAttribute('data-deadline', Timing.parseServerTime(deadline).toISOString());
    note.setAttribute('data-rental-id', rental.rental_id);
    note.appendChild(icon(iconName));
    var text = el('span', null, before);
    var at = el('strong');
    at.setAttribute('data-countdown-at', '');
    var left = el('span');
    left.setAttribute('data-countdown-remaining', '');
    text.appendChild(at);
    text.appendChild(document.createTextNode(' ('));
    text.appendChild(left);
    text.appendChild(document.createTextNode(' left)' + after));
    note.appendChild(text);
    return note;
  }

  /** How an active rental goes back, once the customer has chosen. */
  function returnPlan(rental) {
    var trip = rental.return_delivery;
    if (rental.return_logistics === 'self_return') return ' You bring it back to ' + rental.return_address + '.';
    if (rental.return_logistics !== 'platform_return') return '';
    if (trip.status === 'cancelled') return ' Equipify cannot collect it as planned: choose again how you return it.';
    if (trip.status === 'failed') return ' The last attempt to collect it failed. Our team will plan it again.';
    if (trip.status === 'pending') return ' Equipify collects it, and will tell you when.';
    return ' Equipify collects it ' + Timing.formatDateTime(Timing.parseServerTime(trip.scheduled_at)) + ' to ' +
      Timing.formatDateTime(Timing.parseServerTime(trip.scheduled_end_at)) + '.';
  }

  /** Between giving it back and the deposit: [icon, what happens next]. */
  function afterReturn(rental) {
    var claim = rental.damage_claim;
    var trip = rental.return_delivery;
    if (claim && claim.status === 'submitted') {
      return ['warning', rental.counterparty.name + ' found damage and claims ' + formatLKR(claim.estimated_cost_lkr) + ' for the repair.'];
    }
    if (claim) return ['balance', 'You ' + claim.status + ' the damage claim. Equipify now decides how your deposit is divided.'];
    if (rental.return_logistics === 'platform_return' && trip && trip.status !== 'delivered') {
      return ['local_shipping', 'Equipify is taking it back to ' + rental.counterparty.name + '.'];
    }
    return ['fact_check', 'Returned. ' + rental.counterparty.name + ' is inspecting it before your deposit is settled.'];
  }

  /** Completed: what became of the deposit. */
  function depositText(rental) {
    var deposit = rental.deposit;
    var name = rental.counterparty.name;
    if (!rental.price.deposit_lkr) return 'Returned and inspected.';
    if (!deposit.captured_lkr) return 'Your deposit of ' + formatLKR(deposit.released_lkr) + ' was released to you.';
    if (!deposit.released_lkr) return 'Your deposit of ' + formatLKR(deposit.captured_lkr) + ' was paid to ' + name + ' for damage.';
    return formatLKR(deposit.captured_lkr) + ' of your deposit was paid to ' + name + ' for damage, and ' +
      formatLKR(deposit.released_lkr) + ' was released to you.';
  }

  /** Upcoming & Active: [icon, what happens next]. */
  function nextStep(rental) {
    var delivery = rental.logistics === 'platform_delivery';
    var end = Timing.formatDate(rental.end_date);
    if (rental.status === 'paid') {
      var on = Timing.formatDate(rental.handover_date);
      var trip = delivery ? rental.delivery : null;
      if (trip && trip.status === 'cancelled') return ['event_busy', 'The delivery was cancelled. Our team will contact you.'];
      if (trip && trip.status === 'failed') return ['event_busy', 'The last delivery attempt failed. Our team will plan it again.'];
      if (trip && trip.status === 'in_transit') return ['local_shipping', 'It is on its way to ' + rental.delivery_address + ', ' + rental.delivery_district + '.'];
      if (trip && trip.scheduled_at) {
        return ['local_shipping', 'Delivery planned for ' + Timing.formatDateTime(Timing.parseServerTime(trip.scheduled_at)) +
          ' to ' + Timing.formatDateTime(Timing.parseServerTime(trip.scheduled_end_at)) + ', to ' +
          rental.delivery_address + ', ' + rental.delivery_district + '.'];
      }
      return delivery
        ? ['local_shipping', 'Equipify delivers it on ' + on + ' to ' + rental.delivery_address + ', ' + rental.delivery_district + '.']
        : ['storefront', 'Collect it on ' + on + ' from ' + rental.pickup_address + ', ' + rental.equipment.district + '.'];
    }
    if (rental.status === 'overdue') return ['warning', 'This was due back on ' + end + '. Return it as soon as you can: a late fee is added every day.' + returnPlan(rental)];
    if (rental.status === 'returned') return afterReturn(rental);
    return rental.end_date <= Timing.toISODate(new Date())
      ? ['event_busy', 'Return it today: the rental ends on ' + end + '.' + returnPlan(rental)]
      : ['event', 'On rent until ' + end + '.' + returnPlan(rental)];
  }

  function link(className, text, href) {
    var a = el('a', className, text);
    a.href = href;
    return a;
  }

  function iconLine(className, iconName, text) {
    var line = el('p', className);
    line.appendChild(icon(iconName));
    line.appendChild(el('span', null, text));
    return line;
  }

  /**
   * The handover or return code, on the card so it is at hand when the equipment
   * changes hands. It is fetched by itself: the rental never carries it.
   */
  function codeBox(rental, isReturn) {
    var byEquipify = isReturn ? rental.return_logistics === 'platform_return' : rental.logistics === 'platform_delivery';
    var box = el('div', 'code-box');
    box.setAttribute('aria-live', 'polite');
    box.appendChild(el('span', 'code-box__label', isReturn ? 'Return code' : 'Handover code'));
    var value = el('span', 'code-box__value', '…');
    box.appendChild(value);
    var hint = el('span', 'code-box__hint');
    box.appendChild(hint);

    EquipifyApi.get('/customer/rentals/' + rental.rental_id + (isReturn ? '/return-code' : '/handover-code')).then(function (res) {
      value.textContent = res.ok && res.data.code ? res.data.code : '';
      if (!res.ok) {
        hint.textContent = res.error;
      } else if (res.data.code) {
        hint.textContent = 'Read it out to ' + (byEquipify ? 'the delivery person' : rental.counterparty.name) +
          (isReturn ? ' only when they take the equipment from you.' : ' only when the equipment is in front of you.');
      } else {
        hint.textContent = (res.data.status === 'locked' ? 'Locked after too many wrong entries. ' : 'This code has run out. ');
        hint.appendChild(link('', 'Get a new code', (isReturn ? '../Return' : '../Inspection') + '/index.html?rental=' + rental.rental_id));
      }
    });
    return box;
  }

  /** A request for other dates that waits for an answer or for payment: [icon, text], or null. */
  function changeNote(rental) {
    var change = rental.change_request;
    if (!change || rental.status !== 'active') return null;
    var until = Timing.formatDate(change.requested_end_date);
    if (change.status === 'pending') {
      return ['hourglass_top', 'You asked to ' + (change.type === 'extension' ? 'keep it until ' : 'return it by ') + until +
        '. ' + rental.counterparty.name + ' has not answered yet.'];
    }
    if (change.status === 'approved' && !change.applied_at) {
      return ['payments', 'Your extension until ' + until + ' is approved. Pay ' + formatLKR(change.amount_lkr) + ' by ' +
        Timing.formatDateTime(Timing.parseServerTime(change.pay_by)) + ' to confirm it.'];
    }
    return null;
  }

  /** The button to ../Change Dates: [text, style], or null when the dates are fixed. */
  function changeButton(rental) {
    if (rental.actions.can_extend) return ['Extend or End Early', 'btn-outline'];
    var change = rental.change_request;
    if (!changeNote(rental)) return null;
    return change.status === 'approved' ? ['Pay for Extension', 'btn-primary'] : ['View Request', 'btn-outline'];
  }

  /** The button to ../Return: [text, style], or null before there is anything to return. */
  function returnButton(rental) {
    if (rental.actions.can_answer_claim) return ['Answer the Claim', 'btn-primary'];
    if (rental.status === 'active' || rental.status === 'overdue') {
      var undecided = rental.return_logistics === null ||
        (rental.return_delivery && rental.return_logistics === 'platform_return' && rental.return_delivery.status === 'cancelled');
      return undecided ? ['Arrange Return', 'btn-primary'] : ['Return Details', 'btn-outline'];
    }
    return rental.status === 'returned' || rental.status === 'closed' ? ['Return Details', 'btn-outline'] : null;
  }

  function renderCard(rental) {
    var status = STATUSES[rental.status];
    var ended = rental.tab === 'cancelled';
    var card = el('article', 'card card--hover entity-card');

    var head = el('div', 'entity-card-head');
    var main = el('div', 'entity-card-main');
    var thumb = el('div', 'entity-thumb');
    if (rental.equipment.photo_url) {
      var img = el('img', 'entity-thumb__image');
      img.src = EquipifyApi.url(rental.equipment.photo_url);
      img.alt = '';
      thumb.appendChild(img);
    } else {
      thumb.appendChild(icon(rental.equipment.category_icon, 'icon icon-xl'));
    }
    main.appendChild(thumb);
    var names = el('div');
    names.appendChild(el('h3', 'type-headline-sm entity-title', rental.equipment.title));
    names.appendChild(el('p', 'type-body-sm entity-subtitle', status[2] + rental.counterparty.name));
    names.appendChild(el('p', 'type-body-sm entity-subtitle', rental.rental_ref));
    main.appendChild(names);
    head.appendChild(main);
    var badge = el('span', 'badge-status badge-status--' + status[1]);
    var dot = el('span', 'badge-status__dot');
    dot.setAttribute('aria-hidden', 'true');
    badge.appendChild(dot);
    badge.appendChild(document.createTextNode(' ' + status[0]));
    head.appendChild(badge);
    card.appendChild(head);

    if (rental.tab === 'response') {
      card.appendChild(deadlineNote(rental, 'hourglass_top', 'The owner must respond by ', '.'));
    } else if (rental.tab === 'payment') {
      card.appendChild(rental.actions.can_sign
        ? deadlineNote(rental, 'draw', 'Sign the agreement and pay by ', ' or the request is cancelled.')
        : deadlineNote(rental, 'schedule', 'Agreement signed. Pay by ', ' or the request is cancelled.'));
    } else if (rental.tab === 'active') {
      var next = nextStep(rental);
      card.appendChild(iconLine('entity-reason' + (rental.status === 'overdue' ? ' entity-reason--overdue' : ''), next[0], next[1]));
      if (rental.actions.can_acknowledge) {
        card.appendChild(iconLine('deadline-note', 'fact_check',
          rental.counterparty.name + ' recorded the condition of the equipment. Confirm it to get your handover code.'));
      }
      var change = changeNote(rental);
      if (change) card.appendChild(iconLine('deadline-note', change[0], change[1]));
      if (rental.actions.can_see_code) card.appendChild(codeBox(rental, false));
      if (rental.actions.can_see_return_code) card.appendChild(codeBox(rental, true));
    } else if (rental.tab === 'completed') {
      card.appendChild(iconLine('entity-reason', 'task_alt', depositText(rental)));
    } else if (rental.outcome) {
      card.appendChild(iconLine('entity-reason', OUTCOME_ICONS[rental.status], rental.outcome));
    }

    var details = el('div', 'entity-detail-grid');
    var requested = rental.tab === 'response' || ended;
    details.appendChild(detailCell(requested ? 'Requested Start' : 'Start Date', Timing.formatDate(rental.start_date)));
    details.appendChild(detailCell(requested ? 'Requested End' : 'End Date', Timing.formatDate(rental.end_date)));
    if (ended) {
      var endedAt = rental[rental.status + '_at']; // rejected_at, cancelled_at or expired_at
      details.appendChild(detailCell(status[0] + ' On', Timing.formatDate(endedAt.slice(0, 10))));
    }
    if (rental.returned_at) details.appendChild(detailCell('Returned On', Timing.formatDate(rental.returned_at.slice(0, 10))));
    if (rental.closed_at) {
      details.appendChild(detailCell('Completed On', Timing.formatDate(rental.closed_at.slice(0, 10))));
    } else if (rental.counterparty.phone) { // the API sends it once the rental is paid
      details.appendChild(detailCell('Paid On', Timing.formatDate(rental.paid_at.slice(0, 10))));
      details.appendChild(detailCell('Owner\'s Phone', rental.counterparty.phone));
    }
    card.appendChild(details);

    var price = el('p', 'entity-price', formatLKR(rental.price.total_lkr) + ' ');
    price.appendChild(el('span', 'entity-price__unit', 'total · ' +
      (rental.units > 1 ? rental.units + ' units · ' : '') +
      (rental.logistics === 'platform_delivery' ? 'platform delivery' : 'self pickup')));
    card.appendChild(price);

    var ratings = EquipifyReviews.prompts(rental.reviews, rental.equipment.title + ' · ' + rental.rental_ref, function () { list.reload(); });
    if (ratings) card.appendChild(ratings);

    var footer = el('div', 'entity-footer');
    if (ended) {
      footer.appendChild(link('btn-outline', 'Find Similar', '../Browsing page/index.html'));
    } else if (rental.actions.can_cancel) {
      var cancel = el('button', 'btn-outline', 'Cancel Request');
      cancel.type = 'button';
      cancel.addEventListener('click', function () { openCancel(rental, cancel); });
      footer.appendChild(cancel);
    } else {
      if (rental.actions.can_pay) {
        footer.appendChild(link('btn-primary', 'Pay Now', '../Payment/index.html?rental=' + rental.rental_id));
      }
      var returning = returnButton(rental);
      if (returning) {
        footer.appendChild(link(returning[1], returning[0], '../Return/index.html?rental=' + rental.rental_id));
      }
      var changing = changeButton(rental);
      if (changing) {
        footer.appendChild(link(changing[1], changing[0], '../Change Dates/index.html?rental=' + rental.rental_id));
      }
      if (rental.condition_check) {
        footer.appendChild(link(rental.actions.can_acknowledge ? 'btn-primary' : 'btn-outline',
          rental.actions.can_acknowledge ? 'Confirm Condition' : 'Condition Check',
          '../Inspection/index.html?rental=' + rental.rental_id));
      }
      // Every rental that was accepted and is still going has an agreement.
      footer.appendChild(link(rental.actions.can_sign ? 'btn-primary' : 'btn-outline',
        rental.actions.can_sign ? 'Review & Sign' : 'View Agreement',
        '../Agreement/index.html?rental=' + rental.rental_id));
      if (rental.invoice_id) {
        footer.appendChild(link('btn-outline', 'View Invoice', '../Invoice/index.html?invoice=' + rental.invoice_id));
      }
      if (rental.tab === 'completed') {
        footer.appendChild(link('btn-outline', 'Rent Again', '../Detailed page/index.html?id=' + rental.equipment.equipment_id));
      }
    }
    card.appendChild(footer);
    return card;
  }

  /* ---- List and tabs ---- */

  var refreshCountdowns = null;

  var list = EquipifyList.create({
    endpoint: '/customer/rentals',
    container: grid,
    pager: document.getElementById('rental-history-pager'),
    extraParams: { tab: '' },
    emptyMessage: 'No rentals match this filter.',
    renderItem: renderCard,
    onLoad: function (data) {
      var all = data.counts.all;
      countLabel.textContent = all + (all === 1 ? ' rental' : ' rentals');
      tabs.forEach(function (tab) {
        var n = data.counts[tab.getAttribute('data-filter')];
        tab.querySelector('.filter-tab__count').textContent = n ? '(' + n + ')' : '';
      });
      grid.hidden = all === 0;
      document.getElementById('rental-history-empty').hidden = all !== 0;
      if (refreshCountdowns) refreshCountdowns();
    }
  });

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      tabs.forEach(function (t) {
        t.classList.toggle('is-active', t === tab);
        t.setAttribute('aria-selected', String(t === tab));
      });
      var filter = tab.getAttribute('data-filter');
      list.setParam('tab', filter === 'all' ? '' : filter);
    });
  });

  // At zero, load the list again: only the server decides that a request has
  // expired. Once per rental, so a fast browser clock can't reload forever.
  var reloadedFor = {};
  refreshCountdowns = Timing.startCountdowns(grid, function (note) {
    var id = note.getAttribute('data-rental-id');
    if (reloadedFor[id]) return;
    reloadedFor[id] = true;
    window.setTimeout(list.reload, 1000);
  });

  /* ---- Cancel request dialog ---- */

  var modal = document.getElementById('cancelModal');
  var form = document.getElementById('cancelForm');
  var reasonInput = document.getElementById('cancelReason');
  var errorLine = document.getElementById('cancelError');
  var confirmBtn = document.getElementById('cancelConfirmBtn');
  var pending = null;
  var lastTrigger = null;

  function showError(text) {
    errorLine.textContent = text;
    errorLine.hidden = text === '';
  }

  function openCancel(rental, trigger) {
    pending = rental;
    lastTrigger = trigger;
    document.getElementById('cancelModalItem').textContent = rental.equipment.title + ' · ' + rental.rental_ref;
    form.reset();
    showError('');
    confirmBtn.disabled = false;
    modal.classList.add('is-open');
    reasonInput.focus();
  }

  function closeModal() {
    modal.classList.remove('is-open');
    pending = null;
    if (lastTrigger && document.body.contains(lastTrigger)) lastTrigger.focus();
  }

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (!pending || confirmBtn.disabled) return;
    if (reasonInput.value.trim() === '') {
      showError('Please say why you are cancelling.');
      reasonInput.focus();
      return;
    }
    var rental = pending;
    confirmBtn.disabled = true;
    EquipifyApi.post('/customer/rentals/' + rental.rental_id + '/cancel', { reason: reasonInput.value }).then(function (res) {
      if (!res.ok && res.status !== 409) {
        confirmBtn.disabled = false;
        showError(res.fields.reason || res.error);
        return;
      }
      if (res.ok) {
        closeModal();
      } else {
        showError(res.error); // decided or expired meanwhile: nothing left to confirm
      }
      list.reload();
    });
  });

  document.querySelectorAll('[data-modal-close]').forEach(function (btn) {
    btn.addEventListener('click', closeModal);
  });
  modal.addEventListener('click', function (event) {
    if (event.target === modal) closeModal();
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
  });
})();
