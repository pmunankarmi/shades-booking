<?php
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS',60);
define('HOUR_IN_SECONDS',3600);
class WP_Error { public $code; public function __construct($code,...$args) { $this->code=$code; } }
class Shades_Booking_Connector { const VERSION='1.1.0'; }
function plugin_basename($file) { return 'shades-booking-connector/shades-booking-connector.php'; }
function add_filter(...$args) {}
function add_action(...$args) {}
function get_site_transient($key) { return $GLOBALS['cache'] ?? false; }
function set_site_transient($key,$value,$ttl) { $GLOBALS['cache']=$value; }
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
function fixture($body,$status=200) { unset($GLOBALS['cache']); $GLOBALS['response']=array('status'=>$status,'body'=>json_encode($body)); }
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
echo "Passed $checks updater checks; no external HTTP calls made.\n";
