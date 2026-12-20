<?php
const ABSPATH='/tmp/'; const MINUTE_IN_SECONDS=60;
function add_action(...$a) {} function add_filter(...$a) {} function get_current_user_id(){return 1;} function wp_salt($s){return 'fixture-only-test-key';} function wp_json_encode($v){return json_encode($v);} function set_transient($k,$v,$ttl){$GLOBALS['store'][$k]=$v;} function get_transient($k){return $GLOBALS['store'][$k]??false;} function delete_transient($k){unset($GLOBALS['store'][$k]);}
function is_wp_error($v){return false;} function wp_remote_retrieve_response_code($r){return $r['status'];} function wp_remote_retrieve_body($r){return json_encode($r['json']);}
function wp_remote_retrieve_cookies($r){return $r['cookies']??[];}
function wp_remote_request($url,$args){
 if (!empty($GLOBALS['deny_path']) && strpos($url,$GLOBALS['deny_path'])!==false) return ['status'=>401,'json'=>['Error'=>'Unable to access resource.']];
 if(strpos($url,'https://service.shades.orionstaging.dev/api/')!==0) throw new Exception('Non-staging request!');
 $path=explode('/api/',$url,2)[1];
 $map=[
 'Employee-Dashboard/Requests/Dashboard/FilterReservations.php'=>['Results'=>[['ID'=>1]],'Max Pages'=>1],
 'Employee-Dashboard/Requests/Reservations/GetReservationDetails.php?Reservation=1'=>['bookingID'=>1,'bookingDate'=>'2026-12-24','bookingSubmitted'=>'2026-12-20','bookingToDate'=>null,'bookingInvoice'=>null,'bookingType'=>'Beach','bookingState'=>0,'bookingTotal'=>115,'bookingRef'=>'','bookingGuests'=>[['Gender'=>'Male','Age'=>'30+','Email'=>'must-not-leak@example.com']]],
 'Employee-Dashboard/Requests/Memberships/GetActiveMembers.php'=>['Results'=>[['MembershipID'=>1]],'Max Pages'=>1],
 'Employee-Dashboard/Requests/Memberships/GetPendingMembers.php'=>['Results'=>[],'Max Pages'=>1],
 'Employee-Dashboard/Requests/Memberships/GetMembership.php?Membership=1'=>['tier'=>1,'state'=>7,'createdDate'=>'2026-12-20','issuedDate'=>'2026-12-20','issuedID'=>1,'referrer'=>'EMPLOYEE','hearAbout'=>'Other','members'=>[['IDNumber'=>'MUST-NOT-LEAK']]],
 'Employee-Dashboard/Requests/Management/GetConfig.php'=>[['Internal_Name'=>'MAX_GLAMP','Value'=>0]],
 'Employee-Dashboard/Requests/Management/GetClosedDates.php'=>[],
 'Employee-Dashboard/Requests/Invoices/GetInvoices.php'=>['Invoices'=>[['ID'=>1,'Date'=>'2026-12-20 14:21:49']]],
 'Employee-Dashboard/Requests/Invoices/GetInvoiceItems.php?Invoice=1'=>['ID'=>1,'UUID'=>'fixture','Date'=>'2026-12-20 14:21:49','State'=>0,'Company'=>null,'Items'=>[['ItemId'=>1,'Type'=>0,'Name'=>'CUSTOM SALE','Description'=>'STAGING TEST','Units'=>2,'Price'=>20,'VAT'=>3,'Agent'=>1]]]
 ];
 if(!isset($map[$path])) throw new Exception('Unexpected path '.$path); return ['status'=>200,'json'=>$map[$path]];
}
require __DIR__.'/../../shades-booking-connector/includes/staging-reports/shades-staging-reports.php';
function check($condition,$message){if(!$condition)throw new Exception($message);}
Shades_Staging_Reports::session(['fixture'=>'cookie']);
check(strpos(serialize($GLOBALS['store']),'cookie')===false,'Session plaintext leaked');
check(Shades_Staging_Reports::expiry('2026-12-20',1)==='2027-12-20','Annual expiry');
check(Shades_Staging_Reports::expiry('2026-12-20',8)==='2027-03-24','94 day expiry');
check(Shades_Staging_Reports::expiry('1900-01-01',1)===null,'Pending expiry must be absent');
check(Shades_Staging_Reports::expiry('2026-02-30',1)===null,'Invalid date');
foreach(['Memberships/PutMembership.php','Invoices/PutInvoice.php','Reservations/PutReservationDetails.php'] as $p)check(!Shades_Staging_Reports::allowed('Employee-Dashboard/Requests/'.$p,'POST'),'Mutation allowed');
check(Shades_Staging_Reports::cookie_map([(object)['name'=>'ShadesUID','value'=>1], (object)['name'=>'ShadesSession','value'=>'fixture']])===['ShadesUID'=>'1','ShadesSession'=>'fixture'],'Cookie objects and numeric UID normalization');
$GLOBALS['deny_path']='Management/GetConfig.php';
try { Shades_Staging_Reports::fetch('Management/GetConfig.php'); } catch (RuntimeException $e) {}
check(Shades_Staging_Reports::session()===['fixture'=>'cookie'],'Forbidden section erased the session');
check((bool)get_transient(Shades_Staging_Reports::key().'_error'),'Forbidden section not explained');
unset($GLOBALS['deny_path']);
$d=Shades_Staging_Reports::collect('2026-12-01','2026-12-31');
check(count($d['members'])===1 && $d['members'][0][9]==='2027-12-20','Member mapping');
check($d['lines'][0][9]===20.0 && $d['lines'][0][8]===2,'Extended custom sale amount');
check($d['lines'][0][11]===null,'Payment must remain unavailable');
check($d['bookings'][0][6]===115.0,'Gross booking total must not be taxed twice');
check(strpos(json_encode($d),'MUST-NOT-LEAK')===false && strpos(json_encode($d),'must-not-leak')===false,'Personal data leaked');
check(isset($d['unavailableReports']['giveaway'],$d['unavailableReports']['closing']),'Missing report protection');
file_put_contents('/tmp/shades-report-fixture.json',json_encode($d));
echo "Reports mapping, expiry, privacy, session encryption and staging allowlist checks passed.\n";
