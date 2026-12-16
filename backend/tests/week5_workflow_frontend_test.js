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
  const created=await api('/complaints',{against_user_id:f.ids.renting_party,category:'Other',subject:'Prompt3 browser '+Date.now(),description:'Synthetic browser workflow'});check(created.status===201,'Owner creates');
  let id=created.body.data.complaint_id;
  await login('admin');await navigate('/frontend/Admin/Complaints%20%26%20Users/index.html');
  async function open(){
   await wait(`[...document.querySelectorAll('#complaintTable tbody tr')].some(r=>Number(r.cells[0]?.textContent)===${id})`);
   await evaluate(`[...document.querySelectorAll('#complaintTable tbody tr')].find(r=>Number(r.cells[0]?.textContent)===${id}).querySelector('button').click()`);
   await wait("!!document.querySelector('#complaintDetailsContent dl')");
  }
  async function action(name){await evaluate(`[...document.querySelectorAll('#complaintDetailsContent .modal-actions button')].find(b=>b.textContent===${JSON.stringify(name)}).click()`);}
  async function finish(reason){await set('#workflow-reason',reason,'input');await click('.complaint-decision input');await click('.complaint-decision button[type=submit]');await wait("!document.querySelector('#complaintDetailsModal.is-open')");}
  await open();check(await evaluate("[...document.querySelectorAll('#complaintDetailsContent .modal-actions button')].map(b=>b.textContent).join(',')==='Mark Under Review'"),'Open only allows review');
  await action('Mark Under Review');await wait("!document.querySelector('#complaintDetailsModal.is-open')");await open();
  await action('Escalate');check(await evaluate("document.activeElement.id==='workflow-reason'"),'Decision focuses reason');
  await click('.complaint-decision button[type=submit]');check(await evaluate("!!document.querySelector('#complaintDetailsModal.is-open')"),'Required reason and confirmation prevent submit');
  for(const width of [1440,390,320]){
   await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<500});
   check(await evaluate("document.querySelector('#workflow-reason').getBoundingClientRect().right<=innerWidth"),'Decision fits '+width);
  }
  await evaluate("document.querySelector('.complaint-decision').scrollIntoView({block:'end'})");
  check(await evaluate("document.querySelector('.complaint-decision button[type=submit]').getBoundingClientRect().bottom<=innerHeight"),'Mobile confirmation reachable by scrolling');
  await screenshot('workflow-decision-320');
  await finish('PRIVATE escalation <script>window.injected=true</script>');
  await set('#statusFilter','escalated');await open();await wait("document.querySelector('.complaint-timeline')?.textContent.includes('PRIVATE escalation')");
  check(await evaluate("!window.injected && document.querySelectorAll('#complaintDetailsContent script').length===0"),'Timeline reason rendered as text');
  check((await api('/complaints/'+id)).body.data.status==='escalated','Escalation persisted');
  await action('Resolve');await finish('Public resolution <b>visible as text</b>');
  await set('#statusFilter','resolved');await open();await wait("document.querySelector('.complaint-timeline')?.children.length===3");
  check(await evaluate("document.querySelector('#complaintDetailsContent .modal-actions').children.length===0"),'Terminal state hides decisions');
  await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await navigate('/frontend/shared/api.js');await login('customer');await navigate('/frontend/Customer/Complaints/index.html');
  await open();check(await evaluate("document.querySelector('#complaintDetailsContent').textContent.includes('Public resolution <b>visible as text</b>') && !document.querySelector('#complaintDetailsContent').textContent.includes('PRIVATE') && !document.querySelector('.complaint-timeline')"),'Owner sees public outcome without private history');
  check((await api('/complaints/'+id+'/history')).status===403,'Owner history denied');
  const dismissed=await api('/complaints',{against_user_id:f.ids.renting_party,category:'Other',subject:'Prompt3 browser dismissal '+Date.now(),description:'Synthetic dismissal'});id=dismissed.body.data.complaint_id;
  await login('admin');await navigate('/frontend/Admin/Complaints%20%26%20Users/index.html');await open();await action('Mark Under Review');await wait("!document.querySelector('#complaintDetailsModal.is-open')");await open();
  await action('Dismiss');await click('.complaint-decision button[type=button]');await wait("!document.querySelector('.complaint-decision') && !!document.querySelector('.modal-actions button')");check((await api('/complaints/'+id)).body.data.status==='under_review','Cancel dismissal leaves complaint unchanged');
  await action('Dismiss');await finish('PRIVATE dismissal reason');await open();check((await api('/complaints/'+id)).body.data.status==='dismissed','Confirmed dismissal persists');
  await wait("document.querySelector('.complaint-timeline')?.textContent.includes('PRIVATE dismissal reason')");check(await evaluate("document.querySelector('.modal-actions').children.length===0"),'Dismissed state hides decisions');
  await evaluate('EquipifyApi.invalidateSession(false)');check(await evaluate("document.getElementById('complaintDetailsContent').textContent===''") ,'Session clears outcomes');
  check(errors.length===0,'No uncaught browser exceptions');
  console.log(`PASS: ${checks} Prompt 3 live browser checks; screenshots ${output}`);
 }finally{socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
