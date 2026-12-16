/* Live Chrome/CDP regression: real local API and isolated synthetic DB only.
 * Start a disposable Chrome profile with --remote-debugging-port=19225 first.
 */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {setTimeout: pause} = require('node:timers/promises');
const fixture = JSON.parse(fs.readFileSync('tmp/week5-fixture.json','utf8').replace(/^\uFEFF/,''));
assert.match(fixture.database,/^equipify_week4_test_[a-z0-9_]+$/);
const base = 'http://127.0.0.1:18087';
const output = path.resolve('tmp/integration-stage5-browser-' + Date.now()); fs.mkdirSync(output,{recursive:true});
let checks=0, sequence=0;
const jobs=new Map(), errors=[], requests=[];
function check(value,label){assert.ok(value,label);checks++;}
(async()=>{
  require('node:child_process').execFileSync(process.env.EQUIPIFY_TEST_PHP||'C:/xampp1/php/php.exe',['backend/tests/integration_stage5_test.php','--browser-fixture'],{env:{...process.env,EQUIPIFY_DB_PORT:'13307',EQUIPIFY_MAIL_ENABLE_SEND:'0'}});
  const targets=await(await fetch('http://127.0.0.1:19225/json')).json();
  const socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
  await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
  socket.addEventListener('message',event=>{
    const message=JSON.parse(event.data);
    if(message.id){const job=jobs.get(message.id);if(!job)return;jobs.delete(message.id);clearTimeout(job.timer);message.error?job.reject(new Error(JSON.stringify(message.error))):job.resolve(message.result);}
    else if(message.method==='Runtime.exceptionThrown')errors.push(message.params.exceptionDetails.text);
    else if(message.method==='Network.requestWillBeSent'&&message.params.request.url.includes('/backend/api/area-manager/deliveries'))requests.push(message.params.request);
  });
  function command(method,params={}){return new Promise((resolve,reject)=>{const id=++sequence;const timer=setTimeout(()=>{jobs.delete(id);reject(new Error('CDP timeout '+method));},15000);jobs.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});}
  async function evaluate(expression){const result=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(result.exceptionDetails)throw new Error(JSON.stringify(result.exceptionDetails));return result.result.value;}
  async function wait(expression){for(let i=0;i<200;i++){if(await evaluate(expression))return;await pause(100);}throw new Error('Timed out: '+expression);}
  async function click(selector){await evaluate('document.querySelector('+JSON.stringify(selector)+').click()');}
  async function screenshot(name){fs.writeFileSync(path.join(output,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}

  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');
  await command('Network.setBlockedURLs',{urls:['https://fonts.googleapis.com/*','https://fonts.gstatic.com/*']});
  try {
    check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===fixture.database,'Isolated database marker');
    await command('Page.navigate',{url:base+'/frontend/shared/api.js'});await wait("document.readyState==='complete'");
    const roles={admin:'Admin',area_manager:'Area Manager',customer:'Customer',renting_party:'Renting Party',freelance_worker:'Freelance Worker',delivery_personnel:'Delivery Personnel',maintenance_tech:'Technician'};
    for(const [role,folder] of Object.entries(roles)){
      const result=await evaluate(`fetch('${base}/backend/api/auth/login',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email:'${role}@week4.test',password:'Week4-Test-Only!42',portal:'${role}'})}).then(r=>r.json())`);
      check(result.success===true,role+' login');
      await command('Page.navigate',{url:base+'/frontend/'+encodeURIComponent(folder)+'/Notifications/index.html'});
      await wait("!!window.EquipifyNotifications && document.querySelector('#notificationCount').textContent.includes('result')");
      check(await evaluate("!document.querySelector('#notificationFeed script')"),role+' safe text rendering');
      check(await evaluate("!document.querySelector('script[src*=inbox-mock]') && !document.querySelector('script[src*=inbox-badges]')"),role+' authoritative count owner');
      await evaluate("document.querySelector('#typeFilter').value='job';document.querySelector('#typeFilter').dispatchEvent(new Event('change'))");
      await wait("document.querySelector('#notificationFeed').textContent.includes('<script>synthetic</script>')");
      check(await evaluate("!document.querySelector('#notificationFeed a[href*=evil]')"),role+' unsafe link absent');
      await evaluate("document.querySelector('#unreadFilter').checked=true;document.querySelector('#unreadFilter').dispatchEvent(new Event('change'))");
      await wait("!!document.querySelector('#notificationFeed .is-unread button')");
      const countBefore=await evaluate("Number(document.querySelector('#notificationCount').textContent.split(' ')[0])");
      await click('#notificationFeed .is-unread button');
      await wait(`Number(document.querySelector('#notificationCount').textContent.split(' ')[0])===${countBefore-1}`);
      check(await evaluate("!!document.querySelector('#notificationPager button')"),role+' pagination present');
      await evaluate("document.querySelector('#notificationPager button:last-child').click()");
      await wait("!document.querySelector('#notificationFeed').textContent.includes('Loading')");
      check(await evaluate("document.querySelectorAll('#notificationFeed article').length>0"),role+' next page loads');

      await click('.eqn-bell');await wait("document.querySelector('dialog').open");
      check(await evaluate("document.activeElement===document.querySelector('.eqn-close')"),role+' accessible bell focus');
      await click('.eqn-close');
      for(const width of [1440,768,390,320]){
        await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});await pause(80);
        check(await evaluate("document.documentElement.scrollWidth<=innerWidth+1"),role+' no horizontal overflow '+width);
      }
      const shot=await command('Page.captureScreenshot',{format:'png'});fs.writeFileSync(path.join(output,role+'-320.png'),Buffer.from(shot.data,'base64'));
    }
    await evaluate("document.querySelector('#markAllReadBtn').click()");
    await wait("!document.querySelector('#notificationFeed .is-unread') && (!document.querySelector('.eqn-badge') || document.querySelector('.eqn-badge').hidden)");
    check(await evaluate("!document.querySelector('.eqn-badge') || document.querySelector('.eqn-badge').hidden"),'Full-page mark-all synchronizes bell');
    await evaluate(`fetch('${base}/backend/api/auth/login',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email:'freelance_worker@week4.test',password:'Week4-Test-Only!42',portal:'freelance_worker'})}).then(r=>r.json())`);
    await command('Page.navigate',{url:base+'/frontend/Freelance%20Worker/Dashboard/index.html'});
    await wait("document.querySelector('#earningsChart')?.textContent.includes('unavailable')");
    check(await evaluate("document.querySelector('[data-stat=active_jobs]').textContent==='Unavailable' && document.querySelector('#monthEarnings').textContent==='Unavailable'"),'Dashboard honest unsupported metrics');
    check(await evaluate("Number(document.querySelector('[data-stat=open_offers]').textContent)>0 && document.querySelector('#recentOffers').textContent.includes('Stage5 synthetic')"),'Dashboard real offer data');
    await evaluate("EquipifyApi.post('/auth/logout',{})");await pause(200);
    check(await evaluate("!document.querySelector('#notificationFeed') || !document.querySelector('#notificationFeed').textContent.includes('Synthetic only')"),'Logout clears private page');
    check(errors.length===0,'No runtime exceptions: '+errors.join(','));
    console.log('PASS: '+checks+' Stage 5 browser checks; screenshots '+output);
  } finally {socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
