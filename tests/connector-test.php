<?php
// Standalone contract tests. All HTTP and storage calls are local stubs.
define('ABSPATH', __DIR__);
define('DAY_IN_SECONDS', 86400);
define('MINUTE_IN_SECONDS', 60);
class WP_Error {
    public $code, $message, $data;
    public function __construct($code, $message, $data = array()) { $this->code=$code; $this->message=$message; $this->data=$data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
class WP_REST_Response {
    public $data, $status, $headers = array();
    public function __construct($data, $status = 200) { $this->data=$data; $this->status=$status; }
    public function header($name, $value) { $this->headers[$name]=$value; }
    public function get_data() { return $this->data; }
}
function add_action(...$args) {}
function do_action(...$args) { $GLOBALS['actions'][]=$args; }
function nocache_headers() { $GLOBALS['nocache_count']=($GLOBALS['nocache_count']??0)+1; }
function plugin_basename($file) { return 'shades-booking-connector/' . basename($file); }
function esc_url_raw($value) { return $value; }
function wp_parse_url($value) { return parse_url($value); }
function trailingslashit($value) { return rtrim($value,'/') . '/'; }
function add_settings_error(...$args) { $GLOBALS['setting_error']=true; }
function add_filter($name,$callback,...$args) { $GLOBALS['filters'][$name]=$callback; }
function remove_filter($name,$callback,...$args) { unset($GLOBALS['filters'][$name]); }
function wp_get_environment_type() { return $GLOBALS['environment'] ?? 'production'; }
function wp_parse_args($a,$b) { return array_merge($b,$a); }
function get_option($key,$default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key,$value,...$args) { $GLOBALS['options'][$key]=$value; return true; }
function current_time($format,$gmt=false) { return '2026-12-22 22:00:00'; }
function current_user_can($capability) { return false; }
function wp_die($message) { throw new RuntimeException($message); }
function add_option($key,$value,...$args) { if (isset($GLOBALS['options'][$key])) return false; $GLOBALS['options'][$key]=$value; return true; }
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function set_transient($key,$value,$ttl) { $GLOBALS['transients'][$key]=$value; }
function delete_transient($key) { unset($GLOBALS['transients'][$key]); }
function wp_salt($key) { return 'test-only-'.$key; }
function wp_date($format) { return '2026-12-15'; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function is_email($value) { return filter_var($value,FILTER_VALIDATE_EMAIL); }
function wp_json_encode($value) { return json_encode($value); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function apply_filters($name,$value) { return $value; }
function wp_schedule_single_event(...$args) {}
function home_url($path) { return 'https://wordpress.example'.$path; }
function wp_safe_remote_post($url,$args) {
    $GLOBALS['calls'][]=array($url,$args);
    if (isset($GLOBALS['filters']['http_request_host_is_external'])) {
        $host_filter=$GLOBALS['filters']['http_request_host_is_external'];
        $port_filter=$GLOBALS['filters']['http_allowed_safe_ports'];
        check($host_filter(false,'127.0.0.1',$url)===true,'local request host allowed');
        check($host_filter(false,'127.0.0.1','http://127.0.0.1:8088/unrelated')===false,'unrelated loopback URL not granted access');
        check(in_array(8088,$port_filter(array(80,443),'127.0.0.1',$url),true),'local request port allowed');
        check(!in_array(8088,$port_filter(array(80,443),'external.example',$url),true),'unrelated host port remains blocked');
    }
    return $GLOBALS['upstream'];
}
function wp_remote_retrieve_body($response) { return $response['body']; }
function wp_remote_retrieve_response_code($response) { return $response['status']; }
require __DIR__.'/../shades-booking-connector/shades-booking-connector.php';
class Request {
    private $body, $key, $token;
    public function __construct($body, $key='test-request-000001', $token='') { $this->body=$body; $this->key=$key; $this->token=$token; }
    public function get_json_params() { return $this->body; }
    public function get_body_params() { return array(); }
    public function get_body() { return json_encode($this->body); }
    public function get_header($name) { return $name === 'Idempotency-Key' ? $this->key : $this->token; }
    public function get_route() { return '/shades-booking/v1/visit/create'; }
}
class WP_REST_Request {
    private $params;
    public function __construct($method) {}
    public function set_body_params($params) { $this->params=$params; }
    public function get_json_params() { return null; }
    public function get_body_params() { return $this->params; }
}
$checks=0;
function check($condition,$message) { global $checks; $checks++; if (!$condition) { fwrite(STDERR,"FAIL: $message\n"); exit(1); } }
function reset_state() { $GLOBALS['options']=array('shades_booking_connector'=>array('enabled'=>true)); $GLOBALS['transients']=array(); $GLOBALS['calls']=array(); $_COOKIE['shades_booking_session']='test-browser'; }
reset_state();
$guest=array('isPrimary'=>true,'forename'=>'Example','surname'=>'Guest','gender'=>'Female','age'=>'30+','phone'=>'+966 500-000-000','email'=>'guest@example.com','ID'=>'1234567890');
$valid=array('SearchDate'=>'2027-01-07','TimeSlot'=>'Before6PM','Type'=>'false','agreement'=>true,'guests'=>array($guest));
$out=Shades_Booking_Connector::payload($valid,'visit','create');
check(!is_wp_error($out),'valid visit accepted');
check(json_decode($out['GuestData'],true)[0]['phone']==='+966500000000','phone normalized');
check(!isset($out['agreement']) && !isset($out['guests']) && $out['Type']==='false','only service fields forwarded');
foreach (array(
    array('SearchDate'=>'2027-02-30'), array('SearchDate'=>'2026-01-01'), array('TimeSlot'=>'arbitrary'),
    array('agreement'=>false), array('website'=>'spam'), array('GuestData'=>'not json'),
    array('guests'=>array()), array('guests'=>array(array_merge($guest,array('age'=>'Under10')))),
    array('guests'=>array(array_merge($guest,array('email'=>'bad')))),
    array('guests'=>array(array_merge($guest,array('ID'=>'short')))),
    array('guests'=>array(array_merge($guest,array('phone'=>'+letters')))),
    array('guests'=>array($guest,$guest)), array('guests'=>array_fill(0,21,$guest)),
    array('TimeSlot'=>'HTPS')
) as $changes) check(is_wp_error(Shades_Booking_Connector::payload(array_merge($valid,$changes),'visit','create')),'invalid payload rejected: '.json_encode(array_keys($changes)));
$availability=array('SearchDate'=>'2027-01-07','SearchGuests'=>2);
check(!is_wp_error(Shades_Booking_Connector::payload($availability,'visit','availability')),'availability accepted');
check(is_wp_error(Shades_Booking_Connector::payload(array_merge($availability,array('SearchGuests'=>0)),'visit','availability')),'zero availability guests rejected');
$stay=array_merge($valid,array('SearchDateStart'=>'2027-01-07','SearchDateEnd'=>'2027-01-08','SearchType'=>'chalet-1'));
check(!is_wp_error(Shades_Booking_Connector::payload($stay,'stay','create')),'valid stay accepted');
check(is_wp_error(Shades_Booking_Connector::payload(array_merge($stay,array('SearchDateEnd'=>'2027-01-07')),'stay','create')),'zero-night stay rejected');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Created":12345}');
$r=Shades_Booking_Connector::handle(new Request($valid),'visit','create');
check($r instanceof WP_REST_Response && $r->data['Created']===12345 && $r->status===201,'booking reference returned');
check($GLOBALS['calls'][0][0]==='https://service.shadesbeach.com/Bookings/Requests/CreateVisit.php','correct endpoint');
check($GLOBALS['calls'][0][1]['redirection']===0 && is_array($GLOBALS['calls'][0][1]['body']),'form encoding and no redirects');
$replay=Shades_Booking_Connector::handle(new Request($valid),'visit','create');
check($replay->data['Created']===12345 && count($GLOBALS['calls'])===1,'same key replay returns saved reference without resubmission');
$duplicate=Shades_Booking_Connector::handle(new Request($valid,'another-request-001'),'visit','create');
check(is_wp_error($duplicate) && count($GLOBALS['calls'])===1,'new key cannot bypass identical payload lock');
$changed=$valid; $changed['SearchDate']='2027-01-08';
check(is_wp_error(Shades_Booking_Connector::handle(new Request($changed),'visit','create')),'key cannot be reused for changed details');
reset_state();
$GLOBALS['upstream']=new WP_Error('timeout','Timed out');
$r=Shades_Booking_Connector::handle(new Request($valid),'visit','create');
check(is_wp_error($r) && $r->code==='service_unreachable','timeout is uncertain failure');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Created":999}');
$r=Shades_Booking_Connector::handle(new Request($valid),'visit','create');
check(is_wp_error($r) && count($GLOBALS['calls'])===1,'timeout retry does not duplicate');
reset_state();
$GLOBALS['upstream']=array('status'=>501,'body'=>'{"Error":["Date unavailable"]}');
$r=Shades_Booking_Connector::handle(new Request($valid),'visit','create');
check(is_wp_error($r) && $r->data['status']===422,'legacy 501 validation mapped');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Created":123}');
check(Shades_Booking_Connector::handle(new Request($valid),'visit','create') instanceof WP_REST_Response,'definitive rejection permits corrected retry');
reset_state();
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Result":"Closed"}');
check(Shades_Booking_Connector::handle(new Request($valid),'visit','create')->code==='closed','closed creation rejected');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Result":"Available"}');
$r=Shades_Booking_Connector::handle(new Request($availability),'visit','availability');
check($r->data['Result']==='Available','availability passes through');
$GLOBALS['upstream']=array('status'=>200,'body'=>'<html>Oops</html>');
check(is_wp_error(Shades_Booking_Connector::handle(new Request($valid),'visit','create')),'malformed response never becomes success');
reset_state();
check(Shades_Booking_Connector::permission(new Request($valid))->code==='session','missing signed session rejected');
$value='example-session.'.(time()+3600);
$_COOKIE['shades_booking_session']=$value.'.'.hash_hmac('sha256',$value,wp_salt('nonce'));
$token=hash_hmac('sha256',$_COOKIE['shades_booking_session'],wp_salt('auth'));
check(Shades_Booking_Connector::permission(new Request($valid,'test-request-000001',$token))===true,'valid signed session allowed');
for ($i=1;$i<60;$i++) Shades_Booking_Connector::permission(new Request($valid,'test-request-000001',$token));
check(Shades_Booking_Connector::permission(new Request($valid,'test-request-000001',$token))->code==='rate','rate limit enforced');
$GLOBALS['options']['shades_booking_connector']['enabled']=false;
check(Shades_Booking_Connector::permission(new Request($valid))->code==='disabled','disabled connection rejects');
$r=Shades_Booking_Connector::no_cache(new WP_REST_Response(array()),null,new Request(array()));
check($r->headers['Cache-Control']==='no-store, private','REST responses not cacheable');
define('SHADES_BOOKING_LOCAL_TEST', true);
check(Shades_Booking_Connector::local_test()===false,'local constant alone cannot enable local exception in production');
check(Shades_Booking_Connector::options()['base']==='https://service.shadesbeach.com/','production base preserved');
$GLOBALS['environment']='local';
reset_state();
$GLOBALS['options']['shades_booking_connector']['base']='https://service.shadesbeach.com/';
check(Shades_Booking_Connector::options()['base']==='http://127.0.0.1:8088/ShadesBeach_Private/','local mode overrides saved live base');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Result":"Available"}');
$r=Shades_Booking_Connector::handle(new Request($availability),'visit','availability');
check($r instanceof WP_REST_Response,'local mode request succeeds');
check($GLOBALS['calls'][0][0]==='http://127.0.0.1:8088/ShadesBeach_Private/Bookings/Requests/GetVisitAvailabilityForDate.php','local endpoint pinned');
check(!isset($GLOBALS['filters']['http_request_host_is_external']) && !isset($GLOBALS['filters']['http_allowed_safe_ports']),'local HTTP exceptions removed after request');
$settings=Shades_Booking_Connector::sanitize_settings(array('enabled'=>1,'target'=>'staging','base'=>'https://service.shades.orionstaging.dev/api/'));
check($settings['target']==='staging' && $settings['base']==='https://service.shades.orionstaging.dev/api/','staging service editable from settings');
$GLOBALS['options']['shades_booking_connector']=$settings;
check(!Shades_Booking_Connector::local_test(),'staging selection disables loopback exceptions');
$r=Shades_Booking_Connector::handle(new Request($availability),'visit','availability');
check($GLOBALS['calls'][1][0]==='https://service.shades.orionstaging.dev/api/Bookings/Requests/GetVisitAvailabilityForDate.php','staging target uses configured service');
$invalid=Shades_Booking_Connector::sanitize_settings(array('enabled'=>1,'target'=>'live','base'=>'http://external.example/'));
check($invalid===$settings,'invalid URL preserves the previous destination');
$GLOBALS['environment']='production';
$invalid=Shades_Booking_Connector::sanitize_settings(array('enabled'=>1,'target'=>'local','base'=>'http://127.0.0.1/'));
check($invalid===$settings,'local destination cannot be enabled in production');
reset_state();
$GLOBALS['options']['shades_booking_connector']=array('enabled'=>true,'target'=>'staging','base'=>'https://service.shades.orionstaging.dev/api/');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Created":11}');
check(Shades_Booking_Connector::handle(new Request($valid),'visit','create')->data['Created']===11,'staging booking saved in isolated cache');
$GLOBALS['options']['shades_booking_connector']=array('enabled'=>true,'target'=>'live','base'=>'https://service.shadesbeach.com/');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Created":22}');
check(Shades_Booking_Connector::handle(new Request($valid),'visit','create')->data['Created']===22 && count($GLOBALS['calls'])===2,'destination change never replays another service reference');
reset_state();
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Result":"Available"}');
$calendar=array('Dates'=>array('2027-01-07','2027-01-08'),'SearchGuests'=>1);
$result=Shades_Booking_Connector::calendar(new Request($calendar));
check($result->data['Dates']['2027-01-07']==='Available' && count($GLOBALS['calls'])===2,'calendar calls service for each distinct date');
Shades_Booking_Connector::calendar(new Request($calendar));
check(count($GLOBALS['calls'])===2,'repeated month checks use short server cache');
Shades_Booking_Connector::calendar(new Request(array_merge($calendar,array('SearchGuests'=>2))));
check(count($GLOBALS['calls'])===4 && $GLOBALS['calls'][2][1]['body']['SearchGuests']===2,'guest-count change rechecks capacity for the new group');
$GLOBALS['options']['shades_booking_connector']=array('target'=>'staging','enabled'=>true,'base'=>'https://service.shades.orionstaging.dev/api/');
Shades_Booking_Connector::calendar(new Request($calendar));
check(count($GLOBALS['calls'])===6,'calendar cache is isolated by service URL');
foreach (array(array('Dates'=>array_fill(0,8,'2027-01-07')),array('SearchGuests'=>0),array('SearchGuests'=>21),array('Dates'=>array('2027-01-07','not-a-date'))) as $change) {
    check(is_wp_error(Shades_Booking_Connector::calendar(new Request(array_merge($calendar,$change)))),'invalid batch rejected before service requests');
}
check(count($GLOBALS['calls'])===6,'invalid batch never partially reaches service');
reset_state();
$GLOBALS['upstream']=array('status'=>501,'body'=>'{"Error":["Invalid day of week."]}');
check(Shades_Booking_Connector::calendar(new Request($calendar))->data['Dates']['2027-01-07']==='Closed','legacy weekday closure is shown as closed');
reset_state();
$GLOBALS['upstream']=new WP_Error('timeout','Timed out');
$result=Shades_Booking_Connector::calendar(new Request($calendar));
check($result->data['Dates']===array('2027-01-07'=>'Error','2027-01-08'=>'Error') && count($GLOBALS['calls'])===1,'service failure leaves dates unverified and stops the failing batch');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Result":"Available"}');
check(Shades_Booking_Connector::calendar(new Request($calendar))->data['Dates']['2027-01-07']==='Available' && count($GLOBALS['calls'])===3,'failed calendar checks are not cached');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Created":33}');
Shades_Booking_Connector::handle(new Request($valid),'visit','create');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Result":"Unavailable"}');
check(Shades_Booking_Connector::calendar(new Request($calendar))->data['Dates']['2027-01-07']==='Unavailable','successful booking invalidates capacity cache');
reset_state();
$quote = array('SearchDate'=>'2027-01-07','TimeSlot'=>'Before6PM','guests'=>array(array('gender'=>'Male','age'=>'30+', 'email'=>'never-send@example.com')));
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"price":0,"vatAmount":0,"totalWithTaxes":0,"currency":"SAR"}');
$result=Shades_Booking_Connector::handle(new Request($quote),'visit','quote');
check(is_wp_error($result) && $result->get_error_code()==='pricing_unavailable','zero service prices cannot proceed as free bookings');
check(str_ends_with($GLOBALS['calls'][0][0],'/Bookings/Requests/GetDynamicVisitPrice.php'),'quote reaches service pricing endpoint');
check(json_decode($GLOBALS['calls'][0][1]['body']['GuestData'],true)===array(array('gender'=>'Male','age'=>'30+')),'quotes send categories only, without personal details');
check(count(array_filter(array_keys($GLOBALS['options']), function($key) { return strpos($key,'shades_lock_')===0; }))===0 && empty($GLOBALS['transients']),'read-only quotes create no booking locks or cached prices');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"price":100,"vatAmount":15,"totalWithTaxes":115,"currency":"SAR"}');
check(Shades_Booking_Connector::handle(new Request($quote),'visit','quote')->data['totalWithTaxes']===115.0,'updated service rates are fetched immediately');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"price":217.39,"vatAmount":32.61,"totalWithTaxes":250,"isDynamic":false}');
$result=Shades_Booking_Connector::handle(new Request($quote),'visit','quote');
check($result instanceof WP_REST_Response && $result->data['totalWithTaxes']===250.0 && $result->data['currency']==='SAR','existing live response without a currency field is normalized to Shades SAR');
foreach (array('{"price":-1,"vatAmount":0,"totalWithTaxes":0,"currency":"SAR"}', '{"price":100,"vatAmount":15,"totalWithTaxes":500,"currency":"SAR"}', '{"price":0,"vatAmount":0,"totalWithTaxes":0,"currency":"USD"}', '{}') as $bad) {
    $GLOBALS['upstream']=array('status'=>200,'body'=>$bad);
    check(is_wp_error(Shades_Booking_Connector::handle(new Request($quote),'visit','quote')),'invalid quote fails without demo fallback');
}
foreach (array(array('guests'=>array()),array('guests'=>array(array('gender'=>'Male','age'=>'unsupported'))),array('TimeSlot'=>'invalid')) as $bad) {
    check(is_wp_error(Shades_Booking_Connector::payload(array_merge($quote,$bad),'visit','quote')),'invalid pricing selection rejected');
}
reset_state();
$kidQuote=array('SearchDate'=>'2027-01-07','TimeSlot'=>'Before6PM','guests'=>array(array('gender'=>'Male','age'=>'30+'),array('gender'=>'Female','age'=>'Kids 2-10')));
$out=Shades_Booking_Connector::payload($kidQuote,'visit','quote');
check(json_decode($out['GuestData'],true)[1]['age']==='Kids 2-10','live quote retains the paid child category');
$child=array_merge($guest,array('isPrimary'=>false,'age'=>'Kids 2-10'));
$family=array_merge($valid,array('guests'=>array($guest,$child)));
$out=Shades_Booking_Connector::payload($family,'visit','create');
check(json_decode($out['GuestData'],true)[1]['age']==='Kids 2-10','live creation payload uses the same child category as quote, without submitting');
foreach (array(Shades_Booking_Connector::STAGING_BASE, Shades_Booking_Connector::LOCAL_BASE) as $base) {
    $GLOBALS['options']['shades_booking_connector']=array('enabled'=>true,'target'=>'staging','base'=>$base);
    $out=Shades_Booking_Connector::payload($kidQuote,'visit','quote');
    check(json_decode($out['GuestData'],true)[1]['age']==='Under10','known legacy service quote maps the child category');
    $out=Shades_Booking_Connector::payload($family,'visit','create');
    check(json_decode($out['GuestData'],true)[1]['age']==='Under10','known legacy service creation payload maps consistently, without submitting');
}
$GLOBALS['options']['shades_booking_connector']=array('enabled'=>true,'target'=>'live','base'=>Shades_Booking_Connector::BASE);
$kidQuote['guests'][1]['age']='Under10';
check(json_decode(Shades_Booking_Connector::payload($kidQuote,'visit','quote')['GuestData'],true)[1]['age']==='Under10','explicit legacy free-child category is not relabeled');
$primaryChild=array_merge($valid,array('guests'=>array(array_merge($guest,array('age'=>'Kids 2-10')))));
check(is_wp_error(Shades_Booking_Connector::payload($primaryChild,'visit','create')),'child cannot be primary guest');
reset_state();
$assistantQuote=array('SearchDate'=>'2027-01-07','TimeSlot'=>'Before6PM','guests'=>array(array('gender'=>'Female','age'=>'30+'),array('gender'=>'Female','age'=>'Household Assistant'),array('gender'=>'Male','age'=>'11-18')));
$out=Shades_Booking_Connector::payload($assistantQuote,'visit','quote');
check(!is_wp_error($out) && json_decode($out['GuestData'],true)[1]['age']==='Household Assistant','live assistant quote category supported');
check(json_decode($out['GuestData'],true)[2]['age']==='11-18','young adult category retained');
$assistantFamily=array_merge($valid,array('guests'=>array($guest,array_merge($guest,array('isPrimary'=>false,'age'=>'Household Assistant')))));
$out=Shades_Booking_Connector::payload($assistantFamily,'visit','create');
check(!is_wp_error($out) && json_decode($out['GuestData'],true)[1]['age']==='Household Assistant','assistant creation payload matches quote category without submission');
foreach (array(Shades_Booking_Connector::STAGING_BASE, Shades_Booking_Connector::LOCAL_BASE) as $base) {
    $GLOBALS['options']['shades_booking_connector']=array('enabled'=>true,'target'=>'staging','base'=>$base);
    check(is_wp_error(Shades_Booking_Connector::payload($assistantQuote,'visit','quote')),'unsupported legacy assistant quote blocked without inventing a rate');
    check(is_wp_error(Shades_Booking_Connector::payload($assistantFamily,'visit','create')),'unsupported legacy assistant creation payload blocked');
}
reset_state();
$stayQuote=array('SearchDateStart'=>'2027-01-07','SearchDateEnd'=>'2027-01-08','SearchType'=>'glamp-1','SearchGuests'=>2,'GuestData'=>'private input must not forward');
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"success":true,"price":1148.94,"vatAmount":172.34,"municipalityFeeAmount":28.72,"totalWithTaxes":1350}');
foreach (array('glamp-1','chalet-1','villa-1') as $type) {
    $input=array_merge($stayQuote,array('SearchType'=>$type));
    $result=Shades_Booking_Connector::handle(new Request($input),'stay','quote');
    check($result instanceof WP_REST_Response && $result->data['totalWithTaxes']===1350.0 && $result->data['municipalityFeeAmount']===28.72,'stay quote includes municipality fee and exact gross total');
    $call=end($GLOBALS['calls']);
    check(str_ends_with($call[0],'/Bookings/Requests/GetDynamicStayPrice.php') && $call[1]['body']['SearchType']===$type && $call[1]['body']['GuestData']==='[{},{}]','correct stay quote endpoint/type, without guest identity data');
}
check(count(array_filter(array_keys($GLOBALS['options']),function($key){return strpos($key,'shades_lock_')===0;}))===0 && count($GLOBALS['transients'])===3 && count(array_filter(array_keys($GLOBALS['transients']),function($key){return strpos($key,'shades_record_quote_')===0;}))===3,'stay quotes create no booking locks; only anonymous receipt totals are remembered');
$GLOBALS['upstream']=array('status'=>404,'body'=>'{"Error":"Endpoint not found."}');
$missing=Shades_Booking_Connector::handle(new Request($stayQuote),'stay','quote');
check(is_wp_error($missing) && $missing->get_error_code()==='quote_endpoint_unavailable' && $missing->data['status']===503,'missing stay quote endpoint is service unavailability, not rejected guest input');
check(count($GLOBALS['calls'])===4,'missing endpoint does not probe alternate endpoints');
check(is_wp_error(Shades_Booking_Connector::payload(array_merge($quote,array('TimeSlot'=>'PremiumSlot')),'visit','quote')),'ZIP premium period is not silently mapped to a different service period');

foreach (array(array('SearchDateEnd'=>'2027-01-07'),array('SearchDateEnd'=>'2027-01-22'),array('SearchType'=>'invalid'),array('SearchGuests'=>0),array('SearchGuests'=>21)) as $bad) {
    check(is_wp_error(Shades_Booking_Connector::payload(array_merge($stayQuote,$bad),'stay','quote')),'invalid stay quote rejected before upstream request');
}
foreach (array('{"price":1148.94,"vatAmount":172.34,"totalWithTaxes":1350}', '{"price":1148.94,"vatAmount":172.34,"municipalityFeeAmount":-1,"totalWithTaxes":1350}', '{"price":1148.94,"vatAmount":172.34,"municipalityFeeAmount":28.72,"totalWithTaxes":1400}', '{"success":false,"price":0,"vatAmount":0,"municipalityFeeAmount":0,"totalWithTaxes":0}') as $body) {
    $GLOBALS['upstream']=array('status'=>200,'body'=>$body);
    check(is_wp_error(Shades_Booking_Connector::handle(new Request($stayQuote),'stay','quote')),'invalid stay quote fails without fallback');
}
reset_state();
$stayCalendar=array('Dates'=>array('2027-01-07','2027-01-08'),'SearchGuests'=>2,'SearchType'=>'glamp-1','Nights'=>2);
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Result":"Available"}');
$result=Shades_Booking_Connector::calendar(new Request($stayCalendar),'stay');
check($result->data['Nights']===2 && $result->data['SearchType']==='glamp-1' && $result->data['Dates']['2027-01-07']==='Available','stay batch returns exact accommodation and duration context');
check(count($GLOBALS['calls'])===2 && $GLOBALS['calls'][0][1]['body']['SearchDateEnd']==='2027-01-09','stay calendar checks the whole two-night range');
check(str_ends_with($GLOBALS['calls'][0][0],'/Bookings/Requests/GetStayAvailabilityForDate.php'),'calendar calls only the read-only stay availability endpoint');
Shades_Booking_Connector::calendar(new Request($stayCalendar),'stay');
check(count($GLOBALS['calls'])===2,'stay availability cached briefly');
foreach(array(array('SearchType'=>'villa-1'),array('Nights'=>1),array('SearchGuests'=>1)) as $change) {
    Shades_Booking_Connector::calendar(new Request(array_merge($stayCalendar,$change)),'stay');
}
check(count($GLOBALS['calls'])===8,'type, duration and guest counts have isolated availability caches');
$GLOBALS['options']['shades_booking_connector']=array('target'=>'staging','enabled'=>true,'base'=>Shades_Booking_Connector::STAGING_BASE);
Shades_Booking_Connector::calendar(new Request($stayCalendar),'stay');
check(count($GLOBALS['calls'])===10,'stay calendar cache isolated by service URL');
foreach(array(array('Dates'=>array('2027-01-07','bad')),array('Dates'=>array_fill(0,8,'2027-01-07')),array('Nights'=>0),array('Nights'=>15),array('SearchType'=>'bad'),array('SearchGuests'=>21)) as $change) {
    check(is_wp_error(Shades_Booking_Connector::calendar(new Request(array_merge($stayCalendar,$change)),'stay')),'invalid stay batch rejected before any service access');
}
check(count($GLOBALS['calls'])===10,'invalid stay calendar batches never partially reach service');
reset_state();
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Result":"Unavailable"}');
check(Shades_Booking_Connector::calendar(new Request($stayCalendar),'stay')->data['Dates']['2027-01-07']==='Unavailable','sold-out stay dates retained');
reset_state();
$GLOBALS['upstream']=new WP_Error('timeout','Timed out');
$result=Shades_Booking_Connector::calendar(new Request($stayCalendar),'stay');
check($result->data['Dates']===array('2027-01-07'=>'Error','2027-01-08'=>'Error') && count($GLOBALS['calls'])===1,'stay failure leaves dates unverified and stops failing batch');
reset_state();
$GLOBALS['options'][Shades_Booking_Records::SCHEMA_OPTION]=Shades_Booking_Records::SCHEMA;
$GLOBALS['wpdb']=new class { public $prefix='wp_'; public function prepare(...$args) { throw new RuntimeException('Simulated local database failure'); } };
$GLOBALS['upstream']=array('status'=>200,'body'=>'{"Created":876}');
$result=Shades_Booking_Connector::handle(new Request($valid),'visit','create');
check($result->data['Created']===876 && $result->status===201,'local record failure never makes an accepted booking retryable');
check(!empty($GLOBALS['options'][Shades_Booking_Records::FAILURE_OPTION]),'local write failure is flagged for admin review');
try { Shades_Booking_Records::page(); check(false,'unauthorized records page must not render'); }
catch (RuntimeException $error) { check(strpos($error->getMessage(),'permission')!==false,'booking records require an administrator'); }
try { Shades_Booking_Records::import_existing(); check(false,'unauthorized import must not execute'); }
catch (RuntimeException $error) { check(strpos($error->getMessage(),'permission')!==false,'existing-reference import requires an administrator'); }
unset($GLOBALS['wpdb']);
$before=$GLOBALS['nocache_count']??0;
$unrelated=new class { public function get_route(){return '/wp/v2/pages';} };
$sentinel=new stdClass();
check(Shades_Booking_Connector::no_cache_request($sentinel,null,$unrelated)===$sentinel,'unrelated REST result preserved');
check(($GLOBALS['nocache_count']??0)===$before,'unrelated REST route cache untouched');
$request=new Request([]);
check(Shades_Booking_Connector::no_cache_request($sentinel,null,$request)===$sentinel,'connector REST result preserved');
check(defined('DONOTCACHEPAGE')&&DONOTCACHEPAGE,'connector declares no page caching');
check(($GLOBALS['nocache_count']??0)===$before+1,'WordPress no-cache headers applied');
check(end($GLOBALS['actions'])[0]==='litespeed_control_set_nocache','LiteSpeed no-cache API applied');
$response=new WP_REST_Response([]);Shades_Booking_Connector::no_cache($response,null,$request);
check(($response->headers['X-LiteSpeed-Cache-Control']??'')==='no-cache','LiteSpeed response header applied');
check(($response->headers['Cache-Control']??'')==='no-store, private','private response remains uncacheable');
$response=new WP_REST_Response([]);Shades_Booking_Connector::no_cache($response,null,$unrelated);
check(!$response->headers,'unrelated REST headers untouched');
echo "Passed $checks checks; no external HTTP calls made.\n";
