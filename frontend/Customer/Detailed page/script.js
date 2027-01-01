(function () {
  'use strict';

  /* ==========================================================================
     Equipify — equipment detail page. Loads one listing from
     GET /equipment/{id} (?id= in the URL, and the dates chosen on the Browsing
     page as &start=&end=) and renders its gallery, the type's
     spec values, the renting party, and a booking estimate. Signed-in
     customers get the server's own price for their dates (POST
     /customer/rentals/quote); other visitors see the part that needs no quote.
     ========================================================================== */

  /* ==========================================================================
     Top Nav — mobile search toggle
     ========================================================================== */

  var searchToggle = document.getElementById('mobile-search-toggle');
  var searchPanel = document.getElementById('mobile-search-panel');

  if (searchToggle && searchPanel) {
    searchToggle.addEventListener('click', function () {
      var isOpen = !searchPanel.hidden;
      searchPanel.hidden = isOpen;
      searchToggle.setAttribute('aria-expanded', String(!isOpen));
      if (!isOpen) {
        var input = searchPanel.querySelector('input');
        if (input) input.focus();
      }
    });
  }

  // Searching from this page goes to the Browsing page with the term.
  document.querySelectorAll('.nav-search__input').forEach(function (input) {
    function go() {
      var q = input.value.trim();
      window.location.href = '../Browsing page/index.html' + (q ? '?q=' + encodeURIComponent(q) : '');
    }
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') go(); });
    var button = input.parentElement.querySelector('.nav-search__button');
    if (button) button.addEventListener('click', go);
  });

  /* ==========================================================================
     Helpers
     ========================================================================== */

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }
  function symbol(name) {
    var span = el('span', 'material-symbols-outlined', name);
    span.setAttribute('aria-hidden', 'true');
    return span;
  }
  function formatLKR(amount) {
    return 'LKR ' + Number(amount).toLocaleString('en-LK', { maximumFractionDigits: 2 });
  }

  var listing = null;

  /* ==========================================================================
     Load the listing
     ========================================================================== */

  var loadState = document.getElementById('loadState');
  var detailGrid = document.getElementById('detailGrid');
  var id = new URLSearchParams(window.location.search).get('id');

  function showMissing(text) {
    loadState.textContent = text;
    loadState.classList.add('load-state--error');
    var back = el('a', null, ' Browse all equipment');
    back.href = '../Browsing page/index.html';
    loadState.appendChild(back);
  }

  if (!id || !/^\d+$/.test(id)) {
    showMissing('No equipment was selected.');
    return;
  }

  EquipifyApi.get('/equipment/' + id).then(function (res) {
    if (!res.ok) {
      showMissing(res.status === 404 ? 'This equipment is no longer available.' : res.error);
      return;
    }
    listing = res.data;
    render(listing);
    loadState.hidden = true;
    detailGrid.hidden = false;
    initBooking();
  });

  /* ==========================================================================
     Render
     ========================================================================== */

  function render(item) {
    document.title = item.title + ' | Equipify';

    // Breadcrumb: Browse › Category › Type › Title, each step filtering the browse page.
    var crumbs = document.getElementById('breadcrumbs');
    crumbs.textContent = '';
    var steps = [
      ['Browse', '../Browsing page/index.html'],
      [item.category_name, '../Browsing page/index.html?category=' + item.category_id],
      [item.type_name, '../Browsing page/index.html?category=' + item.category_id + '&type=' + item.type_id]
    ];
    steps.forEach(function (step) {
      var a = el('a', null, step[0]);
      a.href = step[1];
      crumbs.appendChild(a);
      var sep = symbol('chevron_right');
      sep.classList.add('breadcrumbs__sep');
      crumbs.appendChild(sep);
    });
    crumbs.appendChild(el('span', 'breadcrumbs__current', item.title));

    // Header
    document.getElementById('typeBadge').textContent = item.type_name;
    document.getElementById('conditionChip').textContent = item.condition_label + ' condition';
    document.getElementById('districtText').textContent = item.district;
    document.getElementById('equipmentTitle').textContent = item.title;
    var sub = [item.brand, item.model].filter(Boolean).join(' ');
    document.getElementById('equipmentSub').textContent = sub ? sub + (item.year_made ? ' · ' + item.year_made : '') : '';

    renderGallery(item);
    renderSpecs(item);

    if (item.description) {
      document.getElementById('descriptionText').textContent = item.description;
      document.getElementById('aboutSection').hidden = false;
    }

    // Renting party
    var owner = item.owner;
    document.getElementById('partyInitials').textContent = owner.business_name.split(/\s+/).map(function (w) { return w.charAt(0); }).join('').slice(0, 2).toUpperCase();
    document.getElementById('partyName').textContent = owner.business_name;
    document.getElementById('partyVerified').hidden = !owner.verified;
    var partyBits = ['Based in ' + owner.district, 'On Equipify since ' + owner.member_since];
    if (owner.rating_count > 0) partyBits.push('★ ' + owner.avg_rating.toFixed(1) + ' (' + owner.rating_count + ' reviews)');
    document.getElementById('partySub').textContent = partyBits.join(' • ');

    // "Message" opens (or starts) a conversation with this renting party about the listing.
    document.getElementById('messageOwnerBtn').addEventListener('click', function () {
      window.location.href = '../Messages/index.html?' + new URLSearchParams({
        to: owner.business_name,
        role: 'renting_party',
        about: item.title
      }).toString();
    });

    var wishlistBtn = document.getElementById('wishlistBtn');
    EquipifyWishlist.bind(wishlistBtn, item.equipment_id, function (saved) {
      wishlistBtn.classList.toggle('is-saved', saved);
      wishlistBtn.setAttribute('aria-pressed', String(saved));
      document.getElementById('wishlistIcon').textContent = saved ? 'favorite' : 'favorite_border';
      document.getElementById('wishlistLabel').textContent = saved ? 'Saved' : 'Wishlist';
    });

    // Self pickup happens at the renting party's district.
    document.getElementById('pickupDesc').textContent =
      'Collect it from the renting party in ' + item.district + ' and return it with your own transport.';

    // Price + availability
    document.getElementById('dailyPrice').textContent = formatLKR(item.daily_rate_lkr);
    var availability = document.getElementById('availabilityText');
    // Booked today still leaves later dates: the quote below says whether those are free.
    availability.textContent = item.free_today ? 'Available Now'
      : (item.status === 'available' ? 'Booked today, choose later dates' : 'In maintenance');
    availability.classList.toggle('pricing-header__status--muted', !item.free_today);
  }

  function renderSpecs(item) {
    var grid = document.getElementById('specsGrid');
    grid.textContent = '';

    function add(icon, label, value) {
      var cell = el('div', 'spec-item');
      var l = el('span', 'spec-item__label');
      if (icon) l.appendChild(symbol(icon));
      l.appendChild(document.createTextNode(' ' + label));
      cell.appendChild(l);
      cell.appendChild(el('span', 'spec-item__value', value));
      grid.appendChild(cell);
    }

    // The type's own spec fields first, then the facts every listing has.
    item.specs.forEach(function (spec) { add(null, spec.label, spec.display); });
    if (item.year_made) add('calendar_month', 'Year', String(item.year_made));
    add('verified', 'Condition', item.condition_label);
    if (item.quantity > 1) add('inventory_2', 'Units available', String(item.quantity));

    if (item.extra_specs) {
      document.getElementById('extraSpecsText').textContent = item.extra_specs;
      document.getElementById('extraSpecs').hidden = false;
    }
  }

  /* ==========================================================================
     Image Gallery — arrow navigation + thumbnail click, in sync
     ========================================================================== */

  var galleryImages = [];
  var currentIndex = 0;
  var mainImage = document.getElementById('galleryMainImage');

  function renderGallery(item) {
    galleryImages = item.photos.map(function (p, i) {
      return { src: EquipifyApi.url(p.url), alt: item.title + ' — photo ' + (i + 1) };
    });
    document.getElementById('galleryEmptyIcon').textContent = item.category_icon || 'construction';
    document.getElementById('galleryEmpty').hidden = galleryImages.length > 0;
    mainImage.hidden = galleryImages.length === 0;
    document.getElementById('galleryNav').hidden = galleryImages.length < 2;

    var thumbs = document.getElementById('galleryThumbs');
    thumbs.textContent = '';
    if (galleryImages.length > 1) {
      galleryImages.forEach(function (image, index) {
        var thumb = el('button', 'gallery__thumb');
        thumb.type = 'button';
        thumb.setAttribute('aria-label', 'Show photo ' + (index + 1));
        var img = el('img');
        img.src = image.src;
        img.alt = '';
        thumb.appendChild(img);
        thumb.addEventListener('click', function () { goToIndex(index); });
        thumbs.appendChild(thumb);
      });
    }
    if (galleryImages.length) goToIndex(0);
  }

  function goToIndex(index) {
    var total = galleryImages.length;
    if (!total) return;
    currentIndex = ((index % total) + total) % total; // wrap both directions
    mainImage.src = galleryImages[currentIndex].src;
    mainImage.alt = galleryImages[currentIndex].alt;
    document.querySelectorAll('#galleryThumbs .gallery__thumb').forEach(function (thumb, i) {
      thumb.classList.toggle('is-active', i === currentIndex);
    });
  }

  document.getElementById('galleryPrev').addEventListener('click', function () { goToIndex(currentIndex - 1); });
  document.getElementById('galleryNext').addEventListener('click', function () { goToIndex(currentIndex + 1); });

  /* ==========================================================================
     Booking estimate
     The price of a set of dates always comes from the server, which also says
     whether enough units are free. The earliest start date leaves room for the
     request windows (see shared/rental-timing.js): owner response, payment,
     then delivery the day before the start.
     ========================================================================== */

  var QUOTE_DELAY_MS = 250;
  var Timing = window.EquipifyRentalTiming;

  var startDateInput = document.getElementById('startDate');
  var endDateInput = document.getElementById('endDate');
  var dateError = document.getElementById('dateError');
  var unitInput = document.getElementById('unitCount');
  var rateLine = document.getElementById('rateLine');
  var rateTotal = document.getElementById('rateTotal');
  var grandTotal = document.getElementById('grandTotal');
  var totalLabel = document.getElementById('totalLabel');
  var deliveryRow = document.getElementById('deliveryRow');
  var deliveryValue = document.getElementById('deliveryValue');
  var depositRow = document.getElementById('depositRow');
  var depositValue = document.getElementById('depositValue');
  var requestRentalBtn = document.getElementById('requestRentalBtn');
  var logisticsDeliveryRadio = document.getElementById('logisticsDeliveryRadio');
  var logisticsSelfRadio = document.getElementById('logisticsSelfRadio');
  var logisticsDeliveryOption = document.getElementById('logisticsDelivery');
  var logisticsSelfOption = document.getElementById('logisticsSelf');

  var isCustomer = false;
  var quoteId = 0;      // only the newest quote may draw its price
  var quoteTimer = null;

  function getSelectedDays() {
    return Timing.daysBetween(startDateInput.value, endDateInput.value);
  }

  function units() {
    var n = parseInt(unitInput.value, 10);
    if (!(n >= 1)) n = 1;
    return Math.min(n, listing.quantity);
  }

  function showBookingError(text) {
    dateError.textContent = text;
    dateError.classList.toggle('is-visible', text !== '');
  }

  function drawPrice(days, rentalFee, delivery, deposit, total) {
    var count = units();
    rateLine.textContent = formatLKR(listing.daily_rate_lkr) + ' x ' + days + (days === 1 ? ' day' : ' days') +
      (count > 1 ? ' x ' + count + ' units' : '');
    rateTotal.textContent = formatLKR(rentalFee);
    deliveryRow.hidden = !logisticsDeliveryRadio.checked;
    deliveryValue.textContent = delivery;
    depositRow.hidden = !(deposit > 0);
    depositValue.textContent = formatLKR(deposit);
    grandTotal.textContent = total === null ? '—' : formatLKR(total);
  }

  function recalculate() {
    var days = getSelectedDays();
    var valid = days > 0;
    var thisQuote = ++quoteId;
    clearTimeout(quoteTimer);

    showBookingError(!valid && startDateInput.value !== '' && endDateInput.value !== ''
      ? 'End date must be after the start date.' : '');

    // Everything but the delivery fee can be shown at once.
    var isDelivery = logisticsDeliveryRadio.checked;
    var rentalFee = valid ? listing.daily_rate_lkr * days * units() : 0;
    var deposit = listing.deposit_lkr * units();
    var needsQuote = valid && isCustomer && listing.status === 'available';
    totalLabel.textContent = isDelivery && !isCustomer ? 'Total before delivery' : 'Total Estimated';
    drawPrice(valid ? days : 0, rentalFee, isCustomer ? '…' : 'Log in to see', deposit,
      valid && !(needsQuote && isDelivery) ? rentalFee + deposit : null);
    if (!needsQuote) return;

    quoteTimer = setTimeout(function () {
      EquipifyApi.post('/customer/rentals/quote', {
        equipment_id: listing.equipment_id,
        start_date: startDateInput.value,
        end_date: endDateInput.value,
        units: units(),
        logistics: isDelivery ? 'platform_delivery' : 'self_pickup'
      }).then(function (res) {
        if (thisQuote !== quoteId) return;
        if (!res.ok) {
          var first = Object.keys(res.fields)[0];
          deliveryValue.textContent = '—';
          showBookingError(first ? res.fields[first] : res.error);
          return;
        }
        var price = res.data.price;
        drawPrice(res.data.days, price.rental_fee_lkr, formatLKR(price.delivery_fee_lkr), price.deposit_lkr, price.total_lkr);
      });
    }, QUOTE_DELAY_MS);
  }

  function setLogisticsSelection() {
    logisticsDeliveryOption.classList.toggle('is-selected', logisticsDeliveryRadio.checked);
    logisticsSelfOption.classList.toggle('is-selected', logisticsSelfRadio.checked);
    recalculate();
  }

  function initBooking() {
    var earliest = Timing.earliestStartISO();
    startDateInput.min = earliest;
    var chosen = new URLSearchParams(window.location.search);
    var start = Timing.parseISODate(chosen.get('start')) ? chosen.get('start') : '';
    if (start < earliest) start = earliest;
    var end = Timing.parseISODate(chosen.get('end')) ? chosen.get('end') : '';
    startDateInput.value = start;
    endDateInput.value = end > start ? end : Timing.addDaysISO(start, 3);
    endDateInput.min = Timing.addDaysISO(start, 1);
    document.getElementById('dateHint').textContent =
      'Earliest start: ' + Timing.formatDate(earliest) + '. This leaves time for the renting party to respond ' +
      '(by the end of the next day), for payment (by the end of the day after acceptance), and for delivery the day before.';

    if (listing.quantity > 1) {
      document.getElementById('quantityField').hidden = false;
      unitInput.max = String(listing.quantity);
      document.getElementById('unitMax').textContent = '(up to ' + listing.quantity + ')';
    }

    startDateInput.addEventListener('change', function () {
      // Typed dates can bypass the picker's min, so clamp to the earliest start.
      if (startDateInput.value && startDateInput.value < earliest) {
        startDateInput.value = earliest;
      }
      if (startDateInput.value) {
        endDateInput.min = Timing.addDaysISO(startDateInput.value, 1);
        if (endDateInput.value && endDateInput.value <= startDateInput.value) {
          endDateInput.value = Timing.addDaysISO(startDateInput.value, 1);
        }
      }
      recalculate();
    });
    endDateInput.addEventListener('change', recalculate);
    unitInput.addEventListener('input', recalculate);
    logisticsDeliveryRadio.addEventListener('change', setLogisticsSelection);
    logisticsSelfRadio.addEventListener('change', setLogisticsSelection);

    if (listing.status !== 'available') {
      requestRentalBtn.disabled = true;
    }
    requestRentalBtn.addEventListener('click', function () {
      if (getSelectedDays() <= 0 || startDateInput.value < earliest) {
        showBookingError('Pick a start date and a later end date.');
        startDateInput.focus();
        return;
      }
      // The request itself (address, contact, agreement) is confirmed on the
      // next page, which checks the dates with the server again.
      var params = new URLSearchParams({
        id: id,
        start: startDateInput.value,
        end: endDateInput.value,
        units: String(units()),
        logistics: logisticsSelfRadio.checked ? 'self' : 'delivery'
      });
      window.location.href = '../Confirm Request/index.html?' + params.toString();
    });

    EquipifyWishlist.load().then(function (state) {
      isCustomer = state.isCustomer;
      recalculate();
    });
  }
})();
