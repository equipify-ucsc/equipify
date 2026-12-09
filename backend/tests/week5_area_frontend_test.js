/* Disposable Chrome on port 19225; real API and isolated Week 5 server only. */
'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {setTimeout:pause}=require('node:timers/promises');
const f=JSON.parse(fs.readFileSync('tmp/week5-active.json','utf8').replace(/^\uFEFF/,''));
const base='http://127.0.0.1:18087',output=path.resolve('tmp/week5-browser-'+Date.now());fs.mkdirSync(output,{recursive:true});
const complaintRequests=[];
let checks=0,sequence=0;const jobs=new Map(),errors=[];
function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{
 check(/^equipify_week4_test_[a-z0-9_]+$/.test(f.database),'Synthetic fixture');
 check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===f.database,'Server DB marker');
 const targets=await(await fetch('http://127.0.0.1:19225/json')).json();
 const socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
 await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
 socket.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.method==='Network.requestWillBeSent' && /\/backend\/api\/complaints(?:[/?]|$)/.test(m.params.request.url))complaintRequests.push(m.params.request.url);if(m.id){const job=jobs.get(m.id);if(!job)return;jobs.delete(m.id);clearTimeout(job.timer);m.error?job.reject(Error(JSON.stringify(m.error))):job.resolve(m.result);}else if(m.method==='Runtime.exceptionThrown')errors.push(m.params.exceptionDetails.text);});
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
  for(const key of ['area_manager','manager_foreign',f.area_dependency_manager]){
   await navigate('/frontend/shared/api.js');
   check((await api('/auth/login',{email:key+'@week4.test',password:'Week4-Test-Only!42',portal:'area_manager'})).status===200,'Synthetic '+key+' login');
   complaintRequests.length=0;
   await navigate('/frontend/Area%20Manager/Complaints/index.html');
   await wait("document.getElementById('complaintCount')?.textContent==='Access unavailable'");
   check(await evaluate("document.getElementById('complaintMessage').textContent.includes('ownership') && !document.getElementById('complaintMessage').hidden"),'Accessible dependency explanation');
   check(await evaluate("document.querySelector('#complaintTable tbody').children.length===0 && !document.querySelector('#complaintDetailsModal.is-open')"),'No records or private details');
   check(await evaluate("[...document.querySelectorAll('#complaintSearch,#statusFilter,#categoryFilter,[data-complaint-sort]')].every(n=>n.disabled)"),'Unavailable search/filter/sort controls disabled');
   check(complaintRequests.length===0,'Page does not fetch complaint data');
   for(const width of [1440,768,390,320]){
    await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<500});
    check(await evaluate("document.getElementById('complaintMessage').getBoundingClientRect().right<=innerWidth"),'Explanation fits '+width);
   }
   await evaluate("document.querySelector('[data-complaint-sort]').focus()");
   check(await evaluate("!document.activeElement.hasAttribute('data-complaint-sort')"),'Disabled sort cannot receive keyboard focus');
   if(key==='area_manager')await screenshot('area-complaints-unavailable-320');
   check((await api('/complaints?area_id=1&category=Delivery+Issue')).status===403,'Forged area filter denied');
   check((await api('/complaints/'+f.complaint+'/history')).status===403,'Direct manager history denied');
  }
  check(errors.length===0,'No uncaught browser exceptions');
  console.log(`PASS: ${checks} Prompt 5 fail-closed Chrome checks; screenshots ${output}`);
 }finally{socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
