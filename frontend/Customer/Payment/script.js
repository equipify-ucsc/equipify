/* ==========================================================================
   Equipify — Customer Payment
   Reached with ?rental=<rental_id> from Rental History, the signed agreement or
   the "Payment due" notification. Shows the price and the deadline, then hands
   over to PayHere's own page, which takes the card details.

   PayHere sends the customer back here with &order=<order id>, or with
   &cancelled=1. Neither proves anything: only the server knows whether the
   money arrived, so this page asks it until it does.

   GET  /customer/rentals/{id}          the rental: status, deadline, price
   POST /payments/checkout              {purpose, rental_id} -> the PayHere form
   GET  /customer/payments/{order id}   how that checkout ended
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;
  var POLL_MS = 3000;
  var POLL_TRIES = 10;

  function $(id) { return document.getElementById(id); }

  function formatLKR(amount) {
    return 'LKR ' + amount.toLocaleString('en-LK', { maximumFractionDigits: 2 });
  }

  var params = new URLSearchParams(window.location.search);
  var rentalId = params.get('rental') || '';
  var orderId = (/^PAY-\d+/.exec(params.get('order') || '') || [''])[0];
  var cancelled = params.has('cancelled');
  var rental = null;
  var banner = $('deadlineBanner');
  var payBtn = $('payBtn');

  /* ---------------- Showing one state at a time ---------------- */

  function show(id) {
    ['errorState', 'paymentView', 'checkingPanel', 'successPanel'].forEach(function (panel) {
      $(panel).hidden = panel !== id;
    });
    $('stepper').hidden = id === 'errorState';
  }

  function showError(heading, text, linkText, href) {
    $('errorHeading').textContent = heading;
    $('errorText').textContent = text;
    $('errorLink').textContent = linkText || 'Back to rentals';
    $('errorLink').href = href || '../Rental History/index.html';
    $('pageSub').hidden = true;
    show('errorState');
  }

  function showResult(title, text) {
    $('resultTitle').textContent = title;
    $('resultText').textContent = text;
    $('resultBanner').hidden = false;
  }

  function showPaid() {
    var delivery = rental.logistics === 'platform_delivery';
    var on = Timing.formatDate(rental.handover_date);
    $('successText').textContent = formatLKR(rental.price.total_lkr) + ' paid for ' + rental.equipment.title +
      '. Your rental is confirmed. ' + (delivery
        ? 'Equipify will deliver it on ' + on + '.'
        : 'Collect it from ' + rental.counterparty.name + ', ' + rental.pickup_address + ', on ' + on + '.');
    $('invoiceLink').hidden = !rental.invoice_id;
    if (rental.invoice_id) $('invoiceLink').href = '../Invoice/index.html?invoice=' + rental.invoice_id;

    var tick = document.createElement('span');
    tick.className = 'icon icon-sm';
    tick.setAttribute('aria-hidden', 'true');
    tick.textContent = 'check';
    $('stepPayNum').replaceChildren(tick);
    $('stepPay').classList.remove('is-current');
    $('stepPay').classList.add('is-done');
    $('stepPayMeta').textContent = 'Paid';
    $('pageSub').textContent = 'Payment complete.';
    show('successPanel');
    $('successPanel').focus();
  }

  function showSummary() {
    var price = rental.price;
    var delivery = rental.logistics === 'platform_delivery';

    $('summaryIcon').textContent = rental.equipment.category_icon;
    $('summaryTitle').textContent = rental.equipment.title;
    $('summaryOwner').textContent = 'From ' + rental.counterparty.name;
    $('summaryRef').textContent = rental.rental_ref;
    $('summaryStart').textContent = Timing.formatDate(rental.start_date);
    $('summaryEnd').textContent = Timing.formatDate(rental.end_date);
    $('summaryDays').textContent = rental.days + (rental.days === 1 ? ' day' : ' days');
    $('summaryUnits').textContent = String(rental.units);
    $('summaryUnitsRow').hidden = rental.units === 1;
    $('summaryHandoverLabel').textContent = delivery ? 'Platform delivery' : 'Self pickup';
    $('summaryHandover').textContent = Timing.formatDate(rental.handover_date);
    $('summaryPlaceLabel').textContent = delivery ? 'Deliver to' : 'Pick up in';
    $('summaryPlace').textContent = delivery
      ? rental.delivery_address + ', ' + rental.delivery_district
      : rental.equipment.district + ' (full address after you pay)';

    $('priceRateLine').textContent = '(' + formatLKR(price.daily_rate_lkr) + ' x ' + rental.days +
      (rental.days === 1 ? ' day' : ' days') + (rental.units > 1 ? ' x ' + rental.units + ' units' : '') + ')';
    $('priceRateTotal').textContent = formatLKR(price.rental_fee_lkr);
    $('priceDeliveryRow').hidden = !delivery;
    $('priceDelivery').textContent = formatLKR(price.delivery_fee_lkr);
    $('priceDepositRow').hidden = $('depositNote').hidden = price.deposit_lkr === 0;
    $('priceDeposit').textContent = formatLKR(price.deposit_lkr);
    $('priceTotal').textContent = formatLKR(price.total_lkr);
    $('payBtnText').textContent = 'Pay ' + formatLKR(price.total_lkr);
  }

  /** The page for whatever state the server says the rental is in. */
  function render() {
    if (rental.paid_at) return showPaid();
    if (rental.actions.can_sign) {
      return showError('Sign the agreement first', 'You can pay as soon as you have signed the rental agreement.',
        'Review & Sign', '../Agreement/index.html?rental=' + rental.rental_id);
    }
    if (rental.status === 'expired') {
      return showError('Payment window closed',
        'The deadline passed before payment, so this request was cancelled. You can place a new request from the equipment page.');
    }
    if (!rental.actions.can_pay) {
      return showError('Nothing to pay', rental.outcome || rental.counterparty.name + ' has not accepted this request yet.');
    }
    $('pageSub').textContent = 'Pay before the deadline to confirm your rental with ' + rental.counterparty.name + '.';
    showSummary();
    banner.setAttribute('data-deadline', Timing.parseServerTime(rental.pay_by).toISOString());
    show('paymentView');
    refreshCountdown();
  }

  function load() {
    return EquipifyApi.get('/customer/rentals/' + rentalId).then(function (res) {
      if (!res.ok) return showError('Payment not found', res.error);
      rental = res.data;
      render();
    });
  }

  // At zero, load again: only the server decides that a request has expired.
  var refreshCountdown = Timing.startCountdowns(document, function () {
    window.setTimeout(load, 1000);
  });

  /* ---------------- Back from PayHere ---------------- */

  function askAboutOrder(triesLeft) {
    $('pageSub').textContent = 'Order ' + orderId;
    $('checkingHeading').textContent = 'Confirming your payment';
    $('checkingText').textContent = 'Waiting for PayHere to confirm it. This usually takes a few seconds.';
    $('checkingActions').hidden = true;
    show('checkingPanel');

    EquipifyApi.get('/customer/payments/' + orderId).then(function (res) {
      if (res.status === 404) return load(); // not an order of this customer
      var payment = res.data;
      if (payment && payment.to_refund) {
        return showError('This payment will be refunded',
          'It arrived when the rental was no longer waiting for payment, so it was not used. Our team will refund it.',
          'View my payments', '../Payment History/index.html');
      }
      if (payment && payment.status !== 'pending') {
        if (payment.status === 'failed') {
          showResult('Payment failed', 'PayHere could not take the payment, so nothing was charged. You can try again.');
        } else if (payment.status === 'cancelled') {
          showResult('Payment cancelled', 'Nothing was charged. You can try again before the deadline.');
        }
        return load();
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

  /* ---------------- Paying ---------------- */

  /** PayHere takes a normal form post, so the browser leaves for their page. */
  function leaveForPayHere(checkout) {
    var form = document.createElement('form');
    form.method = 'post';
    form.action = checkout.action;
    Object.keys(checkout.fields).forEach(function (name) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = checkout.fields[name];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }

  payBtn.addEventListener('click', function () {
    payBtn.disabled = true;
    $('payError').textContent = '';
    EquipifyApi.post('/payments/checkout', { purpose: 'rental', rental_id: rental.rental_id }).then(function (res) {
      if (res.ok) return leaveForPayHere(res.data);
      payBtn.disabled = false;
      $('payError').textContent = res.error;
      if (res.status === 409) load(); // expired, or paid in another tab
    });
  });

  // The browser's Back button can bring this page back exactly as it was left.
  window.addEventListener('pageshow', function (event) {
    if (event.persisted) payBtn.disabled = false;
  });

  if (!/^\d+$/.test(rentalId)) {
    showError('Payment not found', 'Open a payment from your rental history.');
  } else if (orderId) {
    askAboutOrder(POLL_TRIES);
  } else {
    if (cancelled) showResult('Payment cancelled', 'Nothing was charged. You can try again before the deadline.');
    load();
  }
})();
