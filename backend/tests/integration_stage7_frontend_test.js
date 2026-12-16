/* Live Chrome/CDP regression: real local API and isolated synthetic DB only.
 * Start a disposable Chrome profile with --remote-debugging-port=19227 first.
 */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {setTimeout: pause} = require('node:timers/promises');
const fixture = JSON.parse(fs.readFileSync('tmp/integration-stage7-fixture.json','utf8').replace(/^\uFEFF/,''));
assert.match(fixture.database,/^equipify_week4_test_[a-z0-9_]+$/);
const base = 'http://127.0.0.1:18098';
const output = path.resolve('tmp/integration-stage7-browser-' + Date.now()); fs.mkdirSync(output,{recursive:true});
let checks=0, sequence=0, interceptMode='', held=[];
const jobs=new Map(), errors=[], requests=[];
function check(value,label){assert.ok(value,label);checks++;}
(async()=>{
  const targets=await(await fetch('http://127.0.0.1:19227/json')).json();
  const socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
  await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
  socket.addEventListener('message',event=>{
    const message=JSON.parse(event.data);
    if(message.id){const job=jobs.get(message.id);if(!job)return;jobs.delete(message.id);clearTimeout(job.timer);message.error?job.reject(new Error(JSON.stringify(message.error))):job.resolve(message.result);}
    else if(message.method==='Fetch.requestPaused'){if(interceptMode==='hold')held.push(message.params.requestId);else if(interceptMode==='fail'){interceptMode='';command('Fetch.failRequest',{requestId:message.params.requestId,errorReason:'Failed'});}else command('Fetch.continueRequest',{requestId:message.params.requestId});}
    else if(message.method==='Runtime.exceptionThrown')errors.push(message.params.exceptionDetails.text);
    else if(message.method==='Network.requestWillBeSent'&&message.params.request.url.includes('/backend/api/area-manager/deliveries'))requests.push(message.params.request);
  });
  function command(method,params={}){return new Promise((resolve,reject)=>{const id=++sequence;const timer=setTimeout(()=>{jobs.delete(id);reject(new Error('CDP timeout '+method));},15000);jobs.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});}
  async function evaluate(expression){const result=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(result.exceptionDetails)throw new Error(JSON.stringify(result.exceptionDetails));return result.result.value;}
  async function wait(expression){for(let i=0;i<200;i++){if(await evaluate(expression))return;await pause(100);}throw new Error('Timed out: '+expression);}
  async function click(selector){await evaluate('document.querySelector('+JSON.stringify(selector)+').click()');}
  async function screenshot(name){await wait("document.readyState==='complete' && document.documentElement.style.visibility!=='hidden'");fs.writeFileSync(path.join(output,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}

  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');
  await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
  await command('Network.setBlockedURLs',{urls:['https://*']});
  await command('Fetch.enable',{patterns:[{urlPattern:'*backend/api/customer/jobs*',requestStage:'Response'}]});
  async function login(key,portal='customer'){
    const r=await evaluate(`fetch('${base}/backend/api/auth/login',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email:${JSON.stringify(key+'@week4.test')},password:'Week4-Test-Only!42',portal:${JSON.stringify(portal)}})}).then(r=>r.json())`);
    check(r.success===true,key+' synthetic login');
  }
  async function navigate(page){const url=base+'/frontend/Customer/'+encodeURIComponent(page)+'/index.html';await command('Page.navigate',{url});await wait(`location.href===${JSON.stringify(url)} && document.readyState==='complete' && typeof EquipifyApi==='object' && document.documentElement.style.visibility!=='hidden'`);}
  async function ready(){await wait("!!document.querySelector('.entity-card') && !document.querySelector('#job-history-grid').textContent.includes('Loading jobs')");}
  async function search(term){await evaluate(`document.querySelector('#jobHistorySearch').value=${JSON.stringify(term)};document.querySelector('#jobHistorySearch').dispatchEvent(new Event('input'))`);}
  async function release(){interceptMode='';for(const id of held.splice(0))await command('Fetch.continueRequest',{requestId:id});}
  async function paused(){for(let i=0;i<150;i++){if(held.length)return;await pause(100);}throw Error('No held history response');}
  try{
    check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===fixture.database,'Isolated real API marker');
    await command('Page.navigate',{url:base+'/frontend/shared/api.js'});await wait("document.readyState==='complete'");
    await login('customer');interceptMode='hold';await navigate('Job History');await paused();
    check(await evaluate("document.querySelector('#job-history-grid').textContent==='Loading jobs...'"),'Real loading state');
    await release();await ready();
    check(await evaluate("document.querySelectorAll('.entity-card').length===8"),'First page bounded to eight');
    check(await evaluate("!window.HISTORY_XSS && !document.querySelector('#job-history-grid img') && document.querySelector('#job-history-grid').textContent.includes('<img')"),'Job HTML renders literally');
    check(await evaluate("!document.querySelector('#job-history-grid').textContent.includes('customer_two private')"),'Other customer records excluded');
    check(await evaluate("document.querySelector('main').textContent.includes('Payment records are unavailable')"),'Budgets are not presented as payment facts');
    const expected=await evaluate("EquipifyApi.get('/customer/jobs').then(r=>r.data)");
    let seen=[];
    for(let i=0;i<Math.ceil(expected.length/8);i++){
      seen.push(...await evaluate("Array.from(document.querySelectorAll('.entity-card'),n=>Number(n.dataset.jobId))"));
      if(i+1<Math.ceil(expected.length/8))await evaluate("Array.from(document.querySelectorAll('#jobHistoryPager button')).find(n=>n.textContent==='Next').click()");
    }
    check(JSON.stringify(seen)===JSON.stringify(expected.map(j=>j.job_id)),'Every persisted job appears exactly once across pages');
    await evaluate("document.querySelector('#jobHistorySort').value='oldest';document.querySelector('#jobHistorySort').dispatchEvent(new Event('change'))");
    check(await evaluate("Number(document.querySelector('.entity-card').dataset.jobId)")===Math.min(...expected.map(j=>j.job_id)),'Oldest sort resets page');
    await evaluate("document.querySelector('#jobHistorySort').value='budget';document.querySelector('#jobHistorySort').dispatchEvent(new Event('change'))");
    check(await evaluate("Number(document.querySelector('.entity-card').dataset.jobId)")===expected.slice().sort((a,b)=>a.budget_lkr-b.budget_lkr||b.job_id-a.job_id)[0].job_id,'Budget sort');
    await evaluate("document.querySelector('#jobHistorySort').value='start';document.querySelector('#jobHistorySort').dispatchEvent(new Event('change'))");
    check(await evaluate("Number(document.querySelector('.entity-card').dataset.jobId)")===expected.slice().sort((a,b)=>a.start_date.localeCompare(b.start_date)||b.job_id-a.job_id)[0].job_id,'Start date sort');
    for(const status of ['draft','open','hired','completed','cancelled']){
      await click(`[data-filter="${status}"]`);
      check(await evaluate(`Array.from(document.querySelectorAll('.entity-card')).every(n=>n.dataset.status===${JSON.stringify(status)}) && document.querySelectorAll('.entity-card').length===${Math.min(8,expected.filter(j=>j.status===status).length)}`),'Filter '+status);
    }
    await click('[data-filter="all"]');await search('no-synthetic-match-xyz');
    check(await evaluate("!document.querySelector('#job-history-no-results').hidden && !document.querySelector('.entity-card')"),'Empty filtered result');
    await search('Synthetic freelance_worker');check(await evaluate("Array.from(document.querySelectorAll('.entity-card')).every(n=>['hired','completed'].includes(n.dataset.status))"),'Worker search');
    await search('');
    const bidJob=expected.find(j=>j.bid_count>0 && j.status==='completed');await search(bidJob.title);
    await evaluate(`Array.from(document.querySelectorAll('[data-job-id="${bidJob.job_id}"] button')).find(n=>n.textContent==='View Bids').click()`);
    await wait("!!document.querySelector('.bid-row')");
    check(await evaluate("document.querySelector('#bidList').textContent.includes('<script>') && !document.querySelector('#bidList script') && !window.HISTORY_XSS"),'Bid message HTML is text');
    await click('#bidsModal [data-modal-close]');await search('');
    // Existing job creation remains operational; refresh must show the DB result.
    await click('#postJobBtn');
    await evaluate("Object.entries({title:'Stage7 browser persisted job',equipment:'Synthetic crane',budget_lkr:'3210.50',district:'Colombo',site:'Synthetic site',start_date:'2099-03-01',end_date:'2099-03-02',description:'Synthetic browser draft'}).forEach(([k,v])=>document.querySelector('#jobForm').elements[k].value=v);document.querySelector('#jobForm').requestSubmit(document.querySelector('#jobSaveDraftBtn'))");
    await wait("!document.querySelector('#jobModal').classList.contains('is-open') && !document.querySelector('#job-history-grid').textContent.includes('Loading jobs...')");
    await search('Stage7 browser persisted job');
    await wait("document.querySelector('#job-history-grid').textContent.includes('Stage7 browser persisted job')");
    await command('Page.reload');await ready();await search('Stage7 browser persisted job');
    check(await evaluate("!!document.querySelector('.entity-card[data-status=draft]')"),'Created draft persists across refresh');
    for(const width of [1440,768,390,320]){
      await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});
      check(await evaluate("document.documentElement.scrollWidth<=innerWidth+1"),'History responsive '+width);
    }
    await screenshot('job-history-320');
    for(const page of ['Rental History']){
      await navigate(page);await wait("!!document.querySelector('#history-unavailable')");
      check(await evaluate("!document.querySelector('.entity-card,.wishlist-card,[data-remove],[data-move-to-request],[data-action=cancel]') && !document.querySelector('script[src*=inbox-mock]')"),page+' no mock records or simulated actions');
      await command('Page.reload');await wait("!!document.querySelector('#history-unavailable')");check(true,page+' remains honestly unavailable after refresh');
      await screenshot(page.replace(' ','-')+'-320');
    }
    await navigate('Browsing page');await wait("!!document.querySelector('.card__wishlist') && !document.querySelector('.card__wishlist').disabled");
    check(await evaluate("Array.from(document.querySelectorAll('.card__wishlist')).every(n=>!n.disabled && ['Add to wishlist','Remove from wishlist'].includes(n.getAttribute('aria-label')))"),'Approved database wishlist controls become available to a real customer');
    await login('customer_empty');await navigate('Job History');await wait("!!document.querySelector('#job-history-empty') && !document.querySelector('#job-history-empty').hidden");
    check(await evaluate("!document.querySelector('.entity-card') && document.querySelector('#job-history-count').textContent==='0 of 0 jobs'"),'Empty customer has no other account history');
    await login('customer');interceptMode='fail';await navigate('Job History');await wait("!!document.querySelector('#job-history-error') && !document.querySelector('#job-history-error').hidden");
    check(await evaluate("!document.querySelector('.entity-card') && !document.querySelector('#jobHistoryRetry').hidden"),'Failed API displays error without stale rows');
    await click('#jobHistoryRetry');await ready();check(true,'Retry reloads actual history');
    // Pause actual completed responses, change identity, then release old replies.
    interceptMode='hold';await command('Page.reload');await paused();
    await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");await release();await pause(200);
    check(await evaluate("!document.querySelector('.entity-card') && !document.querySelector('main').textContent.includes('customer private job')"),'Delayed history cannot restore private records after logout');
    await login('customer');await navigate('Job History');await ready();
    interceptMode='hold';await command('Page.reload');await paused();
    await evaluate("EquipifyApi.post('/auth/login',{email:'customer_two@week4.test',password:'Week4-Test-Only!42',portal:'customer'}).then(()=>true)");await release();await pause(200);
    check(await evaluate("!document.querySelector('.entity-card') && !document.querySelector('main').textContent.includes('customer private job')"),'Delayed history cannot restore previous account after switching');
    await navigate('Job History');await ready();
    check(await evaluate("document.querySelectorAll('.entity-card').length===3 && document.querySelector('#job-history-grid').textContent.includes('customer_two private') && !document.querySelector('#job-history-grid').textContent.includes('customer private job')"),'New account sees only its own records');
    const history=await command('Page.getNavigationHistory');const entry=history.entries[history.currentIndex].id;
    await navigate('Wishlist');await wait("!!document.querySelector('#wishlist-grid')");
    await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");
    await command('Page.navigateToHistoryEntry',{entryId:entry});await wait("location.pathname.includes('login.html')");
    check(await evaluate("!document.querySelector('.entity-card') && !document.body.textContent.includes('customer_two private')"),'Back navigation after logout exposes no cached records');
    await command('Page.navigate',{url:base+'/frontend/shared/api.js'});await wait("document.readyState==='complete'");
    await login('admin','admin');await command('Page.navigate',{url:base+'/frontend/Customer/Job%20History/index.html'});await wait("location.pathname.includes('login.html')");check(true,'Wrong role redirected without customer history');
    check(errors.length===0,'No runtime exceptions: '+errors.join(','));
    console.log('PASS: '+checks+' Stage 7 live-browser history/session/gap checks; screenshots '+output);
    console.log('BLOCKED: rental record rendering still needs missing backend/schema; approved wishlist behavior has dedicated coverage.');
  }catch(error){console.error(await evaluate("({url:location.href,error:document.querySelector('#job-history-error')?.textContent,form:document.querySelector('#jobFormError')?.textContent,main:document.querySelector('main')?.textContent.slice(-600)})"));throw error;}
  finally{await release();socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
