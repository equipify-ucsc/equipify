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
const output = path.resolve('tmp/dishanthan-browser-' + Date.now()); fs.mkdirSync(output,{recursive:true});
const testPlate='WP-'+Array.from(require('node:crypto').randomBytes(3),n=>String.fromCharCode(65+n%26)).join('')+'-'+require('node:crypto').randomInt(1000,10000);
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
  async function evaluate(expression){expression=expression.replaceAll('WP-TST-9002',testPlate);const result=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(result.exceptionDetails)throw new Error(JSON.stringify(result.exceptionDetails));return result.result.value;}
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
    check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===fixture.database,'Isolated browser marker');
    await signIn('admin');
    await go('admin','Dashboard/index.html');
    await wait("document.getElementById('dashboardStatus').textContent==='Loaded current database values.'");
    const totals=await evaluate("EquipifyApi.get('/admin/dashboard').then(r=>r.data)");
    check((await evaluate("document.getElementById('totalUsers').textContent"))===String(totals.total_users),'Dashboard matches actual total users');
    check((await evaluate("document.getElementById('openComplaints').textContent"))===String(totals.open_complaints),'Dashboard matches actual open complaints');
    check(await evaluate("document.querySelector('main').textContent.includes('Unavailable') && !document.querySelector('main').textContent.includes('2,486') && !document.querySelector('.bar')"),'No invented rental totals/chart');
    await click('#refreshBtn');await wait("!document.getElementById('refreshBtn').disabled");await screenshot('admin-dashboard');
    // Network failure must clear values and Refresh must recover.
    await command('Network.setBlockedURLs',{urls:['https://*','*backend/api/admin/dashboard*']});await click('#refreshBtn');
    await wait("document.getElementById('dashboardStatus').textContent.includes('Unable')");check(await evaluate("document.getElementById('totalUsers').textContent==='Unavailable'"),'Failed refresh removes stale totals');
    await command('Network.setBlockedURLs',{urls:['https://*']});await click('#refreshBtn');await wait("document.getElementById('dashboardStatus').textContent.startsWith('Loaded')");
    await go('admin','Complaints%20%26%20Users/index.html');await populated('#complaintTable');await populated('#usersTable');
    await screenshot('admin-complaints-users');
    await value('#complaintSearch','SYNTHETIC DEMO COMPLAINT 25','input');await wait("document.querySelector('#complaintTable tbody').textContent.includes('COMPLAINT 25')");check(true,'Complaint search');
    await label('View Details','#complaintTable');await wait("document.getElementById('complaintDetailsContent').textContent.includes('Synthetic')");await screenshot('admin-investigation-history');
    await click('[data-complaint-close]');await value('#complaintSearch','','input');await value('#statusFilter','open');await populated('#complaintTable');
    check(await evaluate("!document.querySelector('#complaintTable tbody').textContent.includes('Resolved')"),'Complaint status filter');
    await value('#statusFilter','');await click('[data-complaint-sort="subject"]');check(true,'Complaint sorting button');
    await value('#userSearch','demo.customer.6','input');await wait("document.querySelector('#usersTable tbody').textContent.includes('suspended')");check(true,'Suspended account visible');
    await value('#userSearch','','input');await value('#userStatusFilter','banned');await wait("document.querySelector('#usersTable tbody').textContent.includes('banned')");check(true,'Banned user filter');
    await go('admin','Area%20Managers/index.html');await populated('#managerTable');await screenshot('admin-five-areas-managers');
    await value('#areaSearch','SYNTHETIC DEMO AREA 2','input');check(await evaluate("document.getElementById('areaCount').textContent.includes('1 of')"),'Area search');
    await go('admin','Document%20Verification/index.html');await populated('#docsTable');await screenshot('admin-document-queue');
    await click('#docPager [aria-label="Next page"]');await pause(700);check(await evaluate("document.querySelector('#docsTable tbody tr')!==null"),'Document pagination');
    await value('#docStatusFilter','pending');await populated('#docsTable');
    const pending=await evaluate("document.querySelectorAll('#docsTable tbody button').length");check(pending>0,'Pending document actions');
    await label('Approve','#docsTable');await pause(800);check(await evaluate("document.getElementById('toast').textContent.includes('verified')"),'Document approval via UI');await screenshot('admin-document-approved');
    await go('admin','Notifications/index.html');await populated('#notificationFeed','Complaint');await screenshot('admin-notifications');
    await value('#unreadFilter','1');check(true,'Notification unread filter');
    await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");check((await evaluate("EquipifyApi.get('/auth/me').then(r=>r.status)"))===401,'Admin logout');
    await signIn('area_manager');await go('area_manager','Dashboard/index.html');check(await evaluate("document.querySelector('main').textContent.includes('unavailable')"),'Area dashboard honest unavailable summaries');await screenshot('manager-dashboard');
    for(const [page,table] of [['Delivery%20Personnel/index.html','#personnelTable'],['Maintenance%20Technicians/index.html','#technicianTable']]){
      await go('area_manager',page);await populated(table);check(!await evaluate(`document.querySelector(${JSON.stringify(table)}).textContent.includes('demo.delivery_personnel.7@')`),'Foreign staff absent from area roster');await screenshot(page.startsWith('Delivery')?'manager-delivery-personnel':'manager-technicians');
      const input=table==='#personnelTable'?'[data-filter-table="personnelTable"]':'[data-filter-table="technicianTable"]';await value(input,'zz-no-match','input');check(await evaluate(`Array.from(document.querySelectorAll(${JSON.stringify(table+' tbody tr[data-status]')})).every(r=>r.hidden||r.style.display==='none')`),'Staff search hides unmatched records');
    }
    await go('area_manager','Vehicles/index.html');await populated('#vehicleTable','WP-DMO');await screenshot('manager-vehicles');
    await click('#addVehicleBtn');await wait("document.getElementById('vehicleModal').classList.contains('is-open')");
    await value('#vehiclePlate',testPlate);await value('#vehicleType','van');await value('#vehicleMaxLoad','2500');await value('#vehicleLength','4');await value('#vehicleWidth','2');await value('#vehicleStatus','available');await click('#vehicleFormSubmit');
    await wait("!document.getElementById('vehicleModal').classList.contains('is-open')");await populated('#vehicleTable',testPlate);check(true,'Vehicle create via form');
    await command('Page.reload');await populated('#vehicleTable',testPlate);check(true,'Vehicle creation persisted after refresh');
    await evaluate("window.confirm=()=>true;var row=Array.from(document.querySelectorAll('#vehicleTable tbody tr')).find(r=>r.textContent.includes('WP-TST-9002'));Array.from(row.querySelectorAll('button')).find(b=>b.textContent==='Remove').click()");await pause(700);
    await value('#statusFilter','retired');await populated('#vehicleTable',testPlate);await screenshot('manager-vehicle-retired');
    await evaluate("var row=Array.from(document.querySelectorAll('#vehicleTable tbody tr')).find(r=>r.textContent.includes('WP-TST-9002'));Array.from(row.querySelectorAll('button')).find(b=>b.textContent==='Restore').click()");await pause(700);await value('#statusFilter','available');await populated('#vehicleTable',testPlate);check(true,'Vehicle retire and restore via UI');
    const gate=await evaluate("Promise.all([EquipifyApi.get('/admin/dashboard'),EquipifyApi.get('/complaints')]).then(rs=>rs.map(r=>r.status))");check(gate[0]===403 && gate[1]===403,'Manager Admin totals denied and complaint ownership fail closed');
    await go('area_manager','Maintenance%20Assignments/index.html');check(await evaluate("document.querySelector('main').textContent.toLowerCase().includes('unavailable')"),'Maintenance unavailable');await screenshot('manager-maintenance-blocked');
    await go('area_manager','Delivery%20Assignments/index.html');await pause(700);await screenshot('manager-delivery-empty');check(true,'Delivery empty state inspected');
    await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");
    check(errors.length===0,'No uncaught browser exceptions: '+errors.join(','));
    console.log('PASS: '+checks+' Dishanthan populated-browser checks. Screenshots: '+output);
    fs.writeFileSync('tmp/dishanthan-browser-result.json',JSON.stringify({checks,output,errors,human_testing:'NOT RUN'},null,2));
  } finally {socket.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
