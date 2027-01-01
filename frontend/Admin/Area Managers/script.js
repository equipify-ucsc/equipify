/* ==========================================================================
   Equipify — Area Managers
   Area manager list (search, district filter, area, status change), the
   register-manager modal, and the areas with the districts they cover
   (vanilla JS, no dependencies)
   ========================================================================== */

(function () {
  'use strict';

  // ---------- Toast helper ----------
  var toastTimer;
  window.showToast = function (message) {
    var toast = document.getElementById('toast');
    if (!toast) return;
    toast.textContent = message;
    toast.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      toast.classList.remove('is-visible');
    }, 2600);
  };

  // ---------- Modal open/close ----------
  document.querySelectorAll('[data-modal-open]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var modal = document.getElementById(btn.dataset.modalOpen);
      if (modal) modal.classList.add('is-open');
    });
  });
  document.querySelectorAll('[data-modal-close]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var modal = btn.closest('.modal-backdrop');
      if (modal) modal.classList.remove('is-open');
    });
  });
  document.querySelectorAll('.modal-backdrop').forEach(function (modal) {
    modal.addEventListener('click', function (event) {
      if (event.target === modal) modal.classList.remove('is-open');
    });
  });

  // ---------- Generic "View" / "Approve" style buttons ----------
  document.querySelectorAll('[data-toast]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      window.showToast(btn.dataset.toast);
    });
  });

  // ---------- Area manager list ----------
  var tableBody = document.querySelector('#managerTable tbody');
  var districtFilter = document.getElementById('districtFilter');
  var searchInput = document.querySelector('[data-filter-table="managerTable"]');
  var managers = [];
  var areas = [];

  function cell(text, strong) {
    var td = document.createElement('td');
    if (strong) {
      var b = document.createElement('strong');
      b.textContent = text;
      td.appendChild(b);
    } else {
      td.textContent = text;
    }
    return td;
  }

  function messageRow(text) {
    var tr = document.createElement('tr');
    var td = cell(text);
    td.colSpan = 7;
    tr.appendChild(td);
    return tr;
  }

  function setStat(id, value) {
    var node = document.getElementById(id);
    if (node) node.textContent = String(value);
  }

  // The tiles count every manager, whatever the search or district filter shows.
  function renderStats() {
    var active = managers.filter(function (m) { return m.account_status === 'active'; });
    var districts = {};
    active.forEach(function (m) { if (m.district) districts[m.district] = true; });
    setStat('statActive', active.length);
    setStat('statInactive', managers.length - active.length);
    setStat('statDistricts', Object.keys(districts).length);
  }

  /** Which area this manager runs; choosing another one saves straight away. */
  function areaSelect(m) {
    var select = document.createElement('select');
    select.className = 'area-select';
    select.setAttribute('aria-label', 'Area of ' + m.full_name);
    var none = document.createElement('option');
    none.value = '';
    none.textContent = 'No area';
    select.appendChild(none);
    areas.forEach(function (area) {
      // An inactive area can only be left, not chosen.
      if (!area.is_active && area.area_id !== Number(m.area_id)) return;
      var option = document.createElement('option');
      option.value = String(area.area_id);
      option.textContent = area.name + (area.is_active ? '' : ' (inactive)');
      select.appendChild(option);
    });
    select.value = m.area_id === null ? '' : String(m.area_id);
    select.addEventListener('change', function () {
      select.disabled = true;
      EquipifyApi.put('/admin/area-managers/' + m.user_id + '/area', {
        area_id: select.value === '' ? null : Number(select.value)
      }).then(function (res) {
        window.showToast(res.ok ? m.full_name + '\'s area was saved.' : res.fields.area_id || res.error);
        loadAll();
      });
    });
    return select;
  }

  function managerRow(m) {
    var tr = document.createElement('tr');
    tr.appendChild(cell(m.full_name, true));
    tr.appendChild(cell(m.district || ''));
    var area = document.createElement('td');
    area.appendChild(areaSelect(m));
    tr.appendChild(area);
    tr.appendChild(cell(m.email));
    tr.appendChild(cell(m.phone));

    var status = document.createElement('td');
    status.appendChild(EquipifyAccountStatus.badge(m.account_status));
    tr.appendChild(status);

    var action = document.createElement('td');
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn-outline btn-sm';
    btn.textContent = 'Change status';
    btn.addEventListener('click', function () {
      EquipifyAccountStatus.open(m, loadAll);
    });
    action.appendChild(btn);
    tr.appendChild(action);
    return tr;
  }

  // Search and district narrow the rows already loaded: the whole list comes
  // back in one response, so there is nothing to page.
  function renderManagers() {
    tableBody.textContent = '';
    if (managers.length === 0) {
      tableBody.appendChild(messageRow('No area managers registered yet.'));
      return;
    }
    var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
    var district = districtFilter ? districtFilter.value : '';
    var shown = managers.filter(function (m) {
      if (district && m.district !== district) return false;
      if (!query) return true;
      return [m.full_name, m.district, m.email, m.phone].join(' ').toLowerCase().indexOf(query) !== -1;
    });
    if (shown.length === 0) {
      tableBody.appendChild(messageRow('No area managers match these filters.'));
      return;
    }
    shown.forEach(function (m) { tableBody.appendChild(managerRow(m)); });
  }

  // ---------- Areas ----------
  var areaBody = document.querySelector('#areaTable tbody');

  function areaRow(area) {
    var tr = document.createElement('tr');
    tr.appendChild(cell(area.name, true));
    tr.appendChild(cell(area.districts.join(', ') || 'None'));
    tr.appendChild(cell(managers.filter(function (m) { return Number(m.area_id) === area.area_id; })
      .map(function (m) { return m.full_name; }).join(', ') || 'None'));

    var status = document.createElement('td');
    var badge = document.createElement('span');
    badge.className = 'badge-status badge-status--' + (area.is_active ? 'active' : 'draft');
    badge.textContent = area.is_active ? 'Active' : 'Inactive';
    status.appendChild(badge);
    tr.appendChild(status);

    var action = document.createElement('td');
    var edit = document.createElement('button');
    edit.type = 'button';
    edit.className = 'btn-outline btn-sm';
    edit.textContent = 'Edit';
    edit.addEventListener('click', function () { openArea(area); });
    action.appendChild(edit);
    tr.appendChild(action);
    return tr;
  }

  function renderAreas() {
    areaBody.textContent = '';
    if (areas.length === 0) areaBody.appendChild(messageRow('No areas yet. Add one to start routing deliveries.'));
    areas.forEach(function (area) { areaBody.appendChild(areaRow(area)); });
  }

  var areaModal = document.getElementById('areaModal');
  var areaForm = document.getElementById('areaForm');
  var areaError = document.getElementById('areaFormError');
  var areaSave = document.getElementById('areaSaveBtn');
  var areaActive = document.getElementById('areaActive');
  var districtList = document.getElementById('areaDistricts');
  var editing = null;

  /** One checkbox per district; those of another area are shown but locked. */
  function renderDistricts(area) {
    var owner = {};
    areas.forEach(function (other) {
      if (!area || other.area_id !== area.area_id) {
        other.districts.forEach(function (d) { owner[d] = other.name; });
      }
    });
    districtList.textContent = '';
    // The page already lists the 25 districts in its filter.
    Array.prototype.slice.call(districtFilter.options, 1).forEach(function (option) {
      var name = option.value;
      var label = document.createElement('label');
      var box = document.createElement('input');
      box.type = 'checkbox';
      box.value = name;
      box.checked = Boolean(area) && area.districts.indexOf(name) !== -1;
      box.disabled = Boolean(owner[name]);
      label.appendChild(box);
      var text = document.createElement('span');
      text.textContent = name;
      if (owner[name]) {
        label.className = 'is-taken';
        var note = document.createElement('small');
        note.textContent = owner[name];
        text.appendChild(note);
      }
      label.appendChild(text);
      districtList.appendChild(label);
    });
  }

  function openArea(area) {
    editing = area;
    document.getElementById('areaModalTitle').textContent = area ? 'Edit area' : 'Add area';
    document.getElementById('areaName').value = area ? area.name : '';
    document.getElementById('areaDescription').value = area ? area.description || '' : '';
    document.getElementById('areaActiveField').hidden = !area;
    areaActive.checked = !area || area.is_active;
    areaError.hidden = true;
    renderDistricts(area);
    areaModal.classList.add('is-open');
    document.getElementById('areaName').focus();
  }

  document.getElementById('addAreaBtn').addEventListener('click', function () { openArea(null); });

  areaForm.addEventListener('submit', function (event) {
    event.preventDefault();
    if (areaSave.disabled) return;
    areaSave.disabled = true;
    areaError.hidden = true;
    var body = {
      name: document.getElementById('areaName').value,
      description: document.getElementById('areaDescription').value,
      districts: Array.prototype.map.call(districtList.querySelectorAll('input:checked'), function (box) { return box.value; }),
      is_active: areaActive.checked
    };
    var request = editing ? EquipifyApi.put('/admin/areas/' + editing.area_id, body) : EquipifyApi.post('/admin/areas', body);
    request.then(function (res) {
      areaSave.disabled = false;
      if (!res.ok) {
        var details = Object.keys(res.fields).map(function (k) { return res.fields[k]; });
        areaError.textContent = details.length ? details.join(' ') : res.error;
        areaError.hidden = false;
        return;
      }
      areaModal.classList.remove('is-open');
      window.showToast(res.data.name + ' was saved.');
      loadAll();
    });
  });

  // ---------- Loading ----------
  /** Managers and areas are drawn together, because each table names the other. */
  function loadAll() {
    Promise.all([EquipifyApi.get('/admin/area-managers'), EquipifyApi.get('/admin/areas')]).then(function (res) {
      var failed = !res[0].ok ? res[0] : !res[1].ok ? res[1] : null;
      if (failed) {
        [tableBody, areaBody].forEach(function (body) {
          body.textContent = '';
          body.appendChild(messageRow(failed.error));
        });
        return;
      }
      managers = res[0].data;
      areas = res[1].data;
      renderStats();
      renderManagers();
      renderAreas();
    });
  }
  if (tableBody) {
    loadAll();
    if (districtFilter) districtFilter.addEventListener('change', renderManagers);
    if (searchInput) searchInput.addEventListener('input', renderManagers);
  }

  // ---------- Register area manager form (admin only; saved through the API) ----------
  var managerForm = document.getElementById('managerForm');
  if (managerForm) {
    var formError = document.getElementById('managerFormError');
    var submitBtn = managerForm.querySelector('button[type="submit"]');

    managerForm.addEventListener('submit', function (event) {
      event.preventDefault();
      formError.hidden = true;
      if (!managerForm.checkValidity()) {
        managerForm.reportValidity();
        return;
      }
      submitBtn.disabled = true;
      EquipifyApi.post('/admin/area-managers', {
        full_name: managerForm.elements.full_name.value,
        email: managerForm.elements.email.value,
        phone: managerForm.elements.phone.value,
        district: managerForm.elements.district.value,
        password: managerForm.elements.password.value
      }).then(function (res) {
        submitBtn.disabled = false;
        if (!res.ok) {
          var details = Object.keys(res.fields).map(function (k) { return res.fields[k]; });
          formError.textContent = details.length ? details.join(' ') : res.error;
          formError.hidden = false;
          return;
        }
        window.showToast(managerForm.dataset.successMessage);
        managerForm.closest('.modal-backdrop').classList.remove('is-open');
        managerForm.reset();
        loadAll();
      });
    });
  }
})();
