/* Real isolated Stage 3 browser: all seven profiles, own edits, session clear,
 * document queue/filter/decisions. Notification UI is explicitly outside scope. */
'use strict';
const fs=require('node:fs'),assert=require('node:assert/strict');
const {setTimeout:pause}=require('node:timers/promises');
const base='http://127.0.0.1:18088';let checks=0,sequence=0;const jobs=new Map(),errors=[],photoPosts=[];
function check(ok,label){assert.ok(ok,label);checks++;}
(async()=>{
 const targets=await(await fetch('http://127.0.0.1:19225/json')).json();
 const socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);
 await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
 socket.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.method==='Network.requestWillBeSent' && m.params.request.method==='POST' && m.params.request.url.includes('/profile/photo'))photoPosts.push(m.params.request.url);if(m.id){const job=jobs.get(m.id);if(!job)return;jobs.delete(m.id);clearTimeout(job.timer);m.error?job.reject(Error(JSON.stringify(m.error))):job.resolve(m.result);}else if(m.method==='Runtime.exceptionThrown')errors.push(JSON.stringify(m.params.exceptionDetails));});
 function command(method,params={}){return new Promise((resolve,reject)=>{const id=++sequence,timer=setTimeout(()=>{jobs.delete(id);reject(Error('CDP timeout '+method));},15000);jobs.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});}
 async function evaluate(expression){const r=await command('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;}
 async function wait(expression){for(let i=0;i<100;i++){if(await evaluate(expression))return;await pause(100);}throw Error('Timed out '+expression+'; errors '+errors.join(','));}
 async function navigate(path){await command('Page.navigate',{url:base+path});await wait("document.readyState==='complete'");}
 async function api(path,body,method='POST'){return evaluate(`fetch('${base}/backend/api${path}',${body===undefined?'{}':JSON.stringify({method,headers:{'Content-Type':'application/json'},body:JSON.stringify(body)})}).then(async r=>({status:r.status,body:await r.json()}))`);}
 const roles={admin:'Admin',area_manager:'Area Manager',customer:'Customer',renting_party:'Renting Party',freelance_worker:'Freelance Worker',delivery_personnel:'Delivery Personnel',maintenance_tech:'Technician'};
 const output='tmp/integration-stage3-browser-'+Date.now();fs.mkdirSync(output);
 try{
  await command('Page.enable');await command('Runtime.enable');await command('Network.enable');
  for(const [role,folder] of Object.entries(roles)){
   await navigate('/frontend/shared/api.js');check((await api('/auth/login',{email:role+'@week4.test',password:'Week4-Test-Only!42',portal:role})).status===200,'Login '+role);
   const expectedName=(await api(role==='freelance_worker'?'/freelancer/profile':'/profile',undefined)).body.data.full_name;
   await navigate('/frontend/'+encodeURIComponent(folder)+'/Profile/index.html');
   const selector=role==='renting_party'?'#ownerName':'#profileForm [name="full_name"]';
   await wait(`!!document.querySelector(${JSON.stringify(selector)})?.value`);
   check(await evaluate(`document.querySelector(${JSON.stringify(selector)}).value===${JSON.stringify(expectedName)}`),'Real profile '+role);
   if(role==='area_manager')check(await evaluate("[...document.querySelectorAll('[data-manager-area]')].some(n=>n.textContent==='Week 4 synthetic A')"),'Assigned area rather than district');
   if(role==='delivery_personnel')check(await evaluate("document.getElementById('profileBio').textContent==='Not recorded'"),'No fixture biography');
   if(role==='renting_party')await evaluate("document.getElementById('editProfileBtn').click()");
   await evaluate(`document.querySelector(${JSON.stringify(selector)}).value='Browser updated ${role}'`);
   if(role==='renting_party')await evaluate("document.getElementById('saveProfileBtn').click()");
   else await evaluate("document.getElementById('profileForm').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))");
   if(role==='renting_party')await wait("document.getElementById('toast')?.textContent.includes('Business profile saved')");
   else await wait(`document.querySelector('[data-user-name]')?.textContent==='Browser updated ${role}'`);
   check((await api(role==='freelance_worker'?'/freelancer/profile':'/profile',undefined)).body.data.full_name==='Browser updated '+role,'UI update persisted '+role);
   for(const width of [1440,768,390,320]){
    await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});
    await evaluate('new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))');
    await pause(350); // Allow the existing shell's sidebar transition to settle.
    const fit=await evaluate('document.documentElement.scrollWidth<=innerWidth+2');
    if(!fit){console.log(await evaluate("JSON.stringify({innerWidth,scroll:document.documentElement.scrollWidth,nodes:[...document.querySelectorAll('body *')].filter(n=>n.getBoundingClientRect().right>innerWidth+2).slice(0,15).map(n=>({tag:n.tagName,cls:n.className,right:n.getBoundingClientRect().right,width:n.getBoundingClientRect().width}))})"));fs.writeFileSync(output+'/overflow.png',Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}
    check(fit,'Responsive width '+role+' '+width);
   }
   if(role==='area_manager'||role==='delivery_personnel')fs.writeFileSync(output+'/'+role+'-320.png',Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
   const beforePhotos=photoPosts.length;
   if(role==='admin')await evaluate("(()=>{window.FileReader=class{readAsDataURL(){window.stage3PendingReader=this;}};const input=document.getElementById('changePhotoBtn').nextElementSibling;const dt=new DataTransfer();dt.items.add(new File(['synthetic'],'test.png',{type:'image/png'}));input.files=dt.files;input.dispatchEvent(new Event('change',{bubbles:true}));})()");
   await evaluate('EquipifyApi.invalidateSession(false)');
   if(role==='admin'){await evaluate("stage3PendingReader.result='data:image/png;base64,c3ludGhldGlj';stage3PendingReader.onload();");await pause(100);check(photoPosts.length===beforePhotos,'Delayed file conversion cannot upload into changed session');}
   check(await evaluate("document.querySelector('main').textContent.includes('Session or view changed') && [...document.querySelectorAll('[data-user-name], [data-display-name]')].every(n=>n.textContent==='')"),'Session clears private page '+role);
  }
  await navigate('/frontend/shared/api.js');await api('/auth/login',{email:'admin@week4.test',password:'Week4-Test-Only!42',portal:'admin'});
  await navigate('/frontend/Admin/Document%20Verification/index.html');await wait("!!document.querySelector('#docsTable tbody a')");
  check(await evaluate("document.querySelector('#docsTable tbody a').href.includes('/admin/documents/')"),'Protected document link');
  await evaluate("const select=document.getElementById('docStatusFilter');select.value='pending';select.dispatchEvent(new Event('change',{bubbles:true}));");
  await wait("!![...document.querySelectorAll('#docsTable tbody button')].find(n=>n.textContent==='Approve')");
  await evaluate("[...document.querySelectorAll('#docsTable tbody button')].find(n=>n.textContent==='Approve').click()");
  await wait("document.getElementById('toast')?.textContent.includes('verified')");check(true,'Real document approval from UI');
  await wait("!![...document.querySelectorAll('#docsTable tbody button')].find(n=>n.textContent==='Reject')");
  await evaluate("[...document.querySelectorAll('#docsTable tbody button')].find(n=>n.textContent==='Reject').click();document.querySelector('#rejectForm [name=reason]').value='Browser rejection';document.getElementById('rejectForm').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));");
  await wait("document.getElementById('toast')?.textContent.includes('rejected')");check(true,'Real document rejection from UI');
  for(const width of [1440,768,390,320]){await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});await pause(350);check(await evaluate('document.documentElement.scrollWidth<=innerWidth+2'),'Document queue responsive '+width);}
  await evaluate('EquipifyApi.invalidateSession(false)');check(await evaluate("document.querySelector('main').textContent.includes('Session or view changed')"),'Document queue cleared');
  check(errors.length===0,'No uncaught profile/document errors: '+errors.join(','));
  console.log(`PASS: ${checks} Stage 3 live browser profile/document/responsive/session checks; screenshots ${output}`);
 }finally{socket.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
