/* Executes the real Admin user-list script with a small DOM/API harness.
 * No browser storage, network, fixture API or database is used here.
 */
'use strict';
const fs = require('node:fs'), vm = require('node:vm'), assert = require('node:assert/strict');
let checks = 0;
function check(value, label) { assert.ok(value, label); checks++; }
class Element {
  constructor(tag) { this.tagName = tag; this.children = []; this.events = {}; this.dataset = {}; this.disabled = false; }
  set textContent(value) { this.text = String(value); this.children = []; }
  get textContent() { return (this.text || '') + this.children.map(c => c.textContent).join(''); }
  appendChild(child) { this.children.push(child); return child; }
  addEventListener(name, callback) { this.events[name] = callback; }
  querySelectorAll(selector) { return selector === 'button' ? this.children.filter(c => c.tagName === 'button') : []; }
}
const ids = Object.fromEntries(['usersTable','usersMessage','userSearch','userRoleFilter','userStatusFilter','userPager','userCount']
  .map(id => [id, new Element(id === 'usersTable' ? 'table' : 'div')]));
ids.usersTable.querySelector = () => new Element('tbody');
const callbacks = [], documentEvents = {}, requests = [];
let options, reloads = 0, response;
const document = {hidden:false, getElementById:id=>ids[id], createElement:tag=>new Element(tag),
  addEventListener:(name, fn)=>{documentEvents[name]=fn;}};
const context = {document, window:{addEventListener:()=>{}, prompt:()=> 'Required reason', confirm:()=>true},
  EquipifyApi:{onSessionChange:fn=>callbacks.push(fn), get:path=>{requests.push(['GET',path]);return Promise.resolve(response);},
    post:(path,body)=>{requests.push(['POST',path,body]);return Promise.resolve({ok:true});}},
  EquipifyList:{create:o=>{options=o;return {reload:()=>{reloads++;},setParam:()=>{}};}}};
vm.runInNewContext(fs.readFileSync('frontend/Admin/Complaints & Users/script.js','utf8'),context);
const users = Array.from({length:15},(_,i)=>({user_id:i+1,full_name:'User '+(i+1),email:'u'+i+'@example.test',
  role:i%2?'customer':'renting_party',business_name:i===0?'Needle <script>business</script>':null,
  account_status:i===0?'deactivated':i%3?'active':'suspended'}));
response={ok:true,data:[...users,{user_id:99,role:'admin'},{user_id:100,role:'area_manager'}]};
(async()=>{
  check(options.sessionScoped === true,'User list opts into session clearing');
  let r=await options.source({page:2,per_page:5,sort:'user_id',direction:'desc'});
  check(r.data.total===15 && r.data.items.map(u=>u.user_id).join(',')==='10,9,8,7,6','Filter privileged roles then stable full-set sort/page');
  r=await options.source({q:'NEEDLE',per_page:10});
  check(r.data.total===1 && r.data.items[0].user_id===1,'Search incoming business metadata');
  r=await options.source({role:'customer',status:'active',page:99,per_page:3});
  check(r.data.items.every(u=>u.role==='customer'&&u.account_status==='active') && r.data.page<=r.data.total_pages,'Combined filtering before page clamp');
  check(requests.every(r=>r[1]==='/admin/users'),'Only real array API used');
  const row=options.renderItem(users[0]);
  check(row.children[0].textContent==='Needle <script>business</script>User 1','Business/contact literal text');
  check(row.children.every(c=>c.innerHTML===undefined),'No HTML assignment for user content');
  const buttons=row.children[5].children;
  await buttons[0].events.click();
  check(requests.at(-1)[1]==='/admin/users/1/suspend' && requests.at(-1)[2].reason==='Required reason','Audited suspension endpoint/reason');
  check(reloads===1,'Reload authoritative account state after mutation');
  const banned=options.renderItem({...users[0],account_status:'banned'});
  check(banned.children[5].children.every(b=>b.disabled),'No banned-account downgrade or restoration');
  response={ok:true,data:{items:users}};
  check(!(await options.source({})).ok,'Incompatible array envelope fails visibly');
  response={ok:false,error:'Access denied'};
  check((await options.source({})).error==='Access denied','API authorization errors retained');
  let resolve;
  context.EquipifyApi.get=()=>new Promise(r=>{resolve=r;});
  const delayed=options.source({}); callbacks.forEach(fn=>fn());
  resolve({ok:true,data:users});
  check(!(await delayed).ok && ids.usersMessage.textContent==='','Session switch discards delayed private data');
  const before=requests.length;
  await buttons[1].events.click();
  check(requests.length===before,'No mutation from paused session');
  console.log(`PASS: ${checks} real Admin frontend API/filter/paging/sanction/session checks`);
})().catch(error=>{console.error(error);process.exitCode=1;});
