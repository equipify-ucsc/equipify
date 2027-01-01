/* ==========================================================================
   Equipify — shared condition check (vanilla JS, load after api.js)
   Draws what a renting party recorded about the equipment, before the handover
   or after the return, for every page that shows one:

     EquipifyConditionCheck.render(container, check, damageText)

   check       {checklist, damage_noted, notes, photos} as the API sends it
   damageText  {yes, no}: what the damage line says when there is some, or none
   ========================================================================== */

(function () {
  'use strict';

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function icon(name) {
    var span = el('span', 'icon icon-sm', name);
    span.setAttribute('aria-hidden', 'true');
    return span;
  }

  function damageLine(check, damageText) {
    var line = el('p', 'damage-line' + (check.damage_noted ? ' has-damage' : ''));
    line.appendChild(icon(check.damage_noted ? 'warning' : 'verified'));
    line.appendChild(el('span', null, check.damage_noted ? damageText.yes : damageText.no));
    return line;
  }

  function section(title, content) {
    var wrap = el('section');
    wrap.appendChild(el('h3', 'check-section-title', title));
    wrap.appendChild(content);
    return wrap;
  }

  function checklistItem(entry) {
    var item = el('li', 'checklist__item' + (entry.ok ? '' : ' is-problem'));
    item.appendChild(icon(entry.ok ? 'check_circle' : 'error'));
    var text = el('div');
    text.appendChild(el('div', null, entry.item));
    text.appendChild(el('div', 'checklist__note', entry.note || (entry.ok ? 'OK' : 'Has a problem')));
    item.appendChild(text);
    return item;
  }

  function photoItem(photo, index) {
    var figure = el('figure', 'photo-item');
    var open = el('a');
    open.href = EquipifyApi.url(photo.url);
    open.target = '_blank';
    open.rel = 'noopener';
    var img = el('img');
    img.src = open.href;
    img.alt = photo.caption || 'Condition photo ' + (index + 1);
    img.loading = 'lazy';
    open.appendChild(img);
    figure.appendChild(open);
    if (photo.caption) figure.appendChild(el('figcaption', null, photo.caption));
    return figure;
  }

  function render(container, check, damageText) {
    container.classList.add('condition-check');
    container.replaceChildren(damageLine(check, damageText));

    var list = el('ul', 'checklist');
    check.checklist.forEach(function (entry) { list.appendChild(checklistItem(entry)); });
    container.appendChild(section('Checklist', list));

    if (check.notes) container.appendChild(section('Notes', el('p', 'check-notes', check.notes)));

    var photos = el('p', 'check-empty', 'No photos were added.');
    if (check.photos.length) {
      photos = el('div', 'photo-grid');
      check.photos.forEach(function (photo, index) { photos.appendChild(photoItem(photo, index)); });
    }
    container.appendChild(section('Photos', photos));
  }

  window.EquipifyConditionCheck = { render: render };
})();
