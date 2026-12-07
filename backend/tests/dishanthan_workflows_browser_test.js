/* Live Chrome/CDP regression: real local API and isolated synthetic DB only.
 * Start a disposable Chrome profile with --remote-debugging-port=19229 first.
 */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {setTimeout: pause} = require('node:timers/promises');
const fixture = JSON.parse(fs.readFileSync('tmp/master-review-environment.json','utf8').replace(/^\uFEFF/,''));
assert.match(fixture.database,/^equipify_review_test_[a-z0-9_]+$/);
const base = 'http://127.0.0.1:18099';
const output = path.resolve('tmp/dishanthan-workflows-' + Date.now()); fs.mkdirSync(output,{recursive:true});
const runId=Date.now().toString();
const complaintSubject='SYNTHETIC DEMO COMPLAINT '+runId;
const sanctionEmail='workflow.'+runId+'@equipify.test';
let checks=0, sequence=0;
const jobs=new Map(), errors=[], requests=[];
function check(value,label){assert.ok(value,label);checks++;}
(async()=>{
  const targets=await(await fetch('http://127.0.0.1:19229/json')).json();
  const socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
  await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
  socket.addEventListener('message',event=>{
    const message=JSON.parse(event.data);
    if(message.id){const job=jobs.get(message.id);if(!job)return;jobs.delete(message.id);clearTimeout(job.timer);message.error?job.reject(new Error(JSON.stringify(message.error))):job.resolve(message.result);}
    else if(message.method==='Runtime.exceptionThrown')errors.push(message.params.exceptionDetails.text);
    else if(message.method==='Network.requestWillBeSent'&&message.params.request.url.includes('/backend/api/area-manager/deliveries'))requests.push(message.params.request);
  });
  function command(method,params={}){return new Promise((resolve,reject)=>{const id=++sequence;const timer=setTimeout(()=>{jobs.delete(id);reject(new Error('CDP timeout '+method));},15000);jobs.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});}
  async function evaluate(expression){expression=expression.replaceAll('SYNTHETIC DEMO COMPLAINT 7',complaintSubject).replaceAll('demo.customer.4@equipify.test',sanctionEmail).replaceAll('demo.customer.4@',sanctionEmail).replaceAll('COMPLAINT 7','COMPLAINT '+runId);const result=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(result.exceptionDetails)throw new Error(JSON.stringify(result.exceptionDetails));return result.result.value;}
  async function wait(expression){for(let i=0;i<200;i++){if(await evaluate(expression))return;await pause(100);}throw new Error('Timed out: '+expression);}
  async function click(selector){await evaluate('document.querySelector('+JSON.stringify(selector)+').click()');}
  async function screenshot(name){fs.writeFileSync(path.join(output,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}

  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');await command('Network.clearBrowserCookies');
  // Keep local regressions independent of cosmetic CDN availability.
  await command('Network.setBlockedURLs',{urls:['*://fonts.googleapis.com/*','*://fonts.gstatic.com/*','*://lh3.googleusercontent.com/*']});
  await command('Network.setBlockedURLs',{urls:['https://*']});
  const folders={admin:'Admin',area_manager:'Area Manager',customer:'Customer',renting_party:'Renting Party',freelance_worker:'Freelance Worker',delivery_personnel:'Delivery Personnel',maintenance_tech:'Technician'};
  async function go(role, page) {
    await command('Page.navigate',{url:base+'/frontend/'+encodeURIComponent(folders[role])+'/'+page});
    await wait("document.readyState==='complete' && document.documentElement.style.visibility!=='hidden' && !!window.EquipifyApi");
  }
  async function signIn(role) {
    const account=fixture.accounts.find(a=>a.role===role);
    await go(role,['customer','renting_party','freelance_worker'].includes(role)?'Login%20%26%20Register%20Page/login.html':'Login/index.html');
    await evaluate(`document.querySelector('#loginForm').elements.email.value=${JSON.stringify(account.email)};document.querySelector('#loginForm').elements.password.value=${JSON.stringify(account.password)};document.querySelector('#loginForm').requestSubmit()`);
    await wait("!location.href.includes('/Login') && document.readyState==='complete' && !!window.EquipifyApi");
    check((await evaluate("EquipifyApi.get('/auth/me').then(r=>r.data.role)"))===role,role+' form login');
  }
  async function value(selector, value, event='change') {
    await evaluate(`document.querySelector(${JSON.stringify(selector)}).value=${JSON.stringify(value)};document.querySelector(${JSON.stringify(selector)}).dispatchEvent(new Event(${JSON.stringify(event)},{bubbles:true}))`);
    await pause(500);
  }
  async function label(text, root='main') {
    await evaluate(`Array.from(document.querySelectorAll(${JSON.stringify(root+' button')})).find(b=>b.textContent.trim()===${JSON.stringify(text)}).click()`);
  }
  async function populated(table, text='SYNTHETIC') { await wait(`document.querySelector(${JSON.stringify(table)}).textContent.includes(${JSON.stringify(text)})`);check(true,table+' populated'); }
  try {
    await command('Emulation.setDeviceMetricsOverride',{width:1440,height:1050,deviceScaleFactor:1,mobile:false});
    // Each run owns its mutable records; never reopen or reactivate old fixtures.
    await signIn('customer');
    check((await evaluate(`EquipifyApi.post('/complaints',${JSON.stringify({against_user_id:fixture.ids.renting_party,category:'Other',subject:complaintSubject,description:'Synthetic repeatable browser regression'})}).then(r=>r.status)`))===201,'Fresh complaint fixture');
    check((await evaluate(`EquipifyApi.post('/auth/register',${JSON.stringify({full_name:'Synthetic workflow account',email:sanctionEmail,phone:'077'+runId.slice(-7),district:'Colombo',password:'Synthetic-Workflow-Only!42',confirm_password:'Synthetic-Workflow-Only!42',terms:true,address:'Synthetic address'})}).then(r=>r.status)`))===201,'Fresh sanction target');
    await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");
    await signIn('admin');await go('admin','Dashboard/index.html');await wait("document.getElementById('dashboardStatus').textContent.startsWith('Loaded')");await screenshot('admin-dashboard-desktop');
    check(await evaluate("document.querySelector('.content-inner').getBoundingClientRect().left>200"),'Desktop layout clears sidebar');
    await command('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await screenshot('admin-dashboard-mobile');check(await evaluate("document.documentElement.scrollWidth<=innerWidth"),'Mobile dashboard has no horizontal overflow');
    await command('Emulation.setDeviceMetricsOverride',{width:1440,height:1050,deviceScaleFactor:1,mobile:false});
    await go('admin','Complaints%20%26%20Users/index.html');await populated('#complaintTable');
    await value('#complaintSearch',complaintSubject,'input');await wait("document.querySelector('#complaintTable tbody').textContent.includes('COMPLAINT 7')");
    await click('[data-complaint-sort="subject"]');
    await wait("Array.from(document.querySelectorAll('#complaintTable tbody tr')).some(r=>Array.from(r.cells).some(c=>c.textContent==='SYNTHETIC DEMO COMPLAINT 7'))");
    // Select exact subject because search 2 also matches 20–25.
    await evaluate("Array.from(document.querySelectorAll('#complaintTable tbody tr')).find(r=>Array.from(r.cells).some(c=>c.textContent==='SYNTHETIC DEMO COMPLAINT 7')).querySelector('button').click()");
    await wait("!!document.getElementById('classification-severity')");
    await value('#classification-severity','critical');await value('#classification-priority','P1');await label('Save classification','#complaintDetailsContent');await wait("!document.getElementById('complaintDetailsModal').classList.contains('is-open')");check(true,'Complaint classification saved via UI');
    async function openExact(){await pause(600);await evaluate("Array.from(document.querySelectorAll('#complaintTable tbody tr')).find(r=>Array.from(r.cells).some(c=>c.textContent==='SYNTHETIC DEMO COMPLAINT 7')).querySelector('button').click()");await wait("!!document.getElementById('classification-severity')");}
    await openExact();check(await evaluate("document.getElementById('classification-severity').value==='critical'"),'Classification persisted');
    await label('Mark Under Review','#complaintDetailsContent');await wait("!document.getElementById('complaintDetailsModal').classList.contains('is-open')");await openExact();
    await label('Escalate','#complaintDetailsContent');await wait("!!document.getElementById('workflow-reason')");await value('#workflow-reason','Synthetic browser investigation: escalate for review','input');await click('.complaint-decision input[type="checkbox"]');await label('Confirm Escalate','#complaintDetailsContent');await wait("!document.getElementById('complaintDetailsModal').classList.contains('is-open')");check(true,'Escalation through reason/confirmation form');
    await openExact();await screenshot('admin-escalation-investigation');await label('Resolve','#complaintDetailsContent');await value('#workflow-reason','Synthetic browser review complete. No real complaint involved.','input');await click('.complaint-decision input[type="checkbox"]');await label('Confirm Resolve','#complaintDetailsContent');await wait("!document.getElementById('complaintDetailsModal').classList.contains('is-open')");await openExact();await screenshot('admin-resolution-history');check(await evaluate("document.getElementById('complaintDetailsContent').textContent.includes('Synthetic browser review complete')"),'Resolution and investigation history persisted');await click('[data-complaint-close]');
    await value('#userSearch',sanctionEmail,'input');await wait("document.querySelector('#usersTable tbody').textContent.includes('demo.customer.4@')");await evaluate("window.prompt=()=> 'Synthetic browser sanction';window.confirm=()=>true");await label('Suspend','#usersTable');await wait("document.querySelector('#usersTable tbody').textContent.includes('suspended')");check(true,'Suspend through Admin button');await label('Ban','#usersTable');await wait("document.querySelector('#usersTable tbody').textContent.includes('banned')");check(true,'Ban through Admin button');await screenshot('admin-sanctioned-demo-user');
    await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");await signIn('area_manager');
    for(const [page,table] of [['Delivery%20Personnel/index.html','#personnelTable'],['Maintenance%20Technicians/index.html','#technicianTable']]){await go('area_manager',page);await populated(table);await label('View',table);await pause(600);await screenshot(table==='#personnelTable'?'manager-driver-profile':'manager-technician-profile');check(await evaluate("!!document.querySelector('dialog[open]')"),'Authorized staff detail modal');}
    await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");
    for(const role of ['customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech']){
      await signIn(role);await go(role,'Complaints/index.html');await populated('#complaintTable');check(await evaluate("document.querySelector('#complaintTable tbody').textContent.includes('SYNTHETIC DEMO')"),role+' owned complaints populated');await screenshot(role+'-complaints');
      await go(role,'Messages/index.html');await populated('#conversationList','SYNTHETIC');await click('.conversation');await wait("document.getElementById('thread').textContent.includes('SYNTHETIC DEMO')");check(true,role+' persisted messages');await screenshot(role+'-messages');await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");
    }
    check(errors.length===0,'No runtime exceptions');console.log('PASS: '+checks+' additional browser workflow/layout/five-role complaint/message checks. Screenshots: '+output);
    fs.writeFileSync('tmp/dishanthan-workflows-result.json',JSON.stringify({checks,output,errors,human_testing:'NOT RUN'},null,2));
  }finally{socket.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
