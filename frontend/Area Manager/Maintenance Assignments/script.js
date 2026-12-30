(function () {
  'use strict';
  const refresh = document.getElementById('refreshBtn');
  const status = document.getElementById('maintenance-status');
  const list = document.getElementById('maintenance-list');
  let revision = 0;

  function render(item, techs) {
    const card = document.createElement('article');
    card.className = 'assignment-card card';
    const title = document.createElement('h3');
    title.textContent = '#' + item.request_id + ' · ' + item.equipment + ' — ' + item.title;
    const details = document.createElement('p');
    details.textContent = item.status + ' · Preferred date ' + (item.preferred_date || 'unspecified') +
      (item.assigned_to ? ' · Technician #' + item.assigned_to : '');
    const select = document.createElement('select');
    select.className = 'input-standard';
    select.setAttribute('aria-label', 'Technician for request ' + item.request_id);
    select.add(new Option('Choose a technician', ''));
    techs.filter(t => t.category_id === item.category_id && t.user_id !== item.assigned_to)
      .forEach(t => select.add(new Option(t.full_name + ' #' + t.user_id, t.user_id)));
    const button = document.createElement('button');
    button.className = 'btn-primary';
    button.textContent = item.assigned_to ? 'Reassign' : 'Assign';
    button.disabled = true;
    select.onchange = () => { button.disabled = !select.value; };
    if (select.length === 1) {
      select.disabled = true;
      select.options[0].textContent = 'No eligible technicians available';
    }
    button.onclick = async () => {
      button.disabled = select.disabled = true;
      const current = revision;
      const result = await EquipifyApi.post('/area-manager/maintenance/' + item.request_id + '/assign',
        { technician_id: select.value, expected_version: item.assignment_version });
      if (current !== revision) return;
      load(result.ok ? (result.data.mail_accepted ? 'Assigned. Email accepted by transport.' :
        'Assigned. In-app notification saved. Email unavailable.') : result.error);
    };
    card.append(title, details, select, button);
    list.append(card);
  }

  async function load(note) {
    const current = ++revision;
    list.replaceChildren();
    refresh.disabled = true;
    status.textContent = 'Loading requests…';
    const result = await EquipifyApi.get('/area-manager/maintenance');
    if (current !== revision) return;
    refresh.disabled = false;
    if (!result.ok) { status.textContent = result.error; return; }
    status.textContent = (note || '') + ' Open requests in your area – ' + result.data.items.length;
    result.data.items.forEach(item => render(item, result.data.techs));
  }
  refresh.onclick = () => load();
  window.addEventListener('pagehide', () => { revision++; list.replaceChildren(); });
  window.addEventListener('pageshow', event => { if (event.persisted) load(); });
  load();
})();
