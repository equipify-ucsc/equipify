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
  await command('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await navigate('/frontend/shared/api.js');await login('customer');
  const created=await api('/complaints',{against_user_id:f.ids.renting_party,category:'Other',subject:'SECRET browser subject',description:'SECRET confidential evidence'});check(created.status===201,'Synthetic complaint submitted');const id=created.body.data.complaint_id;
  await login('admin');await navigate('/frontend/Admin/Complaints%20%26%20Users/index.html');await wait("document.querySelector('[data-notification-count]')?.textContent && !!document.querySelector('.eqn-bell')");
  await click('.eqn-bell');await wait(`document.querySelector('.eqn-feed')?.textContent.includes('Complaint #${id} ')`);
  check(await evaluate("!document.querySelector('.eqn-feed').textContent.includes('SECRET')"),'Safe Admin preview');
  const adminCount=Number(await evaluate("document.querySelector('.eqn-unread-count').textContent.split(' ')[0]"));check(adminCount>0,'Bell shows persisted unread count');
  const adminLink=await evaluate(`[...document.querySelectorAll('.eqn-card')].find(n=>n.textContent.includes('Complaint #${id} ')).querySelector('a').href`);check(adminLink.includes('/frontend/Admin/Complaints%20%26%20Users/index.html'),'Valid Admin navigation');
  await evaluate(`[...document.querySelectorAll('.eqn-card')].find(n=>n.textContent.includes('Complaint #${id} ')).querySelector('a').click()`);await pause(200);await wait("!!document.getElementById('complaintTable') && document.readyState==='complete'");check((await api('/complaints/'+id)).status===200,'Navigation preserves authorized Admin session');
  let row=(await api('/complaints/'+id)).body.data;
  for(const status of ['under_review','escalated']){const result=await api('/complaints/'+id+'/status',{status,reason:'SECRET internal note',expected_version:row.complaint_version});check(result.status===200,'Browser workflow '+status);row=result.body.data;}
  await navigate('/frontend/Admin/Complaints%20%26%20Users/index.html');await wait("!!document.querySelector('.eqn-bell')");await click('.eqn-bell');await wait("document.querySelector('.eqn-feed')?.textContent.includes('Complaint escalated')");check(await evaluate("!document.querySelector('.eqn-feed').textContent.includes('SECRET')"),'Safe escalation alert');
  await navigate('/frontend/shared/api.js');await login('customer');await navigate('/frontend/Customer/Complaints/index.html');await wait("!!document.querySelector('.eqn-bell') && !!document.querySelector('[data-notification-count]')");await click('.eqn-bell');await wait(`document.querySelector('.eqn-feed')?.textContent.includes('Complaint #${id} is now Escalated')`);
  check(await evaluate("!document.querySelector('.eqn-feed').textContent.includes('SECRET')"),'Owner preview excludes internal reasons');
  const beforeCount=Number(await evaluate("document.querySelector('.eqn-unread-count').textContent.split(' ')[0]"));
  await evaluate(`[...document.querySelectorAll('.eqn-card')].find(n=>n.textContent.includes('Complaint #${id} is now Escalated')).querySelector('.eqn-button--read').click()`);await wait(`document.querySelector('.eqn-unread-count').textContent==='${beforeCount-1} unread'`);check(true,'Mark-read updates real unread count');
  for(const width of [1440,768,390,320]){await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<500});check(await evaluate("document.querySelector('.equipify-notifications').getBoundingClientRect().width<=innerWidth"),'Bell panel fits '+width);}
  await screenshot('complaint-notifications-320');
  const ownerLink=await evaluate(`[...document.querySelectorAll('.eqn-card')].find(n=>n.textContent.includes('Complaint #${id} ')).querySelector('a').href`);check(ownerLink.includes('/frontend/Customer/Complaints/index.html'),'Owner local navigation');
  await click('.eqn-button--all');await wait("document.querySelector('.eqn-unread-count').textContent==='0 unread'");check(true,'Mark all clears unread badge');
  await evaluate('EquipifyApi.invalidateSession(false)');check(await evaluate("!document.querySelector('.equipify-notifications').open && document.querySelector('.eqn-feed').textContent===''") ,'Session clears old notification content');
  await navigate('/frontend/shared/api.js');await login('area_manager');const manager=(await api('/notifications?type=complaint')).body.data;check(manager.total===0,'No area manager complaint alerts');check((await api('/complaints/'+id)).status===403,'Notification cannot bypass manager complaint policy');
  check(errors.length===0,'No uncaught browser errors');console.log(`PASS: ${checks} Prompt 6 live notification-bell checks; screenshots ${output}`);
 }finally{socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
