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
const output = path.resolve('tmp/master-review-browser-' + Date.now()); fs.mkdirSync(output,{recursive:true});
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
  async function evaluate(expression){const result=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(result.exceptionDetails)throw new Error(JSON.stringify(result.exceptionDetails));return result.result.value;}
  async function wait(expression){for(let i=0;i<200;i++){if(await evaluate(expression))return;await pause(100);}throw new Error('Timed out: '+expression);}
  async function click(selector){await evaluate('document.querySelector('+JSON.stringify(selector)+').click()');}
  async function screenshot(name){fs.writeFileSync(path.join(output,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}

  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');
  // Keep local regressions independent of cosmetic CDN availability.
  await command('Network.setBlockedURLs',{urls:['*://fonts.googleapis.com/*','*://fonts.gstatic.com/*','*://lh3.googleusercontent.com/*']});
  await command('Network.setBlockedURLs',{urls:['https://*']});
  const folders={admin:'Admin',area_manager:'Area Manager',customer:'Customer',renting_party:'Renting Party',freelance_worker:'Freelance Worker',delivery_personnel:'Delivery Personnel',maintenance_tech:'Technician'};
  try{
    check((await fetch(base+'/frontend/shared/api.js')).headers.get('x-equipify-test-database')===fixture.database,'Isolated Apache marker');
    for(const account of fixture.accounts){
      const folder=folders[account.role];
      const loginPath=['customer','renting_party','freelance_worker'].includes(account.role)?'Login%20%26%20Register%20Page/login.html':'Login/index.html';
      const url=base+'/frontend/'+encodeURIComponent(folder)+'/'+loginPath;
      await command('Page.navigate',{url});
      await wait("document.readyState==='complete' && !!document.querySelector('#loginForm')");
      await evaluate(`document.querySelector('#loginForm').elements.email.value=${JSON.stringify(account.email)};document.querySelector('#loginForm').elements.password.value=${JSON.stringify(account.password)};document.querySelector('#loginForm').requestSubmit()`);
      await wait(`location.href!==${JSON.stringify(url)} && document.readyState==='complete' && document.documentElement.style.visibility!=='hidden' && typeof EquipifyApi==='object'`);
      const me=await evaluate("EquipifyApi.get('/auth/me').then(r=>r.data)");check(me.role===account.role,account.role+' real form login');
      await command('Page.navigate',{url:base+'/frontend/'+encodeURIComponent(folder)+'/Profile/index.html'});
      await wait(`document.readyState==='complete' && document.body.getAttribute('data-require-auth')===${JSON.stringify(account.role)} && document.documentElement.style.visibility!=='hidden'`);
      await wait(`Array.from(document.querySelectorAll('input')).some(n=>n.value===${JSON.stringify(account.email)}) || document.querySelector('main').textContent.includes(${JSON.stringify(account.email)})`);
      check(await evaluate("!!document.querySelector('main') && document.querySelector('main').textContent.length>30"),account.role+' profile renders');
      await screenshot(account.role+'-profile');
      if(account.role==='customer'){
        check(await evaluate("!document.querySelector('main').textContent.includes('CAT 320D') && !document.querySelector('main').textContent.includes('142K') && !document.querySelector('main').textContent.includes('64 reviews')"),'Profile sample records removed');
        for(const page of ['Confirm%20Request/index.html?id=1','Payment/index.html?rental=RQ-2041']){
          await command('Page.navigate',{url:base+'/frontend/Customer/'+page});
          await wait("document.readyState==='complete' && document.documentElement.style.visibility!=='hidden' && !document.getElementById('errorState').hidden");
          check(await evaluate("document.getElementById('successPanel').hidden"),'Unsupported flow never shows success');
          check(await evaluate("Array.from(document.querySelectorAll('form')).every(n=>!n.getClientRects().length)"),'Unsupported flow has no visible payment/request form');
        }
      }

      await evaluate("EquipifyApi.post('/auth/logout',{}).then(()=>true)");
      check((await evaluate("EquipifyApi.get('/auth/me').then(r=>r.status)"))===401,account.role+' logout invalidates session');
    }
    check(errors.length===0,'No browser runtime exceptions: '+errors.join(','));
    console.log('PASS: '+checks+' seven-role form-login/profile/logout browser smoke checks; screenshots '+output);
    console.log('NOT FULL ACCEPTANCE: the rental contract and complete workflow tests remain pending; Wishlist B has dedicated coverage.');
  }finally{socket.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
