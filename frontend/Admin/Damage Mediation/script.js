/* ==========================================================================
   Equipify — Admin Damage Mediation
   Every damage claim, and one of them in full: what both parties say, the
   condition checks from before and after next to each other, and the decision how
   the deposit is divided. A notification links here with ?claim=<claim_id>.

   GET  /admin/damage-claims?status=&page=
   GET  /admin/damage-claims/{id}
   POST /admin/damage-claims/{id}/settle   {awarded_lkr, note}
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;

  // status -> [label, badge style]
  var STATUSES = {
    submitted: ['Waiting for customer', 'draft'],
    accepted: ['Accepted', 'pending'],
    disputed: ['Disputed', 'rejected'],
    settled: ['Settled', 'active']
  };
  var claim = null;

  function $(id) { return document.getElementById(id); }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function formatLKR(amount) {
    return 'LKR ' + amount.toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function dateTime(text) {
    return Timing.formatDateTime(Timing.parseServerTime(text));
  }

  /* ---------------- The list ---------------- */

  function renderRow(row) {
    var tr = el('tr');
    var rental = el('td', null, row.title);
    rental.appendChild(el('span', 'cell-muted', row.rental_ref));
    tr.appendChild(rental);
    tr.appendChild(el('td', null, row.business_name));
    tr.appendChild(el('td', null, row.customer_name));
    tr.appendChild(el('td', null, formatLKR(row.estimated_cost_lkr)));
    tr.appendChild(el('td', null, formatLKR(row.deposit_lkr)));
    var status = el('td');
    status.appendChild(el('span', 'badge-status badge-status--' + STATUSES[row.status][1], STATUSES[row.status][0]));
    tr.appendChild(status);
    var action = el('td');
    var waits = row.status === 'accepted' || row.status === 'disputed';
    var button = el('button', (waits ? 'btn-primary' : 'btn-outline') + ' btn-sm', waits ? 'Review' : 'View');
    button.type = 'button';
    button.setAttribute('aria-label', button.textContent + ' claim for ' + row.rental_ref);
    button.addEventListener('click', function () { open(row.claim_id); });
    action.appendChild(button);
    tr.appendChild(action);
    return tr;
  }

  var list = EquipifyList.create({
    endpoint: '/admin/damage-claims',
    container: $('claimRows'),
    pager: $('claimPager'),
    countLabel: $('claimCount'),
    filters: { status: $('statusFilter') },
    columns: 7,
    emptyMessage: 'No damage claims here.',
    renderItem: renderRow
  });

  /* ---------------- One claim ---------------- */

  function facts(rows) {
    $('claimFacts').replaceChildren();
    rows.forEach(function (row) {
      var wrap = el('div');
      wrap.appendChild(el('dt', null, row[0]));
      wrap.appendChild(el('dd', null, row[1]));
      $('claimFacts').appendChild(wrap);
    });
  }

  function answerText() {
    if (claim.dispute_reason) return claim.dispute_reason;
    return claim.answered_at ? 'Accepted the claim.' : 'Has not answered yet. You can decide once they have.';
  }

  function renderCheck(name, check, damageText) {
    $(name + 'Meta').textContent = check ? 'Recorded ' + dateTime(check.recorded_at) : '';
    if (check) EquipifyConditionCheck.render($(name + 'Record'), check, damageText);
    else $(name + 'Record').replaceChildren(el('p', 'panel__meta', 'There is no record.'));
  }

  function showSplit() {
    var award = Number($('award').value);
    var valid = $('award').value !== '' && award >= 0 && award <= claim.deposit_held_lkr;
    $('awardError').textContent = '';
    $('awardSplit').textContent = valid
      ? formatLKR(award) + ' to ' + claim.business_name + ', ' + formatLKR(claim.deposit_held_lkr - award) + ' back to ' + claim.customer_name + '.'
      : 'Between 0 and the ' + formatLKR(claim.deposit_held_lkr) + ' that is held.';
  }

  function setAward(amount) {
    $('award').value = amount.toFixed(2);
    showSplit();
  }

  function render(fresh) {
    claim = fresh;
    $('claimTitle').textContent = claim.title;
    $('claimMeta').textContent = claim.rental_ref + ' · ' + Timing.formatShortDate(claim.start_date) + ' to ' +
      Timing.formatDate(claim.end_date) + ' · claimed ' + dateTime(claim.raised_at);
    $('claimStatus').textContent = STATUSES[claim.status][0];
    $('claimStatus').className = 'badge-status badge-status--' + STATUSES[claim.status][1];
    $('ownerHeading').textContent = claim.business_name + ' (renting party)';
    $('customerHeading').textContent = claim.customer_name + ' (customer)';
    $('claimDescription').textContent = claim.description;
    $('claimAnswer').textContent = answerText();

    var rows = [['Repair estimate', formatLKR(claim.estimated_cost_lkr)], ['Deposit paid', formatLKR(claim.deposit_lkr)]];
    if (claim.status === 'settled') {
      rows.push(['Paid to the renting party', formatLKR(claim.awarded_lkr)]);
      rows.push(['Returned to the customer', formatLKR(claim.deposit_lkr - claim.awarded_lkr)]);
      rows.push(['Settled', dateTime(claim.settled_at)]);
      rows.push(['Explanation', claim.settlement_note]);
    }
    facts(rows);

    renderCheck('before', claim.before, { yes: 'Damage existed before the handover.', no: 'No damage before the handover.' });
    renderCheck('after', claim.after, { yes: 'New damage was recorded.', no: 'No new damage was recorded.' });

    $('settleForm').hidden = !claim.can_settle;
    if (claim.can_settle) {
      $('settleForm').reset();
      ['awardError', 'noteError', 'settleError'].forEach(function (id) { $(id).textContent = ''; });
      showSplit();
    }
    $('claimView').hidden = false;
  }

  function open(claimId) {
    $('claimError').textContent = '';
    return EquipifyApi.get('/admin/damage-claims/' + claimId).then(function (res) {
      if (!res.ok) {
        $('claimView').hidden = true;
        $('claimError').textContent = res.error;
        return;
      }
      render(res.data);
      $('claimView').scrollIntoView({ block: 'start' });
      $('claimView').focus({ preventScroll: true });
    });
  }

  /* ---------------- Deciding ---------------- */

  $('award').addEventListener('input', showSplit);
  $('awardNone').addEventListener('click', function () { setAward(0); });
  $('awardAll').addEventListener('click', function () { setAward(claim.deposit_held_lkr); });
  $('awardClaim').addEventListener('click', function () {
    setAward(Math.min(claim.estimated_cost_lkr, claim.deposit_held_lkr));
  });

  $('settleForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if ($('settleBtn').disabled) return;
    $('awardError').textContent = $('award').value === '' ? 'Enter an amount. It can be 0.' : '';
    $('noteError').textContent = $('note').value.trim() ? '' : 'Explain your decision.';
    $('settleError').textContent = '';
    if ($('awardError').textContent) return $('award').focus();
    if ($('noteError').textContent) return $('note').focus();

    $('settleBtn').disabled = true;
    EquipifyApi.post('/admin/damage-claims/' + claim.claim_id + '/settle', {
      awarded_lkr: $('award').value,
      note: $('note').value
    }).then(function (res) {
      $('settleBtn').disabled = false;
      if (res.ok) {
        render(res.data);
        $('claimView').focus();
        return list.reload();
      }
      // 409: another admin was first, and loading again shows what they decided.
      if (res.status === 409) {
        list.reload();
        return open(claim.claim_id).then(function () { $('claimError').textContent = res.error; });
      }
      $('awardError').textContent = res.fields.awarded_lkr || '';
      $('noteError').textContent = res.fields.note || '';
      if (!Object.keys(res.fields).length) $('settleError').textContent = res.error;
    });
  });

  var linked = new URLSearchParams(window.location.search).get('claim') || '';
  if (/^\d+$/.test(linked)) open(linked);
})();
