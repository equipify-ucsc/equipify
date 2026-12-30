/* Disposable Chrome on port 19225; real API and isolated Week 5 server only. */
'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {setTimeout:pause}=require('node:timers/promises');
const f=JSON.parse(fs.readFileSync('tmp/week5-active.json','utf8').replace(/^\uFEFF/,''));
const base='http://127.0.0.1:18087',output=path.resolve('tmp/week5-browser-'+Date.now());fs.mkdirSync(output,{recursive:true});
let checks=0,sequence=0;const jobs=new Map(),errors=[];
function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{
 check(/^equipify_week4_test_[a-z0-9_]+$/.test(f.database),'Synthetic fixture');
 check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===f.database,'Server DB marker');
 const targets=await(await fetch('http://127.0.0.1:19225/json')).json();
 const socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
 await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
 socket.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.id){const job=jobs.get(m.id);if(!job)return;jobs.delete(m.id);clearTimeout(job.timer);m.error?job.reject(Error(JSON.stringify(m.error))):job.resolve(m.result);}else if(m.method==='Runtime.exceptionThrown')errors.push(m.params.exceptionDetails.text);});
 function command(method,params={}){return new Promise((resolve,reject)=>{const id=++sequence,timer=setTimeout(()=>{jobs.delete(id);reject(Error('CDP timeout '+method));},15000);jobs.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});}
 async function evaluate(expression){const r=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;}
 async function wait(expression){for(let i=0;i<100;i++){if(await evaluate(expression))return;await pause(100);}throw Error('Timed out: '+expression);}
 async function click(selector){await evaluate(`(()=>{const n=document.querySelector(${JSON.stringify(selector)});n.focus();n.click();})()`);}
 async function set(selector,value,event='change'){await evaluate(`(()=>{const n=document.querySelector(${JSON.stringify(selector)});n.value=${JSON.stringify(value)};n.dispatchEvent(new Event('${event}',{bubbles:true}));})()`);}
 async function screenshot(name){fs.writeFileSync(path.join(output,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}
 async function navigate(url){await command('Page.navigate',{url:base+url});await wait("document.readyState==='complete'");}
 async function api(url,body){return evaluate(`fetch('${base}/backend/api${url}',${body===undefined?'{}':JSON.stringify({method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)})}).then(async r=>({status:r.status,body:await r.json()}))`);}
 async function login(role){check((await api('/auth/login',{email:role+'@week4.test',password:'Week4-Test-Only!42',portal:role})).status===200,'Synthetic '+role+' login');}
 try{
  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');
  // Cosmetic CDN assets must not stall local workflow regressions.
  await command('Network.setBlockedURLs',{urls:['*://fonts.googleapis.com/*','*://fonts.gstatic.com/*','*://lh3.googleusercontent.com/*']});
  await navigate('/frontend/shared/api.js');await login('customer');
  // Classification edits consume the low/P1 row. Own a fresh row on every run.
  const created=await api('/complaints',{against_user_id:f.ids.renting_party,category:'Other',subject:'Week5 repeatable classification '+Date.now(),description:'Synthetic browser regression only'});
  check(created.status===201,'Fresh classification complaint');
  await login('admin');
  check((await api('/complaints/'+created.body.data.complaint_id+'/classification',{severity:'low',priority:'P1',expected_version:0})).status===200,'Fresh low/P1 classification');
  await navigate('/frontend/Admin/Complaints%20%26%20Users/index.html');
  await wait("!!document.querySelector('#complaintTable tbody button') && !document.getElementById('severityFilter').disabled");
  check(await evaluate("document.querySelectorAll('#complaintTable th').length===12"),'Severity/priority table columns');
  await click('[data-complaint-sort="priority"]');
  await wait("document.querySelector('#complaintTable tbody tr td:nth-last-child(2)')?.textContent.includes('P1')");check(true,'Priority ordering through real list');
  await set('#severityFilter','low');await wait("[...document.querySelectorAll('#complaintTable tbody tr')].every(r=>r.cells.length===12 && r.cells[9].textContent==='Low')");check(true,'Severity filter');
  await set('#priorityFilter','P1');await wait("[...document.querySelectorAll('#complaintTable tbody tr')].every(r=>r.cells.length===12 && r.cells[10].textContent==='P1: Urgent')");check(true,'Combined priority filter');
  await click('#complaintTable tbody button');await wait("!!document.querySelector('.complaint-classification')");
  const id=await evaluate("Number(document.querySelector('#complaintDetailsContent dd').textContent)");
  await set('#classification-severity','critical');await set('#classification-priority','P2');
  await click('.complaint-classification button');await wait("!document.querySelector('#complaintDetailsModal.is-open') && document.getElementById('complaintMessage').textContent.includes('successfully')");
  check((await api('/complaints/'+id)).body.data.severity==='critical','Classification persisted from UI');
  await set('#severityFilter','critical');await set('#priorityFilter','P2');
  await wait("!!document.querySelector('#complaintTable tbody button')");
  await click('#complaintTable tbody button');await wait("!!document.querySelector('.complaint-classification')");
  const row=(await api('/complaints/'+id)).body.data;
  check((await api('/complaints/'+id+'/classification',{severity:'medium',priority:'P3',expected_version:row.complaint_version})).status===200,'Independent edit advances version');
  await set('#classification-severity','high');await click('.complaint-classification button');
  await wait("document.getElementById('complaintDetailsContent').textContent.includes('Reload details and review')");check(true,'Stale edit feedback');
  check((await api('/complaints/'+id)).body.data.severity==='medium','Stale UI did not overwrite');
  await evaluate("[...document.querySelectorAll('#complaintDetailsContent button')].find(b=>b.textContent==='Reload details').click()");
  await wait("document.getElementById('classification-severity')?.value==='medium'");check(true,'Explicit conflict reload');
  for(const width of [1440,768,390,320]){
   await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<500});await pause(150);
   if(width<500)await evaluate("document.querySelector('#complaintDetailsModal .modal').scrollTop=document.querySelector('#complaintDetailsModal .modal').scrollHeight");
   check(await evaluate("document.querySelector('.modal').getBoundingClientRect().width<=innerWidth"),'Modal fits width '+width);
   check(await evaluate("[...document.querySelectorAll('.complaint-classification select, .complaint-classification button')].every(n=>n.getBoundingClientRect().right<=innerWidth)"),'Controls fit width '+width);
   if(width<500)check(await evaluate("document.querySelector('.complaint-classification button').getBoundingClientRect().bottom<=innerHeight"),'Mobile controls reachable by scrolling '+width);
   if(width===1440||width===390)await screenshot('classification-'+width);
  }
  await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await wait("!document.querySelector('#complaintDetailsModal.is-open')");check(await evaluate("document.getElementById('complaintDetailsContent').textContent===''") ,'Closing clears private details');
  check(await evaluate("document.activeElement?.closest('#complaintTable')!==null"),'Conflict reload retains original focus target on close');
  await set('#severityFilter','');await set('#priorityFilter','');
  await set('#complaintSearch','no-synthetic-record-has-this-text','input');await wait("document.querySelector('#complaintTable tbody').textContent.includes('No complaints match')");check(true,'Empty state');
  await command('Network.emulateNetworkConditions',{offline:true,latency:0,downloadThroughput:0,uploadThroughput:0});
  await set('#complaintSearch','Week5','input');await wait("document.querySelector('#complaintTable tbody').textContent.includes('Could not reach')");check(true,'Offline error state');
  await command('Network.emulateNetworkConditions',{offline:false,latency:500,downloadThroughput:-1,uploadThroughput:-1});
  await set('#complaintSearch','','input');await wait("document.querySelector('#complaintTable tbody').textContent.includes('Loading')");check(true,'Loading state');
  await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
  await wait("!!document.querySelector('#complaintTable tbody button')");
  await click('#complaintTable tbody button');await wait("!!document.querySelector('.complaint-classification')");
  await evaluate('EquipifyApi.invalidateSession(false)');
  check(await evaluate("!document.querySelector('#complaintDetailsModal.is-open') && document.getElementById('complaintDetailsContent').textContent==='' && !document.querySelector('#complaintTable tbody button')"),'Session invalidation clears list/details');
  await navigate('/frontend/shared/api.js');await login('area_manager');
  await navigate('/frontend/Area%20Manager/Complaints/index.html');await wait("document.getElementById('complaintMessage')?.textContent.includes('Database upgrade required')");
  check(await evaluate("document.querySelector('#complaintTable tbody').children.length===0"),'Area Manager unavailable state has no complaint data');
  check((await api('/complaints')).status===403,'Area Manager server denial');
  check(errors.length===0,'No uncaught browser exceptions: '+errors.join(','));
  console.log(`PASS: ${checks} Week 5 live browser checks; screenshots ${output}`);
 }finally{socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
