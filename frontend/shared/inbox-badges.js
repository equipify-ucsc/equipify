/* Database counts only. Notifications defer to the approved shared owner. */
(function(){
 'use strict';
 if(!window.EquipifyApi)return;
 var routes={customer:'/customer',renting_party:'/renting-party',freelance_worker:'/freelancer',delivery_personnel:'/delivery-personnel',maintenance_tech:'/technician'};
 var role=document.body.getAttribute('data-require-auth')||document.body.getAttribute('data-inbox-role');
 var epoch=EquipifyApi.sessionVersion(),stopped=false,timer,task=null,version=0;
 function alive(){return !stopped && !document.hidden && epoch===EquipifyApi.sessionVersion();}
 function render(kind,count){
  if(kind==='notifications' && window.EquipifyNotifications)return;
  document.querySelectorAll('[data-inbox-count="'+kind+'"]').forEach(function(n){
   n.hidden=count===null || count===0;n.textContent=count===null?'':count>99?'99+':String(count);
   n.setAttribute('aria-label',count===null?'Unread count unavailable':count+' unread '+kind);
  });
 }
 function stop(){stopped=true;version++;clearTimeout(timer);render('messages',null);render('notifications',null);}
 async function refresh(){
  if(!alive())return;if(task)return task;var requestVersion=version;
  task=(async function(){
   if(routes[role]){var res=await EquipifyApi.query(routes[role]+'/conversations',{per_page:1});if(!alive() || requestVersion!==version)return;render('messages',res.ok?Number(res.data.unread_total):null);}
   else render('messages',null);
   if(!window.EquipifyNotifications){var n=await EquipifyApi.get('/notifications/unread-count');if(!alive() || requestVersion!==version)return;render('notifications',n.ok?Number(n.data.count):null);}
  })().finally(function(){task=null;clearTimeout(timer);if(alive())timer=setTimeout(refresh,30000);});return task;
 }
 window.EquipifyInboxBadges={refresh:refresh};
 EquipifyApi.onSessionChange(stop);window.addEventListener('pagehide',stop);
 document.addEventListener('visibilitychange',function(){if(document.hidden){version++;clearTimeout(timer);render('messages',null);render('notifications',null);}else refresh();});
 render('messages',null);render('notifications',null);
 // Public catalogue pages do not probe inboxes until the real session is known.
 if(!document.body.hasAttribute('data-require-auth'))EquipifyApi.get('/auth/me').then(function(r){if(alive() && r.ok && r.data.role===role)refresh();});
 else refresh();
})();
