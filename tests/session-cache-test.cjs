const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),{webcrypto}=require('node:crypto');
const code=fs.readFileSync(__dirname+'/../shades-booking-connector/assets/connector.js','utf8');
function setup({always=false,codeName='session',failSession=false}={}){
 let sessions=0;const calls=[],attempts={};
 const ctx={window:{crypto:webcrypto},crypto:webcrypto,Uint8Array,TextEncoder,FormData:class{},ShadesBookingConfig:{root:'https://wordpress.invalid/wp-json/shades-booking/v1/'},document:{addEventListener(){}},fetch:async(url,o)=>{
  calls.push({url,o});if(new URL(url).pathname.endsWith('/session')){sessions++;if(failSession)throw Error('No connection');return {ok:true,json:async()=>({token:'token-'+sessions})};}
  const path=new URL(url).pathname;attempts[path]=(attempts[path]||0)+1;
  const denied=always||o.headers['X-Shades-Token']==='token-1';return {ok:!denied,status:denied?403:200,json:async()=>denied?{code:codeName,message:'Session expired'}:{Result:'Available'}};
 }};vm.runInNewContext(code,ctx);return {api:ctx.window.ShadesBooking,calls,get sessions(){return sessions;}};
}
(async()=>{
 const operations=[a=>a.availability('visit',{}),a=>a.availability('stay',{}),a=>a.quote({}),a=>a.stayQuote({}),a=>a.calendar(['2027-01-06'],2),a=>a.stayCalendar(['2027-01-06'],2,'glamp-1',1),a=>a.membership('prices')];
 for(const op of operations){const t=setup();assert.equal((await op(t.api)).Result,'Available');assert.equal(t.sessions,2);assert.equal(t.calls.length,4);const sessions=t.calls.filter(c=>new URL(c.url).pathname.endsWith('/session'));assert.notEqual(sessions[0].url,sessions[1].url);assert.ok(sessions.every(c=>new URL(c.url).searchParams.get('_shades_session')&&c.o.cache==='no-store'&&c.o.credentials==='same-origin'));}
 const concurrent=setup();await Promise.all(operations.map(op=>op(concurrent.api)));assert.equal(concurrent.sessions,2,'parallel reads share one refreshed session');
 for(const op of operations){const t=setup({always:true});await assert.rejects(op(t.api),e=>e.status===403);assert.equal(t.sessions,2,'read retries once only');}
 const other=setup({codeName:'permission'});await assert.rejects(other.api.quote({}));assert.equal(other.calls.length,2,'non-session errors are not retried');
 const mutations=[a=>a.create('visit',{},'stable-key-001'),a=>a.create('stay',{},'stable-key-001'),a=>a.hotelRequest({},'stable-key-001'),...['login','register','logout','create'].map(action=>a=>a.membership(action,{},'stable-key-001'))];
 for(const op of mutations){const t=setup();await assert.rejects(op(t.api),e=>e.status===403);assert.equal(t.sessions,1);assert.equal(t.calls.length,2,'writes are never repeated automatically');}
 const failed=setup({failSession:true});await assert.rejects(failed.api.quote({}));await assert.rejects(failed.api.quote({}));assert.equal(failed.sessions,2,'failed session is retryable on a later user action');assert.equal(failed.calls.length,2);
 console.log('Passed cache/session regression checks: unique session URLs, parallel refresh, bounded read retries, retained CSRF headers, zero automatic mutation retries. Stub transport only.');
})().catch(e=>{console.error(e);process.exitCode=1;});
