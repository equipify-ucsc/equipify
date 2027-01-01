/* ==========================================================================
   Equipify — Customer Profile
   Personal details, the rentals that are going on, open jobs and the ratings
   others gave (vanilla JS, needs shared/api.js, session.js, profile.js, list.js,
   rental-timing.js and reviews.js)
   ========================================================================== */

(function () {
  'use strict';

  // ---------- Ratings & reviews (GET /reviews) ----------
  var reviewTabs = document.querySelectorAll('.review-tab');

  var reviews = EquipifyList.create({
    endpoint: '/reviews',
    container: document.getElementById('reviewList'),
    pager: document.getElementById('reviewPager'),
    perPage: 4,
    extraParams: { context: 'rental' },
    emptyMessage: 'No reviews here yet.',
    renderItem: EquipifyReviews.card,
    onLoad: function (data) {
      reviewTabs.forEach(function (tab) {
        var n = data.summary[tab.getAttribute('data-context')].count;
        tab.querySelector('span').textContent = n ? '(' + n + ')' : '';
      });
    }
  });

  reviewTabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      reviewTabs.forEach(function (t) {
        t.classList.toggle('is-active', t === tab);
        t.setAttribute('aria-selected', String(t === tab));
      });
      reviews.setParam('context', tab.getAttribute('data-context'));
    });
  });

  // ---------- Profile header + edit form (GET/PUT /profile) ----------
  // The profile also carries the numbers of every [data-stat]. The contact name
  // and photo are drawn by session.js ([data-user-name], [data-user-avatar]).
  var editCard = document.getElementById('editCard');
  var editBtn = document.getElementById('editProfileBtn');
  var form = document.getElementById('profileForm');
  var formError = document.getElementById('profileFormError');
  var saveBtn = document.getElementById('saveProfileBtn');

  var photo = EquipifyProfile.initPhotoUploader({
    changeBtn: document.getElementById('changePhotoBtn'),
    removeBtn: document.getElementById('removePhotoBtn')
  });

  // The last profile the server confirmed, so Cancel can restore the form.
  var saved = null;

  function setText(id, value) {
    var node = document.getElementById(id);
    if (node) node.textContent = value || '–';
  }

  function fillProfile(p) {
    saved = p;
    var address = [p.address_line, p.district].filter(function (part) { return part; }).join(', ');
    setText('profileCompany', p.company_name || p.full_name);
    setText('profileEmail', p.email);
    setText('profilePhone', p.phone);
    setText('profileAddress', address);
    document.querySelectorAll('[data-stat]').forEach(function (node) {
      var stat = node.getAttribute('data-stat');
      node.textContent = stat === 'total_spent_lkr'
        ? 'LKR ' + Math.round(p.stats[stat]).toLocaleString('en-LK')
        : p.stats[stat];
    });
    setText('ratingTile', p.rating_count ? p.avg_rating.toFixed(1) : '');
    setText('ratingChip', p.rating_count
      ? p.avg_rating.toFixed(1) + ' average (' + p.rating_count + (p.rating_count === 1 ? ' review)' : ' reviews)')
      : 'No ratings yet');

    form.elements.full_name.value = p.full_name || '';
    form.elements.company_name.value = p.company_name || '';
    document.getElementById('emailInput').value = p.email || '';
    form.elements.phone.value = p.phone || '';
    form.elements.address_line.value = p.address_line || '';
    EquipifyProfile.fillDistricts(form.elements.district, p.district);

    photo.setHasPhoto(!!p.photo_url);
  }

  function setEditing(on) {
    editCard.hidden = !on;
    editBtn.setAttribute('aria-expanded', on ? 'true' : 'false');
    formError.hidden = true;
    if (on) {
      editCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
      form.elements.full_name.focus({ preventScroll: true });
    } else if (saved) {
      fillProfile(saved);
    }
  }

  EquipifyApi.get('/profile').then(function (res) {
    if (!res.ok) {
      setText('profileCompany', 'Profile unavailable');
      return;
    }
    fillProfile(res.data);
  });

  editBtn.addEventListener('click', function () {
    setEditing(editCard.hidden);
  });
  document.getElementById('cancelEditBtn').addEventListener('click', function () {
    setEditing(false);
  });

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    formError.hidden = true;
    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }

    saveBtn.disabled = true;
    EquipifyApi.put('/profile', {
      full_name: form.elements.full_name.value,
      company_name: form.elements.company_name.value,
      phone: form.elements.phone.value,
      address_line: form.elements.address_line.value,
      district: form.elements.district.value
    }).then(function (res) {
      saveBtn.disabled = false;
      if (!res.ok) {
        EquipifyProfile.showFormError(formError, res);
        return;
      }
      fillProfile(res.data);
      setEditing(false);
      EquipifySession.refresh();
      EquipifyProfile.toast('Profile updated successfully.');
    });
  });

  // ---------- Upcoming and active rentals (GET /customer/rentals?tab=active) ----------
  // The section shows the newest few; every rental, and everything else that can
  // be done with one, is on the Rental History page.
  var RENTALS_SHOWN = 4;
  var RENTAL_STATUSES = {
    paid: ['Confirmed', 'completed'],
    active: ['On Rent', 'active'],
    overdue: ['Overdue', 'rejected'],
    returned: ['Returned', 'completed']
  };
  var Timing = window.EquipifyRentalTiming;

  function inDays(n, text) {
    return n === 1 ? '1 day' + text : n + ' days' + text;
  }

  /** How long there is to go, or how late it is. */
  function timeLeft(rental) {
    var today = Timing.toISODate(new Date());
    if (rental.status === 'paid') {
      var toStart = Timing.daysBetween(today, rental.start_date);
      return toStart > 0 ? 'Starts in ' + inDays(toStart, '') : 'Waiting for the handover';
    }
    if (rental.status === 'returned') {
      return rental.return_check ? 'Your deposit is being settled' : 'Waiting for the inspection';
    }
    var left = Timing.daysBetween(today, rental.end_date);
    if (left > 0) return inDays(left, ' left');
    return left === 0 ? 'Due back today' : inDays(-left, ' late');
  }

  function detailCell(label, value) {
    var cell = el('div', 'detail-cell');
    cell.appendChild(el('div', 'detail-cell-label', label));
    cell.appendChild(el('div', 'detail-cell-value', value));
    return cell;
  }

  function rentalCard(rental) {
    var card = el('div', 'card card--hover entity-card');
    var head = el('div', 'entity-card-head');
    var main = el('div', 'entity-card-main');
    var thumb = el('div', 'entity-thumb');
    if (rental.equipment.photo_url) {
      var img = el('img', 'entity-thumb__image');
      img.src = EquipifyApi.url(rental.equipment.photo_url);
      img.alt = '';
      thumb.appendChild(img);
    } else {
      var glyph = el('span', 'icon icon-xl', rental.equipment.category_icon);
      glyph.setAttribute('aria-hidden', 'true');
      thumb.appendChild(glyph);
    }
    main.appendChild(thumb);
    var names = el('div');
    names.appendChild(el('h3', 'type-headline-sm entity-title', rental.equipment.title));
    names.appendChild(el('p', 'type-body-sm entity-subtitle', rental.counterparty.name + ' · ' + rental.rental_ref));
    main.appendChild(names);
    head.appendChild(main);
    // Return due is not a status: docs/rental-api-contract.md, A.1.
    var isDue = rental.status === 'active' && rental.end_date <= Timing.toISODate(new Date());
    var status = isDue ? ['Return Due', 'pending'] : RENTAL_STATUSES[rental.status];
    var badge = el('span', 'badge-status badge-status--' + status[1]);
    var dot = el('span', 'badge-status__dot');
    dot.setAttribute('aria-hidden', 'true');
    badge.appendChild(dot);
    badge.appendChild(document.createTextNode(' ' + status[0]));
    head.appendChild(badge);
    card.appendChild(head);

    var dates = el('div', 'entity-detail-grid');
    dates.appendChild(detailCell('Start Date', Timing.formatDate(rental.start_date)));
    dates.appendChild(detailCell('End Date', Timing.formatDate(rental.end_date)));
    card.appendChild(dates);
    card.appendChild(metaRow(isDue || rental.status === 'overdue' ? 'event_busy' : 'schedule', timeLeft(rental)));

    var footer = el('div', 'entity-footer');
    var change = rental.change_request;
    var isOpen = rental.status === 'active' && change !== null &&
      (change.status === 'pending' || (change.status === 'approved' && !change.applied_at));
    if (rental.actions.can_extend || isOpen) {
      var extend = el('a', 'btn-solid');
      extend.href = '../Change Dates/index.html?rental=' + rental.rental_id;
      var calendar = el('span', 'icon icon-sm', 'calendar_month');
      calendar.setAttribute('aria-hidden', 'true');
      extend.appendChild(calendar);
      extend.appendChild(document.createTextNode(!isOpen ? ' Extend' : (change.status === 'approved' ? ' Pay for Extension' : ' View Request')));
      footer.appendChild(extend);
    } else {
      var view = el('a', 'btn-outline', 'View in Rental History');
      view.href = '../Rental History/index.html';
      footer.appendChild(view);
    }
    card.appendChild(footer);
    return card;
  }

  EquipifyApi.query('/customer/rentals', { tab: 'active', per_page: RENTALS_SHOWN }).then(function (res) {
    var grid = document.getElementById('activeRentalsGrid');
    grid.textContent = '';
    if (!res.ok) {
      grid.appendChild(el('p', 'open-jobs-state', res.error));
      return;
    }
    if (res.data.items.length === 0) {
      grid.appendChild(el('p', 'open-jobs-state', 'No upcoming or active rentals right now.'));
      return;
    }
    res.data.items.forEach(function (rental) { grid.appendChild(rentalCard(rental)); });
  });

  // ---------- Open jobs (GET /customer/jobs) ----------
  // The section shows the newest few open jobs; the full list, and every
  // action on a job, lives on the Job History page.
  var OPEN_JOBS_SHOWN = 3;
  var openJobsGrid = document.getElementById('openJobsGrid');
  var openJobCounts = document.querySelectorAll('[data-open-job-count]');

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function metaRow(iconName, text) {
    var row = el('div', 'entity-meta-row');
    var glyph = el('span', 'icon icon-sm', iconName);
    glyph.setAttribute('aria-hidden', 'true');
    row.appendChild(glyph);
    row.appendChild(el('span', 'type-body-sm', text));
    return row;
  }

  function formatDate(value) {
    var parsed = new Date(String(value).replace(' ', 'T'));
    if (isNaN(parsed.getTime())) return String(value);
    return parsed.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
  }

  function openJobCard(job) {
    var card = el('div', 'card card--hover entity-card');

    var head = el('div', 'entity-card-head');
    var main = el('div', 'entity-card-main');
    main.appendChild(el('h3', 'type-headline-sm entity-title', job.title));
    head.appendChild(main);
    var badge = el('span', 'badge-status badge-status--pending');
    var dot = el('span', 'badge-status__dot');
    dot.setAttribute('aria-hidden', 'true');
    badge.appendChild(dot);
    badge.appendChild(document.createTextNode(' Open'));
    head.appendChild(badge);
    card.appendChild(head);

    card.appendChild(metaRow('calendar_today', 'Posted ' + formatDate(job.published_at)));
    card.appendChild(metaRow('groups', job.bid_count === 1 ? '1 bid' : job.bid_count + ' bids'));

    var footer = el('div', 'entity-footer');
    var link = el('a', 'btn-outline', 'View in Job History');
    link.href = '../Job History/index.html';
    footer.appendChild(link);
    card.appendChild(footer);
    return card;
  }

  if (openJobsGrid) {
    EquipifyApi.get('/customer/jobs').then(function (res) {
      openJobsGrid.textContent = '';
      if (!res.ok) {
        openJobsGrid.appendChild(el('p', 'open-jobs-state', res.error));
        return;
      }

      var open = res.data.filter(function (job) { return job.status === 'open'; });
      openJobCounts.forEach(function (node) { node.textContent = open.length; });

      if (open.length === 0) {
        openJobsGrid.appendChild(el('p', 'open-jobs-state', 'No open jobs right now. Post one from Job History.'));
        return;
      }
      open.slice(0, OPEN_JOBS_SHOWN).forEach(function (job) {
        openJobsGrid.appendChild(openJobCard(job));
      });
    });
  }
})();
