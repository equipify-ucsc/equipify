'use strict';
const {spawn,execFileSync}=require('node:child_process'),assert=require('node:assert/strict');
const php=process.env.EQUIPIFY_TEST_PHP||'C:/xampp1/php/php.exe';
function worker(job){let child=spawn(php,['backend/tests/week7_worker.php',JSON.stringify(job)]),out='',err='',start,fail;
 const ready=new Promise((resolve,reject)=>{start=resolve;fail=reject;});
 const done=new Promise((resolve,reject)=>{const timer=setTimeout(()=>{child.kill();reject(Error('Worker timeout'));},20000);child.stdout.on('data',s=>{out+=s;if(out.includes('READY\n'))start();});child.stderr.on('data',s=>err+=s);child.on('error',e=>{fail(e);reject(e);});child.on('close',code=>{clearTimeout(timer);if(code){const e=Error(err||out);fail(e);reject(e);}else resolve(JSON.parse(out.trim().split('\n').pop()));});});done.catch(()=>{});return {child,ready,done};}
async function pair(a,b){const jobs=[worker(a),worker(b)];await Promise.all(jobs.map(j=>j.ready));jobs.forEach(j=>j.child.stdin.end('GO\n'));return Promise.all(jobs.map(j=>j.done));}
(async()=>{let checks=0;
 let r=await pair({mode:'availability',driver:'driver_two'},{mode:'availability',driver:'driver_two'});assert.deepEqual(r.map(x=>x.status).sort(),[200,409]);checks++;
 r=await pair({mode:'availability',driver:'delivery_personnel'},{mode:'assign'});assert.deepEqual(r.map(x=>x.status).sort(),[200,409]);checks++;
 r=await pair({mode:'preference',enabled:false,version:0},{mode:'preference',enabled:false,version:0});assert.deepEqual(r.map(x=>x.status).sort(),[200,409]);checks++;
 r=await pair({mode:'preference',enabled:true,version:1},{mode:'message'});assert.ok(r.every(x=>x.status===200));checks++;
 execFileSync(php,['backend/tests/week7_race_verify.php'],{stdio:'inherit'});console.log(`PASS: ${checks} real multi-process availability/assignment/preference/message races`);
})().catch(e=>{console.error(e);process.exitCode=1;});
