<?php
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS',60);
define('HOUR_IN_SECONDS',3600);
class WP_Error { public $code; public function __construct($code,...$args) { $this->code=$code; } }
class Shades_Booking_Connector { const VERSION='1.1.0'; }
function plugin_basename($file) { return 'shades-booking-connector/shades-booking-connector.php'; }
function add_filter(...$args) { $GLOBALS['hooks'][]=$args[0]; }
function add_action(...$args) { $GLOBALS['hooks'][]=$args[0]; }
function get_site_transient($key) { return $GLOBALS['cache'][$key] ?? false; }
function set_site_transient($key,$value,$ttl=0) { $GLOBALS['cache'][$key]=$value; }
function delete_site_transient($key) { unset($GLOBALS['cache'][$key]); }
function current_user_can($capability) { return $GLOBALS['can_update']??true; }
function wp_clean_plugins_cache($clear=true) { $GLOBALS['clear_update_cache']=$clear;if($clear)delete_site_transient('update_plugins'); }
function wp_update_plugins() { $GLOBALS['core_updates_called']=true; }
function check_admin_referer($action) { $GLOBALS['checked_nonce']=$action; }
function admin_url($path) { return 'https://wordpress.example/wp-admin/'.$path; }
function wp_safe_redirect($url) { throw new RuntimeException('test-redirect:'.$url); }
function wp_die($message) { throw new RuntimeException($message); }
function wp_safe_remote_get($url,$args) { $GLOBALS['requests'][]=$url; return $GLOBALS['response']; }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_remote_retrieve_response_code($r) { return $r['status']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function download_url($url,$timeout) { $GLOBALS['download_url']=$url; return $GLOBALS['download_file']; }
function wp_delete_file($file) { unlink($file); }
require __DIR__.'/../shades-booking-connector/includes/class-github-updater.php';
Shades_Booking_GitHub_Updater::boot('plugin.php');
$checks=0;
function check($value,$message) { global $checks; $checks++; if (!$value) { fwrite(STDERR,"FAIL: $message\n"); exit(1); } }
$package='https://github.com/pmunankarmi/shades-booking/releases/download/v1.1.1/shades-booking-connector.zip';
$body=array('tag_name'=>'v1.1.1','draft'=>false,'prerelease'=>false,'body'=>'Release notes','assets'=>array(array('name'=>'shades-booking-connector.zip','browser_download_url'=>$package,'digest'=>'sha256:'.hash('sha256','verified archive'))));
function fixture($body,$status=200) { delete_site_transient(Shades_Booking_GitHub_Updater::CACHE);delete_site_transient(Shades_Booking_GitHub_Updater::CHECKED);$GLOBALS['response']=array('status'=>$status,'body'=>json_encode($body)); }
fixture($body);
$result=Shades_Booking_GitHub_Updater::update(false,array(),'shades-booking-connector/shades-booking-connector.php',array());
check($result['version']==='1.1.1' && $result['package']===$package,'published release becomes native WP update');
Shades_Booking_GitHub_Updater::release();
check(count($GLOBALS['requests'])===1,'GitHub API result cached');
check(Shades_Booking_GitHub_Updater::update('unchanged',array(),'another/plugin.php',array())==='unchanged','other GitHub plugins unaffected');
foreach (array(
    array_merge($body,array('draft'=>true)), array_merge($body,array('prerelease'=>true)),
    array_merge($body,array('tag_name'=>'../malicious')),
    array_merge($body,array('assets'=>array(array('name'=>'shades-booking-connector.zip','browser_download_url'=>'https://external.example/plugin.zip','digest'=>'sha256:'.str_repeat('a',64))))),
    array_merge($body,array('assets'=>array(array('name'=>'shades-booking-connector.zip','browser_download_url'=>$package)))),
) as $bad) {
    fixture($bad);
    check(Shades_Booking_GitHub_Updater::release()===array(),'untrusted or incomplete release ignored');
}
fixture(array(),404);
check(Shades_Booking_GitHub_Updater::release()===array(),'missing release does not break plugin screen');
fixture($body);
$file=tempnam(sys_get_temp_dir(),'shades-updater-');file_put_contents($file,'verified archive');
$GLOBALS['download_file']=$file;
$extra=array('plugin'=>'shades-booking-connector/shades-booking-connector.php');
check(Shades_Booking_GitHub_Updater::download(false,$package,null,$extra)===$file,'verified release checksum accepted');
check(Shades_Booking_GitHub_Updater::download(false,'https://external.example/plugin.zip',null,$extra)->code==='shades_update_package','foreign archive blocked');
file_put_contents($file,'tampered archive');
check(Shades_Booking_GitHub_Updater::download(false,$package,null,$extra)->code==='shades_update_checksum','tampered archive rejected');
check(!file_exists($file),'tampered temporary archive removed');
check(Shades_Booking_GitHub_Updater::download('prior-result',$package,null,$extra)==='prior-result','prior download hook honored');
fixture($body);
$state=(object)array('response'=>array('other/plugin.php'=>(object)array('new_version'=>'9.0.0')),'last_checked'=>123,'checked'=>array('other/plugin.php'=>'8.0.0'));
set_site_transient('update_plugins',$state);
Shades_Booking_GitHub_Updater::refresh();$state=get_site_transient('update_plugins');
$file='shades-booking-connector/shades-booking-connector.php';
check($state->response[$file]->new_version==='1.1.1','native plugin update entry populated');
check($state->response[$file]->plugin===$file && $state->response[$file]->package===$package,'native package and plugin fields correct');
check(isset($state->response['other/plugin.php']) && $state->last_checked===123 && $state->checked['other/plugin.php']==='8.0.0','other updates and timestamps preserved');
$before=count($GLOBALS['requests']);Shades_Booking_GitHub_Updater::refresh();
check(count($GLOBALS['requests'])===$before,'normal admin visits throttled');
$new=$body;$new['tag_name']='v1.10.2';$new['assets'][0]['browser_download_url']='https://github.com/pmunankarmi/shades-booking/releases/download/v1.10.2/shades-booking-connector.zip';
$GLOBALS['response']=array('status'=>200,'body'=>json_encode($new));
$GLOBALS['pagenow']='update-core.php';$_GET['force-check']='1';
Shades_Booking_GitHub_Updater::refresh();
check(count($GLOBALS['requests'])===$before+1,'native Check again bypasses release cache and admin throttle');
check(get_site_transient('update_plugins')->response[$file]->new_version==='1.10.2','new release shown by native Check again');
$GLOBALS['can_update']=false;$before=count($GLOBALS['requests']);Shades_Booking_GitHub_Updater::refresh();
check(count($GLOBALS['requests'])===$before,'unauthorized force check refused');
$GLOBALS['can_update']=true;unset($_GET['force-check']);$GLOBALS['pagenow']='plugins.php';
$current=$body;$current['tag_name']='v1.1.0';$current['assets'][0]['browser_download_url']='https://github.com/pmunankarmi/shades-booking/releases/download/v1.1.0/shades-booking-connector.zip';
fixture($current);Shades_Booking_GitHub_Updater::refresh();
check(!isset(get_site_transient('update_plugins')->response[$file]) && isset(get_site_transient('update_plugins')->no_update[$file]),'installed current version clears stale offer');
$older=$current;$older['tag_name']='v1.0.0';$older['assets'][0]['browser_download_url']='https://github.com/pmunankarmi/shades-booking/releases/download/v1.0.0/shades-booking-connector.zip';
fixture($older);Shades_Booking_GitHub_Updater::refresh();
check(!isset(get_site_transient('update_plugins')->response[$file]),'older release never becomes a downgrade offer');
fixture($body);set_site_transient('update_plugins',(object)array('last_checked'=>time(),'response'=>array(),'checked'=>array($file=>'1.1.0')));
try{Shades_Booking_GitHub_Updater::check_now();}catch(RuntimeException $e){check(strpos($e->getMessage(),'test-redirect:')===0,'existing check action redirects after refreshing');}
check($GLOBALS['clear_update_cache']===true && $GLOBALS['core_updates_called']===true,'existing check action clears WordPress core update cache before checking');
check($GLOBALS['checked_nonce']==='shades_booking_check_updates','existing action verifies nonce');
check(get_site_transient('update_plugins')->response[$file]->new_version==='1.1.1','existing check action replaces recent stale core metadata');
Shades_Booking_GitHub_Updater::clear_after_update(null,array('type'=>'plugin','plugins'=>array('other/plugin.php')));
check(get_site_transient(Shades_Booking_GitHub_Updater::CACHE)!==false,'unrelated plugin update preserves release cache');
Shades_Booking_GitHub_Updater::clear_after_update(null,array('type'=>'plugin','plugins'=>array($file)));
check(get_site_transient(Shades_Booking_GitHub_Updater::CACHE)===false && get_site_transient(Shades_Booking_GitHub_Updater::CHECKED)===false,'own update clears both caches');
check(!array_intersect(array('admin_menu','admin_notices'),$GLOBALS['hooks']),'updater adds no menu or notice');
echo "Passed $checks updater checks; no external HTTP calls made.\n";
