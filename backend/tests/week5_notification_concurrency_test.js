'use strict';
const fs=require('fs'),{spawn}=require('child_process');
const fixture=JSON.parse(fs.readFileSync('tmp/week5-fixture.json','utf8'));
if(!/^equipify_week4_test_[a-z0-9_]+$/.test(fixture.database))throw Error('Synthetic DB required');
const php=process.env.EQUIPIFY_TEST_PHP||'C:/xampp1/php/php.exe';
function worker(job){
  const child=spawn(php,['backend/tests/week5_worker.php',fixture.database,Buffer.from(JSON.stringify(job)).toString('base64')],{env:{...process.env,EQUIPIFY_DB_PORT:'13307',EQUIPIFY_MAIL_ENABLE_SEND:'0'}});
  let output='',error='',readyResolve;const ready=new Promise(resolve=>readyResolve=resolve);
  const done=new Promise((resolve,reject)=>{
    const timeout=setTimeout(()=>{child.kill();reject(Error('Worker timed out'));},20000);
    child.stdout.on('data',chunk=>{output+=chunk;if(output.includes('READY\n'))readyResolve();});
    child.stderr.on('data',chunk=>error+=chunk);child.on('error',reject);
    child.on('close',code=>{clearTimeout(timeout);if(code!==0)reject(Error(error||output));else resolve(JSON.parse(output.trim().split('\n').pop()));});
  });return {child,ready,done};
}
(async()=>{
  let checks=0;
  for(const [index,action] of ['escalated','notification_replay'].entries()){
    const id=fixture.notification_races[index];
    const a=worker({id,actor:fixture.ids.admin,action});
    const b=worker({id,actor:fixture.ids.admin_peer,action});
    await Promise.race([Promise.all([a.ready,b.ready]),new Promise((_,reject)=>setTimeout(()=>reject(Error('Ready timeout')),15000))]);
    a.child.stdin.end('GO\n');b.child.stdin.end('GO\n');
    const results=await Promise.all([a.done,b.done]);
    if(results.map(r=>r.status).sort().join(',')!==(index===0?'200,409':'200,200'))throw Error('Expected one winner and one stale conflict: '+JSON.stringify(results));checks++;
    if(results.find(r=>r.status===200).version!==(index===0?1:0))throw Error('Version advanced incorrectly');checks++;
  }
  require('child_process').execFileSync(php,['backend/tests/week5_notification_race_verify.php'],{stdio:'inherit',env:{...process.env,EQUIPIFY_DB_PORT:'13307',EQUIPIFY_MAIL_ENABLE_SEND:'0'}});
  console.log(`PASS: ${checks} Prompt 6 escalation/replay process-race checks`);
})().catch(error=>{console.error(error);process.exitCode=1;});
