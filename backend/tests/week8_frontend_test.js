'use strict';
const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
const pause=()=>new Promise(resolve=>setImmediate(resolve));let checks=0;
function check(ok,label){assert.ok(ok,label);checks++;}
function environment(role){
  function node(){return {textContent:'',children:[],disabled:false,attrs:{},value:'',appendChild(n){this.children.push(n);},replaceChildren(){this.children=[];},setAttribute(k,v){this.attrs[k]=v;},addEventListener(k,v){this[k]=v;}};}
  const ids=['refreshBtn','dashboardStatus','totalUsers','pendingDocs','openComplaints','documentSummary','recentAlerts','unresolvedComplaints','rangeSummary','userRoles','registrationTrend','complaintTrend','documentTrend','analyticsFilters','deliveriesToday','activeDeliveries','freeDrivers','freeVehicles','areaSummary','driverSummary','vehicleSummary','deliveryStates'];
  const nodes=new Map(ids.map(id=>[id,node()]));nodes.get('analyticsFilters').elements={from:node(),to:node()};
  const requests=[],events={};let change;const win={addEventListener(k,fn){events[k]=fn;},location:{reload(){events.reloaded=true;}}};
  const ctx={window:win,document:{getElementById:id=>nodes.get(id),createElement:node,createElementNS:node},EquipifyApi:{onSessionChange(fn){change=fn;},get(path){return new Promise(resolve=>requests.push({path,resolve}));}}};
  vm.runInNewContext(fs.readFileSync('frontend/shared/dashboard-charts.js','utf8'),ctx);ctx.EquipifyDashboardChart=win.EquipifyDashboardChart;
  vm.runInNewContext(fs.readFileSync('frontend/'+(role==='admin'?'Admin':'Area Manager')+'/Dashboard/script.js','utf8'),ctx);
  return {nodes,requests,events,change:()=>change()};
}
const admin={total_users:15,users_by_role:{admin:1,customer:0},open_complaints:2,unresolved_complaints:4,documents:{pending:2,verified_today:1,rejected:1},range:{from:'2026-12-01',to:'2026-12-02'},trends:{registrations:[{date:'2026-12-01',count:0}],complaints:[{date:'2026-12-01',count:1}],documents:[{date:'2026-12-01',count:0}]}};
const area={area:{area_name:'<img src=x onerror=bad()>'},today:'2026-12-01',deliveries_today:3,active_deliveries:2,drivers:{free_drivers:1,active_drivers:4},vehicles:{free:0,total:5},delivery_statuses:{assigned:1,in_transit:1},generated_at:'2026-12-01 12:00:00'};
async function auth(e,role){e.requests.shift().resolve({ok:true,data:{role}});await pause();}
function finish(e,role,override){e.requests.splice(0).forEach(r=>r.resolve(override||{ok:true,data:r.path.includes('notifications')?{items:[{title:'<img src=x>',created_at:'now'}]}:role==='admin'?admin:area}));}
(async()=>{
 for(const role of ['admin','area_manager']){
  const e=environment(role);await auth(e,role);check(e.requests.length===(role==='admin'?2:1),'Only required requests '+role);
  e.change();finish(e,role);await pause();check(e.nodes.get(role==='admin'?'totalUsers':'deliveriesToday').textContent==='Unavailable','Late response after session change cleared '+role);
  check(e.nodes.get(role==='admin'?'userRoles':'deliveryStates').children.length===0,'No stale list '+role);
  const denied=environment(role);await auth(denied,'customer');check(denied.requests.length===0,'Wrong role does not request aggregates '+role);
  const offline=environment(role);offline.requests.shift().resolve({ok:false,status:0});await pause();
  check(!offline.nodes.get('refreshBtn').disabled,'Identity network error allows retry '+role);
  offline.nodes.get('refreshBtn').click();await auth(offline,role);finish(offline,role);await pause();
  check(offline.nodes.get(role==='admin'?'totalUsers':'deliveriesToday').textContent===(role==='admin'?'15':'3'),'Identity network retry recovers '+role);
  const good=environment(role);await auth(good,role);finish(good,role);await pause();
  check(good.nodes.get(role==='admin'?'totalUsers':'deliveriesToday').textContent===(role==='admin'?'15':'3'),'Real response rendered '+role);
  if(role==='admin'){
    check(good.nodes.get('recentAlerts').children[0].textContent.startsWith('<img src=x>'),'Notification output literal');
    check(good.nodes.get('userRoles').children[1].children[1].textContent==='0','Real zero role count');
    check(good.nodes.get('registrationTrend').children[0].textContent==='No records in this date range.','Empty chart explanation');
    check(good.nodes.get('complaintTrend').children.some(n=>n.attrs.role==='img'),'SVG chart accessible');
    check(good.nodes.get('rangeSummary').textContent.includes('trends only'),'Filter scope labelled');
  }else{check(good.nodes.get('areaSummary').textContent.startsWith('<img src=x'),'Area label literal');check(good.nodes.get('freeVehicles').textContent==='0','Zero available vehicles distinct from unavailable');}
  good.nodes.get('refreshBtn').click();await auth(good,role);finish(good,role,{ok:false,status:500});await pause();
  check(good.nodes.get(role==='admin'?'totalUsers':'deliveriesToday').textContent==='Unavailable','Error clears previous data '+role);
  check(!good.nodes.get('refreshBtn').disabled,'Retry enabled '+role);
  // Two overlapping refreshes: latest response wins even if the older request arrives last.
  good.nodes.get('refreshBtn').click();await auth(good,role);const old=good.requests.splice(0);
  good.nodes.get('refreshBtn').click();await auth(good,role);finish(good,role);await pause();old.forEach(r=>r.resolve({ok:false,status:500}));await pause();
  check(good.nodes.get(role==='admin'?'totalUsers':'deliveriesToday').textContent===(role==='admin'?'15':'3'),'Old refresh cannot override latest '+role);
  good.events.pagehide();check(good.nodes.get(role==='admin'?'totalUsers':'deliveriesToday').textContent==='Unavailable','Pagehide clears '+role);
  good.events.pageshow({persisted:true});check(good.events.reloaded,'BFCache revalidates '+role);
 }
 console.log('PASS: '+checks+' Week 8 frontend role/session/stale-refresh/error/zero/literal/chart/BFCache checks');
})().catch(e=>{console.error(e);process.exitCode=1;});
