<?php
// All upstream requests are stubbed. No account/application is sent to a real service.
require __DIR__.'/membership-test.php';
function catalogue_card($tier,$duration,$amount,$mobile=false) {
    return '<div class="'.($mobile?'members-block-mobile':'members-block').'"><div class="members-price">'.$amount.' SAR</div><div class="btn-main"><a href="index.php?view=member-apply&amp;tier='.$tier.'&amp;duration='.$duration.'">Apply Now</a></div></div>';
}
$html=catalogue_card(1,12,'12,000').catalogue_card(1,12,'12,000',true).catalogue_card(2,12,'24,000').catalogue_card(3,12,'42,000').catalogue_card(1,6,'8,000').catalogue_card(2,6,'16,000').catalogue_card(3,6,'26,000').catalogue_card(11,12,'16,500');
$parsed=Shades_Membership_Catalogue::parse($html);
check(!is_wp_error($parsed)&&count($parsed['packages'])===7,'seven published plans parsed; matching mobile duplicate collapsed');
check(array_column($parsed['packages'],'price','package')===array(1=>12000.0,2=>24000.0,3=>42000.0,4=>8000.0,5=>16000.0,6=>26000.0,11=>16500.0),'published six/twelve-month mapping, including gentlemen');
check($parsed['packages'][3]['servicePackage']===1 && $parsed['packages'][3]['months']===6,'display package is not confused with live service tier/duration');
check(is_wp_error(Shades_Membership_Catalogue::parse($html.catalogue_card(1,12,'13,000',true))),'conflicting mobile prices fail closed');
check(is_wp_error(Shades_Membership_Catalogue::parse(catalogue_card(1,12,'0'))),'zero price fails closed');
check(is_wp_error(Shades_Membership_Catalogue::parse('<html>Changed markup</html>')),'changed markup has no hardcoded fallback');
check(count(Shades_Membership_Catalogue::parse($html.'<!--'.catalogue_card(1,3,'5,000').'-->')['offers'])===7,'commented plans are not published offers');
$GLOBALS['transients']=array();$GLOBALS['member_calls']=array();
$GLOBALS['options'][Shades_Booking_Connector::OPTION]=array('enabled'=>true,'target'=>'staging','base'=>Shades_Booking_Connector::STAGING_BASE,'membership_source'=>'live','membership_preview'=>true);
$GLOBALS['member_response']=array('body'=>$html,'status'=>200);
$prices=Shades_Booking_Membership::handle(new Membership_Request(),'prices');
check(count($prices['packages'])===7 && $prices['readOnly']===true && $prices['applicationEnabled']===false,'live preview returns published prices and pause flags');
check($GLOBALS['member_calls'][0][0]===Shades_Membership_Catalogue::URL && $GLOBALS['member_calls'][0][1]['method']==='GET','live catalogue uses exact original GET URL');
check(Shades_Booking_Connector::options()['base']===Shades_Booking_Connector::STAGING_BASE,'membership source does not change visit/stay base');
Shades_Booking_Membership::handle(new Membership_Request(),'prices');
check(count($GLOBALS['member_calls'])===1,'successful live catalogue cached');
$credentials=array('Username'=>'fixture@example.invalid','Password'=>'Mock-only-password1!','PasswordConfirm'=>'Mock-only-password1!');
foreach(array('login','register','create') as $action)check(Shades_Booking_Membership::handle(new Membership_Request($credentials),$action)->code==='membership_preview','preview prevents '.$action);
check(count($GLOBALS['member_calls'])===1,'preview sends no account/application requests');
$GLOBALS['options'][Shades_Booking_Connector::OPTION]['membership_preview']=false;
$sab=array((object)array('name'=>'SABSession','value'=>str_repeat('b',32)),(object)array('name'=>'SABUID','value'=>'84'),(object)array('name'=>'ShadesUID','value'=>'ignore'));
member_response(array('Success'=>'Auth'),200,$sab);
$r=Shades_Booking_Membership::handle(new Membership_Request($credentials),'login');
check($r['ok']===true,'mocked original account response accepted');
$last=end($GLOBALS['member_calls']);
check($last[0]===Shades_Booking_Connector::BASE.'Authentication/Requests/RequestLogin.php','existing live login endpoint used');
check(!isset($last[1]['body']['Customer']) && $last[1]['cookies']===array(),'no staging-only login flag or old cookies sent');
Shades_Booking_Membership::handle(new Membership_Request($credentials),'register');
$last=end($GLOBALS['member_calls']);
check($last[0]===Shades_Booking_Connector::BASE.'Authentication/Requests/RequestRegister.php','existing live registration endpoint used');
check(array_keys($last[1]['body'])===array('Username','Password','PasswordConfirm','Marketing'),'exact original registration fields');
$before=count($GLOBALS['member_calls']);
check(Shades_Booking_Membership::handle(new Membership_Request(),'create')->code==='membership_live_contract','unverified live duration contract blocks submission');
check(count($GLOBALS['member_calls'])===$before,'paused live application never reaches service');
$GLOBALS['options'][Shades_Booking_Connector::OPTION]['membership_source']='follow';
check(Shades_Booking_Membership::handle(new Membership_Request(array('agreement'=>'true')),'create')->code==='membership_login','live account cookies cannot leak into staging');
echo "Live membership catalogue, original account mappings, service isolation and no-submission guards passed. All upstream HTTP mocked.\n";
