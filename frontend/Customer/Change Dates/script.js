/* ==========================================================================
   Equipify — Customer Change Dates
   Reached with ?rental=<rental_id> (and optionally &type=early_return) from
   Rental History, the Profile's Extend buttons or a notification. Asks the
   renting party for a later or an earlier end date, shows what it costs and what
   became of it, and pays for an approved extension.

   PayHere sends the customer back here with &order=<order id>, or with
   &cancelled=1. Neither proves anything: only the server knows whether the money
   arrived, so this page asks it until it does.

   GET  /customer/rentals/{id}/change-requests
   POST /customer/rentals/{id}/change-requests/quote        {type, requested_end_date}
   POST /customer/rentals/{id}/change-requests              {type, requested_end_date, reason}
   POST /customer/rentals/{id}/change-requests/{id}/cancel
   POST /payments/checkout                                  {purpose: 'extension', change_request_id}
   GET  /customer/payments/{order id}                       how that checkout ended
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;
  var POLL_MS = 3000;
  var POLL_TRIES = 10;

  var params = new URLSearchParams(window.location.search);
  var rentalId = params.get('rental') || '';
  var orderId = (/^PAY-\d+/.exec(params.get('order') || '') || [''])[0];
  var path = '/customer/rentals/' + encodeURIComponent(rentalId) + '/change-requests';
  var data = null; // {rental, options, blocked, items}

  // status -> [label, badge style]
  var STATUSES = {
    pending: ['Waiting', 'pending'],
    approved: ['Approved', 'active'],
    rejected: ['Declined', 'rejected'],
    cancelled: ['Withdrawn', 'draft'],
    expired: ['Expired', 'draft']
  };

  function $(id) { return document.getElementById(id); }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function formatLKR(amount) {
    return 'LKR ' + Math.abs(amount).toLocaleString('en-LK', { maximumFractionDigits: 2 });
  }

  function days(n) {
    n = Math.abs(n);
    return n + (n === 1 ? ' day' : ' days');
  }

  function dateTime(text) {
    return Timing.formatDateTime(Timing.parseServerTime(text));
  }

  function facts(list, rows) {
    list.replaceChildren();
    rows.forEach(function (row) {
      var wrap = el('div');
      wrap.appendChild(el('dt', null, row[0]));
      wrap.appendChild(el('dd', null, row[1]));
      list.appendChild(wrap);
    });
  }

  function show(id) {
    ['errorState', 'changeView', 'checkingPanel'].forEach(function (part) { $(part).hidden = part !== id; });
  }

  function showError(text) {
    $('pageSub').hidden = true;
    $('errorText').textContent = text;
    show('errorState');
  }

  /** style: '' (neutral), is-done, is-warning or is-late */
  function showResult(iconName, style, text) {
    $('resultIcon').textContent = iconName;
    $('resultLine').className = 'status-line ' + style;
    $('resultText').textContent = text;
    $('resultLine').hidden = false;
  }

  function clearErrors() {
    ['typeError', 'newEndError', 'reasonError', 'formError', 'payError', 'waitError'].forEach(function (id) {
      $(id).textContent = '';
    });
  }

  /* ---------------- Asking ---------------- */

  function chosenType() {
    var checked = $('changeForm').querySelector('input[name="type"]:checked');
    return checked ? checked.value : '';
  }

  /** The date field only offers what the server allows for this type. */
  function limitDates() {
    var limits = data.options[chosenType()];
    $('newEnd').min = limits ? limits.min : '';
    $('newEnd').max = (limits && limits.max) || '';
    $('newEnd').disabled = !limits;
  }

  var quoteId = 0; // only the newest answer counts

  function quote() {
    var id = ++quoteId;
    var type = chosenType();
    var newEnd = $('newEnd').value;
    $('quote').hidden = true;
    $('newEndError').textContent = '';
    if (!type || !newEnd) return;
    EquipifyApi.post(path + '/quote', { type: type, requested_end_date: newEnd }).then(function (res) {
      if (id !== quoteId) return;
      if (!res.ok) {
        $('newEndError').textContent = res.fields.requested_end_date || res.fields.type || res.error;
        return;
      }
      if (!res.data.available) {
        $('newEndError').textContent = 'The equipment is already booked after your rental. Try an earlier date.';
        return;
      }
      facts($('quote'), type === 'extension'
        ? [['Extra time', days(res.data.days)], ['You pay', formatLKR(res.data.amount_lkr)]]
        : [['Days you give back', days(res.data.days)], ['You are refunded', formatLKR(res.data.amount_lkr)]]);
      $('quote').hidden = false;
    });
  }

  $('changeForm').addEventListener('change', function (event) {
    if (event.target.name === 'type') {
      $('typeError').textContent = '';
      $('newEnd').value = '';
      limitDates();
    }
    if (event.target.name === 'type' || event.target === $('newEnd')) quote();
  });

  $('changeForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if ($('sendBtn').disabled) return;
    clearErrors();
    if (!chosenType()) {
      $('typeError').textContent = 'Choose what you want to change.';
      return;
    }
    if (!$('newEnd').value) {
      $('newEndError').textContent = 'Choose the new end date.';
      return $('newEnd').focus();
    }
    $('sendBtn').disabled = true;
    EquipifyApi.post(path, {
      type: chosenType(),
      requested_end_date: $('newEnd').value,
      reason: $('reason').value
    }).then(function (res) {
      $('sendBtn').disabled = false;
      if (res.ok) {
        render(res.data);
        showResult('send', '', 'Your request is sent. We will tell you as soon as ' + data.rental.counterparty.name + ' answers.');
        return $('resultLine').focus();
      }
      if (res.status === 409) {
        return load().then(function () { showResult('info', 'is-warning', res.error); });
      }
      $('typeError').textContent = res.fields.type || '';
      $('newEndError').textContent = res.fields.requested_end_date || '';
      $('reasonError').textContent = res.fields.reason || '';
      if (!Object.keys(res.fields).length) $('formError').textContent = res.error;
    });
  });

  /* ---------------- Waiting, and paying ---------------- */

  var open = null; // the request that waits for an answer or for payment

  $('withdrawBtn').addEventListener('click', function () {
    $('withdrawBtn').disabled = true;
    EquipifyApi.post(path + '/' + open.change_request_id + '/cancel').then(function (res) {
      $('withdrawBtn').disabled = false;
      if (res.ok) {
        render(res.data);
        showResult('undo', '', 'Your request is withdrawn. The rental still ends on ' + Timing.formatDate(data.rental.end_date) + '.');
        return $('resultLine').focus();
      }
      if (res.status === 409) return load();
      $('waitError').textContent = res.error;
    });
  });

  $('payBtn').addEventListener('click', function () {
    $('payBtn').disabled = true;
    $('payError').textContent = '';
    EquipifyApi.post('/payments/checkout', { purpose: 'extension', change_request_id: open.change_request_id }).then(function (res) {
      if (res.ok) return EquipifyPayHere.leave(res.data);
      $('payBtn').disabled = false;
      // 409: it ran out, or was paid in another tab.
      if (res.status === 409) return load().then(function () { showResult('info', 'is-warning', res.error); });
      $('payError').textContent = res.error;
    });
  });

  // The browser's Back button can bring this page back exactly as it was left.
  window.addEventListener('pageshow', function (event) {
    if (event.persisted) $('payBtn').disabled = false;
  });

  function askAboutOrder(triesLeft) {
    $('pageSub').textContent = 'Order ' + orderId;
    $('checkingHeading').textContent = 'Confirming your payment';
    $('checkingText').textContent = 'Waiting for PayHere to confirm it. This usually takes a few seconds.';
    $('checkingActions').hidden = true;
    show('checkingPanel');

    EquipifyApi.get('/customer/payments/' + orderId).then(function (res) {
      if (res.status === 404) return load(); // not an order of this customer
      var payment = res.data;
      if (payment && payment.status !== 'pending') {
        return load().then(function () {
          if (payment.to_refund) {
            showResult('info', 'is-warning', 'This payment arrived when the extension was no longer waiting for it, so it was not used. Our team will refund it.');
          } else if (payment.status === 'paid') {
            showResult('task_alt', 'is-done', 'Payment received. You can keep the equipment until ' + Timing.formatDate(data.rental.end_date) + '.');
          } else {
            showResult('error', 'is-late', (payment.status === 'failed' ? 'PayHere could not take the payment' : 'The payment was cancelled') +
              ', so nothing was charged. You can try again.');
          }
        });
      }
      if (triesLeft > 0) {
        return window.setTimeout(function () { askAboutOrder(triesLeft - 1); }, POLL_MS);
      }
      $('checkingHeading').textContent = 'Not confirmed yet';
      $('checkingText').textContent = 'PayHere has not confirmed this payment yet. If you completed it, do not pay again: ' +
        'we will notify you as soon as the confirmation arrives.';
      $('checkingActions').hidden = false;
    });
  }

  $('checkAgainBtn').addEventListener('click', function () { askAboutOrder(0); });

  /* ---------------- Drawing ---------------- */

  function historyItem(item) {
    var extends_ = item.type === 'extension';
    var status = STATUSES[item.status];
    var label = item.status === 'approved' && extends_ ? (item.applied_at ? 'Paid' : 'To pay') : status[0];
    var row = el('li');
    var head = el('div', 'request-list__head');
    head.appendChild(el('span', null, (extends_ ? 'Keep until ' : 'Return by ') + Timing.formatDate(item.requested_end_date)));
    head.appendChild(el('span', 'badge-status badge-status--' + (label === 'To pay' ? 'pending' : status[1]), label));
    row.appendChild(head);
    row.appendChild(el('div', 'request-list__note', 'Instead of ' + Timing.formatShortDate(item.original_end_date) + ' · ' +
      (extends_ ? 'costs ' : 'refund of ') + formatLKR(item.amount_lkr) + ' · asked ' + dateTime(item.created_at)));
    if (item.reason) row.appendChild(el('div', 'request-list__note', 'Your reason: ' + item.reason));
    if (item.response_note) row.appendChild(el('div', 'request-list__note', data.rental.counterparty.name + ': ' + item.response_note));
    return row;
  }

  function render(fresh) {
    data = fresh;
    var rental = data.rental;
    var owner = rental.counterparty.name;
    clearErrors();
    $('resultLine').hidden = true;
    $('pageSub').textContent = rental.equipment.title + ' · ' + rental.rental_ref;
    open = data.items.filter(function (item) { return item.actions.can_cancel || item.actions.can_pay; })[0] || null;

    $('payCard').hidden = !open || !open.actions.can_pay;
    if (open && open.actions.can_pay) {
      $('payText').textContent = owner + ' agreed that you keep it until ' + Timing.formatDate(open.requested_end_date) +
        '. It is confirmed once you have paid. Until then it is still due back on ' + Timing.formatDate(rental.end_date) + '.';
      $('payBtnText').textContent = 'Pay ' + formatLKR(open.amount_lkr);
      $('payDeadline').classList.remove('is-expired');
      $('payDeadline').setAttribute('data-deadline', Timing.parseServerTime(open.pay_by).toISOString());
      refreshCountdown();
    }

    $('waitCard').hidden = !open || !open.actions.can_cancel;
    if (open && open.actions.can_cancel) {
      $('waitText').textContent = 'You asked ' + owner + (open.type === 'extension' ? ' to keep it until ' : ' to return it by ') +
        Timing.formatDate(open.requested_end_date) + ', for ' + (open.type === 'extension' ? '' : 'a refund of ') +
        formatLKR(open.amount_lkr) + '. Until they answer, it is still due back on ' + Timing.formatDate(rental.end_date) + '.';
    }

    $('blockedCard').hidden = open !== null || data.blocked === null;
    $('blockedText').textContent = data.blocked || '';

    $('changeForm').hidden = data.blocked !== null;
    if (data.blocked === null) {
      $('changeForm').reset();
      $('quote').hidden = true;
      $('earlyChoice').hidden = !data.options.early_return;
      var wanted = params.get('type') === 'early_return' && data.options.early_return ? 'early_return' : 'extension';
      $('changeForm').querySelector('input[value="' + wanted + '"]').checked = true;
      limitDates();
    }

    $('historyCard').hidden = data.items.length === 0;
    $('historyList').replaceChildren();
    data.items.forEach(function (item) { $('historyList').appendChild(historyItem(item)); });

    facts($('rentalFacts'), [
      ['Rented from', owner],
      ['Start', Timing.formatDate(rental.start_date)],
      ['End', Timing.formatDate(rental.end_date)],
      ['Daily rate', formatLKR(rental.price.daily_rate_lkr) + (rental.units > 1 ? ' x ' + rental.units + ' units' : '')],
      ['Rental fee', formatLKR(rental.price.rental_fee_lkr)]
    ]);
    show('changeView');
  }

  function load() {
    return EquipifyApi.get(path).then(function (res) {
      if (res.ok) render(res.data);
      else showError(res.error);
    });
  }

  // At zero, load again: only the server decides that an extension has run out.
  var refreshCountdown = Timing.startCountdowns(document, function () {
    window.setTimeout(load, 1000);
  });

  if (!/^\d+$/.test(rentalId)) {
    showError('Open this page from a rental in your rental history.');
  } else if (orderId) {
    askAboutOrder(POLL_TRIES);
  } else {
    load().then(function () {
      if (params.has('cancelled') && data) showResult('error', 'is-late', 'The payment was cancelled, so nothing was charged. You can try again.');
    });
  }
})();
