'use strict';
const fs=require('node:fs'),{spawn,execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
const f=JSON.parse(fs.readFileSync('tmp/week6-alert-fixture.json','utf8'));assert.match(f.database,/^equipify_week4_test_[a-z0-9_]+$/);
const php=process.env.EQUIPIFY_TEST_PHP||'C:/xampp1/php/php.exe';
function worker(mode,id){
 const child=spawn(php,['backend/tests/week6_alert_worker.php',mode,String(id)]);let out='',err='',readyResolve;
 const ready=new Promise(r=>readyResolve=r),done=new Promise((resolve,reject)=>{const timer=setTimeout(()=>{child.kill();reject(Error('Race timed out'));},20000);child.stdout.on('data',s=>{out+=s;if(out.includes('READY\n'))readyResolve();});child.stderr.on('data',s=>err+=s);child.on('error',reject);child.on('close',code=>{clearTimeout(timer);code?reject(Error(err||out)):resolve(JSON.parse(out.trim().split('\n').pop()));});});return {child,ready,done};
}
(async()=>{
 let checks=0;
 const pair=[worker('check',f.races[0]),worker('check',f.races[0])];await Promise.all(pair.map(p=>p.ready));pair.forEach(p=>p.child.stdin.end('GO\n'));
 const results=await Promise.all(pair.map(p=>p.done));assert.deepEqual(results.map(r=>r.status).sort(),['created','duplicate']);checks++;
 const raced=[worker('check',f.races[1]),worker('cancel',f.races[1])];await Promise.all(raced.map(p=>p.ready));raced.forEach(p=>p.child.stdin.end('GO\n'));
 const r=await Promise.all(raced.map(p=>p.done));assert.ok(['created','not_late'].includes(r[0].status));assert.equal(r[1].delivery.status,'cancelled');checks+=2;
 execFileSync(php,['backend/tests/week6_alert_race_verify.php'],{stdio:'inherit'});
 console.log(`PASS: ${checks} real multi-process duplicate/cancellation race checks`);
})().catch(e=>{console.error(e);process.exitCode=1;});
