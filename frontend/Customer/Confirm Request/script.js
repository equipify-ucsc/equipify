/* Rental requests await an approved database and business-rule contract. */
(function () {
  'use strict';
  ['loadState', 'stepper', 'confirmGrid', 'successPanel'].forEach(function (id) {
    var node = document.getElementById(id);
    if (node) node.hidden = true;
  });
  document.getElementById('errorText').textContent =
    'Rental requests are unavailable. No request has been sent and no payment is due.';
  document.getElementById('errorState').hidden = false;
  document.getElementById('confirmForm').addEventListener('submit', function (event) {
    event.preventDefault();
  });
})();
