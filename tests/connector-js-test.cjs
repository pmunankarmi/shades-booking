const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const { webcrypto } = require('node:crypto');
const calls = [];
let next = {ok: true, status: 201, data: {Created: 12345}};
let listener;
const context = {
  window: {}, crypto: webcrypto, Uint8Array, TextEncoder, Error, JSON, Number,
  WeakSet, Array, Promise,
  ShadesBookingConfig: {root: 'https://wp.example/wp-json/shades-booking/v1/'},
  document: {addEventListener(name, fn) { listener = fn; }},
  fetch: async (url, options) => {
    calls.push({url, options});
    if (new URL(url).pathname.endsWith('/session')) return {ok: true, json: async () => ({token: 'signed-token'})};
    return {ok: next.ok, status: next.status, json: async () => next.data};
  }
};
vm.createContext(context);
vm.runInContext(fs.readFileSync(__dirname + '/../shades-booking-connector/assets/connector.js', 'utf8'), context);
(async () => {
  const api = context.window.ShadesBooking;
  assert.equal(typeof listener, 'function');
  assert.match(api.newKey(), /^[a-f\d-]{16,80}$/i);
  await assert.rejects(api.create('visit', {}, ''), /submission key/);
  const result = await api.create('visit', {agreement: true}, 'stable-request-key-001');
  assert.equal(result.Created, 12345);
  assert.equal(calls[1].options.headers['Idempotency-Key'], 'stable-request-key-001');
  assert.equal(calls[1].options.headers['X-Shades-Token'], 'signed-token');
  assert.equal(calls[1].options.credentials, 'same-origin');
  assert.equal(JSON.parse(calls[1].options.body).agreement, true);
  next = {ok: true, status: 200, data: {Result: 'Available'}};
  assert.equal((await api.availability('stay', {SearchGuests: 2})).Result, 'Available');
  assert.equal(calls.at(-1).url, 'https://wp.example/wp-json/shades-booking/v1/stay/availability');
  assert.equal(calls.filter(call => new URL(call.url).pathname.endsWith('/session')).length, 1);
  next = {ok: false, status: 422, data: {code: 'booking_rejected', message: 'Date unavailable'}};
  await assert.rejects(api.create('visit', {}, 'stable-request-key-001'), error => error.status === 422 && error.code === 'booking_rejected');
  await assert.rejects(api.availability('unknown', {}), /Unknown booking type/);
  next = {ok:true,status:200,data:{SearchGuests:2,Dates:{'2027-01-07':'Unavailable'}}};
  const calendar=await api.calendar(['2027-01-07'],2);
  assert.equal(calendar.Dates['2027-01-07'],'Unavailable');
  assert.equal(calls.at(-1).url,'https://wp.example/wp-json/shades-booking/v1/visit/calendar');
  assert.equal(JSON.parse(calls.at(-1).options.body).SearchGuests,2);
  next={ok:true,status:200,data:{price:1148.94,vatAmount:172.34,municipalityFeeAmount:28.72,totalWithTaxes:1350}};
  const stayQuote=await api.stayQuote({SearchType:'glamp-1',SearchDateStart:'2026-12-24',SearchDateEnd:'2026-12-25',SearchGuests:2});
  assert.equal(stayQuote.totalWithTaxes,1350);
  assert.equal(calls.at(-1).url,'https://wp.example/wp-json/shades-booking/v1/stay/quote');
  assert.equal(calls.at(-1).options.headers['X-Shades-Token'],'signed-token');
  assert.equal(calls.at(-1).options.headers['Idempotency-Key'],undefined);
  next={ok:true,status:200,data:{SearchType:'glamp-1',Nights:2,SearchGuests:2,Dates:{'2027-01-07':'Available'}}};
  const stayCalendar=await api.stayCalendar(['2027-01-07'],2,'glamp-1',2);
  assert.equal(stayCalendar.Nights,2);
  assert.equal(calls.at(-1).url,'https://wp.example/wp-json/shades-booking/v1/stay/calendar');
  assert.equal(JSON.parse(calls.at(-1).options.body).SearchType,'glamp-1');
  assert.equal(JSON.parse(calls.at(-1).options.body).Nights,2);
  await assert.rejects(api.hotelRequest({}, ''), /stable hotel request key/);
  next={ok:true,status:201,data:{HotelRequest:72,status:'pending_confirmation',destination:'wordpress'}};
  const hotel=await api.hotelRequest({SearchType:'hotel-2',agreement:true},'stable-hotel-key-001');
  assert.equal(hotel.HotelRequest,72);assert.equal(hotel.Created,undefined);
  assert.equal(calls.at(-1).url,'https://wp.example/wp-json/shades-booking/v1/stay/hotel-request');
  assert.equal(calls.at(-1).options.headers['Idempotency-Key'],'stable-hotel-key-001');
  assert.equal(calls.at(-1).options.headers['X-Shades-Token'],'signed-token');
  assert.equal(calls.at(-1).options.credentials,'same-origin');
  // Native custom-form submission must also work on HTTP Local app domains.
  context.crypto = {getRandomValues: bytes => webcrypto.getRandomValues(bytes)};
  context.CustomEvent = class { constructor(name, options) { this.type = name; this.detail = options.detail; } };
  context.FormData = class { constructor() { return [['SearchDate','2027-01-07'],['TimeSlot','Before6PM'],['GuestData','[]'],['agreement','1']]; } };
  const output = {setAttribute() {}, textContent:''};
  const form = {dataset:{shadesBooking:'visit'}, matches:() => true, reportValidity:() => true,
    querySelector:() => output, querySelectorAll:() => [], setAttribute() {}, removeAttribute() {}, dispatchEvent() {}};
  next = {ok:false,status:502,data:{code:'uncertain',message:'Please check before retrying'}};
  await listener({target:form,preventDefault() {}});
  const firstKey=calls.at(-1).options.headers['Idempotency-Key'];
  assert.match(firstKey,/^[a-f\d-]{16,80}$/i);
  await listener({target:form,preventDefault() {}});
  assert.equal(calls.at(-1).options.headers['Idempotency-Key'],firstKey);
  assert.equal(output.textContent,'Please check before retrying');
  console.log('Passed JavaScript transport checks; no external HTTP calls made.');
})().catch(error => { console.error(error); process.exitCode = 1; });
