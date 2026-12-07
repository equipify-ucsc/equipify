/* Live Chrome/CDP regression: real local API and isolated synthetic DB only.
 * Start a disposable Chrome profile with --remote-debugging-port=19231 first.
 */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {setTimeout: pause} = require('node:timers/promises');
const fixture = JSON.parse(fs.readFileSync('tmp/master-wishlist-fixture.json','utf8').replace(/^\uFEFF/,''));
assert.match(fixture.database,/^equipify_week4_test_[a-z0-9_]+$/);
const testPort=Number(process.env.EQUIPIFY_WISHLIST_HTTP_PORT||18103);assert.ok(Number.isInteger(testPort)&&testPort>=18000&&testPort<=19999);
const base = 'http://127.0.0.1:'+testPort;
const output = path.resolve('tmp/master-wishlist-browser-' + Date.now()); fs.mkdirSync(output,{recursive:true});
let checks=0, sequence=0, interceptMode='', held=[];
const jobs=new Map(), errors=[], requests=[];
function check(value,label){assert.ok(value,label);checks++;}
(async()=>{
  const targets=await(await fetch('http://127.0.0.1:19231/json')).json();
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
  await command('Network.setBlockedURLs',{urls:['https://*']});
  await command('Fetch.enable',{patterns:[{urlPattern:'*backend/api/customer/wishlist*',requestStage:'Response'}]});
  async function login(key='customer',portal='customer'){
    const res=await evaluate(`fetch('${base}/backend/api/auth/login',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email:${JSON.stringify(key+'@week4.test')},password:'Week4-Test-Only!42',portal:${JSON.stringify(portal)}})}).then(r=>r.json())`);check(res.success===true,'Real synthetic login '+key);
  }
  async function navigate(page,query=''){const url=base+'/frontend/Customer/'+encodeURIComponent(page)+'/index.html'+query;await command('Page.navigate',{url});await wait(`location.href===${JSON.stringify(url)} && document.readyState==='complete' && document.documentElement.style.visibility!=='hidden' && typeof EquipifyApi==='object'`);}
  async function ready(){await wait("document.querySelectorAll('.wishlist-card').length>0 && !document.querySelector('.list-state--loading')");}
  async function release(){interceptMode='';for(const id of held.splice(0))await command('Fetch.continueRequest',{requestId:id});}
  async function paused(){for(let i=0;i<150;i++){if(held.length)return;await pause(100);}throw Error('No held wishlist response');}
  const target=fixture.equipment[17];
  try{
    check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===fixture.database,'Isolated real bootstrap marker');
    await command('Page.navigate',{url:base+'/frontend/shared/api.js'});await wait("document.readyState==='complete'");
    await login();interceptMode='hold';await navigate('Wishlist');await paused();
    check(await evaluate("!!document.querySelector('.list-state--loading')"),'Loading state for actual private request');await release();await ready();
    check(await evaluate("document.querySelectorAll('.wishlist-card').length===8"),'Eight items on first server page');
    check(await evaluate("!window.WISHLIST_XSS && !document.querySelector('#wishlist-grid img') && document.querySelector('#wishlist-grid').textContent.includes('<img')"),'Stored equipment title renders as literal text');
    let seen=[];
    for(let page=1;page<=3;page++){
      if(page>1){await evaluate(`Array.from(document.querySelectorAll('#wishlist-pager button')).find(n=>n.textContent===${JSON.stringify(String(page))}).click()`);await wait(`document.querySelector('#wishlist-pager [aria-current="page"]')?.textContent===${JSON.stringify(String(page))} && !document.querySelector('.list-state--loading')`);}
      seen.push(...await evaluate("Array.from(document.querySelectorAll('.wishlist-card'),n=>Number(n.dataset.equipmentId))"));
    }
    check(new Set(seen).size===18 && seen.length===18,'Server pagination contains every saved item exactly once');
    await evaluate("document.querySelector('#wishlist-sort').value='price_asc';document.querySelector('#wishlist-sort').dispatchEvent(new Event('change'))");await wait(`document.querySelector('.wishlist-card')?.dataset.equipmentId===${JSON.stringify(String(fixture.equipment[0]))}`);check(true,'Price sort resets and orders page');
    await evaluate("document.querySelector('#wishlist-search').value='no-synthetic-match';document.querySelector('#wishlist-search').dispatchEvent(new Event('input'))");await wait("!document.querySelector('.wishlist-card') && document.querySelector('#wishlist-grid').textContent.includes('No saved')");check(true,'Empty search state');
    await evaluate("document.querySelector('#wishlist-search').value='Synthetic wishlist 17';document.querySelector('#wishlist-search').dispatchEvent(new Event('input'))");await wait("document.querySelectorAll('.wishlist-card').length===1");check(await evaluate(`document.querySelector('.wishlist-card').dataset.equipmentId===${JSON.stringify(String(target))}`),'Search finds real saved listing');
    await click('[data-remove]');await wait("!document.querySelector('.wishlist-card') && document.querySelector('#wishlist-announcer').textContent.includes('Removed')");check(true,'Removal waits for persisted success');
    await navigate('Browsing page','?q=Synthetic%20wishlist%2017');await wait("!!document.querySelector('.card__wishlist') && !document.querySelector('.card__wishlist').disabled");
    check(await evaluate("document.querySelector('.card__wishlist').getAttribute('aria-pressed')==='false'"),'Catalogue hydrates unsaved state from database');
    await click('.card__wishlist');await wait("document.querySelector('.card__wishlist').getAttribute('aria-pressed')==='true' && !document.querySelector('.card__wishlist').disabled");check(true,'Catalogue save persists and paints confirmed state');
    await command('Page.reload');await wait("!!document.querySelector('.card__wishlist') && !document.querySelector('.card__wishlist').disabled && document.querySelector('.card__wishlist').getAttribute('aria-pressed')==='true'");check(true,'Saved heart survives page refresh');
    await evaluate("document.querySelector('.card__wishlist').click();document.querySelector('.card__wishlist').click()");await wait("document.querySelector('.card__wishlist').getAttribute('aria-pressed')==='false' && !document.querySelector('.card__wishlist').disabled");check(true,'Double click cannot submit duplicate mutations');
    await click('.card__wishlist');await wait("document.querySelector('.card__wishlist').getAttribute('aria-pressed')==='true' && !document.querySelector('.card__wishlist').disabled");
    await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");check(await evaluate("!document.querySelector('.card__wishlist[aria-pressed=true]') && document.querySelector('.card__wishlist').disabled"),'Public catalogue clears private saved state at logout');
    await login();await navigate('Wishlist');await ready();
    check((await evaluate(`EquipifyApi.query('/customer/wishlist',{equipment_ids:'${target}'}).then(r=>r.data.total)`))===1,'Saved relation survives logout and subsequent login');
    check(await evaluate("Object.keys(localStorage).every(k=>!k.toLowerCase().includes('wishlist')) && Object.keys(sessionStorage).every(k=>!k.toLowerCase().includes('wishlist'))"),'No browser-local wishlist record store');
    for(const width of [1440,768,390,320]){await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});check(await evaluate("document.documentElement.scrollWidth<=innerWidth+1"),'Wishlist responsive '+width);}
    await screenshot('wishlist-320');
    interceptMode='fail';await command('Page.reload');await wait("!!document.querySelector('.list-state--error')");check(await evaluate("document.querySelector('#wishlist-count').textContent==='Count unavailable'"),'Failed list does not fabricate zero saved items');await click('#wishlist-refresh');await ready();check(true,'Refresh retries a failed API request');
    interceptMode='hold';await command('Page.reload');await paused();await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");await release();await pause(150);check(await evaluate("!document.querySelector('.wishlist-card') && !document.querySelector('main').textContent.includes('Synthetic wishlist')"),'Delayed wishlist cannot reappear after logout');
    await login();await navigate('Wishlist');await ready();interceptMode='hold';await command('Page.reload');await paused();
    await evaluate("EquipifyApi.post('/auth/login',{email:'customer_two@week4.test',password:'Week4-Test-Only!42',portal:'customer'}).then(()=>true)");await release();await pause(150);check(await evaluate("!document.querySelector('.wishlist-card')"),'Delayed previous account data discarded on switch');
    await navigate('Wishlist');await ready();check(await evaluate(`document.querySelectorAll('.wishlist-card').length===1 && document.querySelector('.wishlist-card').dataset.equipmentId===${JSON.stringify(String(fixture.equipment[1]))}`),'Second customer sees only its own saved relation');
    const history=await command('Page.getNavigationHistory');const entryId=history.entries[history.currentIndex].id;await navigate('Browsing page');await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");await command('Page.navigateToHistoryEntry',{entryId});await wait("location.pathname.includes('login.html')");check(await evaluate("!document.querySelector('.wishlist-card')"),'Back navigation after logout reveals no cached wishlist');
    await command('Page.navigate',{url:base+'/frontend/shared/api.js'});await wait("document.readyState==='complete'");await login('admin','admin');await command('Page.navigate',{url:base+'/frontend/Customer/Wishlist/index.html'});await wait("location.pathname.includes('login.html')");check(true,'Wrong role cannot enter the private customer page');
    check(errors.length===0,'No browser runtime exceptions: '+errors.join(','));console.log('PASS: '+checks+' wishlist live-browser persistence/session/XSS/paging/catalogue checks; screenshots '+output);
  }catch(e){console.error(await evaluate("({url:location.href,main:document.querySelector('main')?.textContent.slice(-500)})"));throw e;}finally{await release();socket.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
