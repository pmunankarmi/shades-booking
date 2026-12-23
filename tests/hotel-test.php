<?php
define('ABSPATH',__DIR__);
class WP_Error { public $code; function __construct($c,$m,$d=array()){$this->code=$c;} }
function sanitize_text_field($v){return trim(strip_tags($v));}
function wp_date($f){return '2026-12-23';}
function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}
function wp_json_encode($v){return json_encode($v);}
require __DIR__.'/../shades-booking-connector/includes/class-hotel-requests.php';
$checks=0;
function check($ok,$message){global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
$guest=array('forename'=>'Hotel','surname'=>'Fixture','email'=>'fixture@example.invalid','phone'=>'+966 50 000 0000','ID'=>'DO-NOT-RETAIN','gender'=>'Female');
$payload=array('SearchType'=>'hotel-2','SearchDateStart'=>'2027-01-04','SearchDateEnd'=>'2027-01-06','agreement'=>true,'guests'=>array($guest));
$valid=Shades_Hotel_Requests::validate($payload);
check(is_array($valid),'valid payload rejected');
check(!isset($valid['request_status']) && !isset($valid['service_reference']),'client status/service reference not allowed');
check(strpos(json_encode($valid),'DO-NOT-RETAIN')===false && strpos(json_encode($valid),'gender')===false,'identity fields must not be stored');
check(json_decode($valid['guest_names'],true)===array(array('forename'=>'Hotel','surname'=>'Fixture')),'only names retained per guest');
foreach(array(false,null,'true',1) as $consent){$bad=$payload;$bad['agreement']=$consent;check(Shades_Hotel_Requests::validate($bad) instanceof WP_Error,'invalid consent');}
foreach(array('villa-1','glamp-1','hotel-4',array('hotel-1')) as $type){$bad=$payload;$bad['SearchType']=$type;check(Shades_Hotel_Requests::validate($bad) instanceof WP_Error,'invalid room');}
foreach(array('2027-02-30','2026-12-22',array('bad'),'') as $date){$bad=$payload;$bad['SearchDateStart']=$date;check(Shades_Hotel_Requests::validate($bad) instanceof WP_Error,'invalid start');}
foreach(array('2027-01-04','2027-01-03','2027-01-20') as $date){$bad=$payload;$bad['SearchDateEnd']=$date;check(Shades_Hotel_Requests::validate($bad) instanceof WP_Error,'invalid stay duration');}
foreach(array(array(),array($guest,$guest,$guest),array(2=>$guest)) as $guests){$bad=$payload;$bad['guests']=$guests;check(Shades_Hotel_Requests::validate($bad) instanceof WP_Error,'invalid guests');}
foreach(array('email'=>'invalid','phone'=>'test','forename'=>'','surname'=>array('bad')) as $key=>$value){$bad=$payload;$bad['guests'][0][$key]=$value;check(Shades_Hotel_Requests::validate($bad) instanceof WP_Error,'invalid contact/name');}
$bad=$payload;$bad['SearchType']='hotel-1';$bad['guests']=array($guest,$guest);check(Shades_Hotel_Requests::validate($bad) instanceof WP_Error,'single room capacity');
$good=$payload;$good['SearchType']='hotel-3';$good['guests']=array($guest,$guest,$guest);check(is_array(Shades_Hotel_Requests::validate($good)),'triple capacity');
echo "Passed $checks hotel validation checks; no network, database, account or service booking calls.\n";
