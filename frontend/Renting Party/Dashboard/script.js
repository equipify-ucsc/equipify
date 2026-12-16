/* Replace sample inventory figures using the existing owner-scoped list API. */
(function(){
 'use strict';var revision=0,stopped=false,button=document.getElementById('equipmentSummaryRefresh');
 var total=document.getElementById('equipmentTotal'),status=document.getElementById('equipmentSummaryStatus');
 function clear(){revision++;stopped=true;total.textContent='Unavailable';status.textContent='Session changed. Reload to continue.';}
 EquipifyApi.onSessionChange(clear);window.addEventListener('pagehide',clear);
 window.addEventListener('pageshow',function(e){if(e.persisted)window.location.reload();});
 async function load(){var current=++revision;button.disabled=true;total.textContent='Loading...';status.textContent='Loading equipment...';
  try{var response=await EquipifyApi.get('/renting-party/equipment?per_page=1');if(stopped||current!==revision)return;
   if(!response.ok)throw new Error('Equipment summary unavailable. Try Refresh.');
   total.textContent=response.data.total.toLocaleString();status.textContent='Loaded current database equipment count.';
  }catch(error){if(stopped||current!==revision)return;total.textContent='Unavailable';status.textContent=error.message;}
  finally{if(!stopped&&current===revision)button.disabled=false;}}
 button.addEventListener('click',load);load();
})();
