const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
let fetchCalendar;
const context = {window:{ShadesBooking:{calendar:(...args)=>fetchCalendar(...args)}}, document:{documentElement:{lang:'en'}}, setTimeout, clearTimeout};
vm.createContext(context);
vm.runInContext(fs.readFileSync(__dirname+'/../shades-booking-connector/assets/visit-calendar.js','utf8'),context);
const Store=context.window.ShadesVisitAvailabilityStore;
const Calendar=context.window.ShadesVisitCalendar;
const date='2027-01-07';
function response(dates,guests,status='Available') { return {SearchGuests:guests,Dates:Object.fromEntries(dates.map(date=>[date,status]))}; }
const flush=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
  let count=0, now=0;
  const store=new Store(async(dates,guests)=>{count++;return response(dates,guests);},()=>now);
  assert.equal((await store.get([date],1))[date],'Available');
  await store.get([date],1); assert.equal(count,1);
  await store.get([date],2); assert.equal(count,2);
  now=30001; await store.get([date],1); assert.equal(count,3);
  await store.get([date],0); assert.equal(count,3);
  store.clear(); await store.get([date],1); assert.equal(count,4);

  let active=0,maximum=0,batches=0;
  const queued=new Store(async(dates,guests)=>{
    assert.ok(dates.length<=7);batches++;active++;maximum=Math.max(maximum,active);
    await flush(); active--;return response(dates,guests);
  });
  const many=Array.from({length:28},(_,i)=>'2027-01-'+String(i+1).padStart(2,'0'));
  await Promise.all([queued.get(many,1),queued.get(many,1)]);
  assert.equal(batches,4);assert.equal(maximum,2);

  let attempts=0;
  const failing=new Store(async(dates,guests)=>{attempts++;if(attempts===1)throw new Error('Offline');return response(dates,guests);});
  assert.equal((await failing.get([date],1))[date],'Error');
  assert.equal((await failing.get([date],1))[date],'Available');
  const mismatch=new Store(async dates=>response(dates,99));
  assert.equal((await mismatch.get([date],1))[date],'Error');

  let finishOld;
  fetchCalendar=(dates,guests)=>guests===1?new Promise(resolve=>{finishOld=()=>resolve(response(dates,guests,'Unavailable'));}):Promise.resolve(response(dates,guests,guests===3?'Unavailable':'Available'));
  const root={innerHTML:'',classList:{add(){}},addEventListener(){},removeEventListener(){}};
  let invalid=0;
  const calendar=new Calendar(root,{min:date,max:'2027-01-08',guests:1,selected:date,onInvalidSelection:()=>invalid++});
  await flush();assert.match(root.innerHTML,/Checking dates for 1 guest/);
  calendar.setGuests(2);assert.equal(calendar.isAvailable(date),false);assert.match(root.innerHTML,/Checking dates for 2 guests/);
  await calendar.load();assert.equal(calendar.isAvailable(date),true);
  finishOld();await flush();await flush();
  assert.equal(calendar.isAvailable(date),true);assert.equal(invalid,0);
  calendar.setGuests(3);await calendar.load();assert.equal(calendar.selected,null);assert.equal(invalid,1);
  assert.match(root.innerHTML,/Sold out/);
  assert.match(root.innerHTML,/data-date="2027-01-07"[^>]* disabled/);
  fetchCalendar=()=>Promise.reject(new Error('Offline'));
  calendar.setGuests(4);await calendar.load();assert.match(root.innerHTML,/Retry availability/);assert.equal(calendar.isAvailable(date),false);
  calendar.setGuests(0);await calendar.load();assert.match(root.innerHTML,/Choose guests to check availability/);
  calendar.destroy();
  console.log('Passed calendar caching, concurrency, failure, guest-count and stale-response checks; no external HTTP calls made.');
})().catch(error=>{console.error(error);process.exitCode=1;});
