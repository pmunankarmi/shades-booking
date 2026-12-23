<?php
// Actual local WordPress update cache/listing, isolated HTTP fixture and transaction rollback.
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local'||wp_parse_url(home_url(),PHP_URL_HOST)!=='shades.local')throw new RuntimeException('Local WordPress only.');
$source=file_get_contents(dirname(__DIR__).'/shades-booking-connector/includes/class-github-updater.php');
$source=str_replace('Shades_Booking_GitHub_Updater','Shades_Booking_GitHub_Updater_Local_Fixture',$source);
eval('?>'.$source);
$class='Shades_Booking_GitHub_Updater_Local_Fixture';
$class::boot(WP_PLUGIN_DIR.'/shades-booking-connector/shades-booking-connector.php');
$package='https://github.com/pmunankarmi/shades-booking/releases/download/v1.10.2/shades-booking-connector.zip';
$body=array('tag_name'=>'v1.10.2','draft'=>false,'prerelease'=>false,'assets'=>array(array('name'=>'shades-booking-connector.zip','browser_download_url'=>$package,'digest'=>'sha256:'.str_repeat('a',64))));
$calls=0;
$http=function($pre,$args,$url)use($class,$body,&$calls){if($url!==$class::API)return $pre;$calls++;return array('headers'=>array(),'body'=>wp_json_encode($body),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array());};
add_filter('pre_http_request',$http,-999,3);
$old_user=get_current_user_id();$admins=get_users(array('role'=>'administrator','number'=>1,'fields'=>'ID'));
if(!$admins)throw new RuntimeException('Existing local administrator required.');
wp_set_current_user((int)$admins[0]);
global $wpdb;$wpdb->query('START TRANSACTION');$checks=0;
$check=function($value,$message)use(&$checks){if(!$value)throw new RuntimeException($message);$checks++;};
$old_page=$GLOBALS['pagenow']??null;$old_force=$_GET['force-check']??null;
try{
 $file='shades-booking-connector/shades-booking-connector.php';
 set_site_transient($class::CACHE,array('version'=>'1.0.0','package'=>'stale','sha256'=>str_repeat('b',64)),3600);
 set_site_transient($class::CHECKED,1,900);
 set_site_transient('update_plugins',(object)array('response'=>array('unrelated/plugin.php'=>(object)array('new_version'=>'9.0.0')),'checked'=>array('unrelated/plugin.php'=>'8.0.0'),'last_checked'=>123));
 $GLOBALS['pagenow']='update-core.php';$_GET['force-check']='1';
 $class::refresh();$state=get_site_transient('update_plugins');
 $check($calls===1,'Native forced check fetches fresh release despite both stale caches');
 $check($state->response[$file]->new_version==='1.10.2','Actual WordPress transient receives update');
 $check($state->response[$file]->package===$package && $state->response[$file]->plugin===$file,'Native update fields match plugin/package');
 $check(isset($state->response['unrelated/plugin.php'])&&$state->last_checked===123,'Other plugin entry and global timestamp preserved');
 require_once ABSPATH.'wp-admin/includes/update.php';
 $updates=get_plugin_updates();
 $check(isset($updates[$file])&&$updates[$file]->update->new_version==='1.10.2','Real WordPress get_plugin_updates exposes offer to admin UI');
 unset($_GET['force-check']);$class::refresh();$check($calls===1,'Normal visit remains throttled');
 echo 'Passed '.$checks.' native WordPress updater checks; HTTP mocked, database rolled back, no service requests.'.PHP_EOL;
}finally{
 $wpdb->query('ROLLBACK');remove_filter('pre_http_request',$http,-999);wp_cache_flush();wp_set_current_user($old_user);
 if($old_page===null)unset($GLOBALS['pagenow']);else $GLOBALS['pagenow']=$old_page;
 if($old_force===null)unset($_GET['force-check']);else $_GET['force-check']=$old_force;
}
