<?php
// Local PHP HTTP test only. No external network function is used; proxy HTTP is stubbed.
if (PHP_SAPI !== 'cli-server') exit;
ob_start(); require __DIR__ . '/membership-test.php'; ob_end_clean();
$GLOBALS['transients']=array(); $GLOBALS['member_calls']=array();
member_response(array('Success'=>'Auth'),200,$cookies);
$login=Shades_Booking_Membership::handle(new Membership_Request($credentials),'login');
check($login['ok']===true,'fixture login mocked');
$price=array('status'=>200,'body'=>json_encode(array('currency'=>'SAR','packages'=>array($package))));
$created=array('status'=>200,'body'=>json_encode(array('MembershipID'=>777,'Success'=>'Created membership')));
$GLOBALS['member_queue']=array($price,$created);
$request=new Membership_Request($_POST,array(),$_FILES);
$result=Shades_Booking_Membership::handle($request,'create');
check($result instanceof WP_REST_Response && $result->data['Created']===777,'real local multipart upload reaches mocked service and normalizes reference');
$call=end($GLOBALS['member_calls']);
check(strpos($call[1]['body'],'name="PrimaryPicture"; filename="photo.png"')!==false,'multipart photo attached with safe generated name');
check(strpos($call[1]['body'],'name="Guests"')!==false,'guest JSON attached');
check($call[1]['cookies']['ShadesUID']==='42','visitor account cookie forwarded only to staging');
$GLOBALS['member_queue']=array($price);
$repeat=Shades_Booking_Membership::handle($request,'create');
check($repeat['Created']===777,'same key replays stored reference');
check(count(array_filter($GLOBALS['member_calls'],function($c){return strpos($c[0],'CreateMembership')!==false;}))===1,'replay never sends second application');
$GLOBALS['member_queue']=array($price);
$other=new Membership_Request($_POST,array('Idempotency-Key'=>'different-request-key-123'),$_FILES);
check(Shades_Booking_Membership::handle($other,'create')->code==='membership_uncertain','same application with another key blocked');
// Different payload: simulate ambiguous upstream failure and ensure it cannot be resent.
$_POST['Referrer']='Changed test referrer';
$ambiguous=new Membership_Request($_POST,array('Idempotency-Key'=>'ambiguous-request-key-123'),$_FILES);
$GLOBALS['member_queue']=array($price,array('status'=>500,'body'=>'not-json'));
check(Shades_Booking_Membership::handle($ambiguous,'create')->code==='membership_uncertain','ambiguous application result reported');
$GLOBALS['member_queue']=array($price);
check(Shades_Booking_Membership::handle($ambiguous,'create')->code==='membership_uncertain','ambiguous request remains locked');
$stored=serialize(array($GLOBALS['transients'],$GLOBALS['options']));
check(strpos($stored,'FixtureForename')===false && strpos($stored,'fixture-identity')===false,'identity and names not retained in proxy storage');
header('Content-Type: application/json'); echo json_encode(array('ok'=>true,'mockReference'=>777,'externalRequests'=>0));
