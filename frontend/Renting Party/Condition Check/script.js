/* ==========================================================================
   Equipify — Renting Party Condition Check
   Reached with ?rental=<rental_id> from Rental Requests, once the rental is paid.
   Records the condition of the equipment before it leaves. After the customer has
   confirmed it, this is also where the renting party enters the customer's code
   for a self pickup, which starts the rental.

   GET  /renting-party/rentals/{id}             the rental and what can be done
   GET  /renting-party/rentals/{id}/inspection  the recorded check
   POST /renting-party/rentals/{id}/inspection  {checklist, notes, photos}
   POST /renting-party/rentals/{id}/handover    {code}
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

  var rentalId = new URLSearchParams(window.location.search).get('rental') || '';
  var path = '/renting-party/rentals/' + encodeURIComponent(rentalId);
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

  /* ---------------- Saving ---------------- */

  $('checkForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if ($('saveBtn').disabled) return;
    ['photosError', 'notesError', 'formError'].forEach(function (id) { $(id).textContent = ''; });
    $('checklistError').textContent = checklistProblem();
    if ($('checklistError').textContent) return;
    if (!photos.length) {
      $('photosError').textContent = 'Add at least one photo.';
      return $('photoInput').focus();
    }

    $('saveBtn').disabled = true;
    $('saveBtn').textContent = 'Saving…'; // the photos can take a while
    EquipifyApi.post(path + '/inspection', {
      checklist: items.map(function (item) {
        return { item: item.name, ok: item.ok(), note: item.note.value };
      }),
      notes: $('notes').value,
      photos: photos.map(function (photo) {
        return { name: photo.name, data: photo.data, caption: photo.caption };
      })
    }).then(function (res) {
      $('saveBtn').disabled = false;
      $('saveBtn').textContent = 'Save Condition Check';
      // 409: it was recorded in another tab, and loading again shows that.
      if (res.ok || res.status === 409) {
        return load().then(function () { $('nextPanel').focus(); });
      }
      $('checklistError').textContent = res.fields.checklist || '';
      $('photosError').textContent = res.fields.photos || '';
      $('notesError').textContent = res.fields.notes || '';
      if (!Object.keys(res.fields).length) $('formError').textContent = res.error;
    });
  });

  /* ---------------- The record, and handing over ---------------- */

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
    EquipifyConditionCheck.render($('checkRecord'), check, {
      yes: 'You recorded existing damage.',
      no: 'You recorded no existing damage.'
    });
    $('nextText').textContent = nextText();
    $('codeForm').hidden = !rental.actions.can_hand_over;
    $('checkForm').hidden = true;
    $('checkView').hidden = false;
  }

  $('code').addEventListener('input', function () { this.value = this.value.replace(/[^\d ]/g, ''); });

  $('codeForm').addEventListener('submit', function (event) {
    event.preventDefault();
    if ($('codeBtn').disabled) return;
    $('codeBtn').disabled = true;
    EquipifyApi.post(path + '/handover', { code: $('code').value }).then(function (res) {
      $('codeBtn').disabled = false;
      if (res.ok) return load().then(function () { $('nextPanel').focus(); });
      $('codeError').textContent = res.fields.code || res.error;
      $('code').focus();
    });
  });

  function load() {
    return EquipifyApi.get(path).then(function (res) {
      if (!res.ok) return showError(res.error);
      rental = res.data;
      $('pageSub').textContent = rental.equipment.title + ' · ' + rental.rental_ref + ' · for ' + rental.counterparty.name;
      if (rental.actions.can_inspect) {
        if (!items.length) DEFAULT_ITEMS.forEach(addItem);
        $('checkForm').hidden = false;
        return;
      }
      if (!rental.condition_check) return showError('You record the condition check once the customer has paid.');
      return EquipifyApi.get(path + '/inspection').then(function (checkRes) {
        if (!checkRes.ok) return showError(checkRes.error);
        render(checkRes.data);
      });
    });
  }

  if (/^\d+$/.test(rentalId)) load();
  else showError('Open a condition check from your rental requests.');
})();
