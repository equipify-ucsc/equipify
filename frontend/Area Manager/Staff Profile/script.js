/* ==========================================================================
   Equipify — Staff Profile (Area Manager)
   One delivery person or technician of this manager's area, opened from the
   View button on either list as ?staff=<user_id>. Mobile navigation lives in
   ../../shared/script.js.

   GET /area-manager/staff/{id}
   PUT /area-manager/staff/{id}/availability  {availability_status}
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;
  var Reviews = window.EquipifyReviews;

  // value -> [label, badge style]
  var AVAILABILITY = {
    available: ['Available', 'active'],
    busy: ['Busy', 'pending'],
    unavailable: ['Unavailable', 'rejected']
  };
  var ACCOUNT = {
    active: ['Active', 'active'],
    suspended: ['Suspended', 'pending'],
    banned: ['Banned', 'rejected'],
    deactivated: ['Deactivated', 'rejected']
  };
  var TRIP = {
    assigned: ['Assigned', 'active'],
    picked_up: ['Picked Up', 'active'],
    in_transit: ['In Transit', 'active'],
    delivered: ['Delivered', 'completed'],
    failed: ['Failed', 'rejected'],
    cancelled: ['Cancelled', 'draft']
  };
  // role -> [label, its list]
  var ROLES = {
    delivery_personnel: ['Delivery personnel', '../Delivery Personnel/index.html'],
    maintenance_tech: ['Maintenance technician', '../Maintenance Technicians/index.html']
  };

  var staffId = new URLSearchParams(window.location.search).get('staff') || '';
  var content = document.getElementById('staffContent');
  var message = document.getElementById('staffMessage');
  var availabilityBtn = document.getElementById('availabilityBtn');
  var availabilityError = document.getElementById('availabilityError');
  var person = null;

  function $(id) { return document.getElementById(id); }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function badge(entry) {
    return el('span', 'badge-status badge-status--' + entry[1], entry[0]);
  }

  var toastTimer;
  function toast(text) {
    var box = $('toast');
    box.textContent = text;
    box.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { box.classList.remove('is-visible'); }, 2600);
  }

  document.querySelectorAll('.is-stub').forEach(function (link) {
    link.addEventListener('click', function (event) {
      event.preventDefault();
      toast((link.getAttribute('data-stub-label') || 'This section') + ' is coming soon.');
    });
  });

  // ---------- Drawing ----------

  /** rows: [term, text or node]; an empty one reads "Not provided". */
  function fillDetails(list, rows) {
    list.textContent = '';
    rows.forEach(function (row) {
      var wrap = el('div');
      wrap.appendChild(el('dt', null, row[0]));
      var value = el('dd');
      if (row[1] instanceof Node) value.appendChild(row[1]);
      else value.textContent = row[1] === null || row[1] === '' ? 'Not provided' : row[1];
      wrap.appendChild(value);
      list.appendChild(wrap);
    });
  }

  function day(timestamp) {
    return Timing.formatDate(timestamp.slice(0, 10));
  }

  function years(count) {
    return count === null ? null : count + (count === 1 ? ' year' : ' years');
  }

  function tripItem(trip) {
    var item = el('li', 'staff-trip');
    var text = el('div');
    text.appendChild(el('strong', null, trip.equipment));
    text.appendChild(el('span', 'staff-muted', trip.delivery_ref + (trip.trip_type === 'return' ? ' · Return' : '') +
      ' · ' + trip.pickup_district + ' to ' + trip.dropoff_district +
      (trip.scheduled_at ? ' · ' + day(trip.scheduled_at) : '') + (trip.vehicle ? ' · ' + trip.vehicle : '')));
    item.appendChild(text);
    item.appendChild(badge(TRIP[trip.status]));
    return item;
  }

  function fillTrips(list, trips, empty) {
    list.textContent = '';
    trips.forEach(function (trip) { list.appendChild(tripItem(trip)); });
    if (!trips.length) list.appendChild(el('li', 'staff-muted', empty));
  }

  function renderAvailability() {
    var box = $('staffAvailability');
    box.textContent = '';
    box.appendChild(badge(AVAILABILITY[person.availability_status]));
    availabilityBtn.textContent = person.availability_status === 'available' ? 'Mark unavailable' : 'Mark available';
    availabilityError.hidden = true;
  }

  function renderDriver() {
    var expiry = Timing.formatDate(person.license_expiry);
    var rating = el('span');
    if (person.rating_count) {
      rating.appendChild(Reviews.stars(Math.round(person.avg_rating)));
      rating.appendChild(document.createTextNode(' ' + person.avg_rating.toFixed(1) + ' (' + person.rating_count + ')'));
    } else {
      rating.textContent = 'No ratings yet';
    }
    fillDetails($('staffWork'), [
      ['Driving licence', person.driving_license_no + ' (class ' + person.license_class + ')'],
      ['Licence expires', person.license_expired ? expiry + ' · Expired' : expiry],
      ['Usual vehicle', person.vehicle_type],
      ['Experience', years(person.years_experience)],
      ['Customer rating', rating]
    ]);
    var counts = person.trip_counts;
    $('tripCounts').textContent = counts.delivered + ' delivered · ' + counts.failed + ' failed · ' + counts.cancelled + ' cancelled';
    fillTrips($('currentTrips'), person.current_trips, 'Nothing to deliver right now.');
    fillTrips($('recentTrips'), person.recent_trips, 'No finished deliveries yet.');
    $('tripsCard').hidden = false;
  }

  function renderTechnician() {
    fillDetails($('staffWork'), [
      ['Categories serviced', person.categories.join(', ')],
      ['Experience', years(person.years_experience)]
    ]);
  }

  function render() {
    var role = ROLES[person.role];
    document.title = 'Equipify - ' + person.full_name;
    $('staffName').textContent = person.full_name;
    $('staffRole').textContent = role[0];
    $('backLink').href = role[1];
    var active = document.querySelector('.sidenav-link[href="' + role[1] + '"]');
    if (active) active.classList.add('is-active');

    if (person.photo_url) {
      var photo = el('img');
      photo.alt = '';
      // A photo that cannot be loaded leaves the placeholder where it is.
      photo.addEventListener('load', function () { $('staffPhoto').replaceChildren(photo); });
      photo.src = EquipifyApi.url(person.photo_url);
    }

    fillDetails($('staffAccount'), [
      ['Phone', person.phone],
      ['Email', person.email],
      ['District', person.district],
      ['Area', person.area_name || 'Not in an area yet'],
      ['Account', badge(ACCOUNT[person.account_status])],
      ['Registered', day(person.registered_at) + ' by ' + person.registered_by]
    ]);
    $('staffBio').textContent = person.bio || 'No description yet.';
    if (person.role === 'delivery_personnel') renderDriver();
    else renderTechnician();
    renderAvailability();

    message.hidden = true;
    content.hidden = false;
  }

  // ---------- Availability ----------
  availabilityBtn.addEventListener('click', function () {
    availabilityBtn.disabled = true;
    availabilityError.hidden = true;
    EquipifyApi.put('/area-manager/staff/' + person.user_id + '/availability', {
      availability_status: person.availability_status === 'available' ? 'unavailable' : 'available'
    }).then(function (res) {
      availabilityBtn.disabled = false;
      if (!res.ok) {
        availabilityError.textContent = res.error;
        availabilityError.hidden = false;
        return;
      }
      person = res.data;
      renderAvailability();
      toast(person.full_name + ' is now ' + AVAILABILITY[person.availability_status][0].toLowerCase() + '.');
    });
  });

  // ---------- Loading ----------
  if (!/^[1-9]\d*$/.test(staffId)) {
    message.textContent = 'Choose somebody from Delivery Personnel or Maintenance Technicians to see their profile.';
    return;
  }
  EquipifyApi.get('/area-manager/staff/' + staffId).then(function (res) {
    if (!res.ok) {
      message.textContent = res.error;
      return;
    }
    person = res.data;
    render();
  });
})();
