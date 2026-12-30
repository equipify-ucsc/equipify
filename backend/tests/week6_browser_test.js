/* Actual Chrome + isolated PHP API. No mocked workflow success. */
'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {setTimeout:pause}=require('node:timers/promises');
const f=JSON.parse(fs.readFileSync('tmp/week6-fixture.json','utf8').replace(/^\uFEFF/,''));
assert.match(f.database,/^equipify_week4_test_[a-z0-9_]+$/);
const base='http://127.0.0.1:18106', pageUrl=base+'/frontend/Area%20Manager/Delivery%20Assignments/index.html';
const output=path.resolve('tmp/week6-browser-'+Date.now());fs.mkdirSync(output,{recursive:true});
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
 try{
  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');await command('Network.clearBrowserCookies');
  await command('Network.setBlockedURLs',{urls:['https://*']});
  await command('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await command('Page.navigate',{url:base+'/frontend/shared/api.js'});await wait("document.readyState==='complete'");await login('area_manager');
  await command('Page.navigate',{url:pageUrl});await wait("!!document.querySelector('.delivery-card')");await loaded();
  check(await evaluate("!document.querySelector('.assignment-list').textContent.includes('FOREIGN-SECRET')"),'No foreign records');
  check(await evaluate("document.querySelector('[data-filter=failed]').hidden"),'Legacy schema hides failure filter');
  check(await evaluate("document.querySelector('.assignment-list').textContent.includes('<img src=x') && !window.W6_XSS && !document.querySelector('.assignment-list img')"),'Reference XSS rendered as literal text');
  await screenshot('assignments-desktop');
  await click('[data-view="active"]');await loaded();
  check(await evaluate("[...document.querySelectorAll('.delivery-status')].every(n=>['Assigned','In transit'].includes(n.textContent))"),'Active board statuses');
  check(await evaluate("document.querySelector('.assignment-list').textContent.includes('Last updated:')"),'Actual update timestamps');
  const beforePoll=requests.length;console.log('CHECKPOINT: waiting for actual 30-second automatic refresh');await pause(31500);await loaded();check(requests.length>beforePoll,'Actual polling reached API');
  await screenshot('live-board-desktop');
  await click('[data-view="history"]');await loaded();
  check(await evaluate("[...document.querySelectorAll('.delivery-status')].every(n=>['Delivered','Cancelled'].includes(n.textContent))"),'Only terminal history');
  await value('q','SYNTHETIC-HISTORY');await value('sort','delivery_id');await value('direction','asc');await apply();
  check(await evaluate("document.querySelector('#deliverySummary').textContent.includes('of 12')"),'History search count');
  check(await evaluate("document.querySelector('.assignment-list').textContent.includes('Completed:')"),'Audited completion shown');
  await click('#deliveryNext');await loaded();check(await evaluate("document.querySelectorAll('.delivery-card').length===2"),'History pagination');
  await value('from',f.date);await value('to',f.date);await apply();check(await evaluate("document.querySelector('#deliverySummary').textContent.includes('of 12')"),'Date range filters');
  await value('personnel_id',String(f.ids.delivery_personnel));await value('vehicle_id',String(f.vehicles.first));await apply();check(await evaluate("document.querySelector('#deliverySummary').textContent.includes('of 12')"),'Personnel and vehicle filters');
  for(const width of [1440,768,390,320]){await command('Emulation.setDeviceMetricsOverride',{width,height:950,deviceScaleFactor:1,mobile:width<500});await pause(400);check(await evaluate("document.documentElement.scrollWidth<=innerWidth"),'Responsive '+width);await screenshot('history-'+width);await evaluate("document.querySelector('.assignment-list').scrollIntoView({block:'start'})");await screenshot('history-records-'+width);await evaluate('scrollTo(0,0)');}
  await value('q','no such synthetic reference');await apply();check(await evaluate("!!document.querySelector('.delivery-state--empty')"),'Empty state');
  await click('#deliveryFilters button[type="reset"]');await pause(50);await loaded();check(await evaluate("document.getElementById('deliveryFilters').elements.q.value==='' && !!document.querySelector('.delivery-card')"),'Reset filters');
  await command('Network.emulateNetworkConditions',{offline:true,latency:0,downloadThroughput:0,uploadThroughput:0});await click('#refreshBtn');await wait("!!document.querySelector('.delivery-state--error')");check(true,'Network error state');
  check(await evaluate("document.getElementById('deliveryFilters').elements.personnel_id.options.length===1"),'Error clears private lookup options');
  await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});await click('#refreshBtn');await loaded();
  await click('[data-view="returns"]');await wait("!!document.querySelector('.delivery-state--error')");check(await evaluate("document.querySelector('.assignment-list').textContent.includes('Return assignments unavailable') && !document.querySelector('.delivery-action')"),'Return dependency safely unavailable');await screenshot('returns-unavailable');
  await click('[data-view="all"]');await loaded();await click('.delivery-assignment-actions .delivery-action');await wait("!!document.querySelector('dialog[open]')");
  const paused=requests.length;console.log('CHECKPOINT: verifying polling pauses during a delivery dialog');await pause(31500);check(requests.length===paused,'No polling while editing');
  await click('.delivery-dialog-actions button');await loaded();
  await command('Network.emulateNetworkConditions',{offline:false,latency:1000,downloadThroughput:-1,uploadThroughput:-1});await click('#refreshBtn');
  await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");await pause(1500);
  check(await evaluate("!document.querySelector('.delivery-card') && !document.getElementById('deliveryFilters') && document.querySelector('main').textContent.includes('Session or view changed')"),'Logout clears private main/options despite delayed responses');
  const stopped=requests.length;await pause(500);check(requests.length===stopped,'Stopped view makes no new requests');
  await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
  await command('Page.navigate',{url:base+'/frontend/shared/api.js'});await wait("document.readyState==='complete'");await login('manager_foreign');
  await command('Page.navigate',{url:pageUrl});await wait("!!document.querySelector('.delivery-card')");await loaded();
  check(await evaluate("document.querySelectorAll('.delivery-card').length===4 && !document.querySelector('.assignment-list').textContent.includes('SYNTHETIC-HISTORY')"),'Account switch uses new area');
  await command('Page.navigate',{url:base+'/frontend/Area%20Manager/Notifications/index.html'});await wait("document.readyState==='complete'");
  const history=await command('Page.getNavigationHistory');await command('Page.navigateToHistoryEntry',{entryId:history.entries[history.currentIndex-1].id});await wait("!!document.querySelector('.delivery-card')");await loaded();
  check(await evaluate("document.querySelectorAll('.delivery-card').length===4"),'Back navigation restores only current area');
  check(errors.length===0,'No uncaught browser errors '+errors.join(','));
  fs.writeFileSync('tmp/week6-browser-results.json',JSON.stringify({checks,output,errors,requests:requests.length,human_testing:'NOT RUN'},null,2));
  console.log(`PASS: ${checks} Week 6 live Chrome/history/filter/polling/session checks; screenshots ${output}`);
 }finally{socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
