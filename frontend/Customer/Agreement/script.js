/* ==========================================================================
   Equipify — Customer Rental Agreement
   Reached with ?rental=<rental_id> from Rental History or the "Request
   accepted" notification. Shows the agreement, signs it with an emailed
   one-time code, and prints it.

   GET  /customer/rentals/{id}                 the rental: status, deadline, price
   GET  /customer/rentals/{id}/agreement       the text and its signature
   POST /customer/rentals/{id}/agreement/otp   emails a code
   POST /customer/rentals/{id}/agreement/sign  {otp, agree}
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;
  var RESEND_SECONDS = 60; // the server refuses another code within a minute

  function $(id) { return document.getElementById(id); }

  function formatLKR(amount) {
    return 'LKR ' + amount.toLocaleString('en-LK', { maximumFractionDigits: 2 });
  }

  var rentalId = new URLSearchParams(window.location.search).get('rental') || '';
  var path = '/customer/rentals/' + encodeURIComponent(rentalId);
  var rental = null;
  var banner = $('deadlineBanner');

  /* ---------------- Showing the agreement ---------------- */

  function showError(text) {
    $('pageSub').hidden = true;
    $('agreementView').hidden = true;
    $('errorText').textContent = text;
    $('errorState').hidden = false;
  }

  function markStep(id, state, meta) {
    var step = $(id);
    step.classList.toggle('is-done', state === 'done');
    step.classList.toggle('is-current', state === 'current');
    $(id + 'Meta').textContent = meta;
    if (state === 'done') {
      var tick = document.createElement('span');
      tick.className = 'icon icon-sm';
      tick.setAttribute('aria-hidden', 'true');
      tick.textContent = 'check';
      $(id + 'Num').replaceChildren(tick);
    }
  }

  function showClosed(iconName, title, text) {
    $('closedIcon').textContent = iconName;
    $('closedTitle').textContent = title;
    $('closedText').textContent = text;
    $('closedBanner').hidden = false;
  }

  function signatureLine(agreement) {
    if (agreement.status === 'signed') {
      // Kept in Sri Lanka time as stored: this is the record of the signature.
      return 'Signed electronically by ' + agreement.signed_by_name + ' on ' +
        Timing.formatDate(agreement.signed_at.slice(0, 10)) + ' at ' + agreement.signed_at.slice(11, 16) +
        ' (Sri Lanka time) from ' + agreement.signed_ip;
    }
    return agreement.status === 'void' ? 'Not signed. This agreement is no longer valid.' : 'Not signed yet.';
  }

  function render(agreement) {
    var signed = agreement.status === 'signed';
    var toPay = rental.status === 'agreement_signed';

    $('docHeading').textContent = rental.equipment.title + ' · ' + rental.rental_ref;
    $('agreementBody').textContent = agreement.body;
    $('agreementHash').textContent = agreement.body_sha256;
    $('signatureLine').textContent = signatureLine(agreement);
    $('pageSub').textContent = 'Between you and ' + rental.counterparty.name + '.';

    markStep('stepSign', signed ? 'done' : rental.actions.can_sign ? 'current' : '', signed ? 'Signed' : 'Read and sign');
    markStep('stepPay', rental.paid_at ? 'done' : toPay ? 'current' : '', rental.paid_at ? 'Paid' : toPay ? 'Confirms your rental' : 'After you sign');

    // One deadline covers signing and paying.
    var waiting = rental.actions.can_sign || toPay;
    banner.hidden = !waiting;
    if (waiting) {
      $('deadlineAction').textContent = toPay ? 'Pay' : 'Sign and pay';
      banner.setAttribute('data-deadline', Timing.parseServerTime(rental.pay_by).toISOString());
      refreshCountdown();
    }

    $('closedBanner').hidden = true;
    if (!agreement.intact) {
      showClosed('gpp_maybe', 'This text does not match its fingerprint',
        'The agreement was changed after it was made, so do not rely on it. Please report this through Complaints.');
    } else if (rental.status === 'expired') {
      showClosed('timer_off', 'This request has expired', signed
        ? 'You signed the agreement, but the rental was not paid in time. You can place a new request from the equipment page.'
        : 'The deadline passed before you signed and paid. You can place a new request from the equipment page.');
    }

    $('signForm').hidden = !rental.actions.can_sign || !agreement.intact;
    $('signedPanel').hidden = !signed || rental.status === 'expired';
    $('agreementGrid').classList.toggle('has-side', !$('signForm').hidden || !$('signedPanel').hidden);
    $('signedText').textContent = toPay
      ? 'Next, pay ' + formatLKR(rental.price.total_lkr) + ' by ' +
        Timing.formatDateTime(Timing.parseServerTime(rental.pay_by)) + '.'
      : 'This is your signed copy. You can print it at any time.';
    $('payLink').hidden = !rental.actions.can_pay;
    $('payLink').href = '../Payment/index.html?rental=' + rental.rental_id;

    $('errorState').hidden = true;
    $('pageSub').hidden = false;
    $('agreementView').hidden = false;
  }

  function load() {
    return EquipifyApi.get(path).then(function (rentalRes) {
      if (!rentalRes.ok) return showError(rentalRes.error);
      return EquipifyApi.get(path + '/agreement').then(function (res) {
        if (!res.ok) return showError(res.error);
        rental = rentalRes.data;
        render(res.data);
      });
    });
  }

  // At zero, load again: only the server decides that a request has expired.
  var refreshCountdown = Timing.startCountdowns(document, function () {
    window.setTimeout(load, 1000);
  });

  $('printBtn').addEventListener('click', function () { window.print(); });

  /* ---------------- Signing ---------------- */

  var agreeBox = $('agreeBox');
  var otpInput = $('otpInput');
  var sendBtn = $('sendCodeBtn');
  var signBtn = $('signBtn');

  function setOtpError(text) {
    $('otpError').textContent = text;
    otpInput.classList.toggle('input-error', text !== '');
    otpInput.setAttribute('aria-invalid', text === '' ? 'false' : 'true');
  }

  function setAgreeError(text) {
    $('agreeError').textContent = text;
  }

  agreeBox.addEventListener('change', function () { setAgreeError(''); });
  otpInput.addEventListener('input', function () {
    otpInput.value = otpInput.value.replace(/[^\d ]/g, '');
    setOtpError('');
  });

  /** Counts the send button down to when the server will accept another request. */
  function holdSendButton() {
    var until = Date.now() + RESEND_SECONDS * 1000;
    sendBtn.disabled = true;
    (function tick() {
      var left = Math.ceil((until - Date.now()) / 1000);
      if (left <= 0) {
        sendBtn.disabled = false;
        sendBtn.textContent = 'Email a new code';
        return;
      }
      sendBtn.textContent = 'New code in ' + left + 's';
      window.setTimeout(tick, 1000);
    })();
  }

  sendBtn.addEventListener('click', function () {
    setOtpError('');
    sendBtn.disabled = true;
    EquipifyApi.post(path + '/agreement/otp').then(function (res) {
      if (!res.ok) {
        sendBtn.disabled = false;
        setOtpError(res.error);
        if (res.status === 409) load();
        return;
      }
      $('otpStatus').textContent = 'Sent to ' + res.data.sent_to + '. It works until ' +
        Timing.formatDateTime(Timing.parseServerTime(res.data.expires_at)) + '.';
      otpInput.value = '';
      otpInput.focus();
      holdSendButton();
    });
  });

  $('signForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if (signBtn.disabled) return;

    var code = otpInput.value.replace(/ /g, '');
    setAgreeError(agreeBox.checked ? '' : 'Please confirm that you have read and accept the agreement.');
    setOtpError(/^\d{6}$/.test(code) ? '' : 'Enter the 6-digit code from the email.');
    if (!agreeBox.checked) return agreeBox.focus();
    if ($('otpError').textContent) return otpInput.focus();

    signBtn.disabled = true;
    EquipifyApi.post(path + '/agreement/sign', { otp: code, agree: true }).then(function (res) {
      signBtn.disabled = false;
      if (res.ok) {
        return load().then(function () {
          $('signedPanel').focus();
        });
      }
      setAgreeError(res.fields.agree || '');
      setOtpError(res.fields.otp || (res.fields.agree ? '' : res.error));
      // Wrong code, or the rental itself has moved on (expired, signed in
      // another tab): loading again shows which.
      if (res.status === 409) load();
    });
  });

  if (/^\d+$/.test(rentalId)) load();
  else showError('Open an agreement from your rental history.');
})();
