/* ==========================================================================
   Equipify — leaving for PayHere (vanilla JS)
   PayHere takes a normal form post, so the browser leaves this site for its
   page:

     EquipifyPayHere.leave(checkout)   {action, fields} from POST /payments/checkout
   ========================================================================== */

(function () {
  'use strict';

  function leave(checkout) {
    var form = document.createElement('form');
    form.method = 'post';
    form.action = checkout.action;
    Object.keys(checkout.fields).forEach(function (name) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = checkout.fields[name];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }

  window.EquipifyPayHere = { leave: leave };
})();
