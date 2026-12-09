/* Live Chrome/CDP regression: real local API and isolated synthetic DB only.
 * Start a disposable Chrome profile with --remote-debugging-port=19225 first.
 */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {setTimeout: pause} = require('node:timers/promises');
const fixture = JSON.parse(fs.readFileSync('tmp/integration-stage6-fixture.json','utf8').replace(/^\uFEFF/,''));
assert.match(fixture.database,/^equipify_week4_test_[a-z0-9_]+$/);
const base = 'http://127.0.0.1:18087';
const output = path.resolve('tmp/integration-stage6-browser-' + Date.now()); fs.mkdirSync(output,{recursive:true});
let checks=0, sequence=0;
const jobs=new Map(), errors=[], requests=[];
function check(value,label){assert.ok(value,label);checks++;}
(async()=>{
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
  await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
  await command('Network.setBlockedURLs',{urls:['https://fonts.googleapis.com/*','https://fonts.gstatic.com/*']});
  async function login(role){const r=await evaluate(`fetch('${base}/backend/api/auth/login',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email:'${role}@week4.test',password:'Week4-Test-Only!42',portal:'${role}'})}).then(r=>r.json())`);check(r.success===true,role+' synthetic login: '+(r.error||'success'));}
  async function navigate(folder){await command('Page.navigate',{url:base+'/frontend/'+encodeURIComponent(folder)+'/Messages/index.html'});}
  try{
    check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===fixture.database,'Synthetic DB marker');
    await command('Page.navigate',{url:base+'/frontend/shared/api.js'});await wait("document.readyState==='complete'");
    const roles={customer:'Customer',renting_party:'Renting Party',freelance_worker:'Freelance Worker',delivery_personnel:'Delivery Personnel',maintenance_tech:'Technician'};
    for(const [role,folder] of Object.entries(roles)){
      await login(role);await navigate(folder);await wait("!!document.querySelector('.bubble') && !document.querySelector('#composerInput').disabled");
      check(await evaluate("!document.querySelector('script[src*=inbox-mock]') && !document.querySelector('script[src*=inbox-api]')"),role+' no mock dependencies');
      check(await evaluate("!document.querySelector('#thread img') && !window.MESSAGE_XSS"),role+' stored HTML is text');
      const firstCount=await evaluate("document.querySelectorAll('.bubble').length");
      await click('#loadEarlierBtn');await wait(`document.querySelectorAll('.bubble').length>${firstCount}`);
      check(await evaluate("document.querySelectorAll('.bubble').length>12"),role+' stable earlier-history paging');
      await evaluate("document.querySelector('#composerInput').value='Stage6 browser <script>window.MESSAGE_XSS=1</script>';document.querySelector('#composerForm').requestSubmit();document.querySelector('#composerForm').requestSubmit()");
      await wait("!document.querySelector('#composerInput').disabled && !document.querySelector('#composerInput').value");
      check(await evaluate("document.querySelector('#thread').textContent.includes('Stage6 browser <script>') && !window.MESSAGE_XSS"),role+' persisted safe send');
      await click('#newMessageBtn');await evaluate("document.querySelector('#messageUserSearch').value='Synthetic';document.querySelector('#messageUserSearch').dispatchEvent(new Event('input'))");
      await wait("!!document.querySelector('.message-user')");
      check(await evaluate("!document.querySelector('#messageUserResults').textContent.includes('@') && !document.querySelector('#messageUserRoles').textContent.includes('Admin')"),role+' eligible names-only discovery');
      await click('#closeNewMessageBtn');check(await evaluate("document.activeElement===document.querySelector('#newMessageBtn')"),role+' discovery close restores focus');
      for(const width of [1440,768,390,320]){await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});await pause(60);check(await evaluate("document.documentElement.scrollWidth<=innerWidth+1"),role+' responsive '+width);}
      await screenshot(role+'-320');
    }
    // Unknown conversation links must not fall through to another private thread.
    await command('Page.navigate',{url:base+'/frontend/Technician/Messages/index.html?conversation_id=9223372036854775807'});await wait("document.querySelector('#thread')?.textContent==='Conversation unavailable.'");
    check(await evaluate("document.querySelector('#composerInput').disabled"),'Foreign notification link stays closed');
    await navigate('Technician');await wait("!!document.querySelector('.bubble')");
    await command('Network.emulateNetworkConditions',{offline:true,latency:0,downloadThroughput:0,uploadThroughput:0});
    await evaluate("document.querySelector('#composerInput').value='network retry';document.querySelector('#composerForm').requestSubmit()");
    await wait("!document.querySelector('#composerError').hidden");check(await evaluate("document.querySelector('#composerInput').value==='network retry'"),'Network failure preserves draft');
    await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
    await evaluate("document.querySelector('#composerForm').requestSubmit()");await wait("!document.querySelector('#composerInput').value");check(true,'Retry persists successfully');
    // Delay a real history response, then invalidate via the actual shared API.
    await command('Network.emulateNetworkConditions',{offline:false,latency:1200,downloadThroughput:-1,uploadThroughput:-1});
    await wait("!!document.querySelector('.conversation')");await click('.conversation');await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");await pause(1400);
    check(await evaluate("!document.querySelector('#thread') || !document.querySelector('#thread').textContent.includes('Stage6')"),'Logout clears thread and delayed reply cannot restore it');
    await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
    await login('customer');await navigate('Customer');await wait("!!document.querySelector('.bubble')");
    await evaluate("document.querySelector('#conversationSearch').value='no-synthetic-person-xyz';document.querySelector('#conversationSearch').dispatchEvent(new Event('input'))");
    await wait("document.querySelector('#conversationList').textContent.includes('No conversations')");check(true,'Unmatched search displays empty state');
    await command('Page.navigate',{url:base+'/frontend/Customer/Messages/index.html?conversation_id=999999999'});
    await wait("document.querySelector('#thread')?.textContent.includes('Conversation unavailable')");
    check(await evaluate("document.querySelector('#composerInput').disabled"),'Foreign or missing link exposes no thread and disables send');
    await navigate('Customer');await wait("!!document.querySelector('.bubble')");
    await command('Network.emulateNetworkConditions',{offline:false,latency:1200,downloadThroughput:-1,uploadThroughput:-1});
    await wait("!!document.querySelector('.conversation')");await click('.conversation');
    await evaluate("EquipifyApi.post('/auth/login',{email:'admin@week4.test',password:'Week4-Test-Only!42',portal:'admin'}).then(()=>true)");
    await pause(1400);
    check(await evaluate("!document.querySelector('#thread') || !document.querySelector('#thread').textContent.includes('Stage6')"),'Account switch clears old thread and rejects delayed history');
    await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
    for(const [role,folder] of Object.entries({admin:'Admin',area_manager:'Area Manager'})){
      await login(role);await navigate(folder);await wait("document.querySelector('main')?.textContent.includes('Messaging is unavailable')");
      check(await evaluate("!document.querySelector('#composerForm') && !document.querySelector('script[src*=inbox-mock]')"),role+' explicit unavailable state');
    }
    check(errors.length===0,'No runtime exceptions: '+errors.join(','));console.log('PASS: '+checks+' Stage 6 live-browser checks; screenshots '+output);
  }catch(error){console.error(await evaluate("({url:location.href,error:document.querySelector('#composerError')?.textContent,thread:document.querySelector('#thread')?.textContent.slice(-300)})"));throw error;}finally{socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
