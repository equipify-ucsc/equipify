'use strict';
const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
const source=fs.readFileSync('frontend/Admin/Dashboard/script.js','utf8');
const pause=()=>new Promise(resolve=>setImmediate(resolve));
let checks=0;
function environment(){
 const nodes=new Map(),requests=[];let sessionChanged;
 for(const id of ['refreshBtn','dashboardStatus','totalUsers','pendingDocs','openComplaints','documentSummary','recentAlerts'])nodes.set(id,{textContent:'',children:[],disabled:false,addEventListener(event,fn){this[event]=fn;},replaceChildren(){this.children=[];},appendChild(n){this.children.push(n);}});
 const ctx={document:{getElementById:id=>nodes.get(id),createElement:()=>({textContent:''})},window:{addEventListener(){}},EquipifyApi:{onSessionChange(fn){sessionChanged=fn;},get(path){return new Promise(resolve=>requests.push({path,resolve}));}}};
 vm.runInNewContext(source,ctx);return {nodes,requests,change:()=>sessionChanged()};
}
(async()=>{
 const e=environment();e.requests.shift().resolve({ok:true,data:{role:'admin'}});await pause();
 assert.equal(e.requests.length,2);checks++;
 e.change();for(const request of e.requests)request.resolve({ok:true,data:request.path.includes('dashboard')?{total_users:999,open_complaints:5,documents:{pending:8,verified_today:2,rejected:1}}:{items:[{title:'PRIVATE',created_at:'now'}]}});
 await pause();assert.equal(e.nodes.get('totalUsers').textContent,'Unavailable');assert.equal(e.nodes.get('recentAlerts').children.length,0);checks+=2;
 const a=environment();a.requests.shift().resolve({ok:true,data:{role:'area_manager'}});await pause();assert.equal(a.requests.length,0);assert.equal(a.nodes.get('totalUsers').textContent,'Unavailable');checks+=2;
 const good=environment();good.requests.shift().resolve({ok:true,data:{role:'admin'}});await pause();for(const request of good.requests)request.resolve({ok:true,data:request.path.includes('dashboard')?{total_users:50,open_complaints:5,documents:{pending:4,verified_today:6,rejected:5}}:{items:[{title:'<img src=x onerror=alert(1)>',created_at:'now'}]}});
 await pause();assert.equal(good.nodes.get('totalUsers').textContent,'50');assert.equal(good.nodes.get('recentAlerts').children[0].textContent,'<img src=x onerror=alert(1)> — now');checks+=2;
 // A refresh must replace old values after an HTTP failure rather than retain them.
 good.nodes.get('refreshBtn').click();good.requests.at(-1).resolve({ok:true,data:{role:'admin'}});await pause();good.requests.slice(-2).forEach(r=>r.resolve({ok:false}));await pause();assert.equal(good.nodes.get('totalUsers').textContent,'Unavailable');checks++;
 console.log('PASS: '+checks+' dashboard delayed-response/session/role/literal-text/error-state checks');
})().catch(e=>{console.error(e);process.exitCode=1;});
