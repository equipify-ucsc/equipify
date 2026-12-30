/* Real isolated Stage 3 browser: all seven profiles, own edits, session clear,
 * document queue/filter/decisions. Notification UI is explicitly outside scope. */
'use strict';
const fs=require('node:fs'),assert=require('node:assert/strict');
const {setTimeout:pause}=require('node:timers/promises');
let base='http://127.0.0.1:18081';let checks=0,sequence=0;const jobs=new Map(),errors=[],photoPosts=[];
function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{
 const targets=await(await fetch('http://127.0.0.1:19223/json')).json();
 const socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
 await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
 socket.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.method==='Network.requestWillBeSent' && m.params.request.method==='POST' && m.params.request.url.includes('/profile/photo'))photoPosts.push(m.params.request.url);if(m.id){const job=jobs.get(m.id);if(!job)return;jobs.delete(m.id);clearTimeout(job.timer);m.error?job.reject(Error(JSON.stringify(m.error))):job.resolve(m.result);}else if(m.method==='Runtime.exceptionThrown')errors.push(JSON.stringify(m.params.exceptionDetails));});
 function command(method,params={}){return new Promise((resolve,reject)=>{const id=++sequence,timer=setTimeout(()=>{jobs.delete(id);reject(Error('CDP timeout '+method));},15000);jobs.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});}
 async function evaluate(expression){const r=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;}
 async function wait(expression){for(let i=0;i<200;i++){if(await evaluate(expression))return;await pause(100);}throw Error('Timed out '+expression+'; errors '+errors.join(','));}
 async function navigate(path){await command('Page.navigate',{url:base+path});await wait("document.readyState==='complete'");}
 async function api(path,body,method='POST'){return evaluate(`fetch('${base}/backend/api${path}',${body===undefined?'{}':JSON.stringify({method,headers:{'Content-Type':'application/json'},body:JSON.stringify(body)})}).then(async r=>({status:r.status,body:await r.json()}))`);}
 const output='tmp/integration-stage4-areas-browser-'+Date.now();fs.mkdirSync(output);
 try{
  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');
  await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
  await command('Network.setBlockedURLs',{urls:['https://fonts.googleapis.com/*','https://fonts.gstatic.com/*']});
  await navigate('/frontend/shared/api.js');
  check((await api('/auth/login',{email:'admin@areas.test',password:'Areas-Test-Only!42',portal:'admin'})).status===200,'Area Admin login');
  await navigate('/frontend/Admin/Area%20Managers/index.html');
  await wait("document.querySelector('#managerTable tbody')?.textContent.includes('Scope a')");
  check(await evaluate("!!document.getElementById('areaForm') && !!document.getElementById('managerAreaForm') && !document.getElementById('statusForm')"),'real area/assignment forms preserved; no broad account editor');
  const managers=(await api('/admin/area-managers',undefined)).body.data;
  check(await evaluate(`Number(document.getElementById('statActive').textContent)===${managers.filter(m=>m.account_status==='active').length}`),'manager stats match authoritative API');
  await evaluate("document.getElementById('districtFilter').value='Colombo';document.getElementById('districtFilter').dispatchEvent(new Event('change'))");
  check(await evaluate("[...document.querySelectorAll('#managerTable tbody tr')].filter(r=>!r.hidden).every(r=>r.dataset.district==='Colombo')"),'district presentation filter does not replace assignments');
  await evaluate("document.getElementById('districtFilter').value='';document.getElementById('districtFilter').dispatchEvent(new Event('change'))");
  await evaluate("document.getElementById('areaCreate').click()");
  const areaName='Stage 4 browser '+Date.now();
  await evaluate(`document.getElementById('areaName').value=${JSON.stringify(areaName)};document.getElementById('areaDescription').value='Synthetic browser area';document.getElementById('areaForm').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))`);
  await wait(`document.querySelector('#areaTable tbody').textContent.includes(${JSON.stringify(areaName)})`);
  check((await api('/admin/areas',undefined)).body.data.some(a=>a.name===areaName),'area creation persisted through real UI');
  for(const width of [1440,768,390,320]){
   await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});await pause(350);
   check(await evaluate('document.documentElement.scrollWidth<=innerWidth+2'),'Admin areas fit '+width);
  }
  await evaluate('EquipifyApi.invalidateSession()');
  check(await evaluate("!document.getElementById('managerTable') && !document.getElementById('areaForm') && !document.querySelector('[data-user-name]').textContent"),'Admin private page and modal content cleared');
  base='http://127.0.0.1:18086';
  await navigate('/frontend/shared/api.js');
  check((await api('/auth/login',{email:'area_manager@week4.test',password:'Week4-Test-Only!42',portal:'area_manager'})).status===200,'Operational manager login');
  for(const folder of ['Dashboard','Delivery Personnel','Maintenance Technicians','Vehicles','Maintenance Assignments']){
   await navigate('/frontend/Area%20Manager/'+encodeURIComponent(folder)+'/index.html');
   await wait("[...document.querySelectorAll('[data-manager-area]')].some(n=>n.textContent==='Week 4 synthetic A')");
   check(await evaluate("document.querySelectorAll('[data-user-district]').length===0 && !!document.querySelector('[data-user-avatar]')"),'authoritative area and avatar '+folder);
   if(folder==='Dashboard'){
    const dashboard=await api('/area-manager/dashboard');
    check(dashboard.status===200,'Live dashboard available');
    await wait("document.getElementById('activeDeliveries').textContent==="+JSON.stringify(dashboard.body.data.active_deliveries.toLocaleString()));
   }
   if(folder==='Maintenance Assignments'){
    await wait("document.getElementById('maintenance-status').textContent.includes('Database upgrade required')");
    check(await evaluate("!document.querySelector('#maintenance-list button')"),'No assignments without migration');
   }
   if(folder==='Delivery Personnel')await wait("document.querySelector('#personnelTable tbody').textContent.includes('Synthetic delivery_personnel')");
   if(folder==='Vehicles')await wait("document.querySelector('tbody')?.textContent.includes('W4-VAN')");
   for(const width of [1440,768,390,320]){
    await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});await pause(350);
    check(await evaluate('document.documentElement.scrollWidth<=innerWidth+2'),folder+' fits '+width);
   }
   if(folder==='Vehicles')fs.writeFileSync(output+'/vehicles-320.png',Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
   await evaluate('EquipifyApi.invalidateSession()');
   check(await evaluate("!document.querySelector('main input') && document.querySelector('main').textContent.includes('Session or view changed')"),'private operational content cleared '+folder);
  }
  await navigate('/frontend/shared/api.js');
  check((await api('/auth/login',{email:'delivery_personnel@week4.test',password:'Week4-Test-Only!42',portal:'delivery_personnel'})).status===200,'Driver login');
  await navigate('/frontend/Delivery%20Personnel/Dashboard/index.html');
  check(await evaluate("!!document.getElementById('driver-unavailable') && !document.querySelector('#delivery-grid') && !document.querySelector('main select')"),'driver prototype explicitly unavailable without invented status actions');
  check(errors.length===0,'no uncaught frontend exceptions');
  console.log('PASS: '+checks+' Stage 4 live area/navigation/responsive/session/prototype browser checks; screenshots '+output);
 }finally{socket.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
