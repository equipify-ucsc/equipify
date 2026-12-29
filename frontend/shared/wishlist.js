/* ==========================================================================
   Equipify — Shared wishlist helper (vanilla JS, needs shared/api.js first)

   The heart on the Browsing page and the Wishlist button on the Detailed page
   save the same thing, and both pages are also open to visitors who are not
   signed in:

     EquipifyWishlist.load()            -> Promise<{ isCustomer, ids }>, fetched
                                           once; ids is a Set of equipment ids
     EquipifyWishlist.set(id, saved)    -> Promise<EquipifyApi result>
     EquipifyWishlist.bind(button, id, paint)
                                           makes a button toggle one listing;
                                           paint(saved) draws its state

   A visitor who clicks is sent to the customer login page.
   ========================================================================== */

(function () {
  'use strict';

  var LOGIN_URL = '../Login & Register Page/login.html';
  var loading = null;

  function load() {
    if (!loading) {
      loading = EquipifyApi.get('/wishlist/ids').then(function (res) {
        return { isCustomer: res.ok, ids: new Set(res.ok ? res.data : []) };
      });
    }
    return loading;
  }

  function set(id, saved) {
    var request = saved
      ? EquipifyApi.post('/wishlist', { equipment_id: Number(id) })
      : EquipifyApi.del('/wishlist/' + encodeURIComponent(id));
    return request.then(function (res) {
      return load().then(function (state) {
        if (res.ok) state.ids[saved ? 'add' : 'delete'](Number(id));
        return res;
      });
    });
  }

  function bind(button, id, paint) {
    load().then(function (state) { paint(state.ids.has(Number(id))); });

    button.addEventListener('click', function () {
      button.disabled = true;
      load().then(function (state) {
        var saved = !state.ids.has(Number(id));
        paint(saved); // straight away; put back below if the server refuses
        return set(id, saved).then(function (res) {
          button.disabled = false;
          if (res.ok) return;
          paint(!saved);
          if (res.status === 401 || res.status === 403) {
            window.location.href = LOGIN_URL;
          } else {
            window.alert(res.error);
          }
        });
      });
    });
  }

  window.EquipifyWishlist = { load: load, set: set, bind: bind };
})();
