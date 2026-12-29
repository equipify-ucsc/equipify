/* ==========================================================================
   Equipify — Customer Wishlist
   Loads the saved listings from GET /wishlist, removes them, and sends the
   customer to the listing's own page to pick dates for a rental request.
   Mobile navigation drawer behavior lives in ../../shared/script.js.
   ========================================================================== */

(function () {
  'use strict';

  var grid = document.getElementById('wishlist-grid');
  var emptyState = document.getElementById('wishlist-empty');
  var countLabel = document.getElementById('wishlist-count');
  var announcer = document.getElementById('wishlist-announcer');
  var errorLine = document.getElementById('wishlist-error');

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function icon(name, className) {
    var span = el('span', className || 'icon icon-sm', name);
    span.setAttribute('aria-hidden', 'true');
    return span;
  }

  function showError(text) {
    errorLine.textContent = text;
    errorLine.hidden = text === '';
  }

  function updateCount() {
    var n = grid.querySelectorAll('.wishlist-card').length;
    countLabel.textContent = n + (n === 1 ? ' item saved' : ' items saved');
    grid.hidden = n === 0;
    emptyState.hidden = n !== 0;
  }

  function detailUrl(item) {
    return '../Detailed page/index.html?id=' + item.equipment_id;
  }

  function renderCard(item) {
    var available = item.status === 'available';
    var card = el('article', 'wishlist-card');

    var media = el('div', 'wishlist-card__media');
    if (item.photo_url) {
      var img = el('img', 'wishlist-card__image');
      img.src = EquipifyApi.url(item.photo_url);
      img.alt = '';
      img.loading = 'lazy';
      media.appendChild(img);
    } else {
      media.appendChild(icon(item.category_icon, 'icon wishlist-card__placeholder'));
    }
    var removeBtn = el('button', 'wishlist-card__remove');
    removeBtn.type = 'button';
    removeBtn.title = 'Remove from wishlist';
    removeBtn.setAttribute('aria-label', 'Remove ' + item.title + ' from wishlist');
    removeBtn.appendChild(icon('close'));
    removeBtn.addEventListener('click', function () { remove(item, card, removeBtn); });
    media.appendChild(removeBtn);
    card.appendChild(media);

    var body = el('div', 'wishlist-card__body');
    body.appendChild(el('span', 'badge-label', item.type_name));
    var title = el('h3', 'wishlist-card__title');
    if (item.status === 'retired') {
      title.textContent = item.title; // its page no longer exists
    } else {
      var link = el('a', null, item.title);
      link.href = detailUrl(item);
      title.appendChild(link);
    }
    body.appendChild(title);
    body.appendChild(el('p', 'wishlist-card__owner', item.owner_name + ' · ' + item.district));

    var price = el('p', 'wishlist-card__price',
      'LKR ' + item.daily_rate_lkr.toLocaleString('en-LK', { maximumFractionDigits: 2 }) + ' ');
    price.appendChild(el('span', 'wishlist-card__price-unit', '/ day'));
    body.appendChild(price);

    var badge = el('span', 'badge-status badge-status--' + (available ? 'active' : 'draft'));
    badge.appendChild(el('span', 'badge-status__dot'));
    badge.appendChild(document.createTextNode(available ? ' Available' : ' Unavailable'));
    body.appendChild(badge);

    // The request needs dates, so it starts on the listing's own page.
    var actions = el('div', 'wishlist-card__actions');
    var move = el(available ? 'a' : 'button', 'btn-primary btn-block');
    if (available) {
      move.href = detailUrl(item);
    } else {
      move.type = 'button';
      move.disabled = true;
      move.title = 'This item is currently unavailable';
    }
    move.appendChild(icon('assignment_add'));
    move.appendChild(document.createTextNode(' Move to Rental Request'));
    actions.appendChild(move);
    body.appendChild(actions);

    card.appendChild(body);
    return card;
  }

  function remove(item, card, button) {
    button.disabled = true;
    showError('');
    EquipifyApi.del('/wishlist/' + item.equipment_id).then(function (res) {
      if (!res.ok) {
        button.disabled = false;
        showError(res.error);
        return;
      }
      announcer.textContent = item.title + ' removed from your wishlist.';
      card.classList.add('is-removing');
      window.setTimeout(function () { // as long as the fade in styles.css
        card.remove();
        updateCount();
      }, 200);
    });
  }

  EquipifyApi.get('/wishlist').then(function (res) {
    if (!res.ok) {
      countLabel.textContent = '';
      showError(res.error);
      return;
    }
    res.data.forEach(function (item) { grid.appendChild(renderCard(item)); });
    updateCount();
  });
})();
