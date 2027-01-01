/* ==========================================================================
   Equipify — Customer Return Equipment
   Reached with ?rental=<rental_id> from Rental History or a notification.
   Everything from "the rental started" to "the deposit is settled": choosing how
   the equipment goes back, the return code, the renting party's inspection and
   answering a damage claim.

   GET  /customer/rentals/{id}                    the rental: status, choices, deposit
   POST /customer/rentals/{id}/return-logistics   {return_logistics, address…}
   GET  /customer/rentals/{id}/return-code        the code and whether it works
   POST /customer/rentals/{id}/return-code        a new one, once it does not
   GET  /customer/rentals/{id}/return-inspection
   GET  /customer/rentals/{id}/damage-claim
   POST /customer/rentals/{id}/damage-claim/accept
   POST /customer/rentals/{id}/damage-claim/dispute  {reason}
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;
  var rentalId = new URLSearchParams(window.location.search).get('rental') || '';
  var path = '/customer/rentals/' + encodeURIComponent(rentalId);
  var rental = null;

  function $(id) { return document.getElementById(id); }

  function formatLKR(amount) {
    return 'LKR ' + amount.toLocaleString('en-LK', { maximumFractionDigits: 2 });
  }

  function dateTime(text) {
    return Timing.formatDateTime(Timing.parseServerTime(text));
  }

  function facts(list, rows) {
    list.replaceChildren();
    rows.forEach(function (row) {
      var wrap = document.createElement('div');
      var term = document.createElement('dt');
      var value = document.createElement('dd');
      term.textContent = row[0];
      value.textContent = row[1];
      wrap.appendChild(term);
      wrap.appendChild(value);
      list.appendChild(wrap);
    });
  }

  function showError(text) {
    $('pageSub').hidden = true;
    $('returnView').hidden = true;
    $('errorText').textContent = text;
    $('errorState').hidden = false;
  }

  function owner() { return rental.counterparty.name; }

  function ownerWithPhone() {
    return owner() + (rental.counterparty.phone ? ' (' + rental.counterparty.phone + ')' : '');
  }

  function isWithCustomer() { return rental.status === 'active' || rental.status === 'overdue'; }

  /* ---------------- Where it stands ---------------- */

  /** [icon, style, text] */
  function status() {
    var end = Timing.formatDate(rental.end_date);
    var trip = rental.return_delivery;
    var claim = rental.damage_claim;
    if (rental.status === 'closed') {
      return ['task_alt', 'is-done', 'This rental was completed on ' + Timing.formatDate(rental.closed_at.slice(0, 10)) + '.'];
    }
    if (rental.status === 'returned') {
      if (claim && claim.status === 'submitted') return ['warning', 'is-warning', owner() + ' found damage. Read the claim and answer it.'];
      if (claim) return ['balance', '', 'You have answered the damage claim. Equipify now decides how your deposit is divided.'];
      if (rental.return_logistics === 'platform_return' && trip && trip.status !== 'delivered') {
        return ['local_shipping', '', 'Equipify has the equipment and is taking it back to ' + owner() + '.'];
      }
      return ['fact_check', '', 'You have given it back. ' + owner() + ' is inspecting it before your deposit is settled.'];
    }
    if (rental.status === 'overdue') {
      return ['warning', 'is-late', 'This was due back on ' + end + '. Return it as soon as you can: a late fee is added every day.'];
    }
    return rental.end_date <= Timing.toISODate(new Date())
      ? ['event_busy', 'is-warning', 'The rental ends on ' + end + ': return the equipment today.']
      : ['event', '', 'Return the equipment by ' + end + '.'];
  }

  function renderStatus() {
    var now = status();
    $('statusIcon').textContent = now[0];
    $('statusLine').className = 'status-line ' + now[1];
    $('statusText').textContent = now[2];
  }

  /* ---------------- How it goes back ---------------- */

  function planText() {
    if (rental.return_logistics === 'self_return') {
      return isWithCustomer()
        ? 'You bring it back to ' + ownerWithPhone() + ' at ' + rental.return_address + ' by ' +
          Timing.formatDate(rental.end_date) + '. Read out your return code when they take it from you.'
        : 'You brought it back to ' + owner() + '.';
    }
    var trip = rental.return_delivery;
    var from = ' from ' + trip.pickup_address;
    if (!isWithCustomer()) return 'Equipify collected it' + from + '.';
    if (trip.status === 'cancelled') return 'Equipify cannot collect it as planned. Please choose again.';
    if (trip.status === 'failed') return 'The last attempt to collect it' + from + ' failed. Our team will plan it again.';
    if (trip.status === 'pending') return 'Equipify collects it' + from + '. You will be told the time once it is planned.';
    return 'Equipify collects it' + from + ', ' + dateTime(trip.scheduled_at) + ' to ' + dateTime(trip.scheduled_end_at) +
      '. Read out your return code when the delivery person takes it from you.';
  }

  function chosenHow() {
    var checked = $('choiceForm').querySelector('input[name="how"]:checked');
    return checked ? checked.value : '';
  }

  var otherAddress = false; // the customer wants another place than the delivery address

  function renderAddress() {
    var known = rental.delivery_address !== null && !otherAddress;
    $('collectFrom').hidden = chosenHow() !== 'platform_return';
    $('knownAddress').hidden = !known;
    $('addressFields').hidden = known;
  }

  function clearErrors() {
    ['howError', 'choiceError', 'addressLine1Error', 'cityError', 'districtError'].forEach(function (id) {
      $(id).textContent = '';
    });
  }

  function openChoice() {
    var choices = rental.return_choices;
    $('choiceForm').reset();
    otherAddress = false;
    clearErrors();
    $('selfChoice').hidden = choices.indexOf('self_return') === -1;
    $('platformChoice').hidden = choices.indexOf('platform_return') === -1;
    $('selfText').textContent = 'Take it to ' + owner() + ', ' + rental.return_address + '.';
    $('knownAddressText').textContent = rental.delivery_address + ', ' + rental.delivery_district;
    if (choices.length === 1) {
      $('choiceForm').querySelector('input[value="' + choices[0] + '"]').checked = true;
    }
    renderAddress();
    $('choiceForm').hidden = false;
    $('changeBtn').hidden = true;
  }

  function renderPlan() {
    var chosen = rental.return_logistics !== null;
    var canChoose = rental.return_choices.length > 0;
    // A collection the area manager called off needs a new choice, like no choice at all.
    var mustChoose = canChoose && (!chosen ||
      (rental.return_logistics === 'platform_return' && rental.return_delivery.status === 'cancelled'));

    $('planError').textContent = '';
    $('planCard').hidden = !chosen && !canChoose;
    $('planHeading').textContent = isWithCustomer() ? 'How you return it' : 'How you returned it';
    $('planSummary').hidden = !chosen;
    if (chosen) $('planText').textContent = planText();
    $('choiceForm').hidden = true;
    $('choiceBackBtn').hidden = mustChoose;
    $('changeBtn').hidden = !canChoose || mustChoose;
    if (mustChoose) openChoice();
  }

  $('choiceForm').addEventListener('change', function () {
    clearErrors();
    renderAddress();
  });
  $('otherAddressBtn').addEventListener('click', function () {
    otherAddress = true;
    renderAddress();
    $('addressLine1').focus();
  });
  $('changeBtn').addEventListener('click', function () {
    openChoice();
    $('choiceForm').querySelector('.choice:not([hidden]) input').focus();
  });
  $('choiceBackBtn').addEventListener('click', renderPlan);

  $('choiceForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if ($('choiceBtn').disabled) return;
    clearErrors();
    var body = { return_logistics: chosenHow() };
    if (!body.return_logistics) {
      $('howError').textContent = 'Choose how you want to return it.';
      return;
    }
    if (body.return_logistics === 'platform_return' && !$('addressFields').hidden) {
      body.address_line1 = $('addressLine1').value;
      body.address_line2 = $('addressLine2').value;
      body.city = $('city').value;
      body.district = $('district').value;
      // The server reads "nothing filled in" as "the delivery address".
      if (otherAddress && !(body.address_line1 + body.address_line2 + body.city + body.district).trim()) {
        $('addressLine1Error').textContent = 'Address line 1 is required.';
        return;
      }
    }
    $('choiceBtn').disabled = true;
    EquipifyApi.post(path + '/return-logistics', body).then(function (res) {
      $('choiceBtn').disabled = false;
      if (res.ok) {
        return load().then(function () { $('codePanel').focus(); });
      }
      // 409: it has changed meanwhile, so show how it stands now, and why.
      if (res.status === 409) return load().then(function () { $('planError').textContent = res.error; });
      $('howError').textContent = res.fields.return_logistics || '';
      $('addressLine1Error').textContent = res.fields.address_line1 || '';
      $('cityError').textContent = res.fields.city || '';
      $('districtError').textContent = res.fields.district || '';
      if (!Object.keys(res.fields).length) $('choiceError').textContent = res.error;
    });
  });

  /* ---------------- The code ---------------- */

  function renderCode(code) {
    $('codeValue').textContent = code.code || '';
    $('newCodeBtn').hidden = !isWithCustomer() || (code.status !== 'locked' && code.status !== 'expired');
    $('codeError').textContent = '';
    $('codeText').textContent = {
      ready: 'Read it out to ' + (rental.return_logistics === 'platform_return' ? 'the Equipify delivery person' : owner()) +
        ' when they take the equipment from you, and not before: it proves that you gave it back. We also emailed it to you. It works until ' +
        dateTime(code.expires_at) + '.',
      locked: 'A wrong code was entered too many times, so your old code no longer works.',
      expired: 'Your old code has run out.',
      used: 'Used ' + (code.used_at ? dateTime(code.used_at) : '') + '. You have given the equipment back.'
    }[code.status];
    $('codePanel').hidden = false;
  }

  $('newCodeBtn').addEventListener('click', function () {
    $('newCodeBtn').disabled = true;
    EquipifyApi.post(path + '/return-code').then(function (res) {
      $('newCodeBtn').disabled = false;
      if (res.ok) return renderCode(res.data);
      $('codeError').textContent = res.error;
    });
  });

  /* ---------------- The inspection, the claim and the deposit ---------------- */

  function renderCheck(check) {
    $('checkMeta').textContent = 'Recorded by ' + owner() + ', ' + dateTime(check.recorded_at);
    EquipifyConditionCheck.render($('checkRecord'), check, {
      yes: 'New damage was recorded after the return.',
      no: 'No new damage was found.'
    });
    $('checkCard').hidden = false;
  }

  /** Which part of the claim card is open: the two buttons, or one of the forms. */
  function showAnswer(id) {
    ['claimActions', 'acceptForm', 'disputeForm'].forEach(function (part) { $(part).hidden = part !== id; });
  }

  function renderClaim(claim) {
    $('claimIntro').textContent = owner() + ' raised this claim on ' + dateTime(claim.raised_at) + '.';
    $('claimDescription').textContent = claim.description;
    var rows = [['Estimated repair cost', formatLKR(claim.estimated_cost_lkr)]];
    if (claim.status === 'settled') {
      rows.push(['Paid from your deposit', formatLKR(claim.awarded_lkr)]);
    } else {
      rows.push(['Your deposit held by Equipify', formatLKR(claim.deposit_held_lkr)]);
    }
    facts($('claimFacts'), rows);

    var answer = '';
    if (claim.status === 'settled') {
      answer = 'Equipify settled this claim on ' + dateTime(claim.settled_at) + '.' +
        (claim.settlement_note ? ' ' + claim.settlement_note : '');
    } else if (claim.status !== 'submitted') {
      answer = 'You ' + claim.status + ' this claim on ' + dateTime(claim.answered_at) + '.' +
        (claim.dispute_reason ? ' Your reason: ' + claim.dispute_reason : '');
    }
    $('claimAnswer').textContent = answer;
    $('claimAnswer').hidden = answer === '';
    $('beforeLink').href = '../Inspection/index.html?rental=' + rental.rental_id;
    showAnswer(rental.actions.can_answer_claim ? 'claimActions' : '');
    $('claimCard').hidden = false;
  }

  function renderDeposit() {
    var deposit = rental.deposit;
    var settled = rental.status === 'closed';
    var rows = [['Paid with the rental', formatLKR(rental.price.deposit_lkr)]];
    if (settled) {
      rows.push(['Released to you', formatLKR(deposit.released_lkr)]);
      if (deposit.captured_lkr) rows.push(['Paid to ' + owner(), formatLKR(deposit.captured_lkr)]);
    }
    facts($('depositFacts'), rows);
    $('depositText').hidden = settled;
    if (!rental.price.deposit_lkr) {
      $('depositText').textContent = 'There is no deposit on this rental.';
    } else if (rental.damage_claim) {
      $('depositText').textContent = 'Equipify holds it until the damage claim is settled.';
    } else {
      $('depositText').textContent = 'Equipify holds it until the equipment is inspected. With no new damage, you get all of it back.';
    }
  }

  function answer(action, body, button, errorLine) {
    if (button.disabled) return;
    button.disabled = true;
    errorLine.textContent = '';
    EquipifyApi.post(path + '/damage-claim/' + action, body).then(function (res) {
      button.disabled = false;
      if (!res.ok && res.status !== 409) {
        errorLine.textContent = res.fields.reason || res.error;
        return;
      }
      // 409: it was answered in another tab, and loading again shows that.
      load().then(function () { $('claimCard').focus(); });
    });
  }

  $('acceptOpenBtn').addEventListener('click', function () {
    showAnswer('acceptForm');
    $('acceptBtn').focus();
  });
  $('disputeOpenBtn').addEventListener('click', function () {
    showAnswer('disputeForm');
    $('disputeReason').focus();
  });
  document.querySelectorAll('[data-answer-back]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      showAnswer('claimActions');
      $('acceptOpenBtn').focus();
    });
  });
  $('acceptForm').addEventListener('submit', function (event) {
    event.preventDefault();
    answer('accept', {}, $('acceptBtn'), $('acceptError'));
  });
  $('disputeForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if (!$('disputeReason').value.trim()) {
      $('disputeError').textContent = 'Please say why you disagree.';
      return $('disputeReason').focus();
    }
    answer('dispute', { reason: $('disputeReason').value }, $('disputeBtn'), $('disputeError'));
  });

  /* ---------------- Loading ---------------- */

  /** Loads one part of the page and draws it, or leaves it hidden. */
  function part(wanted, endpoint, draw) {
    if (!wanted) return Promise.resolve();
    return EquipifyApi.get(path + endpoint).then(function (res) {
      if (res.ok) draw(res.data);
      else if (res.status !== 404) showError(res.error);
    });
  }

  function load() {
    return EquipifyApi.get(path).then(function (res) {
      if (!res.ok) return showError(res.error);
      rental = res.data;
      $('codePanel').hidden = true;
      if (!isWithCustomer() && rental.status !== 'returned' && rental.status !== 'closed') {
        return showError('You can arrange the return once you have received the equipment.');
      }
      $('pageSub').textContent = rental.equipment.title + ' · ' + rental.rental_ref;
      renderStatus();
      renderPlan();
      renderDeposit();
      return Promise.all([
        part(rental.actions.can_see_return_code, '/return-code', renderCode),
        part(rental.return_check !== null, '/return-inspection', renderCheck),
        part(rental.damage_claim !== null, '/damage-claim', renderClaim)
      ]).then(function () {
        if ($('errorState').hidden) $('returnView').hidden = false;
      });
    });
  }

  if (/^\d+$/.test(rentalId)) load();
  else showError('Open a return from your rental history.');
})();
