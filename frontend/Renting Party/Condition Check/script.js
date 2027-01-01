/* ==========================================================================
   Equipify — Renting Party Condition Check
   Reached with ?rental=<rental_id> from Rental Requests, once the rental is paid.
   Records the condition of the equipment before it leaves. After the customer has
   confirmed it, this is also where the renting party enters the customer's code
   for a self pickup, which starts the rental.

   With &stage=return it is the same for the way back: the customer's return code
   when they bring it back themselves, then the check afterwards. Without new
   damage that closes the rental; otherwise it raises a damage claim.

   GET  /renting-party/rentals/{id}                    the rental and what can be done
   GET  /renting-party/rentals/{id}/inspection         the recorded check
   POST /renting-party/rentals/{id}/inspection         {checklist, notes, photos}
   POST /renting-party/rentals/{id}/handover           {code}
   GET  /renting-party/rentals/{id}/return-inspection
   POST /renting-party/rentals/{id}/return-inspection  {checklist, notes, photos, claim}
   POST /renting-party/rentals/{id}/return             {code}
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;
  var MAX_ITEMS = 20;
  var MAX_PHOTOS = 6;
  var MAX_PHOTO_BYTES = 3 * 1024 * 1024;
  var DEFAULT_ITEMS = [
    'Body and paint',
    'Engine and fluids',
    'Tyres, tracks or wheels',
    'Controls and safety devices',
    'Attachments and accessories'
  ];

  var params = new URLSearchParams(window.location.search);
  var rentalId = params.get('rental') || '';
  var isReturn = params.get('stage') === 'return';
  var path = '/renting-party/rentals/' + encodeURIComponent(rentalId);
  var checkPath = path + (isReturn ? '/return-inspection' : '/inspection');
  var rental = null;
  var items = [];  // {name, ok(), note}: a row of the checklist
  var photos = []; // {name, data, caption}: data is the base64 part of the file

  function $(id) { return document.getElementById(id); }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function showError(text) {
    $('pageSub').hidden = true;
    $('checkForm').hidden = true;
    $('checkView').hidden = true;
    $('errorText').textContent = text;
    $('errorState').hidden = false;
  }

  /* ---------------- The checklist ---------------- */

  function radio(group, text) {
    var label = el('label');
    var input = el('input');
    input.type = 'radio';
    input.name = group;
    label.appendChild(input);
    label.appendChild(document.createTextNode(text));
    return { label: label, input: input };
  }

  function addItem(name) {
    var row = el('fieldset', 'item-row');
    row.appendChild(el('legend', 'item-row__name', name));
    var ok = radio('item-' + items.length, 'OK');
    var damaged = radio('item-' + items.length, 'Damaged');
    row.appendChild(ok.label);
    row.appendChild(damaged.label);
    var note = el('input', 'input-standard');
    note.type = 'text';
    note.maxLength = 255;
    note.placeholder = 'Note (optional)';
    note.setAttribute('aria-label', 'Note about ' + name);
    row.appendChild(note);
    row.addEventListener('change', function () {
      note.placeholder = damaged.input.checked ? 'Describe the damage' : 'Note (optional)';
      $('checklistError').textContent = '';
    });

    items.push({
      name: name,
      ok: function () { return ok.input.checked ? true : (damaged.input.checked ? false : null); },
      note: note,
      first: ok.input
    });
    var item = el('li');
    item.appendChild(row);
    $('itemList').appendChild(item);
  }

  function addTyped() {
    var name = $('newItem').value.trim();
    if (!name) return $('newItem').focus();
    if (items.length >= MAX_ITEMS) {
      $('checklistError').textContent = 'A checklist can have at most ' + MAX_ITEMS + ' items.';
      return;
    }
    addItem(name);
    $('newItem').value = '';
    items[items.length - 1].first.focus();
  }

  $('addItemBtn').addEventListener('click', addTyped);
  $('newItem').addEventListener('keydown', function (event) {
    if (event.key !== 'Enter') return;
    event.preventDefault(); // Enter would submit the whole form
    addTyped();
  });

  /** The first thing wrong with the checklist, after moving the focus to it; '' when it is fine. */
  function checklistProblem() {
    for (var i = 0; i < items.length; i++) {
      if (items[i].ok() === null) {
        items[i].first.focus();
        return 'Mark "' + items[i].name + '" as OK or damaged.';
      }
      if (items[i].ok() === false && !items[i].note.value.trim()) {
        items[i].note.focus();
        return 'Describe the damage to "' + items[i].name + '".';
      }
    }
    return '';
  }

  /* ---------------- The photos ---------------- */

  function renderPhotos() {
    $('photoList').replaceChildren();
    photos.forEach(function (photo, index) {
      var item = el('li');
      var img = el('img');
      img.src = photo.preview;
      img.alt = 'Photo ' + (index + 1);
      var caption = el('input', 'input-standard');
      caption.type = 'text';
      caption.maxLength = 255;
      caption.placeholder = 'Caption (optional)';
      caption.value = photo.caption;
      caption.setAttribute('aria-label', 'Caption of photo ' + (index + 1));
      caption.addEventListener('input', function () { photo.caption = caption.value; });
      var remove = el('button', 'link-action', 'Remove');
      remove.type = 'button';
      remove.setAttribute('aria-label', 'Remove photo ' + (index + 1));
      remove.addEventListener('click', function () {
        URL.revokeObjectURL(photo.preview);
        photos.splice(photos.indexOf(photo), 1);
        renderPhotos();
      });
      [img, caption, remove].forEach(function (node) { item.appendChild(node); });
      $('photoList').appendChild(item);
    });
    $('photoAdd').hidden = photos.length >= MAX_PHOTOS;
  }

  function readFile(file) {
    return new Promise(function (resolve) {
      var reader = new FileReader();
      reader.onload = function () { resolve(String(reader.result).split(',')[1] || ''); };
      reader.onerror = function () { resolve(''); };
      reader.readAsDataURL(file);
    });
  }

  $('photoInput').addEventListener('change', function () {
    var files = Array.prototype.slice.call(this.files || []);
    this.value = '';
    $('photosError').textContent = '';
    files.reduce(function (before, file) {
      return before.then(function () {
        if (photos.length >= MAX_PHOTOS) {
          $('photosError').textContent = 'Only ' + MAX_PHOTOS + ' photos fit, so some were left out.';
          return;
        }
        if (file.size > MAX_PHOTO_BYTES) {
          $('photosError').textContent = '"' + file.name + '" is larger than 3 MB.';
          return;
        }
        return readFile(file).then(function (data) {
          photos.push({ name: file.name, data: data, caption: '', preview: URL.createObjectURL(file) });
        });
      });
    }, Promise.resolve()).then(renderPhotos);
  });

  /* ---------------- New damage, after the return ---------------- */

  function hasDamage() {
    var checked = $('claimPart').querySelector('input[name="damage"]:checked');
    return checked ? checked.value === 'yes' : null;
  }

  $('claimPart').addEventListener('input', function () {
    ['claimError', 'claimDescriptionError', 'claimCostError'].forEach(function (id) { $(id).textContent = ''; });
    $('claimFields').hidden = hasDamage() !== true;
  });

  /** false when something is missing, after saying so. */
  function claimIsComplete() {
    if (!isReturn) return true;
    if (hasDamage() === null) {
      $('claimError').textContent = 'Say whether there is new damage.';
      $('claimPart').querySelector('input').focus();
      return false;
    }
    if (hasDamage() && !$('claimDescription').value.trim()) {
      $('claimDescriptionError').textContent = 'Describe the damage.';
      $('claimDescription').focus();
      return false;
    }
    if (hasDamage() && !(Number($('claimCost').value) > 0)) {
      $('claimCostError').textContent = 'Enter what the repair will cost.';
      $('claimCost').focus();
      return false;
    }
    return true;
  }

  /* ---------------- Saving ---------------- */

  $('checkForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if ($('saveBtn').disabled) return;
    ['photosError', 'notesError', 'formError', 'claimError', 'claimDescriptionError', 'claimCostError'].forEach(function (id) {
      $(id).textContent = '';
    });
    $('checklistError').textContent = checklistProblem();
    if ($('checklistError').textContent) return;
    if (!photos.length) {
      $('photosError').textContent = 'Add at least one photo.';
      return $('photoInput').focus();
    }
    if (!claimIsComplete()) return;

    var body = {
      checklist: items.map(function (item) {
        return { item: item.name, ok: item.ok(), note: item.note.value };
      }),
      notes: $('notes').value,
      photos: photos.map(function (photo) {
        return { name: photo.name, data: photo.data, caption: photo.caption };
      })
    };
    if (isReturn) {
      body.claim = hasDamage()
        ? { description: $('claimDescription').value, estimated_cost_lkr: $('claimCost').value }
        : null;
    }
    var label = $('saveBtn').textContent;
    $('saveBtn').disabled = true;
    $('saveBtn').textContent = 'Saving…'; // the photos can take a while
    EquipifyApi.post(checkPath, body).then(function (res) {
      $('saveBtn').disabled = false;
      $('saveBtn').textContent = label;
      // 409: it was recorded in another tab, and loading again shows that.
      if (res.ok || res.status === 409) {
        return load().then(function () { $('nextPanel').focus(); });
      }
      $('checklistError').textContent = res.fields.checklist || '';
      $('photosError').textContent = res.fields.photos || '';
      $('notesError').textContent = res.fields.notes || '';
      $('claimError').textContent = res.fields.claim || '';
      $('claimDescriptionError').textContent = res.fields.claim_description || '';
      $('claimCostError').textContent = res.fields.claim_cost || '';
      if (!Object.keys(res.fields).length) $('formError').textContent = res.error;
    });
  });

  /* ---------------- The record, and handing over ---------------- */

  function formatLKR(amount) {
    return 'LKR ' + amount.toLocaleString('en-LK', { maximumFractionDigits: 2 });
  }

  /** @param {Object} check the check after the return, with its claim */
  function afterReturnText(check) {
    var customer = rental.counterparty.name;
    var claim = check.claim;
    if (!claim) return 'You found no new damage, so the deposit was released to ' + customer + ' and the rental is completed.';
    var claimed = 'You claimed ' + formatLKR(claim.estimated_cost_lkr) + ': ' + claim.description + '\n\n';
    if (claim.status === 'submitted') return claimed + customer + ' has been asked to accept or dispute it.';
    if (claim.status === 'settled') {
      return claimed + 'Equipify settled it: ' + formatLKR(claim.awarded_lkr) + ' of the deposit is paid to you. ' + (claim.settlement_note || '');
    }
    return claimed + customer + ' ' + claim.status + ' it' + (claim.dispute_reason ? ': ' + claim.dispute_reason : '') +
      '\n\nEquipify now decides how the deposit is divided.';
  }

  function nextText() {
    var customer = rental.counterparty.name;
    var delivery = rental.logistics === 'platform_delivery';
    if (rental.status !== 'paid') return customer + ' has received the equipment.';
    if (!rental.condition_check.acknowledged_at) {
      return customer + ' has been asked to confirm this record. They get their handover code when they do.';
    }
    return delivery
      ? customer + ' confirmed this record. Equipify\'s delivery person collects the equipment and enters the customer\'s code on arrival.'
      : customer + ' confirmed this record. When they collect the equipment, ask for their code and enter it here: that starts the rental.';
  }

  function render(check) {
    $('recordHeading').textContent = rental.equipment.title;
    $('recordMeta').textContent = 'Recorded ' + Timing.formatDateTime(Timing.parseServerTime(check.recorded_at));
    EquipifyConditionCheck.render($('checkRecord'), check, isReturn
      ? { yes: 'You recorded new damage after the return.', no: 'You recorded no new damage.' }
      : { yes: 'You recorded existing damage.', no: 'You recorded no existing damage.' });
    $('nextText').textContent = isReturn ? afterReturnText(check) : nextText();
    $('codeForm').hidden = isReturn || !rental.actions.can_hand_over;
    $('recordCard').hidden = false;
    $('checkForm').hidden = true;
    $('checkView').hidden = false;
  }

  /** The customer is here with the equipment: only the code, there is no record yet. */
  function renderTakeBack() {
    $('nextText').textContent = 'When ' + rental.counterparty.name + ' brings the equipment back, ask for their return code and enter it here. ' +
      'It proves that they gave it back. You inspect the equipment after that.';
    $('codeForm').hidden = false;
    $('recordCard').hidden = true;
    $('checkView').hidden = false;
  }

  // The words that differ on the way back.
  if (isReturn) {
    document.title = 'Equipify - Return Check';
    $('pageTitle').textContent = 'Return Check';
    $('formIntro').textContent = 'Record the condition of the equipment now that it is back. Without new damage, this completes the rental and releases the customer\'s deposit. You can\'t change it once it is saved.';
    $('beforeLine').hidden = false;
    $('beforeLink').href = 'index.html?rental=' + encodeURIComponent(rentalId);
    $('claimPart').hidden = false;
    $('saveBtn').textContent = 'Save Return Check';
    $('nextHeading').textContent = 'Return';
    $('codeLabel').textContent = 'Customer\'s 6-digit return code';
    $('codeBtn').textContent = 'Confirm Return';
  }

  $('code').addEventListener('input', function () { this.value = this.value.replace(/[^\d ]/g, ''); });

  $('codeForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if ($('codeBtn').disabled) return;
    $('codeBtn').disabled = true;
    EquipifyApi.post(path + (isReturn ? '/return' : '/handover'), { code: $('code').value }).then(function (res) {
      $('codeBtn').disabled = false;
      if (res.ok) return load().then(function () { $(isReturn ? 'checkForm' : 'nextPanel').focus(); });
      $('codeError').textContent = res.fields.code || res.error;
      $('code').focus();
    });
  });

  function load() {
    return EquipifyApi.get(path).then(function (res) {
      if (!res.ok) return showError(res.error);
      rental = res.data;
      $('pageSub').textContent = rental.equipment.title + ' · ' + rental.rental_ref + ' · for ' + rental.counterparty.name;
      if (isReturn ? rental.actions.can_inspect_return : rental.actions.can_inspect) {
        if (!items.length) DEFAULT_ITEMS.forEach(addItem);
        $('checkView').hidden = true;
        $('checkForm').hidden = false;
        return;
      }
      if (isReturn && rental.actions.can_take_back) return renderTakeBack();
      if (isReturn && !rental.return_check) {
        return showError(rental.status === 'returned'
          ? 'Equipify is bringing the equipment back. You inspect it when it arrives.'
          : 'You inspect the equipment once it is back with you.');
      }
      if (!rental.condition_check) return showError('You record the condition check once the customer has paid.');
      return EquipifyApi.get(checkPath).then(function (checkRes) {
        if (!checkRes.ok) return showError(checkRes.error);
        render(checkRes.data);
      });
    });
  }

  if (/^\d+$/.test(rentalId)) load();
  else showError('Open a condition check from your rental requests.');
})();
