/* ==========================================================================
   Equipify — Delivery Personnel / Dashboard
   The trips an area manager has given this person, and moving one on:
   picked up, in transit, delivered or failed (needs a reason). The customer's
   code is asked for where the customer is: their handover code to complete a
   delivery, their return code to collect equipment that goes back. A delivered
   trip can be rated: how it went at the customer (shared/reviews.js).

   GET  /delivery-personnel/deliveries?status=&q=&sort=&page=
   POST /delivery-personnel/deliveries/{id}/status
        {status} · {status, code} · {status: 'failed', reason}

   Searching, filtering and paging happen on the server (shared/list.js). The
   server also says what the next step of a trip is; after each one the list is
   fetched again, so the page always shows what the server has.
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;

  // status -> [label, badge style]
  var STATUSES = {
    assigned: ['To Pick Up', 'pending'],
    picked_up: ['Picked Up', 'active'],
    in_transit: ['In Transit', 'active'],
    delivered: ['Delivered', 'completed'],
    failed: ['Failed', 'rejected'],
    cancelled: ['Cancelled', 'draft']
  };
  // trip type -> next status -> [button, what to say once it is saved]
  var STEPS = {
    outbound: {
      picked_up: ['Mark as Picked Up', ' is picked up.'],
      in_transit: ['Start the Trip', ' is on its way.'],
      delivered: ['Hand Over', ' is delivered. The rental has started.']
    },
    'return': {
      picked_up: ['Collect Equipment', ' is collected. Take it back to the owner.'],
      in_transit: ['Start the Trip', ' is on its way back.'],
      delivered: ['Mark as Brought Back', ' is back with the owner.']
    }
  };
  var fieldId = 0; // makes each form field's id unique

  // ---------- Small builders ----------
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

  function badge(label, style) {
    var span = el('span', 'badge-status badge-status--' + style);
    var dot = el('span', 'badge-status__dot');
    dot.setAttribute('aria-hidden', 'true');
    span.appendChild(dot);
    span.appendChild(document.createTextNode(' ' + label));
    return span;
  }

  function button(className, text, onClick) {
    var btn = el('button', className, text);
    btn.type = onClick ? 'button' : 'submit';
    if (onClick) btn.addEventListener('click', onClick);
    return btn;
  }

  function detail(label, value) {
    var cell = el('div', 'detail-cell');
    cell.appendChild(el('div', 'detail-cell-label', label));
    cell.appendChild(el('div', 'detail-cell-value', value));
    return cell;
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

  /** Where to stop: who is there, the address, and a number to tap. */
  function stop(iconName, label, place) {
    var wrap = el('div', 'delivery-stop');
    wrap.appendChild(icon(iconName));
    var text = el('div');
    text.appendChild(el('div', 'delivery-stop__label', label + ' · ' + place.name));
    text.appendChild(el('div', null, place.address + ', ' + place.district));
    var line = el('div', null, (place.contact || 'Call') + ' ');
    var call = el('a', null, place.phone);
    call.href = 'tel:' + place.phone;
    line.appendChild(call);
    text.appendChild(line);
    if (place.notes) text.appendChild(el('div', 'delivery-stop__note', 'Note: ' + place.notes));
    wrap.appendChild(text);
    return wrap;
  }

  function dateTime(text) {
    return Timing.formatDateTime(Timing.parseServerTime(text));
  }

  function renderCard(delivery) {
    var status = STATUSES[delivery.status];
    var card = el('article', 'card delivery-card');

    var head = el('div', 'delivery-card-head');
    var main = el('div', 'delivery-card-main');
    var thumb = el('div', 'delivery-thumb');
    thumb.appendChild(icon(delivery.category_icon));
    main.appendChild(thumb);
    var titles = el('div');
    titles.appendChild(el('h3', 'type-headline-sm delivery-title',
      delivery.equipment + (delivery.units > 1 ? ' × ' + delivery.units : '')));
    titles.appendChild(el('p', 'type-body-sm delivery-subtitle', delivery.delivery_ref + ' · rental ' + delivery.rental_ref));
    main.appendChild(titles);
    head.appendChild(main);
    var badges = el('div', 'delivery-badges');
    if (delivery.trip_type === 'return') badges.appendChild(badge('Return', 'completed'));
    if (delivery.is_late) badges.appendChild(badge('Late', 'rejected'));
    badges.appendChild(badge(status[0], status[1]));
    head.appendChild(badges);
    card.appendChild(head);

    var details = el('div', 'delivery-detail-grid');
    details.appendChild(detail('From', dateTime(delivery.scheduled_at)));
    details.appendChild(detail('To', dateTime(delivery.scheduled_end_at)));
    details.appendChild(detail('Vehicle', delivery.vehicle.plate_number));
    if (delivery.delivered_at) details.appendChild(detail('Delivered', dateTime(delivery.delivered_at)));
    card.appendChild(details);

    card.appendChild(stop('upload', 'Pick up', delivery.pickup));
    card.appendChild(stop('location_on', 'Drop off', delivery.dropoff));

    var outcome = delivery.failure_reason || delivery.cancel_reason;
    if (outcome) card.appendChild(el('p', 'delivery-outcome', status[0] + ': ' + outcome));

    var ratings = EquipifyReviews.prompts(delivery.reviews, delivery.equipment + ' · ' + delivery.delivery_ref, function () { list.reload(); });
    if (ratings) card.appendChild(ratings);

    if (delivery.actions.next || delivery.actions.can_fail) {
      var footer = el('div', 'delivery-footer');
      showButtons(delivery, footer);
      card.appendChild(footer);
    }
    return card;
  }

  // ---------- Moving a trip on ----------

  function showButtons(delivery, footer) {
    var next = delivery.actions.next;
    var error = el('p', 'delivery-error');
    error.setAttribute('role', 'alert');
    var step = button('btn-primary', STEPS[delivery.trip_type][next][0], function () {
      if (delivery.actions.needs_code) return showForm(delivery, footer, codeForms[delivery.trip_type]);
      step.disabled = true;
      send(delivery, { status: next }, function (res) {
        step.disabled = false;
        error.textContent = res.error;
      });
    });
    footer.replaceChildren(step);
    if (delivery.actions.can_fail) {
      footer.appendChild(button('btn-outline', 'Report a Problem', function () {
        showForm(delivery, footer, failForm);
      }));
    }
    footer.appendChild(error);
  }

  function codeForm(label, submit, status) {
    return {
      label: label,
      submit: submit,
      className: 'delivery-form__code',
      setUp: function (input) {
        input.inputMode = 'numeric';
        input.autocomplete = 'off';
        input.maxLength = 7;
        input.placeholder = '000000';
        input.addEventListener('input', function () { input.value = input.value.replace(/[^\d ]/g, ''); });
      },
      body: function (value) { return { status: status, code: value }; },
      field: 'code'
    };
  }

  var codeForms = {
    outbound: codeForm('Ask the customer for their 6-digit handover code', 'Confirm Handover', 'delivered'),
    'return': codeForm('Ask the customer for their 6-digit return code', 'Confirm Collection', 'picked_up')
  };

  var failForm = {
    label: 'Why can\'t you complete this trip? Your area manager is told.',
    submit: 'Report as Failed',
    className: '',
    setUp: function (input) {
      input.maxLength = 255;
      input.placeholder = 'e.g. Nobody was at the site';
    },
    body: function (value) { return { status: 'failed', reason: value }; },
    field: 'reason'
  };

  /** Replaces the card's buttons with a one-field form. */
  function showForm(delivery, footer, kind) {
    var form = el('form', 'delivery-form');
    form.noValidate = true;
    var input = el('input', kind.className);
    input.type = 'text';
    input.id = 'delivery-field-' + (++fieldId);
    kind.setUp(input);
    var label = el('label', null, kind.label);
    label.htmlFor = input.id;
    var error = el('p', 'delivery-error');
    error.id = input.id + '-error';
    error.setAttribute('role', 'alert');
    input.setAttribute('aria-describedby', error.id);
    var submit = button(kind === failForm ? 'btn-danger' : 'btn-primary', kind.submit);
    var buttons = el('div', 'delivery-form__buttons');
    buttons.appendChild(submit);
    buttons.appendChild(button('btn-outline', 'Back', function () { showButtons(delivery, footer); }));
    [label, input, error, buttons].forEach(function (node) { form.appendChild(node); });

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (submit.disabled) return;
      submit.disabled = true;
      send(delivery, kind.body(input.value), function (res) {
        submit.disabled = false;
        error.textContent = res.fields[kind.field] || res.error;
        input.focus();
      });
    });
    footer.replaceChildren(form);
    input.focus();
  }

  function send(delivery, body, onError) {
    EquipifyApi.post('/delivery-personnel/deliveries/' + delivery.delivery_id + '/status', body).then(function (res) {
      if (!res.ok) return onError(res);
      toast(delivery.delivery_ref + (body.status === 'failed' ? ' is reported as failed.' : STEPS[delivery.trip_type][body.status][1]));
      // Fetch again rather than patch the card: with a filter on, it may no
      // longer belong on this page at all.
      list.reload();
    });
  }

  // ---------- List and filter ----------
  var tabs = document.querySelectorAll('.filter-tab');

  var list = EquipifyList.create({
    endpoint: '/delivery-personnel/deliveries',
    container: document.getElementById('delivery-grid'),
    pager: document.getElementById('deliveryPager'),
    countLabel: document.getElementById('deliveryCount'),
    searchInput: document.getElementById('deliverySearch'),
    filters: { sort: document.getElementById('deliverySort') },
    perPage: 8,
    emptyMessage: 'No deliveries here. Your area manager assigns them to you.',
    renderItem: renderCard,
    onLoad: function (data) {
      tabs.forEach(function (tab) {
        var n = data.counts[tab.getAttribute('data-filter')];
        tab.querySelector('.filter-tab__count').textContent = n ? '(' + n + ')' : '';
      });
    }
  });

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      tabs.forEach(function (other) {
        other.classList.toggle('is-active', other === tab);
        other.setAttribute('aria-selected', String(other === tab));
      });
      var status = tab.getAttribute('data-filter');
      list.setParam('status', status === 'all' ? '' : status);
    });
  });
})();
