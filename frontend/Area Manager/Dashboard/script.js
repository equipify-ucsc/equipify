/* Same-area read-only dashboard; no browser-supplied area identity. */
(function () {
  'use strict';
  var revision=0, stopped=false, button=document.getElementById('refreshBtn');
  function text(id,value) { var el=document.getElementById(id); if(el) el.textContent=value; }
  function reset(value) {
    ['deliveriesToday','activeDeliveries','freeDrivers','freeVehicles','areaSummary','driverSummary','vehicleSummary'].forEach(function(id) { text(id,value); });
    var states=document.getElementById('deliveryStates'); if(states) states.replaceChildren();
  }
  function clear() { revision++; stopped=true; reset('Unavailable'); text('dashboardStatus','Session or view changed. Reload to continue.'); }
  EquipifyApi.onSessionChange(clear);
  window.addEventListener('pagehide',clear);
  window.addEventListener('pageshow',function(event) { if(event.persisted) window.location.reload(); });
  async function load() {
    var current=++revision; button.disabled=true; reset('Loading...'); text('dashboardStatus','Loading dashboard...');
    try {
      var me=await EquipifyApi.get('/auth/me');
      if(stopped || current!==revision) return;
      if(!me.ok) {
        if(me.status===401 || me.status===403) { clear(); return; }
        throw new Error('Unable to load dashboard. Try Refresh.');
      }
      if(me.data.role!=='area_manager') { clear(); return; }
      var response=await EquipifyApi.get('/area-manager/dashboard');
      if(stopped || current!==revision) return;
      if(!response.ok) throw new Error(response.status===409 ? response.error : 'Unable to load dashboard. Try Refresh.');
      var data=response.data;
      text('areaSummary',data.area.area_name+' | '+data.today+' | Asia/Colombo');
      text('deliveriesToday',data.deliveries_today.toLocaleString()); text('activeDeliveries',data.active_deliveries.toLocaleString());
      text('freeDrivers',data.drivers.free_drivers.toLocaleString()); text('freeVehicles',data.vehicles.free.toLocaleString());
      text('driverSummary',data.drivers.active_drivers+' active driver accounts. Free excludes expired licences and all outstanding reservations.');
      text('vehicleSummary',data.vehicles.total+' area vehicle records. Free excludes retirement, maintenance, in-use states and all outstanding reservations.');
      var states=document.getElementById('deliveryStates');
      Object.keys(data.delivery_statuses).forEach(function(status) {
        var item=document.createElement('li'); item.textContent=status.replace(/_/g,' ')+': '+data.delivery_statuses[status]; states.appendChild(item);
      });
      text('dashboardStatus','Loaded current area snapshot at '+data.generated_at+' (Asia/Colombo).');
    } catch(error) {
      if(stopped || current!==revision) return;
      reset('Unavailable'); text('dashboardStatus',error.message);
    } finally { if(!stopped && current===revision) button.disabled=false; }
  }
  button.addEventListener('click',load);
  load();
})();
