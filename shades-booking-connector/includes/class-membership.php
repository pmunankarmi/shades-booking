<?php
/** Guest membership proxy. Live prices come from the original page; live submission remains paused. */
defined('ABSPATH') || exit;
final class Shades_Booking_Membership {
    const PRICE = 'Membership/Requests/GetMembershipPrices.php';
    static function boot() { add_action('rest_api_init', array(__CLASS__, 'routes')); }
    static function routes() {
        foreach (array('prices','login','register','logout','create') as $action) {
            register_rest_route(Shades_Booking_Connector::NS, '/membership/' . $action, array(
                'methods'=>'POST', 'permission_callback'=>array(__CLASS__, 'permission'),
                'callback'=>function($request) use ($action) { return self::handle($request, $action); },
            ));
        }
    }
    static function error($code, $message, $status=422) { return new WP_Error($code, $message, array('status'=>$status)); }
    static function live() {
        $o=Shades_Booking_Connector::options();
        return ($o['membership_source']??'follow')==='live' || (($o['membership_source']??'follow')==='follow' && $o['target']==='live' && $o['base']===Shades_Booking_Connector::BASE);
    }
    static function uid($cookies) { return $cookies[self::live()?'SABUID':'ShadesUID']??''; }
    static function read_only() {
        if(empty(Shades_Booking_Connector::options()['membership_preview']))return false;
        return self::live() || (bool)get_transient(self::key().'_published_preview');
    }
    static function permission($request) {
        $options = Shades_Booking_Connector::options();
        if (!self::live() && ($options['target'] !== 'staging' || $options['base'] !== Shades_Booking_Connector::STAGING_BASE)) {
            return self::error('membership_staging_only', 'Membership integration is available on staging only.', 503);
        }
        // Multipart bodies are bounded by both Content-Length and the actual uploaded file sizes.
        if ((int)$request->get_header('Content-Length') > 17 * 1024 * 1024) return self::error('size','Maximum upload size is 17 MB.',413);
        return Shades_Booking_Connector::permission($request);
    }
    private static function key() {
        return 'shades_member_' . hash_hmac('sha256', (self::live()?'live:':'staging:').(string)($_COOKIE['shades_booking_session'] ?? ''), wp_salt('auth'));
    }
    private static function session($value=null) {
        if (!function_exists('openssl_encrypt')) return self::error('session_unavailable','Secure account sessions are unavailable.',503);
        $key = hash('sha256', wp_salt('auth'), true); $aad = self::key();
        if ($value !== null) {
            $iv = random_bytes(12); $tag = '';
            $cipher = openssl_encrypt(wp_json_encode($value), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad);
            if ($cipher === false) return self::error('session_unavailable','Unable to protect your account session.',503);
            set_transient(self::key(), base64_encode($iv . $tag . $cipher), 20 * MINUTE_IN_SECONDS);
            return true;
        }
        $raw = base64_decode((string)get_transient(self::key()), true);
        if (!$raw || strlen($raw)<29) return array();
        $json = openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),$aad);
        return $json ? (json_decode($json,true) ?: array()) : array();
    }
    private static function remote($path, $data=null, $cookies=array(), $headers=array()) {
        if (!in_array($path, array(self::PRICE,'Authentication/Requests/RequestLogin.php','Authentication/Requests/RequestRegister.php','Membership/Requests/CreateMembership.php'), true)) {
            return self::error('route','Unsupported membership operation.',400);
        }
        // Only exact established service bases; the visitor cannot supply a host or endpoint.
        return wp_safe_remote_request((self::live()?Shades_Booking_Connector::BASE:Shades_Booking_Connector::STAGING_BASE) . $path, array(
            'method'=>$data === null ? 'GET' : 'POST', 'body'=>$data ?? array(), 'cookies'=>$cookies,
            'headers'=>$headers, 'timeout'=>30, 'redirection'=>0, 'sslverify'=>true,
            'limit_response_size'=>65536, 'user-agent'=>'ShadesBookingMembership/' . Shades_Booking_Connector::VERSION,
        ));
    }
    static function prices() {
        if(self::live()){
            $catalogue=Shades_Membership_Catalogue::get();
            if(!is_wp_error($catalogue))$catalogue['readOnly']=!empty(Shades_Booking_Connector::options()['membership_preview']);
            return $catalogue;
        }
        $response = self::remote(self::PRICE);
        if (is_wp_error($response)) return self::error('membership_prices','Staging membership prices are unavailable.',503);
        // Existing staging builds omit this route. An enabled read-only preview may display
        // original published prices, without switching any account/application destination.
        if(wp_remote_retrieve_response_code($response)===404 && !empty(Shades_Booking_Connector::options()['membership_preview'])){
            set_transient(self::key().'_published_preview',true,20*MINUTE_IN_SECONDS);
            $catalogue=Shades_Membership_Catalogue::get();
            if(!is_wp_error($catalogue)){
                $catalogue['readOnly']=true;$catalogue['applicationEnabled']=false;
                $catalogue['previewReason']='staging_price_route_missing';
            }
            return $catalogue;
        }
        $body = json_decode(wp_remote_retrieve_body($response),true);
        if (wp_remote_retrieve_response_code($response)!==200 || !is_array($body) || ($body['currency'] ?? '')!=='SAR' || !isset($body['packages']) || !is_array($body['packages'])) {
            return self::error('membership_prices','Staging membership pricing endpoint is not ready. Contact Shades.',503);
        }
        $packages = array(); $seen = array();
        foreach ($body['packages'] as $p) {
            if (!is_array($p)) return self::error('membership_prices','Invalid membership price response.',502);
            $id = $p['package'] ?? 0; $price = $p['price'] ?? null;
            if (!is_int($id) || $id<1 || $id>6 || isset($seen[$id]) || !is_numeric($price) || !is_finite((float)$price) || (float)$price<=0
                || (int)($p['months'] ?? 0)!==($id<=3 ? 12 : 6) || (int)($p['members'] ?? 0)!==array(1=>1,2=>2,3=>5,4=>1,5=>2,6=>5)[$id]) {
                return self::error('membership_prices','Invalid membership price response.',502);
            }
            $seen[$id] = true;
            $packages[] = array('package'=>$id,'price'=>round((float)$price,2),'months'=>(int)$p['months'],'members'=>(int)$p['members']);
        }
        if($packages)delete_transient(self::key().'_published_preview');
        return array('currency'=>'SAR','packages'=>$packages);
    }
    static function handle($request, $action) {
        // Check again here so internal calls cannot bypass the staging restriction.
        $allowed = self::permission($request); if (is_wp_error($allowed)) return $allowed;
        if ($action==='prices') return self::prices();
        if ($action==='logout') { delete_transient(self::key()); return array('ok'=>true); }
        if(self::read_only())return self::error('membership_preview','Membership preview is read-only. No account or application has been sent.',503);
        // Protected live form is not available anonymously; duration handling cannot be verified safely.
        if(self::live() && $action==='create')return self::error('membership_live_contract','Live membership applications are paused until the original form contract is verified. Nothing was submitted.',503);
        if ($action==='create') return self::create($request);
        if (!in_array($action,array('login','register'),true)) return self::error('route','Unsupported membership operation.',400);
        $input = $request->get_json_params();
        $email = $input['Username'] ?? null; $password = $input['Password'] ?? null;
        if (!is_string($email) || !is_email($email) || strlen($email)>254 || !is_string($password) || strlen($password)<1 || strlen($password)>72) return self::error('account_fields','Provide a valid email and password (maximum 72 bytes).');
        if ($action==='register' && ($password !== ($input['PasswordConfirm'] ?? null) || strlen($password)<8)) return self::error('account_fields','Passwords must match and contain at least 8 characters.');
        $rateKey = 'shades_member_auth_' . hash_hmac('sha256',$_SERVER['REMOTE_ADDR'] ?? '',wp_salt('auth'));
        $count = (int)get_transient($rateKey);
        if ($count>=10) return self::error('account_rate','Too many account attempts. Please wait 15 minutes.',429);
        // Fixed window; repeated attempts cannot extend the expiry indefinitely.
        if (!$count) set_transient($rateKey . '_until',time()+900,900);
        set_transient($rateKey,$count+1,max(1,(int)get_transient($rateKey . '_until')-time()));
        if (!function_exists('openssl_encrypt')) return self::error('session_unavailable','Secure account sessions are unavailable.',503);
        $data = array('Username'=>$email,'Password'=>$password,'Remember'=>'');
        if(!self::live())$data['Customer']='on';
        if ($action==='register') { unset($data['Remember']); $data['PasswordConfirm']=$password; $data['Marketing']=''; }
        // Fresh authentication sends no old guest or employee cookies.
        $response = self::remote('Authentication/Requests/' . ($action==='login' ? 'RequestLogin.php' : 'RequestRegister.php'),$data);
        unset($data,$password);
        if (is_wp_error($response)) return self::error('account_uncertain','Account result was not confirmed. Try signing in before attempting registration again.',502);
        $body = json_decode(wp_remote_retrieve_body($response),true);
        if (wp_remote_retrieve_response_code($response)!==200 || ($body['Success'] ?? '')!=='Auth') {
            // Do not echo upstream internals, usernames or passwords.
            return self::error('account_rejected',$action==='login' ? 'Unable to sign in. Check your account details.' : 'Registration was not confirmed. Check password requirements or try signing in to an existing account.');
        }
        $cookies = array();
        foreach (wp_remote_retrieve_cookies($response) as $cookie) {
            $names=self::live()?array('SABSession','SABUID','PHPSESSID'):array('ShadesSession','ShadesUID','PHPSESSID');
            if (in_array($cookie->name,$names,true) && is_string($cookie->value) && preg_match('/^[a-zA-Z0-9_,.\-]{1,128}$/D',$cookie->value)) $cookies[$cookie->name]=$cookie->value;
        }
        if (empty($cookies[self::live()?'SABSession':'ShadesSession']) || !ctype_digit((string)self::uid($cookies)) || (int)self::uid($cookies)<1) return self::error('account_uncertain','Account result was not confirmed. Try signing in before registering again.',502);
        $saved = self::session($cookies); if (is_wp_error($saved)) return $saved;
        return array('ok'=>true,'user'=>array('email'=>$email));
    }
    private static function create($request) {
        $cookies = self::session(); if (is_wp_error($cookies)) return $cookies;
        if (empty($cookies['ShadesUID'])) return self::error('membership_login','Sign in to staging before applying.',401);
        $data = $request->get_body_params(); $files = $request->get_file_params();
        if (($data['agreement'] ?? '')!=='true') return self::error('agreement','Accept the membership terms before submitting.');
        $id = $data['Package'] ?? '';
        if (!is_string($id) || !is_string($data['Guests'] ?? null)) return self::error('membership_fields','Invalid package or member details.');
        $guests = json_decode($data['Guests'],true);
        $limits = array('1'=>1,'2'=>2,'3'=>5,'4'=>1,'5'=>2,'6'=>5);
        if (!isset($limits[$id]) || !is_array($guests) || count($guests)<1 || count($guests)>$limits[$id] || count($files)!==count($guests)) return self::error('membership_fields','Check the package, members and photos.');
        $price = self::prices(); if (is_wp_error($price)) return $price;
        if(($price['applicationEnabled']??true)===false || self::read_only())return self::error('membership_preview','Membership preview is read-only. Nothing has been submitted.',503);
        $selected = null;
        foreach ($price['packages'] as $p) if ((string)$p['package']===$id) $selected=$p;
        if (!$selected || !isset($data['ReviewedPrice']) || !is_numeric($data['ReviewedPrice']) || (float)$data['ReviewedPrice']!==(float)$selected['price']) return self::error('membership_price_changed','Membership price changed or is unavailable. Review it and accept the terms again.');
        $fields = array('Index','Relationship','Title','Forename','Surname','DoB','Gender','Phone','Email','IDNo','IDType','Nationality','Residency','Address','Job','Company','MemberOther','MemberOtherBeach');
        $clean = array(); $parts = array(); $fingerprint = ''; $total = 0;
        foreach (array_values($guests) as $index=>$guest) {
            if (!is_array($guest) || array_diff($fields,array_keys($guest))) return self::error('membership_fields','Missing member details.');
            $row = array();
            foreach ($fields as $field) {
                if ($field==='Index') { $row[$field]=$index; continue; }
                if (!is_string($guest[$field]) || strlen($guest[$field])>1000 || preg_match('/[\x00]/',$guest[$field])) return self::error('membership_fields','Invalid member details.');
                $row[$field]=$guest[$field];
            }
            $row['Relationship']=$index===0 ? 'Primary' : $row['Relationship']; $clean[]=$row;
            $name = $index===0 ? 'PrimaryPicture' : 'Guest' . $index . 'Picture'; $file = $files[$name] ?? array();
            $path = $file['tmp_name'] ?? ''; $size = is_string($path) && is_uploaded_file($path) ? filesize($path) : false;
            $mime = $size ? (new finfo(FILEINFO_MIME_TYPE))->file($path) : '';
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !$size || $size>3*1024*1024 || !in_array($mime,array('image/jpeg','image/png'),true) || !getimagesize($path)) return self::error('membership_photo','Use a JPEG or PNG photo of up to 3 MB for each member.');
            $total += $size; if ($total>15*1024*1024) return self::error('size','Photos exceed the total upload limit.',413);
            $content = file_get_contents($path); if ($content===false) return self::error('membership_photo','Unable to read photo.');
            $fingerprint .= hash('sha256',$content); $parts[]=array($name,$mime,$content);
        }
        $hear = $data['HearAbout'] ?? ''; $referrer=$data['Referrer'] ?? '';
        if (!is_string($hear) || !in_array($hear,array('Social Media','Friends & Family','Ad','Other'),true) || !is_string($referrer) || strlen($referrer)>500) return self::error('membership_fields','Check how you heard about Shades.');
        // The original endpoint escapes ampersands before validating this enum.
        if ($hear==='Friends & Family') $hear='Other';
        $payload = array('Package'=>$id,'Guests'=>wp_json_encode($clean),'HearAbout'=>$hear,'Referrer'=>$referrer);
        $hash = hash_hmac('sha256',wp_json_encode($payload).$fingerprint,wp_salt('auth'));
        $key = $request->get_header('Idempotency-Key');
        if (!is_string($key) || !preg_match('/^[a-zA-Z0-9_-]{16,80}$/D',$key)) return self::error('membership_key','A stable submission key is required.',400);
        $cache = 'shades_member_result_' . hash_hmac('sha256',$cookies['ShadesUID']."\0".$key,wp_salt('auth'));
        $saved = get_transient($cache);
        if ($saved) return $saved['hash']===$hash ? array('Created'=>$saved['reference']) : self::error('membership_key','Submission details changed. Contact Shades.',409);
        $lock = 'shades_lock_member_' . hash_hmac('sha256',$cookies['ShadesUID']."\0".$hash,wp_salt('auth'));
        if (!add_option($lock,time(),'','no')) return self::error('membership_uncertain','This application may already have been received. Contact Shades before trying again.',409);
        wp_schedule_single_event(time()+DAY_IN_SECONDS,'shades_booking_unlock',array($lock));
        $boundary = 'shades' . bin2hex(random_bytes(24)); $body='';
        foreach ($payload as $name=>$value) $body .= '--'.$boundary."\r\nContent-Disposition: form-data; name=\"".$name."\"\r\n\r\n".$value."\r\n";
        foreach ($parts as $part) $body .= '--'.$boundary."\r\nContent-Disposition: form-data; name=\"".$part[0]."\"; filename=\"photo.".($part[1]==='image/png'?'png':'jpg')."\"\r\nContent-Type: ".$part[1]."\r\n\r\n".$part[2]."\r\n";
        $body .= '--'.$boundary."--\r\n";
        $response = self::remote('Membership/Requests/CreateMembership.php',$body,$cookies,array('Content-Type'=>'multipart/form-data; boundary='.$boundary));
        unset($body,$parts,$clean,$payload);
        if (!is_wp_error($response)) {
            $result=json_decode(wp_remote_retrieve_body($response),true); $status=wp_remote_retrieve_response_code($response);
            $reference=$result['MembershipID'] ?? 0;
            if ($status===200 && filter_var($reference,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)))) {
                set_transient($cache,array('hash'=>$hash,'reference'=>(int)$reference),DAY_IN_SECONDS);
                return new WP_REST_Response(array('Created'=>(int)$reference),201);
            }
            // Error-only 200 responses are the ZIP's pre-creation member validation failure.
            if ($status===200 && is_array($result) && array_keys($result)===array('Error')) {
                delete_option($lock); return self::error('membership_fields','The service rejected member details. Check all fields and photos.');
            }
        }
        return self::error('membership_uncertain','The service did not confirm your application. Contact Shades before submitting again.',502);
    }
}
