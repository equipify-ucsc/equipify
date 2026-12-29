/* ==========================================================================
   Equipify — Customer Invoice
   Reached with ?invoice=<invoice_id> from Payments, Rental History or the
   "Payment received" notification. Shows one invoice and prints it.

   GET /invoices/{id}   only answers whoever the invoice was issued to
   ========================================================================== */

(function () {
  'use strict';

  var Timing = window.EquipifyRentalTiming;

  // payment status -> [badge text, badge style]
  var STATUSES = {
    paid: ['Paid', 'active'],
    charged_back: ['Charged back', 'rejected']
  };

  function $(id) { return document.getElementById(id); }

  function el(tag, text) {
    var node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    return node;
  }

  /** Two decimals everywhere: this is a financial record. */
  function formatLKR(amount) {
    return 'LKR ' + amount.toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function showError(text) {
    $('errorText').textContent = text;
    $('errorState').hidden = false;
  }

  function addFact(label, value) {
    var wrap = el('div');
    wrap.appendChild(el('dt', label));
    wrap.appendChild(el('dd', value));
    $('invoiceFacts').appendChild(wrap);
  }

  function render(invoice) {
    document.title = 'Equipify - Invoice ' + invoice.invoice_no;
    $('invoiceNo').textContent = 'Invoice ' + invoice.invoice_no;
    $('invoiceIssued').textContent = 'Issued on ' + Timing.formatDate(invoice.issued_at.slice(0, 10));
    var status = STATUSES[invoice.payment_status];
    $('invoiceStatus').textContent = status[0];
    $('invoiceStatus').classList.add('badge-status--' + status[1]);

    $('payerName').textContent = invoice.payer.name;
    $('payerAddress').textContent = invoice.payer.address;
    $('payeeName').textContent = invoice.payee.name;
    $('payeeAddress').textContent = invoice.payee.address;

    addFact('Item', invoice.title);
    if (invoice.rental) {
      var rental = invoice.rental;
      addFact('Rental', rental.rental_ref);
      addFact('Period', Timing.formatShortDate(rental.start_date) + ' to ' + Timing.formatDate(rental.end_date));
      addFact('Daily rate', formatLKR(rental.daily_rate_lkr) + ' x ' + rental.days + (rental.days === 1 ? ' day' : ' days') +
        (rental.units > 1 ? ' x ' + rental.units + ' units' : ''));
    }

    invoice.lines.forEach(function (line) {
      var row = el('tr');
      row.appendChild(el('td', line.label));
      row.appendChild(el('td', formatLKR(line.amount_lkr)));
      $('invoiceLines').appendChild(row);
      if (line.label === 'Refundable deposit') $('depositNote').hidden = false;
    });
    $('invoiceTotal').textContent = formatLKR(invoice.total_lkr);

    // Kept in Sri Lanka time as stored: this is the record of the payment.
    $('paymentLine').textContent = 'Paid through PayHere on ' + Timing.formatDate(invoice.paid_at.slice(0, 10)) + ' at ' +
      invoice.paid_at.slice(11, 16) + ' (Sri Lanka time)' + (invoice.method ? ' by ' + invoice.method : '') +
      '. Order ' + invoice.order_id + ', PayHere payment ' + invoice.payhere_id + '.';

    $('invoice').hidden = false;
  }

  $('printBtn').addEventListener('click', function () { window.print(); });

  var invoiceId = new URLSearchParams(window.location.search).get('invoice') || '';
  if (!/^\d+$/.test(invoiceId)) {
    showError('Open an invoice from your payments.');
    return;
  }
  EquipifyApi.get('/invoices/' + invoiceId).then(function (res) {
    if (res.ok) render(res.data);
    else showError(res.error);
  });
})();
