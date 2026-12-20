<?php
/**
 * Plugin Name: Shades Staging Reports
 * Description: Private reports from existing staging employee endpoints. Never connects to live.
 * Version: 0.1.2
 * Requires PHP: 7.4
 */
defined('ABSPATH') || exit;
final class Shades_Staging_Reports {
    const BASE = 'https://service.shades.orionstaging.dev/api/';
    const PREFIX = 'Employee-Dashboard/Requests/';
    static function boot() {
        add_action('admin_menu', function() {
            if (class_exists('Shades_Booking_Connector')) {
                add_submenu_page('shades-booking', 'Shades Staging Reports', 'Staging Reports', 'manage_options', 'shades-staging-reports', [__CLASS__, 'page']);
            } else {
                add_menu_page('Shades Staging Reports', 'Shades Booking', 'manage_options', 'shades-staging-reports', [__CLASS__, 'page'], 'dashicons-calendar-alt', 26);
            }
        }, 20);
        add_action('admin_menu', function() {
            global $pagenow;
            if ($pagenow === 'tools.php' && ($_GET['page'] ?? '') === 'shades-staging-reports' && current_user_can('manage_options')) {
                wp_safe_redirect(admin_url('admin.php?page=shades-staging-reports')); exit;
            }
        }, 0);
        add_action('admin_post_shades_reports_login', [__CLASS__, 'login']);
        add_action('admin_post_shades_reports_view', [__CLASS__, 'view']);
        add_action('wp_ajax_shades_reports_data', [__CLASS__, 'data']);
        add_filter('pre_http_request', [__CLASS__, 'local_worker'], 0, 3);
    }
    static function guard() { if (!current_user_can('manage_options')) wp_die('Administrator access required.', '', ['response'=>403]); nocache_headers(); }
    static function key() { return 'shades_reports_session_' . get_current_user_id(); }
    static function session($value = null) {
        $key = hash('sha256', wp_salt('auth'), true);
        if ($value !== null) {
            $iv = random_bytes(12); $tag = '';
            $cipher = openssl_encrypt(wp_json_encode($value), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
            if ($cipher === false) throw new RuntimeException('Unable to protect staging session.');
            set_transient(self::key(), base64_encode($iv . $tag . $cipher), 20 * MINUTE_IN_SECONDS); return;
        }
        $raw = base64_decode((string)get_transient(self::key()), true);
        if (!$raw || strlen($raw)<29) return [];
        $json = openssl_decrypt(substr($raw,28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw,0,12), substr($raw,12,16));
        return $json ? (json_decode($json, true) ?: []) : [];
    }
    static function allowed($path, $method) {
        $read = ['Invoices/GetInvoices.php','Invoices/GetInvoiceItems.php','Memberships/GetMembership.php','Management/GetConfig.php','Management/GetClosedDates.php','Reservations/GetReservationDetails.php'];
        if ($method==='GET') return in_array(explode('?', $path)[0], array_map(function($s){return self::PREFIX.$s;}, $read), true);
        return $method==='POST' && in_array($path, ['Authentication/Requests/RequestLogin.php',self::PREFIX.'Dashboard/FilterReservations.php',self::PREFIX.'Memberships/GetActiveMembers.php',self::PREFIX.'Memberships/GetPendingMembers.php'], true);
    }
    static function cookie_map($cookies) {
        $map = [];
        foreach ((array)$cookies as $name => $cookie) {
            if (is_object($cookie)) { $name = $cookie->name; $value = $cookie->value; }
            elseif (is_array($cookie)) { $name = $cookie['name'] ?? ''; $value = $cookie['value'] ?? ''; }
            else { $value = $cookie; }
            if (is_string($name) && preg_match('/^[a-zA-Z0-9_-]+$/D', $name) && is_scalar($value) && (string)$value !== '' && !preg_match('/[\r\n;]/', (string)$value)) $map[$name] = (string)$value;
        }
        return $map;
    }
    static function note($message) { set_transient(self::key().'_error', $message, 20 * MINUTE_IN_SECONDS); }
    static function request($path, $body = null, $login = false) {
        $method = $body===null ? 'GET' : 'POST';
        if (!self::allowed($path,$method)) throw new RuntimeException('Unsupported staging reports request.');
        $cookies = $login ? [] : self::session();
        if (!$login && !$cookies) throw new RuntimeException('Sign in to staging in the WordPress reports settings.');
        $response = wp_remote_request(self::BASE.$path, ['method'=>$method,'body'=>$body ?? [],'cookies'=>$cookies,'timeout'=>20,'redirection'=>0,'sslverify'=>true,'user-agent'=>'ShadesStagingReports/0.1','limit_response_size'=>2097152]);
        if (is_wp_error($response)) throw new RuntimeException('Staging connection failed. Please try again.');
        $code = wp_remote_retrieve_response_code($response);
        if ($code===401 || $code===403) {
            // The service uses the same status for an expired session and a forbidden section.
            // A section permission error must never erase the shared reports session.
            $message = $login ? 'Staging rejected the username or password.' : 'Staging denied access to '.explode('?', $path)[0].' (HTTP '.$code.'). The session may have expired or this staff account may lack permission.';
            self::note($message); throw new RuntimeException($message);
        }
        $json = json_decode(wp_remote_retrieve_body($response),true);
        if ($code!==200 || !is_array($json) || isset($json['Error'])) throw new RuntimeException('Staging did not return usable report data for '.explode('?', $path)[0].'.');
        if (!$login) {
            $renewed = self::cookie_map(wp_remote_retrieve_cookies($response));
            if ($renewed) self::session(array_merge($cookies, $renewed));
        }
        return [$json, $response];
    }
    static function login() {
        self::guard(); check_admin_referer('shades_reports_login');
        try {
            if (!empty($_POST['disconnect'])) { delete_transient(self::key()); delete_transient(self::key().'_error'); }
            else {
                list($json,$response)=self::request('Authentication/Requests/RequestLogin.php',['Username'=>sanitize_text_field(wp_unslash($_POST['username']??'')),'Password'=>wp_unslash($_POST['password']??''),'Remember'=>''],true);
                $cookies=self::cookie_map(wp_remote_retrieve_cookies($response));
                if (empty($json['Success']) || !$cookies) throw new RuntimeException('Staging did not issue an authenticated session.');
                self::session($cookies);
                try { self::fetch('Invoices/GetInvoices.php'); }
                catch (Throwable $e) { delete_transient(self::key()); throw new RuntimeException('Staging sign-in returned a session, but its invoice access check failed. '.$e->getMessage()); }
                delete_transient(self::key().'_error');
            }
        } catch (Throwable $e) { self::note($e->getMessage()); }
        wp_safe_redirect(admin_url('admin.php?page=shades-staging-reports')); exit;
    }
    static function page() {
        self::guard(); $error=get_transient(self::key().'_error');
        echo '<div class="wrap"><h1>Shades Staging Reports</h1><p><strong>STAGING ONLY</strong> · Read-only reports · '.esc_html(self::BASE).'</p>';
        if($error) echo '<div class="notice notice-error"><p>'.esc_html($error).'</p></div>';
        echo '<p>Payment method, sale time, renewal history and structured discount approvals are unavailable. Membership expiry is calculated using the service card rule (tiers 1–7: one year; 8–10: 94 days). Full historical membership coverage is unavailable. Sales are grouped by invoice issue date.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="shades_reports_login">'; wp_nonce_field('shades_reports_login');
        if(!self::session()) {
            echo '<h2>Sign in to staging</h2><p>Use an existing staging employee account. Your password is sent only to the fixed staging login endpoint and is not saved. The encrypted session expires in 20 minutes.</p><label>Staging username <input name="username" autocomplete="username" required></label> <label>Password <input type="password" name="password" autocomplete="current-password" required></label> '; submit_button('Connect to staging','primary','submit',false);
        } else { echo '<input type="hidden" name="disconnect" value="1">'; submit_button('Disconnect staging','secondary','submit',false); }
        echo '</form>';
        if(self::session()) { $url=wp_nonce_url(admin_url('admin-post.php?action=shades_reports_view'),'shades_reports_view'); echo '<p><a class="button button-primary" href="'.esc_url($url).'" target="_blank" rel="noopener">Open reports page</a></p><iframe title="Shades staging reports" style="width:100%;height:1000px;border:1px solid #ccc" src="'.esc_url($url).'"></iframe>'; }
        echo '</div>';
    }
    static function view() {
        self::guard(); check_admin_referer('shades_reports_view');
        if(!self::session()) wp_die('Sign in to staging from Shades Booking → Staging Reports.');
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'self'; form-action 'none'; base-uri 'none'");
        $html=file_get_contents(__DIR__.'/assets/reports.html');
        $url=add_query_arg(['action'=>'shades_reports_data','_ajax_nonce'=>wp_create_nonce('shades_reports_data')], admin_url('admin-ajax.php'));
        echo str_replace('<head>','<head><script>window.SHADES_REPORTS_URL='.wp_json_encode($url).';</script>',$html); exit;
    }
    static function expiry($date,$tier) {
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',substr((string)$date,0,10),new DateTimeZone('Asia/Riyadh'));
        if(!$d || $d->format('Y-m-d')!==substr((string)$date,0,10) || $date<'2000' || $tier<1 || $tier>10) return null;
        return $d->modify($tier>7 ? '+94 days' : '+1 year')->format('Y-m-d');
    }
    static function fetch($name,$body=null) { return self::request(self::PREFIX.$name,$body)[0]; }
    static function listing($name) {
        $rows=[];
        for($p=1;$p<=10;$p++) { $d=self::fetch($name,['Page'=>$p,'Limit'=>20]); if(!isset($d['Results']) || !is_array($d['Results'])) throw new RuntimeException('Unexpected staging list response.'); $rows=array_merge($rows,$d['Results']); if($p>=($d['Max Pages']??1)) return $rows; }
        throw new RuntimeException('More than 200 records: complete report requires a paginated export. No partial totals shown.');
    }
    static function data() {
        self::guard(); check_ajax_referer('shades_reports_data');
        if($_SERVER['REQUEST_METHOD']!=='GET') wp_send_json(['error'=>'Reports are read-only.'],405);
        $from=sanitize_text_field($_GET['from']??''); $to=sanitize_text_field($_GET['to']??'');
        foreach([$from,$to] as $date) { $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date); if(!$d || $d->format('Y-m-d')!==$date) wp_send_json(['error'=>'Invalid report dates.'],400); }
        if($from>$to || (strtotime($to)-strtotime($from))/86400>366) wp_send_json(['error'=>'Choose a range up to 366 days.'],400);
        try { $payload=self::collect($from,$to); wp_send_json($payload); } catch(Throwable $e) { wp_send_json(['error'=>$e->getMessage()],502); }
    }
    static function collect($from,$to) {
        $zone=new DateTimeZone('Asia/Riyadh');
        $out=['from'=>$from,'to'=>$to,'now'=>(new DateTimeImmutable('now',$zone))->format('Y-m-d H:i'),'zone'=>'Asia/Riyadh','user'=>'WordPress administrator','canEdit'=>false,'fields'=>['id','invoice','uuid','date','state','item','name','note','units','price','vat','pay','staff','booking','type','membership','tier','company'],'lines'=>[],'bookings'=>[],'guests'=>[],'members'=>[],'free'=>[],'closed'=>[],'limits'=>[],'missing'=>[],'categories'=>[['id'=>1,'kind'=>'day','name'=>'Day access','words'=>''],['id'=>2,'kind'=>'chalet','name'=>'Chalets and villas','words'=>''],['id'=>3,'kind'=>'glamp','name'=>'Glamping','words'=>''],['id'=>4,'kind'=>'member','name'=>'Memberships','words'=>'']],'rules'=>[],
        'warnings'=>['Payment methods and sale timestamps are unavailable; dates below are invoice issue dates.','Renewal history and complete historical membership coverage are unavailable. Expiry is calculated in WordPress from the service card rule.','Discount/free-entry audit reports and canonical invoice-to-membership links are unavailable. Current capacity does not establish historical capacity.'],
        'unavailableReports'=>['closing'=>'Payment methods are not returned by existing staging invoice endpoints.','busy'=>'Actual transaction timestamps are unavailable; hourly sales cannot be calculated accurately.','giveaway'=>'Structured discount and complimentary approval history is unavailable.']];
        $links=[];
        try {
            $bookings=self::listing('Dashboard/FilterReservations.php');
            foreach($bookings as $row) {
                $b=self::fetch('Reservations/GetReservationDetails.php?Reservation='.(int)$row['ID']);
                $id=(int)$b['bookingID']; $date=substr($b['bookingDate'],0,10); $end=substr($b['bookingToDate']??'',0,10); $asked=substr($b['bookingSubmitted'],0,10);
                if(!empty($b['bookingInvoice'])) $links[(int)$b['bookingInvoice']]=[$id,$b['bookingType']];
                if(!(($date>=$from && $date<=$to)||($asked>=$from && $asked<=$to)||($end>$from && $date<=$to))) continue;
                $out['bookings'][]=[$id,$b['bookingType'],(int)$b['bookingState'],$asked,$date,$end,(float)$b['bookingTotal'],$b['bookingRef']??''];
                foreach($b['bookingGuests']??[] as $g) $out['guests'][]=[$id,$g['Gender'],$g['Age'],1];
            }
        } catch(Throwable $e) { $out['bookings']=[]; $out['guests']=[]; $out['missing']['bookings']=$e->getMessage(); }
        try {
            $rows=array_merge(self::listing('Memberships/GetActiveMembers.php'),self::listing('Memberships/GetPendingMembers.php')); $seen=[];
            foreach($rows as $r) { $id=(int)$r['MembershipID']; if(isset($seen[$id])) continue; $seen[$id]=true; $m=self::fetch('Memberships/GetMembership.php?Membership='.$id);
                $out['members'][]=[$id,(int)$m['tier'],(int)$m['state'],$m['createdDate'],$m['issuedDate'],(int)$m['issuedID'],$m['referrer'],$m['hearAbout'],count($m['members']??[]), self::expiry($m['issuedDate'],(int)$m['tier'])];
            }
        } catch(Throwable $e) { $out['members']=[]; $out['missing']['members']=$e->getMessage(); }
        try { foreach(self::fetch('Management/GetConfig.php') as $c) if(in_array($c['Internal_Name'],['MAX_GLAMP','MAX_CHALET'],true)) $out['limits'][$c['Internal_Name']]=(int)$c['Value']; } catch(Throwable $e) { $out['warnings'][]='Capacity unavailable.'; }
        try { $out['closed']=array_map(function($d){return $d['Date'];},self::fetch('Management/GetClosedDates.php')); } catch(Throwable $e) { $out['warnings'][]='Closed dates unavailable.'; }
        $invoices=self::fetch('Invoices/GetInvoices.php')['Invoices']??null;
        if(!is_array($invoices)) throw new RuntimeException('Invoice list unavailable.');
        $invoices=array_filter($invoices,function($i)use($from,$to){$d=substr($i['Date'],0,10);return $d>=$from && $d<=$to;});
        if(count($invoices)>200) throw new RuntimeException('More than 200 invoices: choose a shorter report period.');
        foreach($invoices as $i) { $i=self::fetch('Invoices/GetInvoiceItems.php?Invoice='.(int)$i['ID']); foreach($i['Items']??[] as $l) {
            $link=$links[(int)$i['ID']]??[null,null];
            $out['lines'][]=[$l['ItemId'], $i['ID'],$i['UUID'],$i['Date'],(int)$i['State'],$l['Type']?:null,$l['Name'],$l['Description'],(int)$l['Units'],(float)$l['Price'],(float)$l['VAT'],null,'Staff #'.(int)$l['Agent'],$link[0],$link[1],null,null,$i['Company']];
        }}
        return $out;
    }
    static function local_worker($pre,$args,$url) {
        if($pre!==false || !defined('SHADES_LOCAL_HTTP_PHP') || PHP_SAPI==='cli' || strpos($url,self::BASE)!==0) return $pre;
        $path=substr($url,strlen(self::BASE)); if(!self::allowed($path,$args['method'])) return $pre;
        $process=proc_open([SHADES_LOCAL_HTTP_PHP,__DIR__.'/worker.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($process)) return new WP_Error('reports_worker','Staging worker unavailable.');
        fwrite($pipes[0],wp_json_encode(['path'=>$path,'method'=>$args['method'],'body'=>$args['body']??[],'cookies'=>self::cookie_map($args['cookies']??[]),'ca'=>ABSPATH.WPINC.'/certificates/ca-bundle.crt'])); fclose($pipes[0]);
        $raw=stream_get_contents($pipes[1]); fclose($pipes[1]); stream_get_contents($pipes[2]); fclose($pipes[2]); proc_close($process); $r=json_decode($raw,true);
        if(!is_array($r) || isset($r['error'])) return new WP_Error('reports_worker','Staging connection failed.');
        $cookies=[]; foreach($r['cookies'] as $c) $cookies[]=new WP_Http_Cookie($c);
        return ['headers'=>[],'body'=>$r['body'],'response'=>['code'=>$r['status'],'message'=>''],'cookies'=>$cookies,'filename'=>null];
    }
}
Shades_Staging_Reports::boot();
