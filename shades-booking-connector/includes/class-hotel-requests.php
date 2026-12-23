<?php
defined('ABSPATH') || exit;

/** WordPress-only hotel enquiries. Never forwards data to a booking service. */
final class Shades_Hotel_Requests {
    const SCHEMA_OPTION = 'shades_hotel_requests_schema';
    static function table() { global $wpdb; return $wpdb->prefix . 'shades_hotel_requests'; }
    static function boot() {
        add_action('init', array(__CLASS__, 'install'));
        add_action('admin_menu', function() {
            add_submenu_page('shades-booking', 'Hotel Requests', 'Hotel Requests', 'manage_options', 'shades-hotel-requests', array(__CLASS__, 'page'));
        }, 16);
        add_action('rest_api_init', function() {
            register_rest_route(Shades_Booking_Connector::NS, '/stay/hotel-request', array(
                'methods'=>'POST', 'permission_callback'=>array('Shades_Booking_Connector','permission'), 'callback'=>array(__CLASS__,'handle'),
            ));
        });
    }
    static function install() {
        if (get_option(self::SCHEMA_OPTION)==='1') return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table=self::table(); $collate=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            request_key char(64) NOT NULL,
            payload_hash char(64) NOT NULL,
            room_code varchar(16) NOT NULL,
            date_start date NOT NULL,
            date_end date NOT NULL,
            guest_count smallint(5) unsigned NOT NULL,
            guest_names text NOT NULL,
            primary_email varchar(254) NOT NULL,
            primary_phone varchar(32) NOT NULL,
            request_status varchar(32) NOT NULL DEFAULT 'pending_confirmation',
            consent_at datetime NOT NULL,
            recorded_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY request_key (request_key),
            KEY arrival (date_start)
        ) $collate;");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)))===$table) update_option(self::SCHEMA_OPTION,'1',false);
    }
    static function error($code,$message,$status=422) { return new WP_Error($code,$message,array('status'=>$status)); }
    static function validate($data) {
        if (!is_array($data) || ($data['agreement']??false)!==true) return self::error('hotel_consent','Accept the terms before sending your hotel request.');
        $capacity=array('hotel-1'=>1,'hotel-2'=>2,'hotel-3'=>3);
        $type=$data['SearchType']??null;
        if (!is_string($type) || !isset($capacity[$type])) return self::error('hotel_room','Choose a valid hotel room.');
        foreach (array('SearchDateStart','SearchDateEnd') as $key) {
            $value=$data[$key]??null;
            $date=is_string($value)?DateTimeImmutable::createFromFormat('!Y-m-d',$value):false;
            if (!$date || $date->format('Y-m-d')!==$value || $value<wp_date('Y-m-d')) return self::error('hotel_dates','Choose valid future hotel dates.');
        }
        $nights=(new DateTimeImmutable($data['SearchDateStart']))->diff(new DateTimeImmutable($data['SearchDateEnd']))->days;
        if ($data['SearchDateEnd']<=$data['SearchDateStart'] || $nights>14) return self::error('hotel_dates','Choose a stay of 1–14 nights.');
        $guests=$data['guests']??null;
        if (!is_array($guests) || count($guests)<1 || count($guests)>$capacity[$type] || array_keys($guests)!==range(0,count($guests)-1)) return self::error('hotel_guests','Check the guest count for this room.');
        $names=array();
        foreach ($guests as $guest) {
            if (!is_array($guest)) return self::error('hotel_guests','Provide the guest names.');
            $name=array();
            foreach (array('forename','surname') as $field) {
                $value=$guest[$field]??null;
                if (!is_string($value) || strlen($value)>200 || preg_match('/[\x00-\x1F\x7F]/',$value)) return self::error('hotel_guests','Provide valid guest names.');
                $name[$field]=sanitize_text_field($value);
                if ($name[$field]==='') return self::error('hotel_guests','Provide the guest names.');
            }
            $names[]=$name;
        }
        $email=$guests[0]['email']??null; $phone=$guests[0]['phone']??null;
        if (!is_string($email) || strlen($email)>254 || !is_email($email) || !is_string($phone) || strlen($phone)>32 || !preg_match('/^\+?[0-9 ()\.\-]+$/D',$phone) || !preg_match('/^[0-9]{7,15}$/D',preg_replace('/\D/','',$phone))) return self::error('hotel_contact','Provide a valid email and mobile number for the primary guest.');
        return array('room_code'=>$type,'date_start'=>$data['SearchDateStart'],'date_end'=>$data['SearchDateEnd'],'guest_count'=>count($names),'guest_names'=>wp_json_encode($names),'primary_email'=>$email,'primary_phone'=>trim($phone));
    }
    static function handle($request) {
        // Also enforce permissions for internal callers; this handler has no service transport.
        $permission=Shades_Booking_Connector::permission($request);
        if (is_wp_error($permission)) return $permission;
        $data=self::validate($request->get_json_params());
        if (is_wp_error($data)) return $data;
        $key=$request->get_header('Idempotency-Key');
        if (!is_string($key) || !preg_match('/^[a-zA-Z0-9_-]{16,80}$/D',$key)) return self::error('hotel_key','A stable hotel request key is required.',400);
        $key=hash_hmac('sha256',($_COOKIE['shades_booking_session']??'').':'.$key,wp_salt('auth'));
        $hash=hash_hmac('sha256',wp_json_encode($data),wp_salt('auth'));
        self::install(); global $wpdb; $table=self::table();
        $old=$wpdb->get_row($wpdb->prepare("SELECT id,payload_hash FROM $table WHERE request_key=%s",$key),ARRAY_A);
        if (!$old) {
            $rate='shades_hotel_rate_'.hash_hmac('sha256',$_SERVER['REMOTE_ADDR']??'',wp_salt('auth'));
            $count=(int)get_transient($rate);
            if ($count>=10) return self::error('hotel_rate','Too many hotel requests. Please try again later.',429);
            set_transient($rate,$count+1,HOUR_IN_SECONDS);
            $now=current_time('mysql',true);
            $row=array_merge(array('request_key'=>$key,'payload_hash'=>$hash),$data,array('request_status'=>'pending_confirmation','consent_at'=>$now,'recorded_at'=>$now));
            $columns=implode(',',array_map(function($name){return '`'.$name.'`';},array_keys($row)));
            $sql="INSERT INTO $table ($columns) VALUES (".implode(',',array_fill(0,count($row),'%s')).') ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)';
            if ($wpdb->query($wpdb->prepare($sql,array_values($row)))===false) return self::error('hotel_save','Your hotel request could not be confirmed. Retry the same request.',503);
            $old=$wpdb->get_row($wpdb->prepare("SELECT id,payload_hash FROM $table WHERE request_key=%s",$key),ARRAY_A);
        }
        if (!$old) return self::error('hotel_save','Your hotel request could not be confirmed. Retry the same request.',503);
        if (!hash_equals($old['payload_hash'],$hash)) return self::error('hotel_key_changed','This request key was already used with different details. Start a new request.',409);
        return new WP_REST_Response(array('HotelRequest'=>(int)$old['id'],'status'=>'pending_confirmation','destination'=>'wordpress'),201);
    }
    static function page() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to view hotel requests.');
        global $wpdb; $table=self::table();
        $page=max(1,(int)($_GET['paged']??1));
        $count=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table");
        $page=min($page,max(1,(int)ceil($count/20)));
        $rows=$wpdb->get_results($wpdb->prepare("SELECT id,room_code,date_start,date_end,guest_count,guest_names,primary_email,primary_phone,request_status,recorded_at FROM $table ORDER BY id DESC LIMIT %d OFFSET %d",20,($page-1)*20),ARRAY_A);
        $rooms=array('hotel-1'=>'Single Room','hotel-2'=>'Double Room','hotel-3'=>'Triple Room');
        echo '<div class="wrap"><h1>Hotel Requests</h1><p>Requests saved in WordPress only. Room availability and prices require staff confirmation. No booking has been sent to the live service and no payment has been taken.</p><table class="widefat striped"><thead><tr><th>Local reference</th><th>Room / dates</th><th>Guests</th><th>Primary contact</th><th>Status</th><th>Received (UTC)</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $names=json_decode($row['guest_names'],true)?:array();
            echo '<tr><td>H-'.esc_html($row['id']).'</td><td>'.esc_html($rooms[$row['room_code']]??$row['room_code']).'<br>'.esc_html($row['date_start']).' to '.esc_html($row['date_end']).'</td><td>'.esc_html($row['guest_count']);
            foreach ($names as $name) echo '<br>'.esc_html($name['forename'].' '.$name['surname']);
            echo '</td><td>'.esc_html($row['primary_email']).'<br>'.esc_html($row['primary_phone']).'</td><td>Pending confirmation</td><td>'.esc_html($row['recorded_at']).'</td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="6">No hotel requests yet.</td></tr>';
        echo '</tbody></table>'.wp_kses_post(paginate_links(array('base'=>add_query_arg('paged','%#%'),'format'=>'','current'=>$page,'total'=>max(1,(int)ceil($count/20))))).'</div>';
    }
}
