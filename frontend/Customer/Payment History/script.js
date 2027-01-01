/* ==========================================================================
   Equipify — Customer Payments (payment history)
   GET /customer/payments, newest first, with a link to each invoice. Mobile
   navigation drawer behavior lives in ../../shared/script.js.
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;

  // payment status -> [badge text, badge style]
  var STATUSES = {
    paid: ['Paid', 'active'],
    pending: ['Processing', 'pending'],
    failed: ['Failed', 'rejected'],
    cancelled: ['Cancelled', 'draft'],
    charged_back: ['Charged back', 'rejected']
  };
  var PURPOSES = { rental: 'Rental', extension: 'Extension', late_fee: 'Late fee', job: 'Job' };

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function formatLKR(amount) {
    return 'LKR ' + amount.toLocaleString('en-LK', { maximumFractionDigits: 2 });
  }

  /** "Rental fee LKR 84,000 + delivery LKR 15,000 + deposit LKR 25,000" */
  function breakdown(payment) {
    var parts = ['Rental fee ' + formatLKR(payment.base_amount_lkr)];
    if (payment.delivery_fee_lkr > 0) parts.push('delivery ' + formatLKR(payment.delivery_fee_lkr));
    if (payment.deposit_lkr > 0) parts.push('deposit ' + formatLKR(payment.deposit_lkr));
    return parts.join(' + ');
  }

  function renderPayment(payment) {
    var row = el('article', 'card payment-row');

    var info = el('div');
    info.appendChild(el('h2', 'type-headline-sm payment-row__title', payment.title));
    info.appendChild(el('p', 'payment-row__meta', PURPOSES[payment.purpose] +
      (payment.rental_ref ? ' ' + payment.rental_ref : '') + ' · ' + payment.payee_name));
    if (payment.purpose === 'rental') info.appendChild(el('p', 'payment-row__meta', breakdown(payment)));
    info.appendChild(el('p', 'payment-row__meta',
      Timing.formatDateTime(Timing.parseServerTime(payment.paid_at || payment.created_at)) +
      ' · ' + payment.order_id + (payment.method ? ' · ' + payment.method : '')));
    if (payment.to_refund) {
      info.appendChild(el('p', 'payment-row__meta',
        'This arrived when the ' + (payment.purpose === 'extension' ? 'extension' : 'rental') + ' was no longer waiting for payment. Our team will refund it.'));
    }
    row.appendChild(info);

    var status = payment.to_refund ? ['To be refunded', 'pending'] : STATUSES[payment.status];
    var amount = el('div', 'payment-row__amount');
    amount.appendChild(el('span', 'payment-row__total', formatLKR(payment.amount_lkr)));
    amount.appendChild(el('span', 'badge-status badge-status--' + status[1], status[0]));
    row.appendChild(amount);

    var action = el('div', 'payment-row__action');
    if (payment.invoice_id) {
      var invoice = el('a', 'btn-outline', 'View Invoice');
      invoice.href = '../Invoice/index.html?invoice=' + payment.invoice_id;
      invoice.setAttribute('aria-label', 'View invoice ' + payment.invoice_no);
      action.appendChild(invoice);
    }
    row.appendChild(action);
    return row;
  }

  EquipifyList.create({
    endpoint: '/customer/payments',
    container: document.getElementById('paymentList'),
    pager: document.getElementById('paymentPager'),
    emptyMessage: 'No payments yet. They appear here once you pay for a rental.',
    renderItem: renderPayment
  });
})();
