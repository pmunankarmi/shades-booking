<?php
// Real local WordPress DB/REST tests; remove temporary rows/table and restore state.
if (!defined('ABSPATH') || wp_get_environment_type()!=='local') throw new RuntimeException('Local WordPress only.');
require_once dirname(__DIR__).'/shades-booking-connector/includes/class-hotel-requests.php';
Shades_Hotel_Requests::boot();
global $wpdb;
$table=Shades_Hotel_Requests::table();
$existed=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table;
$schema=get_option(Shades_Hotel_Requests::SCHEMA_OPTION,false);
$savedOptions=get_option(Shades_Booking_Connector::OPTION,false);
$cookie=$_COOKIE['shades_booking_session']??null;
$ip=$_SERVER['REMOTE_ADDR']??null;
$uid=get_current_user_id(); $checks=0; $network=0;
$assert=function($ok,$message)use(&$checks){if(!$ok)throw new RuntimeException($message);$checks++;};
$guard=function()use(&$network){$network++;throw new RuntimeException('No outbound requests permitted.');};
add_filter('pre_http_request',$guard,1,3);
try {
 Shades_Hotel_Requests::install();
 $assert($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table,'schema install');
 $engine=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s',$wpdb->esc_like($table)),ARRAY_A);
 $assert(($engine['Engine']??'')==='InnoDB','transactional test engine');
 $before=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table");
 $wpdb->query('START TRANSACTION');
 $options=Shades_Booking_Connector::options();$options['enabled']=true;update_option(Shades_Booking_Connector::OPTION,$options);
 $value='fixture'.wp_generate_password(24,false,false).'.'.(time()+3600);
 $_COOKIE['shades_booking_session']=$value.'.'.hash_hmac('sha256',$value,wp_salt('nonce'));
 $_SERVER['REMOTE_ADDR']='192.0.2.197';
 $token=hash_hmac('sha256',$_COOKIE['shades_booking_session'],wp_salt('auth'));
 $data=array('SearchType'=>'hotel-2','SearchDateStart'=>wp_date('Y-m-d',time()+7*DAY_IN_SECONDS),'SearchDateEnd'=>wp_date('Y-m-d',time()+9*DAY_IN_SECONDS),'agreement'=>true,'guests'=>array(array('forename'=>'<b>Local</b>','surname'=>'Fixture','phone'=>'0500000000','email'=>'hotel@example.invalid','ID'=>'MUST-NOT-BE-STORED')));
 $request=new WP_REST_Request('POST','/'.Shades_Booking_Connector::NS.'/stay/hotel-request');
 $request->set_header('Content-Type','application/json');$request->set_header('X-Shades-Token',$token);$request->set_header('Idempotency-Key','hotel-fixture-'.wp_generate_password(24,false,false));$request->set_body(wp_json_encode($data));
 $response=Shades_Hotel_Requests::handle($request);$assert($response instanceof WP_REST_Response,'hotel save response');$body=$response->get_data();$id=$body['HotelRequest'];
 $assert($id>0 && $body['status']==='pending_confirmation' && $body['destination']==='wordpress' && !isset($body['Created']),'separate local reference/status');
 $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",$id),ARRAY_A);
 $assert($row['request_status']==='pending_confirmation' && $row['primary_email']==='hotel@example.invalid','persisted pending contact');
 $assert(strpos(wp_json_encode($row),'MUST-NOT-BE-STORED')===false && strpos($row['guest_names'],'<b>')===false,'allowlisted/sanitized guest fields');
 $retry=Shades_Hotel_Requests::handle($request);$assert($retry->get_data()['HotelRequest']===$id,'stable retry reference');
 $assert((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===$before+1,'no duplicate row');
 $rest=rest_get_server()->dispatch($request);
 $assert($rest->get_status()===201 && $rest->get_data()['HotelRequest']===$id,'registered REST endpoint returns existing local reference');
 $changed=$data;$changed['guests'][0]['surname']='Changed';$request->set_body(wp_json_encode($changed));$error=Shades_Hotel_Requests::handle($request);$assert(is_wp_error($error) && $error->get_error_code()==='hotel_key_changed','changed duplicate refused');
 $request->set_header('X-Shades-Token','invalid');$error=Shades_Hotel_Requests::handle($request);$assert(is_wp_error($error) && $error->get_error_code()==='session','CSRF/session permission enforced');
 $admin=get_users(array('role'=>'administrator','number'=>1,'fields'=>'ID'));wp_set_current_user((int)$admin[0]);
 ob_start();Shades_Hotel_Requests::page();$html=ob_get_clean();
 $assert(strpos($html,'H-'.$id)!==false && strpos($html,'Pending confirmation')!==false && strpos($html,'hotel@example.invalid')!==false,'admin shows local request/status/contact');
 $assert($network===0,'hotel operation contacted external service');
 $wpdb->query('ROLLBACK');
 $assert((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===$before,'requests rolled back');
 echo "Passed $checks real local WordPress hotel checks; rows rolled back, no outbound service requests.\n";
} finally {
 $wpdb->query('ROLLBACK');if($savedOptions===false)delete_option(Shades_Booking_Connector::OPTION);else update_option(Shades_Booking_Connector::OPTION,$savedOptions);remove_filter('pre_http_request',$guard,1);wp_set_current_user($uid);
 if($cookie===null)unset($_COOKIE['shades_booking_session']);else $_COOKIE['shades_booking_session']=$cookie;
 if($ip===null)unset($_SERVER['REMOTE_ADDR']);else $_SERVER['REMOTE_ADDR']=$ip;
 if(!$existed){$wpdb->query("DROP TABLE IF EXISTS $table");if($schema===false)delete_option(Shades_Hotel_Requests::SCHEMA_OPTION);else update_option(Shades_Hotel_Requests::SCHEMA_OPTION,$schema);}
}
