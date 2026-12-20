const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const html=fs.readFileSync(__dirname+'/../../shades-booking-connector/includes/staging-reports/assets/reports.html','utf8');
const scripts=[...html.matchAll(/<script[^>]*>([\s\S]*?)<\/script>/g)].map(m=>m[1]);
const context={window:{},Date,console};vm.createContext(context);vm.runInContext(scripts[1],context);
const lib=context.window.SHADES_LIB;
const raw=JSON.parse(fs.readFileSync('/tmp/shades-report-fixture.json','utf8'));
const view=lib.view(raw,[],'2026-12-20',()=> 'day');
assert.equal(view.members[0].end,'2027-12-20');
assert.equal(view.bookings[0].price,11500); // cents, with no double VAT
const expiryTable=lib.get('members').make(view,null,false).tables.find(t=>t.name.includes('Membership expiry'));
assert.equal(expiryTable.rows[0][3],'20 Dec 2027');
assert.equal(view.activeOn('2026-12-20').length,1);
for(const report of lib.reports)assert.doesNotThrow(()=>report.make(view,null));
assert(!html.includes('window.SHADES_SAMPLE='));
assert(!html.includes("fetch('data.php'"));
assert(html.includes('window.SHADES_REPORTS_URL'));
assert(html.includes('unavailableReports[S.report]'));
console.log('Report calculations, all report builders, expiry and template transport checks passed.');
