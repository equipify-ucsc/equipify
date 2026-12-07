/* Real separate-process tests against guarded synthetic accounts only. */
'use strict';
const {spawn}=require('node:child_process'),assert=require('node:assert/strict'),crypto=require('node:crypto');
const {setTimeout:pause}=require('node:timers/promises');
let checks=0;
function check(value,label){assert.ok(value,label);checks++;}
function worker(job){
 const child=spawn(process.env.EQUIPIFY_TEST_PHP||'C:/xampp1/php/php.exe',['backend/tests/integration_stage6_worker.php',Buffer.from(JSON.stringify(job)).toString('base64')],{env:{...process.env,EQUIPIFY_DB_PORT:'13307',EQUIPIFY_MAIL_ENABLE_SEND:'0',EQUIPIFY_SENDMAIL_EXE:''}});
 let output='',error='',readyResolve;const ready=new Promise(r=>readyResolve=r);
 const done=new Promise((resolve,reject)=>{const timer=setTimeout(()=>{child.kill();reject(Error('Worker timeout '+JSON.stringify(job)));},15000);child.stdout.on('data',b=>{output+=b;if(output.includes('READY'))readyResolve();});child.stderr.on('data',b=>error+=b);child.on('error',reject);child.on('exit',code=>{clearTimeout(timer);code===0?resolve(output):reject(Error(error+output));});});
 return {child,ready,done,output:()=>output};
}
function result(output){return JSON.parse(output.split('RESULT ')[1].trim());}
async function call(job){return result(await worker(job).done);}
(async()=>{
 const pair=await call({op:'pair'});
 const [a,b]=await Promise.all([worker({op:'start',id:pair.customer,role:'customer',target:pair.renting_party}).done,worker({op:'start',id:pair.renting_party,role:'renting_party',target:pair.customer}).done]);
 check(result(a).conversation_id===result(b).conversation_id,'Reverse starts share one real conversation');check(Number(result(a).created)+Number(result(b).created)===1,'Exactly one concurrent start creates');
 const before=await call({op:'counts'}),key=crypto.randomBytes(32).toString('hex');
 const [one,two]=await Promise.all([worker({op:'send',key}).done,worker({op:'send',key}).done]);
 check(result(one).message_id===result(two).message_id,'Concurrent retry persists once');const after=await call({op:'counts'});check(after.messages===before.messages+1 && after.notifications===before.notifications+1,'Exactly one message and notification');
 for(const [role,status,op] of [['customer','suspended','send'],['renting_party','banned','send'],['customer','banned','read']]){
  const before=await call({op:'counts'}),holder=worker({op:'hold',role,status});await holder.ready;
  const pending=worker({op,key:crypto.randomBytes(32).toString('hex')});await pause(300);check(!pending.output().includes('RESULT') && !pending.output().includes('REJECT'),'Operation waits for account transaction');
  holder.child.stdin.write('commit\n');await holder.done;check((await pending.done).includes('REJECT 403'),'Committed revocation checked inside lock');await call({op:'restore',role});
  const after=await call({op:'counts'});check(after.messages===before.messages && after.notifications===before.notifications,'Revoked operation writes nothing');
 }
 console.log('PASS: '+checks+' Stage 6 process-race and actor/recipient revocation checks');
})().catch(e=>{console.error(e);process.exitCode=1;});
