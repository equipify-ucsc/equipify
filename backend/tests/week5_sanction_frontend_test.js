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
  await navigate('/frontend/shared/api.js');
  // Fresh synthetic records make the mutation suite repeatable without reactivation.
  const runId=Date.now().toString(),subject='Prompt4 browser fixture '+runId;
  const target=await api('/auth/register',{full_name:'Synthetic sanction target',email:'sanction.'+runId+'@week4.test',phone:'076'+runId.slice(-7),district:'Colombo',address:'Synthetic address',password:'Synthetic-Test-Only!42',confirm_password:'Synthetic-Test-Only!42',terms:true});
  check(target.status===201,'Fresh synthetic sanction target');
  await login('renting_party');
  const created=await api('/complaints',{against_user_id:target.body.data.user_id,category:'Other',subject,description:'Synthetic repeatable sanction workflow'});
  check(created.status===201,'Fresh complaint');const id=created.body.data.complaint_id;
  await login('admin');check((await api('/complaints/'+id+'/status',{status:'under_review',expected_version:0})).status===200,'Complaint under review');
  await navigate('/frontend/Admin/Complaints%20%26%20Users/index.html');
  await set('#complaintSearch',subject,'input');
  async function open(){await wait(`[...document.querySelectorAll('#complaintTable tbody tr')].some(r=>Number(r.cells[0]?.textContent)===${id})`);await evaluate(`[...document.querySelectorAll('#complaintTable tbody tr')].find(r=>Number(r.cells[0]?.textContent)===${id}).querySelector('button').click()`);await wait("!!document.querySelector('.complaint-sanctions')");}
  async function action(name){await evaluate(`[...document.querySelectorAll('.complaint-sanction-actions button')].find(b=>b.textContent===${JSON.stringify(name)}).click()`);}
  async function finish(reason){await set('#sanction-reason',reason,'input');await click('.complaint-sanction-form input');await click('.complaint-sanction-form button[type=submit]');await wait("!document.querySelector('#complaintDetailsModal.is-open')");}
  await open();check(await evaluate("document.querySelector('.complaint-sanctions').textContent.includes('Account status: active')"),'Current target status');
  await action('Suspend User');check(await evaluate("document.activeElement.id==='sanction-reason'"),'Reason receives focus');
  await click('.complaint-sanction-form button[type=submit]');check(await evaluate("!!document.querySelector('#complaintDetailsModal.is-open')"),'Missing reason and confirmation blocked');
  for(const width of [1440,768,390,320]){await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<500});await evaluate("document.querySelector('.complaint-sanction-form').scrollIntoView({block:'end'})");check(await evaluate("document.querySelector('#sanction-reason').getBoundingClientRect().right<=innerWidth && document.querySelector('.complaint-sanction-form button[type=submit]').getBoundingClientRect().bottom<=innerHeight"),'Sanction controls fit/reachable '+width);}
  await evaluate("document.querySelector('#complaintDetailsModal button').focus()");
  await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9,modifiers:8});
  check(await evaluate("document.activeElement!==document.querySelector('#complaintDetailsModal button') && !!document.activeElement.closest('#complaintDetailsModal')"),'Shift-Tab stays in decision dialog');
  await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
  check(await evaluate("document.activeElement===document.querySelector('#complaintDetailsModal button')"),'Tab loops to first dialog control');
  await evaluate("document.querySelector('.complaint-sanction-form').scrollIntoView({block:'end'})");
  await screenshot('sanction-confirmation-320');
  await click('.complaint-sanction-form button[type=button]');await wait("!document.querySelector('.complaint-sanction-form') && !!document.querySelector('.complaint-sanction-actions button')");check((await api('/complaints/'+id)).body.data.target_account_status==='active','Cancel leaves target active');
  await action('Suspend User');const before=(await api('/complaints/'+id)).body.data;
  check((await api('/complaints/'+id+'/classification',{severity:'high',priority:'P1',expected_version:before.complaint_version})).status===200,'Other edit advances shared version');
  await finishAttempt();
  async function finishAttempt(){await set('#sanction-reason','Stale reason','input');await click('.complaint-sanction-form input');await click('.complaint-sanction-form button[type=submit]');await wait("document.getElementById('complaintDetailsContent').textContent.includes('Reload details and review')");}
  check((await api('/complaints/'+id)).body.data.target_account_status==='active','Stale sanction does not change account');
  await evaluate("[...document.querySelectorAll('#complaintDetailsContent button')].find(b=>b.textContent==='Reload details').click()");await wait("!document.querySelector('.complaint-sanction-form') && !!document.querySelector('.complaint-sanction-actions button')");
  await action('Suspend User');await finish('PRIVATE browser suspension <script>window.injected=true</script>');await open();
  await wait("document.querySelector('.complaint-sanction-history')?.textContent.includes('PRIVATE browser suspension')");check(await evaluate("!window.injected && document.querySelectorAll('.complaint-sanctions script').length===0"),'Reason rendered as text');
  check(await evaluate("[...document.querySelectorAll('.complaint-sanction-actions button')].map(b=>b.textContent).join(',')==='Ban User'"),'Suspended target offers only ban');
  await action('Ban User');await finish('PRIVATE browser ban');await open();await wait("document.querySelector('.complaint-sanction-history')?.children.length===2");
  check(await evaluate("document.querySelector('.complaint-sanction-actions').children.length===0"),'Banned target offers no sanctions');
  const row=(await api('/complaints/'+id)).body.data;check(row.status==='under_review','Sanction does not resolve complaint');
  const history=(await api('/complaints/'+id+'/history')).body.data;check(history.filter(a=>a.sanction_id).length===2,'Sanctions linked in complaint timeline');
  await evaluate('EquipifyApi.invalidateSession(false)');check(await evaluate("document.getElementById('complaintDetailsContent').textContent===''") ,'Session clears sanction details');
  await navigate('/frontend/shared/api.js');await login('renting_party');check((await api('/complaints/'+id+'/sanctions')).status===403,'Owner sanction history denied');
  const publicRow=(await api('/complaints/'+id)).body.data;check(!JSON.stringify(publicRow).includes('PRIVATE')&&!('target_account_status' in publicRow),'Owner no private sanctions');
  check(errors.length===0,'No uncaught browser exceptions');console.log(`PASS: ${checks} Prompt 4 live Chrome checks; screenshots ${output}`);
 }finally{socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
