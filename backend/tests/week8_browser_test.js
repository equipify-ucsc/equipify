/* Real headless Chrome/CDP, local persisted Week 8 fixtures only. */
'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {setTimeout:pause}=require('node:timers/promises');
const f=JSON.parse(fs.readFileSync('tmp/week8-fixture.json','utf8').replace(/^\uFEFF/,''));
assert.match(f.database,/^equipify_week4_test_[a-z0-9_]+$/);
const base='http://127.0.0.1:18108',output=path.resolve('tmp/week8-browser-'+Date.now());fs.mkdirSync(output,{recursive:true});
let checks=0,seq=0;const jobs=new Map(),errors=[];
function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{
 check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===f.database,'Owned fixture server');
 const targets=await(await fetch('http://127.0.0.1:19238/json')).json();const socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
 await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
 socket.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.id){const j=jobs.get(m.id);if(!j)return;jobs.delete(m.id);clearTimeout(j.timer);m.error?j.reject(Error(JSON.stringify(m.error))):j.resolve(m.result);}else if(m.method==='Runtime.exceptionThrown')errors.push(m.params.exceptionDetails.text);});
 function command(method,params={}){return new Promise((resolve,reject)=>{const id=++seq,timer=setTimeout(()=>{jobs.delete(id);reject(Error('CDP timeout '+method));},15000);jobs.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});}
 async function evaluate(expression){const r=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;}
 async function wait(expression){for(let i=0;i<150;i++){if(await evaluate(expression))return;await pause(100);}throw Error('Timed out: '+expression);}
 async function navigate(url){await command('Page.navigate',{url:base+url});await wait("document.readyState==='complete'");}
 async function loaded(){await wait("document.getElementById('dashboardStatus')?.textContent.startsWith('Loaded')");}
 async function login(key){await navigate('/frontend/shared/api.js');const role=key.startsWith('manager_')?'area_manager':key;const email=key+'@'+(key==='manager_empty'?'week8.test':'week4.test');check((await evaluate(`fetch('/backend/api/auth/login',{method:'POST',headers:{'Content-Type':'application/json'},body:${JSON.stringify(JSON.stringify({email,password:'Week4-Test-Only!42',portal:role}))}}).then(r=>r.status)`))===200,'Synthetic login '+key);}
 async function screenshot(name){fs.writeFileSync(path.join(output,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}
 const admin='/frontend/Admin/Dashboard/index.html',area='/frontend/Area%20Manager/Dashboard/index.html';
 try{
  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');await command('Network.clearBrowserCookies');
  await command('Network.setBlockedURLs',{urls:['https://*']});
  await command('Emulation.setDeviceMetricsOverride',{width:1440,height:950,deviceScaleFactor:1,mobile:false});
  await login('admin');await navigate(admin);await loaded();
  check(await evaluate("document.getElementById('totalUsers').textContent==='15' && document.getElementById('pendingDocs').textContent==='2'"),'Database-backed Admin totals');
  check(await evaluate("document.getElementById('openComplaints').textContent==='2' && document.getElementById('unresolvedComplaints').textContent==='4'"),'Distinct complaint definitions');
  check(await evaluate("document.querySelectorAll('#userRoles li').length===7 && !!document.querySelector('#registrationTrend svg[role=img]')"),'Role breakdown and accessible live SVG');
  check(await evaluate("document.querySelector('main').textContent.includes('Platform revenue (LKR)') && document.querySelector('main').textContent.includes('Unavailable')"),'Financial source blocked explicitly');
  await evaluate("document.getElementById('analyticsFilters').scrollIntoView();document.querySelector('#registrationTrend details').open=true");await pause(200);await screenshot('admin-trends');
  check(await evaluate("document.querySelector('#registrationTrend table').textContent.includes('Asia/Colombo') && document.querySelectorAll('#registrationTrend td').length===60"),'Exact daily chart values readable');
  await evaluate('window.scrollTo(0,0)');
  for(const width of [1440,768,390,320]){await command('Emulation.setDeviceMetricsOverride',{width,height:950,deviceScaleFactor:1,mobile:width<500});await pause(600);var layout=await evaluate("({width:innerWidth,scroll:document.documentElement.scrollWidth,overflow:[...document.querySelectorAll('body *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1).map(e=>[e.tagName,e.className,e.id,Math.round(e.getBoundingClientRect().width)]).slice(-15)})");if(layout.scroll>layout.width){console.log(layout);await screenshot('overflow-'+width);}check(layout.scroll<=layout.width,'Admin responsive '+width);await screenshot('admin-'+width);}
  await evaluate("document.querySelector('[name=from]').value='2000-01-01';document.querySelector('[name=to]').value='2000-01-02';document.getElementById('analyticsFilters').requestSubmit()");await loaded();
  check(await evaluate("document.getElementById('registrationTrend').textContent.includes('No records') && !document.querySelector('#registrationTrend svg') && document.getElementById('totalUsers').textContent==='15'"),'Empty trends retain all-time snapshot totals');
  await evaluate("document.querySelector('[name=from]').value='2026-12-02';document.querySelector('[name=to]').value='2026-12-01';document.getElementById('analyticsFilters').requestSubmit()");await wait("document.getElementById('dashboardStatus').textContent.includes('ordered date range')");
  check(await evaluate("document.getElementById('totalUsers').textContent==='Unavailable'"),'Invalid filters clear stale totals');
  await navigate(admin);await loaded();
  await command('Network.emulateNetworkConditions',{offline:true,latency:0,downloadThroughput:0,uploadThroughput:0});await evaluate("document.getElementById('refreshBtn').click()");await wait("document.getElementById('dashboardStatus').textContent.includes('Try Refresh')");
  check(await evaluate("!document.getElementById('refreshBtn').disabled && document.getElementById('totalUsers').textContent==='Unavailable'"),'Offline error retry state');
  await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});await evaluate("document.getElementById('refreshBtn').click()");await loaded();check(true,'Real network retry recovers');
  await login('area_manager');await navigate(area);await loaded();
  check(await evaluate("document.getElementById('deliveriesToday').textContent==='3' && document.getElementById('activeDeliveries').textContent==='2'"),'Scheduled and active counts from database');
  check(await evaluate("document.getElementById('freeDrivers').textContent==='1' && document.getElementById('freeVehicles').textContent==='0'"),'Eligibility counts distinct from unavailable');
  check(await evaluate("document.getElementById('areaSummary').textContent.includes('<img src=x') && !window.W8_XSS && !document.querySelector('main img[src=x]')"),'Stored area label renders literal text');
  for(const width of [1440,768,390,320]){await command('Emulation.setDeviceMetricsOverride',{width,height:950,deviceScaleFactor:1,mobile:width<500});await pause(600);check(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'Area responsive '+width);await screenshot('area-'+width);}
  await evaluate("window.originalFetch=window.fetch;window.fetch=function(input,options){var p=window.originalFetch(input,options);return String(input).includes('/area-manager/dashboard')?p.then(r=>new Promise(resolve=>setTimeout(()=>resolve(r),700))):p;};document.getElementById('refreshBtn').click();setTimeout(()=>EquipifyApi.post('/auth/logout',{}),100)");await pause(1100);
  check(await evaluate("!document.querySelector('main').textContent.includes('Synthetic <img') && document.getElementById('deliveriesToday')?.textContent!=='3'"),'Delayed response after logout reveals no old area');
  await login('manager_foreign');await navigate(area);await loaded();check(await evaluate("document.getElementById('activeDeliveries').textContent==='1' && !document.querySelector('main').textContent.includes('onerror')"),'Account switching isolates foreign area');
  await login('manager_empty');await navigate(area);await loaded();check(await evaluate("document.getElementById('activeDeliveries').textContent==='0' && document.getElementById('freeVehicles').textContent==='0'"),'Empty area shows real zero');
  await screenshot('empty-area');
  await login('customer');await navigate(area);await pause(500);check(await evaluate("!document.querySelector('main')?.textContent.includes('Synthetic <img')"),'Wrong role cannot restore private area');
  check(errors.length===0,'No uncaught JavaScript errors');
  console.log('PASS: '+checks+' real Week 8 Chrome/API/chart/filter/offline/session/XSS/desktop/mobile checks; screenshots '+output);
 }finally{socket.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
