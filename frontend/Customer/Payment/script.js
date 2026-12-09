/* Rental payments have no approved persistence/provider contract. */
(function () {
  'use strict';
  ['stepper', 'pageSub', 'paymentView', 'successPanel'].forEach(function (id) {
    var node = document.getElementById(id);
    if (node) node.hidden = true;
  });
  document.getElementById('errorState').hidden = false;
  document.getElementById('payForm').addEventListener('submit', function (event) {
    event.preventDefault();
  });
})();
