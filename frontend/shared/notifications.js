/* ==========================================================================
   Equipify — shared Notifications page (vanilla JS)
   Exposes window.EquipifyNotifications.init().

   Needs, in order: shared/api.js, session.js, script.js, list.js,
   inbox-badges.js. Used by <Role>/Notifications/ for every role: a feed
   filtered by type and an "unread only" flag, paged, newest first, with "Mark
   read" on each unread item and "Mark all read" for the lot. An item that
   points somewhere gets a "View" link.

   GET /notifications?type=&unread=1&page=
   PUT /notifications/read  {notification_id} or {all: true}
   ========================================================================== */

(function () {
  'use strict';

  var COMPLAINT = { value: 'complaint', label: 'Complaints', icon: 'flag', tone: 'rejected' };
  var PAYMENT = { value: 'payment', label: 'Payments', icon: 'payments', tone: 'completed' };
  var ACCOUNT = { value: 'account', label: 'Account', icon: 'verified_user', tone: 'pending' };
  var REVIEW = { value: 'review', label: 'Ratings', icon: 'star', tone: 'pending' };

  // What each role is notified about: the filter options, the feed icon and its
  // colour (a badge-status tone). `value` is the type passed to
  // NotificationService::notify().
  var TYPES = {
    customer: [
      { value: 'rental', label: 'Rentals', icon: 'construction', tone: 'active' },
      PAYMENT,
      { value: 'job', label: 'Jobs & bids', icon: 'work', tone: 'active' },
      { value: 'delivery', label: 'Deliveries', icon: 'local_shipping', tone: 'active' },
      REVIEW,
      COMPLAINT
    ],
    renting_party: [
      { value: 'rental', label: 'Rental requests', icon: 'receipt_long', tone: 'active' },
      PAYMENT,
      { value: 'maintenance', label: 'Maintenance', icon: 'build', tone: 'pending' },
      ACCOUNT,
      REVIEW,
      COMPLAINT
    ],
    freelance_worker: [
      { value: 'job', label: 'Jobs', icon: 'work', tone: 'active' },
      { value: 'bid', label: 'Bids', icon: 'gavel', tone: 'pending' },
      PAYMENT,
      ACCOUNT,
      REVIEW,
      COMPLAINT
    ],
    maintenance_tech: [
      { value: 'maintenance', label: 'Maintenance jobs', icon: 'build', tone: 'active' },
      COMPLAINT
    ],
    delivery_personnel: [
      { value: 'delivery', label: 'Deliveries', icon: 'local_shipping', tone: 'active' },
      REVIEW,
      COMPLAINT
    ],
    area_manager: [
      { value: 'delivery', label: 'Delivery requests', icon: 'local_shipping', tone: 'active' },
      { value: 'maintenance', label: 'Maintenance', icon: 'build', tone: 'pending' },
      COMPLAINT
    ],
    admin: [
      COMPLAINT,
      { value: 'verification', label: 'Verifications', icon: 'fact_check', tone: 'pending' },
      { value: 'system', label: 'System', icon: 'info', tone: 'draft' }
    ]
  };

  function element(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function icon(name) {
    var span = element('span', 'icon', name);
    span.setAttribute('aria-hidden', 'true');
    return span;
  }

  /** "22 Sep 2026, 14:05". */
  function dateTime(value) {
    if (!value) return '';
    var d = new Date(String(value).replace(' ', 'T'));
    if (isNaN(d.getTime())) return String(value);
    return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) + ', ' +
      d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
  }

  var toastTimer;
  function toast(message) {
    var box = document.getElementById('toast');
    if (!box) return;
    box.textContent = message;
    box.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { box.classList.remove('is-visible'); }, 2600);
  }

  function init() {
    var types = {};
    var typeFilter = document.getElementById('typeFilter');

    // The filter lists this role's own notification types.
    TYPES[document.body.getAttribute('data-require-auth')].forEach(function (type) {
      types[type.value] = type;
      var option = element('option', null, type.label);
      option.value = type.value;
      typeFilter.appendChild(option);
    });

    var list = EquipifyList.create({
      endpoint: '/notifications',
      container: document.getElementById('notificationFeed'),
      filters: {
        type: typeFilter,
        unread: document.getElementById('unreadFilter')
      },
      pager: document.getElementById('notificationPager'),
      countLabel: document.getElementById('notificationCount'),
      // Stated rather than inherited, so the page size is visible next to the
      // row counts it has to divide. This is the list.js default.
      perPage: 10,
      emptyMessage: "You're all caught up.",
      renderItem: notificationItem
    });

    function notificationItem(notification) {
      var type = types[notification.type] || { icon: 'notifications', tone: 'draft' };
      var item = element('div', 'feed-item' + (notification.is_read ? '' : ' is-unread'));

      var badge = element('div', 'feed-icon feed-icon--' + type.tone);
      badge.appendChild(icon(type.icon));
      item.appendChild(badge);

      var body = element('div', 'feed-body');
      body.appendChild(element('p', 'feed-title', notification.title));
      body.appendChild(element('p', 'feed-text', notification.body));
      item.appendChild(body);

      var side = element('div', 'feed-side');
      side.appendChild(element('div', 'feed-when', dateTime(notification.created_at)));

      var actions = element('div', 'feed-actions');
      if (notification.link) {
        var view = element('a', 'btn-outline btn-sm', 'View');
        view.href = notification.link;
        // Opening it counts as reading it. In this tab, wait for that to be
        // saved: leaving the page could cancel the request.
        view.addEventListener('click', function (event) {
          if (notification.is_read) return;
          var saved = EquipifyApi.put('/notifications/read', { notification_id: notification.notification_id });
          if (event.ctrlKey || event.metaKey || event.shiftKey) return;
          event.preventDefault();
          saved.then(function () { window.location.href = view.href; });
        });
        actions.appendChild(view);
      }
      if (!notification.is_read) {
        var mark = element('button', 'btn-outline btn-sm', 'Mark read');
        mark.type = 'button';
        mark.addEventListener('click', function () {
          markRead({ notification_id: notification.notification_id }, 'Marked as read.');
        });
        actions.appendChild(mark);
      }
      if (actions.childNodes.length) side.appendChild(actions);
      item.appendChild(side);

      return item;
    }

    document.getElementById('markAllReadBtn').addEventListener('click', function () {
      markRead({ all: true }, 'All notifications marked as read.');
    });

    function markRead(body, successMessage) {
      EquipifyApi.put('/notifications/read', body).then(function (res) {
        if (!res.ok) {
          toast(res.error);
          return;
        }
        toast(body.all && res.data.marked === 0 ? 'Nothing left to mark.' : successMessage);
        // Refetch so the feed reflects what is now read, then the badges.
        list.reload();
        if (window.EquipifyInboxBadges) window.EquipifyInboxBadges.refresh();
      });
    }
  }

  window.EquipifyNotifications = { init: init };
})();
