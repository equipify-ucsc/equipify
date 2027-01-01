/* ==========================================================================
   Equipify — Delivery Personnel / Delivery History
   The trips that are over: delivered, failed or cancelled, with when each one
   got to every step. A delivered trip can be rated: how it went at the
   customer (shared/reviews.js). Trips still to make are on ../Dashboard.

   GET /delivery-personnel/deliveries/history
       ?status=&trip_type=&from=&to=&q=&sort=&page=

   Searching, filtering and paging happen on the server (shared/list.js).
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;

  // status -> [label, badge style]
  var STATUSES = {
    delivered: ['Delivered', 'completed'],
    failed: ['Failed', 'rejected'],
    cancelled: ['Cancelled', 'draft']
  };
  var STEPS = [
    ['picked_up_at', 'Picked up'],
    ['in_transit_at', 'On the road'],
    ['delivered_at', 'Delivered'],
    ['failed_at', 'Failed'],
    ['cancelled_at', 'Cancelled']
  ];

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

  function dateTime(text) {
    return Timing.formatDateTime(Timing.parseServerTime(text));
  }

  function stop(iconName, label, place) {
    var wrap = el('div', 'delivery-stop');
    wrap.appendChild(icon(iconName));
    var text = el('div');
    text.appendChild(el('div', 'delivery-stop__label', label + ' · ' + place.name));
    text.appendChild(el('div', null, place.address + ', ' + place.district));
    wrap.appendChild(text);
    return wrap;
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
    titles.appendChild(el('h2', 'type-headline-sm delivery-title',
      delivery.equipment + (delivery.units > 1 ? ' × ' + delivery.units : '')));
    titles.appendChild(el('p', 'type-body-sm delivery-subtitle',
      delivery.delivery_ref + ' · rental ' + delivery.rental_ref + ' · ' + delivery.vehicle.plate_number));
    main.appendChild(titles);
    head.appendChild(main);
    var badges = el('div', 'delivery-badges');
    if (delivery.trip_type === 'return') badges.appendChild(badge('Return', 'active'));
    badges.appendChild(badge(status[0], status[1]));
    head.appendChild(badges);
    card.appendChild(head);

    card.appendChild(stop('upload', 'Pick up', delivery.pickup));
    card.appendChild(stop('location_on', 'Drop off', delivery.dropoff));

    var steps = el('ul', 'history-steps');
    function step(label, value) {
      var row = el('li');
      row.appendChild(el('span', null, label));
      row.appendChild(el('span', null, value));
      steps.appendChild(row);
    }
    step('Planned for', dateTime(delivery.scheduled_at));
    STEPS.forEach(function (s) {
      if (delivery[s[0]]) step(s[1], dateTime(delivery[s[0]]));
    });
    card.appendChild(steps);

    var reason = delivery.status === 'failed' ? delivery.failure_reason : delivery.cancel_reason;
    if (reason && delivery.status !== 'delivered') card.appendChild(el('p', 'delivery-outcome', 'Reason: ' + reason));

    var ratings = EquipifyReviews.prompts(delivery.reviews, delivery.equipment + ' · ' + delivery.delivery_ref, function () { list.reload(); });
    if (ratings) card.appendChild(ratings);
    return card;
  }

  // ---------- List and filter ----------
  var tabs = document.querySelectorAll('.filter-tab');

  var list = EquipifyList.create({
    endpoint: '/delivery-personnel/deliveries/history',
    container: document.getElementById('historyGrid'),
    pager: document.getElementById('historyPager'),
    countLabel: document.getElementById('historyCount'),
    searchInput: document.getElementById('historySearch'),
    filters: {
      trip_type: document.getElementById('historyTrip'),
      from: document.getElementById('historyFrom'),
      to: document.getElementById('historyTo'),
      sort: document.getElementById('historySort')
    },
    perPage: 8,
    emptyMessage: 'No finished deliveries here.',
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
