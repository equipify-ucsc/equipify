/* ==========================================================================
   Equipify — Customer Condition Check
   Reached with ?rental=<rental_id> from Rental History or the "Confirm the
   condition check" notification. Shows what the renting party recorded before
   the handover, confirms it, and shows the handover code that follows.

   GET  /customer/rentals/{id}                         the rental
   GET  /customer/rentals/{id}/inspection              the condition check
   POST /customer/rentals/{id}/inspection/acknowledge  {agree}
   GET  /customer/rentals/{id}/handover-code           the code and whether it works
   POST /customer/rentals/{id}/handover-code           a new one, once it does not
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;
  var rentalId = new URLSearchParams(window.location.search).get('rental') || '';
  var path = '/customer/rentals/' + encodeURIComponent(rentalId);
  var rental = null;

  function $(id) { return document.getElementById(id); }

  function dateTime(text) {
    return Timing.formatDateTime(Timing.parseServerTime(text));
  }

  function showError(text) {
    $('pageSub').hidden = true;
    $('checkView').hidden = true;
    $('errorText').textContent = text;
    $('errorState').hidden = false;
  }

  /* ---------------- The record ---------------- */

  function render(check) {
    $('pageSub').textContent = 'Recorded by ' + rental.counterparty.name + ' before the handover.';
    $('checkHeading').textContent = rental.equipment.title + ' · ' + rental.rental_ref;
    $('checkMeta').textContent = 'Recorded ' + dateTime(check.recorded_at) +
      (check.acknowledged_at ? ' · You confirmed it ' + dateTime(check.acknowledged_at) : '');

    EquipifyConditionCheck.render($('checkRecord'), check, {
      yes: 'The equipment already has the damage recorded here. You will not be charged for it.',
      no: 'No existing damage was recorded.'
    });

    $('ownerContact').textContent = rental.counterparty.name +
      (rental.counterparty.phone ? ' (' + rental.counterparty.phone + ')' : '');
    $('confirmForm').hidden = !rental.actions.can_acknowledge;

    $('errorState').hidden = true;
    $('pageSub').hidden = false;
    $('checkView').hidden = false;
  }

  /* ---------------- The code ---------------- */

  function renderCode(code) {
    $('codeValue').textContent = code.code || '';
    $('newCodeBtn').hidden = rental.status !== 'paid' || (code.status !== 'locked' && code.status !== 'expired');
    $('codeError').textContent = '';
    $('codeText').textContent = {
      ready: 'Read it out to ' + (rental.logistics === 'platform_delivery' ? 'the Equipify delivery person' : rental.counterparty.name) +
        ' when the equipment is in front of you, and not before: it starts the rental. We also emailed it to you. It works until ' +
        dateTime(code.expires_at) + '.',
      locked: 'A wrong code was entered too many times, so your old code no longer works.',
      expired: 'Your old code has run out.',
      used: 'Used ' + (code.used_at ? dateTime(code.used_at) : '') + '. You have received the equipment.'
    }[code.status];
    $('codePanel').hidden = false;
  }

  $('newCodeBtn').addEventListener('click', function () {
    $('newCodeBtn').disabled = true;
    EquipifyApi.post(path + '/handover-code').then(function (res) {
      $('newCodeBtn').disabled = false;
      if (res.ok) return renderCode(res.data);
      $('codeError').textContent = res.error;
    });
  });

  /* ---------------- Loading and confirming ---------------- */

  function load() {
    return EquipifyApi.get(path).then(function (rentalRes) {
      if (!rentalRes.ok) return showError(rentalRes.error);
      return EquipifyApi.get(path + '/inspection').then(function (res) {
        if (!res.ok) return showError(res.error);
        rental = rentalRes.data;
        render(res.data);
        if (!res.data.acknowledged_at) return;
        return EquipifyApi.get(path + '/handover-code').then(function (codeRes) {
          if (codeRes.ok) return renderCode(codeRes.data);
          $('codeError').textContent = codeRes.error;
          $('codePanel').hidden = false;
        });
      });
    });
  }

  $('agreeBox').addEventListener('change', function () { $('agreeError').textContent = ''; });

  $('confirmForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if ($('confirmBtn').disabled) return;
    if (!$('agreeBox').checked) {
      $('agreeError').textContent = 'Please confirm that you have read the condition check.';
      return $('agreeBox').focus();
    }
    $('confirmBtn').disabled = true;
    EquipifyApi.post(path + '/inspection/acknowledge', { agree: true }).then(function (res) {
      $('confirmBtn').disabled = false;
      if (!res.ok && res.status !== 409) {
        $('agreeError').textContent = res.fields.agree || res.error;
        return;
      }
      // 409: it was confirmed in another tab, and loading again shows that.
      load().then(function () { $('codePanel').focus(); });
    });
  });

  if (/^\d+$/.test(rentalId)) load();
  else showError('Open a condition check from your rental history.');
})();
