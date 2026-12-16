/* Actual Chrome + isolated PHP API. No mocked workflow success. */
'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {setTimeout:pause}=require('node:timers/promises');
const f=JSON.parse(fs.readFileSync('tmp/week7-fixture.json','utf8').replace(/^\uFEFF/,''));
assert.match(f.database,/^equipify_week4_test_[a-z0-9_]+$/);
const base='http://127.0.0.1:18107', pageUrl=base+'/frontend/Area%20Manager/Delivery%20Assignments/index.html';
const output=path.resolve('tmp/week7-browser-'+Date.now());fs.mkdirSync(output,{recursive:true});
let checks=0,seq=0;const jobs=new Map(),errors=[],requests=[];
function check(value,label){assert.ok(value,label);checks++;}
(async()=>{
 check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===f.database,'Exact owned server');
 const targets=await(await fetch('http://127.0.0.1:19236/json')).json();
 const socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
 await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
 socket.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.id){const j=jobs.get(m.id);if(!j)return;jobs.delete(m.id);clearTimeout(j.timer);m.error?j.reject(Error(JSON.stringify(m.error))):j.resolve(m.result);}else if(m.method==='Runtime.exceptionThrown')errors.push(m.params.exceptionDetails.text);else if(m.method==='Network.requestWillBeSent'&&m.params.request.url.includes('/backend/api/area-manager/deliveries'))requests.push(m.params.request.url);});
 function command(method,params={}){return new Promise((resolve,reject)=>{const id=++seq,timer=setTimeout(()=>{jobs.delete(id);reject(Error('CDP timeout '+method));},15000);jobs.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});}
 async function evaluate(expression){const r=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;}
 async function wait(expression){for(let i=0;i<150;i++){if(await evaluate(expression))return;await pause(100);}throw Error('Timed out: '+expression);}
 async function click(selector){await evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`);}
 async function loaded(){await wait("document.querySelector('.assignment-list').getAttribute('aria-busy')==='false' && !document.querySelector('.delivery-state--loading')");}
 async function screenshot(name){fs.writeFileSync(path.join(output,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}
 async function login(key){const role=key.startsWith('manager_')?'area_manager':key;check((await evaluate(`fetch('${base}/backend/api/auth/login',{method:'POST',headers:{'Content-Type':'application/json'},body:${JSON.stringify(JSON.stringify({email:key+'@week4.test',password:'Week4-Test-Only!42',portal:role}))}}).then(r=>r.status)`))===200,'Synthetic login '+key);}
 async function value(name,text){await evaluate(`document.getElementById('deliveryFilters').elements[${JSON.stringify(name)}].value=${JSON.stringify(text)}`);}
 async function apply(){await evaluate("document.getElementById('deliveryFilters').requestSubmit()");await loaded();}

 async function navigate(path){await command('Page.navigate',{url:base+path});await pause(180);await wait("document.readyState==='complete'");}
 async function profile(){await wait("document.getElementById('staffProfile')?.getAttribute('aria-busy')==='false'");}
 const staff='/frontend/Area%20Manager/Staff%20Profile/index.html';
 try{
  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');await command('Network.clearBrowserCookies');
  await command('Network.setBlockedURLs',{urls:['https://*']});
  await command('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await navigate('/frontend/shared/api.js');await login('area_manager');
  await navigate('/frontend/Area%20Manager/Delivery%20Personnel/index.html');await wait("!!document.querySelector('#personnelTable tbody .row-actions button')");
  check(await evaluate("!document.querySelector('#personnelTable').textContent.includes('driver_foreign')"),'Roster hides foreign driver');
  await evaluate("[...document.querySelectorAll('#personnelTable tbody tr')].find(r=>r.textContent.includes('Synthetic delivery_personnel')).querySelector('button').click()");await wait("!!document.getElementById('staffProfile')");await profile();
  check(await evaluate("location.search.includes('type=delivery-personnel')"),'Existing View navigates to full profile');
  check(await evaluate("document.getElementById('staffProfile').textContent.includes('delivery_personnel@week4.test')"),'Real profile details');
  await wait("document.querySelector('.staff-photo img')?.naturalWidth>0");check(true,'Protected synthetic avatar loaded');
  check(await evaluate("document.getElementById('staffAvailability').disabled"),'Active driver toggle disabled');
  check(await evaluate("document.getElementById('staffProfile').textContent.includes('Delivered records') && document.getElementById('staffProfile').textContent.includes('W4-VAN-1')"),'Real delivery summary and assignment vehicle');
  await screenshot('driver-desktop');
  for(const width of [1440,768,390,320]){await command('Emulation.setDeviceMetricsOverride',{width,height:950,deviceScaleFactor:1,mobile:width<500});await pause(250);check(await evaluate("document.documentElement.scrollWidth<=innerWidth"),'Profile responsive '+width);await screenshot('driver-'+width);}
  await command('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await navigate(staff+'?type=delivery-personnel&id='+f.ids.driver_expired);await profile();
  check(await evaluate("!document.querySelector('.staff-photo img') && document.querySelector('.staff-photo').textContent.includes('No profile photo')"),'Missing photo fallback');
  check(await evaluate("!document.getElementById('staffAvailability').disabled"),'Free active driver toggle enabled');
  const previous=await evaluate("document.getElementById('staffAvailability').textContent");await click('#staffAvailability');await wait("document.getElementById('staffAvailability')?.textContent!=="+JSON.stringify(previous));await profile();
  check(await evaluate("document.getElementById('staffAvailability').textContent")!==previous,'Toggle reflects server-confirmed state');
  await command('Page.reload');await pause(150);await profile();check(await evaluate("document.getElementById('staffAvailability').textContent")!==previous,'Availability survives refresh');
  await command('Network.emulateNetworkConditions',{offline:true,latency:0,downloadThroughput:0,uploadThroughput:0});await click('#staffAvailability');await wait("document.getElementById('staffAvailabilityFeedback').getAttribute('role')==='alert'");
  check(await evaluate("!document.getElementById('staffAvailability').disabled"),'Failed toggle restores usable previous state');
  await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});await click('#staffAvailability');await wait("document.getElementById('staffAvailability')?.textContent==="+JSON.stringify(previous));await profile();
  check(await evaluate("document.getElementById('staffAvailability').textContent")===previous,'Restore driver original availability');
  await navigate('/frontend/Area%20Manager/Maintenance%20Technicians/index.html');await wait("!!document.querySelector('#techniciansTable tbody button, #technicianTable tbody button')");
  await evaluate("[...document.querySelectorAll('tbody tr')].find(r=>r.textContent.includes('Synthetic tech_local')).querySelector('button').click()");await wait("!!document.getElementById('staffProfile')");await profile();
  check(await evaluate("location.search.includes('type=technicians') && document.getElementById('staffProfile').textContent.includes('Synthetic mechanical service')"),'Technician View and actual specialization');
  check(await evaluate("document.getElementById('staffProfile').textContent.includes('Registered service categories') && document.getElementById('staffProfile').textContent.includes('Unavailable: authoritative maintenance') && !document.getElementById('staffAvailability')"),'Real categories; unsupported technician operations unavailable');
  await wait("document.querySelector('.staff-photo img')?.naturalWidth>0");await screenshot('technician-desktop');
  await navigate(staff+'?type=technicians&id='+f.ids.tech_peer);await profile();check(await evaluate("document.getElementById('staffProfile').textContent.includes('<img src=x') && !window.W7_XSS && !document.querySelector('#staffProfile img[src=x]')"),'Profile text XSS is literal');
  await navigate(staff+'?type=technicians&id='+f.ids.tech_foreign);await profile();check(await evaluate("document.getElementById('staffProfile').textContent.includes('Profile not found') && !document.querySelector('.staff-photo img')"),'Foreign profile denied');
  await navigate(staff+'?type=delivery-personnel&id=bad');await profile();check(await evaluate("document.getElementById('staffProfile').textContent.includes('Invalid or missing')"),'Malformed reference handled');
  await navigate('/frontend/Area%20Manager/Notifications/index.html');await wait("!!document.getElementById('messageNotificationPreference')");
  const pref=await evaluate("document.getElementById('messageNotificationPreference').checked");await click('#messageNotificationPreference');await wait("document.getElementById('notificationPreferenceFeedback').textContent==='Preference saved.'");
  check(await evaluate("document.getElementById('messageNotificationPreference').checked")!==pref,'Persisted preference toggle');
  await command('Page.reload');await pause(150);await wait("!!document.getElementById('messageNotificationPreference')");check(await evaluate("document.getElementById('messageNotificationPreference').checked")!==pref,'Preference survives refresh');
  await command('Network.emulateNetworkConditions',{offline:true,latency:0,downloadThroughput:0,uploadThroughput:0});await click('#messageNotificationPreference');await wait("document.getElementById('notificationPreferenceFeedback').getAttribute('role')==='alert'");check(await evaluate("document.getElementById('messageNotificationPreference').checked")!==pref,'Failed preference save restores previous value');
  await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});await click('#messageNotificationPreference');await wait("document.getElementById('notificationPreferenceFeedback').textContent==='Preference saved.'");
  check(await evaluate("document.getElementById('messageNotificationPreference').checked")===pref,'Restore original preference');await screenshot('preferences-manager');
  await evaluate("window.w7OriginalFetch=window.fetch;window.fetch=function(input,options){var result=window.w7OriginalFetch(input,options);if(String(input).includes('/notification-preferences'))return result.then(r=>new Promise(resolve=>setTimeout(()=>resolve(r),650)));return result;};document.querySelector('#notificationPreferences button').click();setTimeout(()=>EquipifyApi.post('/auth/logout',{}),80)");await pause(1000);check(await evaluate("!document.getElementById('messageNotificationPreference') && !document.querySelector('main').textContent.includes('Preference saved')"),'Delayed preference response cleared after logout');
  await navigate('/frontend/shared/api.js');await login('admin');await navigate('/frontend/Admin/Notifications/index.html');await wait("!!document.querySelector('#notificationFeed .feed-item') && !!document.getElementById('messageNotificationPreference')");
  check(await evaluate("document.getElementById('notificationFeed').textContent.includes('Complaint') && !document.getElementById('notificationFeed').textContent.includes('Synthetic complaint workflow')"),'Real Admin notices with private text excluded');await screenshot('admin-system-alerts');
  await navigate('/frontend/shared/api.js');await login('area_manager');await navigate(staff+'?type=delivery-personnel&id='+f.ids.delivery_personnel);await profile();
  await evaluate("window.w7OriginalFetch=window.fetch;window.fetch=function(input,options){var result=window.w7OriginalFetch(input,options);if(String(input).includes('/area-manager/delivery-personnel/'))return result.then(r=>new Promise(resolve=>setTimeout(()=>resolve(r),650)));return result;};document.getElementById('staffRetry').click();setTimeout(()=>EquipifyApi.post('/auth/logout',{}),80)");
  await pause(1000);check(await evaluate("!document.querySelector('main').textContent.includes('delivery_personnel@week4.test') && !document.querySelector('.staff-photo img')"),'Delayed response after logout reveals no private profile');
  await navigate('/frontend/shared/api.js');await login('manager_foreign');await navigate(staff+'?type=delivery-personnel&id='+f.ids.delivery_personnel);await profile();check(await evaluate("document.getElementById('staffProfile').textContent.includes('Profile not found')"),'Account switching denies prior-area profile');
  await command('Page.navigate',{url:base+'/frontend/Area%20Manager/Delivery%20Personnel/index.html'});await pause(200);await command('Page.navigate',{url:base+staff+'?type=delivery-personnel&id='+f.ids.delivery_personnel});await profile();check(await evaluate("!document.querySelector('main').textContent.includes('delivery_personnel@week4.test')"),'Navigation cannot restore prior-area details');
  let history=await command('Page.getNavigationHistory');await command('Page.navigateToHistoryEntry',{entryId:history.entries[history.currentIndex-1].id});await pause(250);await wait("!!document.querySelector('#personnelTable tbody tr')");check(await evaluate("!document.querySelector('#personnelTable').textContent.includes('delivery_personnel@week4.test')"),'Browser back remains in current area');history=await command('Page.getNavigationHistory');await command('Page.navigateToHistoryEntry',{entryId:history.entries[history.currentIndex+1].id});await pause(250);await profile();check(await evaluate("document.getElementById('staffProfile').textContent.includes('Profile not found')"),'Browser forward cannot restore foreign private profile');
  check(errors.length===0,'No uncaught JavaScript errors');
  fs.writeFileSync('tmp/week7-browser-results.json',JSON.stringify({checks,output,errors,human_testing:'NOT RUN'},null,2));
  console.log(`PASS: ${checks} Week 7 actual Chrome profile/photo/toggle/preference/notification/session checks; screenshots ${output}`);
 }finally{socket.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
