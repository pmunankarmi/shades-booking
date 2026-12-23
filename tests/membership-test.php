<?php
// All upstream HTTP is stubbed, including successful account/application responses.
require __DIR__ . '/connector-test.php';
function wp_safe_remote_request($url,$args) {
    check($url===Shades_Membership_Catalogue::URL || strpos($url,Shades_Booking_Membership::live()?Shades_Booking_Connector::BASE:Shades_Booking_Connector::STAGING_BASE)===0,'membership only contacts the fixed selected service or original catalogue');
    check($args['redirection']===0 && $args['sslverify']===true,'no redirects and TLS verified');
    $GLOBALS['member_calls'][]=array($url,$args);
    return !empty($GLOBALS['member_queue']) ? array_shift($GLOBALS['member_queue']) : $GLOBALS['member_response'];
}
function wp_remote_retrieve_cookies($response) { return $response['cookies'] ?? array(); }
class Membership_Request extends Request {
    private $input, $headers, $files;
    function __construct($input=array(),$headers=array(),$files=array()) {
        $this->input=$input; $this->files=$files;
        $this->headers=array_merge(array('X-Shades-Token'=>hash_hmac('sha256',$_COOKIE['shades_booking_session'],wp_salt('auth')),'Idempotency-Key'=>'membership-test-key-0001'),$headers);
    }
    function get_header($name) { return $this->headers[$name] ?? ''; }
    function get_json_params() { return $this->input; }
    function get_body_params() { return $this->input; }
    function get_file_params() { return $this->files; }
    function get_body() { return json_encode($this->input); }
}
$v='membership-test.'.(time()+86400);
$_COOKIE['shades_booking_session']=$v.'.'.hash_hmac('sha256',$v,wp_salt('nonce'));
$GLOBALS['options'][Shades_Booking_Connector::OPTION]=array('enabled'=>true,'target'=>'staging','base'=>Shades_Booking_Connector::STAGING_BASE);
$GLOBALS['transients']=array(); $GLOBALS['member_calls']=array();
function member_response($body,$status=200,$cookies=array()) { $GLOBALS['member_response']=array('body'=>json_encode($body),'status'=>$status,'cookies'=>$cookies); }
$package=array('package'=>1,'price'=>12000,'months'=>12,'members'=>1);
member_response(array('currency'=>'SAR','packages'=>array($package)));
$r=Shades_Booking_Membership::handle(new Membership_Request(),'prices');
check($r['packages'][0]['price']===12000.0,'authoritative membership price returned');
check($GLOBALS['member_calls'][0][1]['method']==='GET','upstream pricing read only');
foreach (array(0,-1,'not-a-price') as $bad) {
    $p=$package; $p['price']=$bad; member_response(array('currency'=>'SAR','packages'=>array($p)));
    check(is_wp_error(Shades_Booking_Membership::handle(new Membership_Request(),'prices')),'invalid rates never fall back to demo');
}
$p=$package;$p['package']=11;member_response(array('currency'=>'SAR','packages'=>array($p)));
check(is_wp_error(Shades_Booking_Membership::handle(new Membership_Request(),'prices')),'unsupported package11 rejected');
member_response(array('currency'=>'SAR','packages'=>array($package,$package)));
check(is_wp_error(Shades_Booking_Membership::handle(new Membership_Request(),'prices')),'duplicate package rejected');
member_response(array('Error'=>'Endpoint not found'),404);
$GLOBALS['options'][Shades_Booking_Connector::OPTION]['membership_preview']=false;
check(Shades_Booking_Membership::handle(new Membership_Request(),'prices')->code==='membership_prices','missing price route fails closed');
$GLOBALS['options'][Shades_Booking_Connector::OPTION]['membership_preview']=true;
$before=count($GLOBALS['member_calls']);
$GLOBALS['options'][Shades_Booking_Connector::OPTION]['target']='live';
check(is_wp_error(Shades_Booking_Membership::handle(new Membership_Request(),'login')),'live target refused');
check(count($GLOBALS['member_calls'])===$before,'live target makes no request');
$GLOBALS['options'][Shades_Booking_Connector::OPTION]['target']='staging';
$GLOBALS['options'][Shades_Booking_Connector::OPTION]['base']='https://unexpected.example/api/';
check(is_wp_error(Shades_Booking_Membership::handle(new Membership_Request(),'prices')),'custom host refused');
$GLOBALS['options'][Shades_Booking_Connector::OPTION]['base']=Shades_Booking_Connector::STAGING_BASE;
check(is_wp_error(Shades_Booking_Membership::handle(new Membership_Request(array(),array('X-Shades-Token'=>'wrong')),'prices')),'cross-session token refused');
check(is_wp_error(Shades_Booking_Membership::handle(new Membership_Request(array(),array('Content-Length'=>18*1024*1024)),'create')),'oversize body refused');
$credentials=array('Username'=>'test@example.invalid','Password'=>'Mock-Only-password1!');
check(is_wp_error(Shades_Booking_Membership::handle(new Membership_Request($credentials),'register')),'confirmation required');
$cookies=array((object)array('name'=>'ShadesSession','value'=>str_repeat('a',64)),(object)array('name'=>'ShadesUID','value'=>'42'),(object)array('name'=>'unrelated','value'=>'ignore'));
member_response(array('Success'=>'Auth'),200,$cookies);
$r=Shades_Booking_Membership::handle(new Membership_Request($credentials),'login');
check($r['ok']===true,'mock login succeeds');
$last=end($GLOBALS['member_calls']);
check($last[1]['cookies']===array(),'fresh auth never forwards old/staff cookies');
check($last[1]['body']['Customer']==='on' && $last[1]['body']['Remember']==='','customer flag and bounded session');
$saved=serialize($GLOBALS['transients']);
check(strpos($saved,$credentials['Password'])===false && strpos($saved,str_repeat('a',64))===false,'credentials not saved, session encrypted');
$other=$_COOKIE['shades_booking_session'];
$v='different-visitor.'.(time()+86400);$_COOKIE['shades_booking_session']=$v.'.'.hash_hmac('sha256',$v,wp_salt('nonce'));
$r=Shades_Booking_Membership::handle(new Membership_Request(array('agreement'=>'true')),'create');
check($r->code==='membership_login','another visitor cannot use account cookies');
$_COOKIE['shades_booking_session']=$other;
$r=Shades_Booking_Membership::handle(new Membership_Request(array()),'create');
check($r->code==='agreement','consent required before application');
$r=Shades_Booking_Membership::handle(new Membership_Request(array('agreement'=>'true','Package'=>array(),'Guests'=>'[]')),'create');
check($r->code==='membership_fields','malformed arrays rejected safely');
$credentials['PasswordConfirm']=$credentials['Password'];
member_response(array('Success'=>'Auth'),200,$cookies);
$r=Shades_Booking_Membership::handle(new Membership_Request($credentials),'register');
check($r['ok']===true,'mock registration succeeds');
check(strpos(end($GLOBALS['member_calls'])[0],'RequestRegister.php')!==false,'ZIP registration route used');
$r=Shades_Booking_Membership::handle(new Membership_Request(),'logout');
check($r['ok']===true,'local session logout succeeds');
check(Shades_Booking_Membership::handle(new Membership_Request(array('agreement'=>'true')),'create')->code==='membership_login','logout removes proxy session');
member_response(array('Success'=>'Auth'),200,array());
check(Shades_Booking_Membership::handle(new Membership_Request($credentials),'login')->code==='account_uncertain','auth success without cookies rejected');
check(count(array_filter($GLOBALS['member_calls'],function($c){return strpos($c[0],'CreateMembership')!==false;}))===0,'no upstream membership application sent');
echo "Membership account/pricing checks passed; all HTTP mocked, no real accounts or applications.\n";
