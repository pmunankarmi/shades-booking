<?php
/**
 * Plugin Name: Shades Booking Connector
 * Description: Connect custom WordPress forms to the existing Shades reservation service.
 * Version: 1.11.1
 * Plugin URI: https://github.com/pmunankarmi/shades-booking
 * Update URI: https://github.com/pmunankarmi/shades-booking
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

final class Shades_Booking_Connector {
    const VERSION = '1.11.1';
    const OPTION = 'shades_booking_connector';
    const NS = 'shades-booking/v1';
    const BASE = 'https://service.shadesbeach.com/';
    const LOCAL_BASE = 'http://127.0.0.1:8088/ShadesBeach_Private/';
    const STAGING_BASE = 'https://service.shades.orionstaging.dev/api/';

    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_init', array(__CLASS__, 'settings'));
        add_action('admin_menu', array(__CLASS__, 'legacy_admin_redirect'), 0);
        add_action('rest_api_init', array(__CLASS__, 'routes'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'assets'));
        add_filter('rest_pre_dispatch', array(__CLASS__, 'no_cache_request'), 0, 3);
        add_filter('rest_post_dispatch', array(__CLASS__, 'no_cache'), 10, 3);
    }

    public static function options() {
        $options = wp_parse_args(get_option(self::OPTION, array()), array('enabled' => false, 'base' => self::BASE, 'target' => self::local_available() ? 'local' : 'live', 'membership_source'=>'follow', 'membership_preview'=>true));
        if ($options['target'] === 'local') {
            $options['base'] = self::LOCAL_BASE;
            if (!self::local_available()) { $options['enabled'] = false; }
        }
        return $options;
    }

    public static function local_available() {
        return defined('SHADES_BOOKING_LOCAL_TEST') && SHADES_BOOKING_LOCAL_TEST === true
            && function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local';
    }

    public static function local_test() {
        return self::local_available() && self::options()['target'] === 'local';
    }

    public static function no_cache_request($result, $server, $request) {
        if (strpos($request->get_route(), '/' . self::NS . '/') === 0) { self::prevent_cache(); }
        return $result;
    }

    private static function prevent_cache() {
        if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
        if (function_exists('nocache_headers')) { nocache_headers(); }
        // Explicit LiteSpeed API: REST caching may otherwise ignore ordinary no-store headers.
        if (function_exists('do_action')) { do_action('litespeed_control_set_nocache', 'Shades booking visitor session and API'); }
    }

    public static function no_cache($response, $server, $request) {
        if (strpos($request->get_route(), '/' . self::NS . '/') === 0) {
            $response->header('Cache-Control', 'no-store, private');
            $response->header('X-LiteSpeed-Cache-Control', 'no-cache');
            $response->header('Pragma', 'no-cache');
        }
        return $response;
    }

    public static function menu() {
        add_menu_page('Shades Booking Connector', 'Shades Booking', 'manage_options', 'shades-booking', array(__CLASS__, 'page'), 'dashicons-calendar-alt', 26);
        add_submenu_page('shades-booking', 'Shades Booking Connector', 'Connector Settings', 'manage_options', 'shades-booking', array(__CLASS__, 'page'));
    }

    public static function legacy_admin_redirect() {
        global $pagenow;
        if ($pagenow === 'options-general.php' && ($_GET['page'] ?? '') === 'shades-booking' && current_user_can('manage_options')) {
            wp_safe_redirect(admin_url('admin.php?page=shades-booking')); exit;
        }
    }

    public static function settings() {
        register_setting('shades_booking', self::OPTION, array('sanitize_callback' => array(__CLASS__, 'sanitize_settings')));
    }

    public static function sanitize_settings($input) {
        $target = isset($input['target']) && in_array($input['target'], array('local', 'staging', 'live'), true) ? $input['target'] : self::options()['target'];
        if ($target === 'local' && !self::local_available()) {
            add_settings_error(self::OPTION, 'target', 'Local requires an explicitly configured local WordPress environment.');
            return self::options();
        }
        $base = isset($input['base']) ? esc_url_raw(trim($input['base'])) : self::BASE;
        $parts = wp_parse_url($base);
        if ($target === 'local') {
            $base = self::LOCAL_BASE;
        } elseif (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            add_settings_error(self::OPTION, 'base', 'Enter an HTTPS service base URL without credentials, a query, or a fragment.');
            return self::options();
        }
        $membership_source=$input['membership_source']??self::options()['membership_source'];
        return array('enabled' => !empty($input['enabled']), 'base' => trailingslashit($base), 'target' => $target,
            'membership_source'=>in_array($membership_source,array('follow','live'),true)?$membership_source:'follow',
            'membership_preview'=>array_key_exists('membership_preview',$input)?!empty($input['membership_preview']):self::options()['membership_preview']);
    }

    public static function page() {
        if (!current_user_can('manage_options')) { return; }
        $o = self::options();
        ?>
        <div class="wrap"><h1>Shades Booking Connector</h1>
        <p>Connect your custom form to the existing Shades reservations dashboard. Successful submission creates a request awaiting Shades review.</p>
        <div class="notice <?php echo $o['target'] === 'live' ? 'notice-warning' : 'notice-info'; ?> inline"><p><strong>Current destination: <?php echo esc_html(ucfirst($o['target'])); ?></strong> — <?php echo esc_html($o['base']); ?>. Submissions are saved in that service's dashboard.</p></div>
        <form method="post" action="options.php">
        <?php settings_fields('shades_booking'); ?>
        <table class="form-table"><tr><th>Connection</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[enabled]" value="1" <?php checked($o['enabled']); ?>> Enable booking requests</label></td></tr>
        <tr><th><label for="shades-target">Booking destination</label></th><td><select id="shades-target" name="<?php echo esc_attr(self::OPTION); ?>[target]">
        <?php foreach (array('local' => self::LOCAL_BASE, 'staging' => self::STAGING_BASE, 'live' => self::BASE) as $target => $url) : ?>
        <option value="<?php echo esc_attr($target); ?>" data-url="<?php echo esc_attr($url); ?>" <?php selected($o['target'], $target); ?> <?php disabled($target === 'local' && !self::local_available()); ?>><?php echo esc_html(ucfirst($target)); ?></option>
        <?php endforeach; ?></select><p class="description">Choose Staging for testing; choose Live when ready to accept real reservations. Selecting a destination fills its default URL below. Save Changes applies it.</p></td></tr>
        <tr><th><label for="shades-base">Service base URL</label></th><td><input id="shades-base" class="regular-text" type="url" required name="<?php echo esc_attr(self::OPTION); ?>[base]" value="<?php echo esc_attr($o['base']); ?>"></td></tr>
        <tr><th><label for="shades-membership-source">Membership service</label></th><td><select id="shades-membership-source" name="<?php echo esc_attr(self::OPTION); ?>[membership_source]"><option value="follow" <?php selected($o['membership_source'],'follow'); ?>>Follow booking destination</option><option value="live" <?php selected($o['membership_source'],'live'); ?>>Original live website and service</option></select><p class="description">Original live reads the published membership page and uses its existing account endpoints. This selection does not change the visit/stay destination. Live application submission remains paused until duration handling is verified.</p></td></tr>
        <tr><th>Membership preview</th><td><input type="hidden" name="<?php echo esc_attr(self::OPTION); ?>[membership_preview]" value="0"><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[membership_preview]" value="1" <?php checked($o['membership_preview']); ?>> Read-only live preview: show prices and block login, registration and applications</label><p class="description">Keep enabled during verification. Unchecking permits real live account actions; application submission stays paused.</p></td></tr></table>
        <?php submit_button(); ?></form>
        <script>document.addEventListener('DOMContentLoaded',function(){var target=document.getElementById('shades-target'),base=document.getElementById('shades-base'),endpoint=document.getElementById('shades-endpoint');function preview(){endpoint.textContent=base.value.replace(/\/+$/,'')+'/Bookings/Requests/CreateVisit.php';}target.addEventListener('change',function(){base.value=this.options[this.selectedIndex].dataset.url;preview();});base.addEventListener('input',preview);});</script>
        <p><strong>Visit POST endpoint (after saving):</strong> <code id="shades-endpoint"><?php echo esc_html($o['base'] . 'Bookings/Requests/CreateVisit.php'); ?></code></p>
        <h2>Plugin updates</h2><p>Installed version: <strong><?php echo esc_html(self::VERSION); ?></strong>. Updates come from published releases in <a href="https://github.com/pmunankarmi/shades-booking" target="_blank" rel="noopener">pmunankarmi/shades-booking</a>.</p>
        <?php if (current_user_can('update_plugins')) : ?><p><a class="button" href="<?php echo esc_url(Shades_Booking_GitHub_Updater::check_url()); ?>">Check for plugin updates</a></p><?php endif; ?>
        <p>Add <code>data-shades-booking="visit"</code> or <code>data-shades-booking="stay"</code> to your form. Include <code>data-shades-result</code> for status messages. See the included README and example form.</p>
        <p>Availability, visit/stay quotes and creation are supported. Visit prices come from the selected service’s GetDynamicVisitPrice.php endpoint; install the matching service update. No demo pricing fallback is used.</p></div>
        <?php
    }

    public static function assets() {
        wp_enqueue_script('shades-booking-connector', plugins_url('assets/connector.js', __FILE__), array(), self::VERSION, true);
        wp_localize_script('shades-booking-connector', 'ShadesBookingConfig', array('root' => esc_url_raw(rest_url(self::NS . '/')), 'visitSlots'=>self::visit_slots(),
            'membershipReadOnly'=>Shades_Booking_Membership::read_only(), 'membershipApplicationEnabled'=>!Shades_Booking_Membership::live()&&!Shades_Booking_Membership::read_only(),
            'membershipSource'=>self::options()['membership_source'], 'membershipPreviewEnabled'=>(bool)self::options()['membership_preview']));
        wp_enqueue_script('shades-visit-calendar', plugins_url('assets/visit-calendar.js', __FILE__), array('shades-booking-connector'), self::VERSION, true);
        wp_enqueue_script('shades-stay-calendar', plugins_url('assets/stay-calendar.js', __FILE__), array('shades-booking-connector', 'shades-visit-calendar'), self::VERSION, true);
        wp_enqueue_script('shades-stay-form', plugins_url('assets/stay-form.js', __FILE__), array('shades-booking-connector', 'shades-stay-calendar'), self::VERSION, true);
        wp_enqueue_script('shades-stay-booking', plugins_url('assets/stay-booking.js', __FILE__), array('shades-stay-form'), self::VERSION, true);
        wp_enqueue_style('shades-stay-form', plugins_url('assets/stay-form.css', __FILE__), array(), self::VERSION);
        wp_enqueue_style('shades-visit-calendar', plugins_url('assets/visit-calendar.css', __FILE__), array(), self::VERSION);
    }

    public static function routes() {
        register_rest_route(self::NS, '/session', array('methods' => 'GET', 'callback' => array(__CLASS__, 'session'), 'permission_callback' => '__return_true'));
        register_rest_route(self::NS, '/visit/calendar', array('methods'=>'POST', 'permission_callback'=>array(__CLASS__, 'permission'), 'callback'=>array(__CLASS__, 'calendar')));
        register_rest_route(self::NS, '/stay/calendar', array('methods'=>'POST', 'permission_callback'=>array(__CLASS__, 'permission'), 'callback'=>function($request) { return self::calendar($request, 'stay'); }));
        foreach (array('visit', 'stay') as $kind) {
            foreach (array('availability', 'quote', 'create') as $action) {
                register_rest_route(self::NS, '/' . $kind . '/' . $action, array(
                    'methods' => 'POST', 'permission_callback' => array(__CLASS__, 'permission'),
                    'callback' => function ($request) use ($kind, $action) { return self::handle($request, $kind, $action); },
                ));
            }
        }
    }

    // Independent signed cookie works for logged-out visitors and cached pages.
    public static function session() {
        self::prevent_cache();
        $token = isset($_COOKIE['shades_booking_session']) ? (string) $_COOKIE['shades_booking_session'] : '';
        if (!self::valid_session($token)) {
            $value = wp_generate_password(40, false, false) . '.' . (time() + DAY_IN_SECONDS);
            $token = $value . '.' . hash_hmac('sha256', $value, wp_salt('nonce'));
            setcookie('shades_booking_session', $token, array('expires' => time() + DAY_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Strict'));
        }
        $response = new WP_REST_Response(array('token' => hash_hmac('sha256', $token, wp_salt('auth'))));
        $response->header('Cache-Control', 'no-store, private');
        return $response;
    }

    private static function valid_session($token) {
        $parts = explode('.', $token);
        return count($parts) === 3 && ctype_digit($parts[1]) && (int) $parts[1] > time()
            && hash_equals(hash_hmac('sha256', $parts[0] . '.' . $parts[1], wp_salt('nonce')), $parts[2]);
    }

    public static function permission($request) {
        if (!self::options()['enabled']) { return new WP_Error('disabled', 'Booking connection is not enabled.', array('status' => 503)); }
        $cookie = isset($_COOKIE['shades_booking_session']) ? (string) $_COOKIE['shades_booking_session'] : '';
        if (!self::valid_session($cookie) || !hash_equals(hash_hmac('sha256', $cookie, wp_salt('auth')), (string) $request->get_header('X-Shades-Token'))) {
            return new WP_Error('session', 'Refresh the booking form and try again.', array('status' => 403));
        }
        if (strlen($request->get_body()) > 65536) { return new WP_Error('size', 'Booking data is too large.', array('status' => 413)); }
        // Hash only the server-observed IP; never trust client forwarding headers.
        $key = 'shades_rate_' . hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', wp_salt('auth'));
        $count = (int) get_transient($key);
        if ($count >= 60) { return new WP_Error('rate', 'Too many requests. Please wait a minute.', array('status' => 429)); }
        set_transient($key, $count + 1, MINUTE_IN_SECONDS);
        return true;
    }

    private static function invalid($message) {
        return new WP_Error('invalid_booking', $message, array('status' => 400));
    }

    private static function date_valid($value) {
        if (!is_string($value)) { return false; }
        $d = DateTime::createFromFormat('!Y-m-d', $value);
        return $d && $d->format('Y-m-d') === $value;
    }

    private static function calendar_key($date, $guests) {
        return 'shades_calendar_' . hash('sha256', self::options()['base'] . '|' . $date . '|' . $guests);
    }

    public static function calendar($request, $kind = 'visit') {
        $data = $request->get_json_params();
        if (!is_array($data)) { $data = $request->get_body_params(); }
        $dates = $data['Dates'] ?? null;
        $guests = filter_var($data['SearchGuests'] ?? null, FILTER_VALIDATE_INT);
        if (!is_array($dates) || count($dates) < 1 || count($dates) > 7 || $guests === false || $guests < 1 || $guests > 20) {
            return self::invalid('Calendar requests require 1–7 dates and 1–20 guests.');
        }
        $type = $data['SearchType'] ?? ''; $nights = filter_var($data['Nights'] ?? null, FILTER_VALIDATE_INT);
        if ($kind === 'stay' && (!in_array($type, array('glamp-1','glamp-2','glamp-3','chalet-1','villa-1'), true) || $nights === false || $nights < 1 || $nights > 14)) {
            return self::invalid('Stay calendars require a supported accommodation type and 1–14 nights.');
        }
        foreach ($dates as $date) {
            if (!self::date_valid($date) || $date < wp_date('Y-m-d')) { return self::invalid('Choose valid current or future calendar dates.'); }
        }
        $results = array(); $unreachable = false;
        foreach (array_unique($dates) as $date) {
            $key = $kind === 'stay' ? 'shades_staycal_' . hash('sha256', self::options()['base'] . '|' . $type . '|' . $nights . '|' . $guests . '|' . $date) : self::calendar_key($date, $guests);
            $cached = get_transient($key);
            if (in_array($cached, array('Available', 'Unavailable', 'Closed'), true)) { $results[$date] = $cached; continue; }
            if ($unreachable) { $results[$date] = 'Error'; continue; }
            $subrequest = new WP_REST_Request('POST');
            if ($kind === 'stay') {
                $end = (new DateTime($date))->modify('+' . $nights . ' days')->format('Y-m-d');
                $subrequest->set_body_params(array('SearchDateStart'=>$date, 'SearchDateEnd'=>$end, 'SearchType'=>$type, 'SearchGuests'=>$guests));
            } else { $subrequest->set_body_params(array('SearchDate'=>$date, 'SearchGuests'=>$guests)); }
            $result = self::handle($subrequest, $kind, 'availability');
            if (is_wp_error($result)) {
                // The archived service uses HTTP 501 for its weekday closure rule.
                if ($result->get_error_code() === 'booking_rejected' && strtolower(trim($result->get_error_message())) === 'invalid day of week.') {
                    $results[$date] = 'Closed'; set_transient($key, 'Closed', 30);
                } else { $results[$date] = 'Error'; $unreachable = true; }
                continue;
            }
            $response = $result->get_data();
            $results[$date] = $response['Result'];
            set_transient($key, $response['Result'], 30);
        }
        $output = array('Dates'=>$results, 'SearchGuests'=>$guests, 'CacheSeconds'=>30);
        if ($kind === 'stay') { $output['SearchType'] = $type; $output['Nights'] = $nights; }
        return new WP_REST_Response($output);
    }

    private static function service_age($age) {
        // Only the supplied local/staging legacy backend uses Under10 for this category.
        return $age === 'Kids 2-10' && in_array(self::options()['base'], array(self::LOCAL_BASE, self::STAGING_BASE), true) ? 'Under10' : $age;
    }

    private static function guest_ages() {
        $ages = array('19-30','30+','11-18','Under10','Kids 2-10');
        if (!in_array(self::options()['base'], array(self::LOCAL_BASE, self::STAGING_BASE), true)) { $ages[] = 'Household Assistant'; }
        return $ages;
    }

    public static function visit_slots() {
        return apply_filters('shades_booking_allowed_slots', array('Before6PM', 'After6PM', 'After6PM_Dinner', 'After6PM_NoDinner', 'HTPS', 'HTBS', 'ConcertAccess', 'PoolTable', 'BeachTable'));
    }

    public static function payload($data, $kind, $action) {
        if (!is_array($data)) { return self::invalid('Invalid booking data.'); }
        $out = array();
        $dates = $kind === 'visit' ? array('SearchDate') : array('SearchDateStart', 'SearchDateEnd');
        foreach ($dates as $key) {
            if (!self::date_valid($data[$key] ?? null) || $data[$key] < wp_date('Y-m-d')) { return self::invalid('Choose a valid future booking date.'); }
            $out[$key] = $data[$key];
        }
        if ($kind === 'stay') {
            if ($out['SearchDateEnd'] <= $out['SearchDateStart']) { return self::invalid('Check-out must be after check-in.'); }
            if (!in_array($data['SearchType'] ?? '', array('glamp-1', 'glamp-2', 'glamp-3', 'chalet-1', 'villa-1'), true)) { return self::invalid('Choose a valid accommodation type.'); }
            $out['SearchType'] = $data['SearchType'];
        }
        if ($action === 'availability') {
            $n = filter_var($data['SearchGuests'] ?? null, FILTER_VALIDATE_INT);
            if ($n === false || $n < 1 || $n > 20) { return self::invalid('Bookings must have 1–20 guests.'); }
            $out['SearchGuests'] = $n;
            return $out;
        }
        if ($kind === 'stay' && $action === 'quote') {
            $n = filter_var($data['SearchGuests'] ?? null, FILTER_VALIDATE_INT);
            if ($n === false || $n < 1 || $n > 20) { return self::invalid('Choose 1–20 guests.'); }
            if ((new DateTime($out['SearchDateStart']))->diff(new DateTime($out['SearchDateEnd']))->days > 14) { return self::invalid('Stay quotes support up to 14 nights.'); }
            return array_merge($out, array('SearchGuests'=>$n, 'GuestData'=>wp_json_encode(array_fill(0, $n, (object) array())), 'ReferralCode'=>''));
        }
        if ($kind === 'visit' && $action === 'quote') {
            $slots = self::visit_slots();
            if (!in_array($data['TimeSlot'] ?? '', $slots, true)) { return self::invalid('Choose a valid visit period.'); }
            $guests = $data['guests'] ?? array();
            if (!is_array($guests) || count($guests) < 1 || count($guests) > 20) { return self::invalid('Choose 1–20 guest categories.'); }
            $clean = array();
            foreach ($guests as $guest) {
                if (!is_array($guest) || !in_array($guest['gender'] ?? '', array('Male','Female'), true) || !in_array($guest['age'] ?? '', self::guest_ages(), true)) { return self::invalid('Choose supported guest categories.'); }
                $clean[] = array('gender'=>$guest['gender'], 'age'=>self::service_age($guest['age']));
            }
            if (in_array($data['TimeSlot'], array('HTPS','HTBS'), true) && count($clean) % 4 !== 0) { return self::invalid('High-table bookings require groups of four guests.'); }
            return array('SearchDate'=>$out['SearchDate'], 'TimeSlot'=>$data['TimeSlot'], 'GuestData'=>wp_json_encode($clean));
        }
        if ($kind === 'stay' && $action === 'create') { $out['searchDays'] = (new DateTime($out['SearchDateStart']))->diff(new DateTime($out['SearchDateEnd']))->days; }
        if (empty($data['agreement']) || !in_array($data['agreement'], array(true, 'true', '1', 1, 'on'), true)) { return self::invalid('Please accept the booking terms.'); }
        if (!empty($data['website'])) { return self::invalid('Unable to submit this form.'); }
        if ($kind === 'visit') {
            $slots = self::visit_slots();
            if (!in_array($data['TimeSlot'] ?? '', $slots, true)) { return self::invalid('Choose a valid visit period.'); }
            $out['TimeSlot'] = $data['TimeSlot'];
            $out['Type'] = in_array($data['Type'] ?? '', array(true, 'true', 1, '1'), true) ? 'true' : 'false';
        }
        $out['Referer'] = is_scalar($data['Referer'] ?? '') ? sanitize_text_field((string) ($data['Referer'] ?? '')) : '';
        $guests = $data['GuestData'] ?? ($data['guests'] ?? array());
        if (is_string($guests)) { $guests = json_decode($guests, true); }
        if (!is_array($guests) || count($guests) < 1 || count($guests) > 20) { return self::invalid('Provide details for 1–20 guests.'); }
        $clean = array(); $primary = 0;
        foreach ($guests as $i => $guest) {
            if (!is_array($guest)) { return self::invalid('Invalid guest details.'); }
            $g = array('isPrimary' => in_array($guest['isPrimary'] ?? false, array(true, 'true', '1', 1, 'on'), true));
            $primary += $g['isPrimary'] ? 1 : 0;
            foreach (array('forename', 'surname', 'gender', 'age', 'phone', 'email', 'ID') as $field) {
                if (!isset($guest[$field]) || !is_scalar($guest[$field])) { return self::invalid('Every guest needs name, gender, age, phone, email and ID.'); }
                $g[$field] = sanitize_text_field((string) $guest[$field]);
                if ($g[$field] === '' || strlen($g[$field]) > 254) { return self::invalid('Complete all guest fields with valid values.'); }
            }
            if (!in_array($g['gender'], array('Male', 'Female'), true) || !in_array($g['age'], $g['isPrimary'] ? array('19-30', '30+') : self::guest_ages(), true)) { return self::invalid('Choose a supported guest gender and age; the primary guest must be an adult.'); }
            $g['age'] = self::service_age($g['age']);
            $g['phone'] = preg_replace('/[\s()\-]/', '', $g['phone']);
            if (!is_email($g['email']) || !preg_match('/^\+?\d+$/', $g['phone']) || strlen($g['phone']) < 10 || strlen($g['ID']) !== 10) { return self::invalid('Each guest needs a valid email, phone and 10-character ID.'); }
            $clean[] = $g;
        }
        if ($primary !== 1) { return self::invalid('Select exactly one adult primary guest.'); }
        if ($kind === 'visit' && in_array($out['TimeSlot'], array('HTPS', 'HTBS'), true) && count($clean) % 4 !== 0) { return self::invalid('High-table bookings require groups of four guests.'); }
        $out['GuestData'] = wp_json_encode($clean);
        return $out;
    }

    public static function handle($request, $kind, $action) {
        $data = $request->get_json_params();
        if (!is_array($data)) { $data = $request->get_body_params(); }
        $payload = self::payload($data, $kind, $action);
        if (is_wp_error($payload)) { return $payload; }
        $lock = ''; $cache = '';
        if ($action === 'create') {
            $id = (string) $request->get_header('Idempotency-Key');
            if (!preg_match('/^[a-zA-Z0-9-]{16,80}$/', $id)) { return self::invalid('A unique submission key is required.'); }
            $cookie = (string) ($_COOKIE['shades_booking_session'] ?? '');
            $hash = hash_hmac('sha256', self::options()['base'] . $kind . wp_json_encode($payload), wp_salt('auth'));
            $cache = 'shades_result_' . hash_hmac('sha256', self::options()['base'] . $cookie . $id, wp_salt('auth'));
            $saved = get_transient($cache);
            if ($saved) {
                if ($saved['hash'] !== $hash) { return new WP_Error('key_reused', 'This submission key belongs to different details.', array('status' => 409)); }
                if (isset($saved['reference'])) {
                    Shades_Booking_Records::capture($saved['reference'], $kind, $payload, self::options());
                    return new WP_REST_Response(array('Created' => $saved['reference']));
                }
                return new WP_Error('uncertain', 'This request may already have been received. Contact Shades before submitting again.', array('status' => 409));
            }
            $lock = 'shades_lock_' . hash_hmac('sha256', $cookie . $hash, wp_salt('auth'));
            // Unique option insert provides an atomic lock across PHP workers.
            if (!add_option($lock, time(), '', false)) { return new WP_Error('duplicate', 'These booking details have already been submitted. Check your reference or contact Shades.', array('status' => 409)); }
            wp_schedule_single_event(time() + DAY_IN_SECONDS, 'shades_booking_unlock', array($lock));
            set_transient($cache, array('hash' => $hash), DAY_IN_SECONDS);
        }
        $routes = array('visit' => array('availability' => 'GetVisitAvailabilityForDate.php', 'quote' => 'GetDynamicVisitPrice.php', 'create' => 'CreateVisit.php'), 'stay' => array('availability' => 'GetStayAvailabilityForDate.php', 'quote' => 'GetDynamicStayPrice.php', 'create' => 'CreateStay.php'));
        $url = self::options()['base'] . 'Bookings/Requests/' . $routes[$kind][$action];
        // Only the explicit local environment may reach this exact loopback URL.
        $allow_host = function ($allowed, $host, $candidate) use ($url) {
            return self::local_test() && $candidate === $url && $host === '127.0.0.1' ? true : $allowed;
        };
        $allow_port = function ($ports, $host, $candidate) use ($url) {
            return self::local_test() && $candidate === $url && $host === '127.0.0.1' ? array_merge($ports, array(8088)) : $ports;
        };
        if (self::local_test()) {
            add_filter('http_request_host_is_external', $allow_host, 10, 3);
            add_filter('http_allowed_safe_ports', $allow_port, 10, 3);
        }
        try {
        $response = wp_safe_remote_post($url, array(
            'timeout' => $action === 'availability' ? 8 : 30, 'redirection' => 0, 'limit_response_size' => 65536,
            'user-agent' => 'ShadesBookingConnector/' . self::VERSION . '; ' . home_url('/'),
            'headers' => array('Accept' => 'application/json'), 'body' => $payload,
        ));
        } finally {
            if (self::local_test()) {
                remove_filter('http_request_host_is_external', $allow_host, 10);
                remove_filter('http_allowed_safe_ports', $allow_port, 10);
            }
        }
        if (is_wp_error($response)) { return new WP_Error('service_unreachable', $action === 'create' ? 'The service did not confirm the result. Your request may have been received; contact Shades before retrying.' : 'Unable to check availability. Please try again.', array('status' => 502)); }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $status = wp_remote_retrieve_response_code($response);
        if ($action === 'quote' && ($status === 404 || (is_array($body) && ($body['Error'] ?? '') === 'Endpoint not found.'))) {
            return new WP_Error('quote_endpoint_unavailable', ucfirst($kind) . ' pricing is not available on the selected booking service. Contact Shades before booking.', array('status'=>503));
        }
        if (is_array($body) && !empty($body['Error'])) {
            // The archive uses 501 for validation failures; these are definitive rejections.
            if ($lock) { delete_option($lock); delete_transient($cache); }
            $errors = is_array($body['Error']) ? $body['Error'] : array($body['Error']);
            $errors = array_slice(array_map(function ($e) { return is_scalar($e) ? sanitize_text_field((string) $e) : 'Booking rejected.'; }, $errors), 0, 20);
            return new WP_Error('booking_rejected', implode(' ', $errors), array('status' => 422));
        }
        if ($status >= 200 && $status < 300 && is_array($body)) {
            if ($action === 'quote') {
                foreach (($kind === 'stay' ? array('price','vatAmount','municipalityFeeAmount','totalWithTaxes') : array('price','vatAmount','totalWithTaxes')) as $field) {
                    if (!isset($body[$field]) || !is_numeric($body[$field]) || !is_finite((float) $body[$field]) || (float) $body[$field] < 0) { return new WP_Error('invalid_quote', 'Service pricing is unavailable.', array('status'=>502)); }
                }
                $base = (float) $body['price']; $vat = (float) $body['vatAmount']; $total = (float) $body['totalWithTaxes'];
                $municipality = $kind === 'stay' ? (float) $body['municipalityFeeAmount'] : 0.0;
                if ($total <= 0) { return new WP_Error('pricing_unavailable', 'A bookable price is unavailable for this selection. Choose another period or contact Shades.', array('status'=>503)); }
                if (($kind === 'stay' && ($body['success'] ?? true) !== true) || abs(round($base + $vat + $municipality) - $total) > 0.01 || ($body['currency'] ?? 'SAR') !== 'SAR') { return new WP_Error('invalid_quote', 'Service pricing is unavailable.', array('status'=>502)); }
                Shades_Booking_Records::remember_quote($kind, $payload, $total, self::options());
                if ($kind === 'stay') { return new WP_REST_Response(array('price'=>$base, 'vatAmount'=>$vat, 'municipalityFeeAmount'=>$municipality, 'totalWithTaxes'=>$total, 'currency'=>'SAR', 'source'=>'service')); }
                return new WP_REST_Response(array('price'=>$base, 'defaultPrice'=>$base, 'vatAmount'=>$vat, 'totalWithTaxes'=>$total, 'discount'=>0, 'currency'=>'SAR', 'source'=>'service', 'dayType'=>'service', 'lines'=>array(array('cat'=>'serviceQuote', 'n'=>1, 'unit'=>$base, 'gross'=>$total))));
            }
            if ($action === 'availability' && in_array($body['Result'] ?? '', array('Available', 'Unavailable', 'Closed'), true)) { return new WP_REST_Response(array('Result' => $body['Result'])); }
            if ($action === 'create' && isset($body['Created']) && filter_var($body['Created'], FILTER_VALIDATE_INT) && (int) $body['Created'] > 0) {
                if ($kind === 'visit') {
                    for ($count = 1; $count <= 20; $count++) { delete_transient(self::calendar_key($payload['SearchDate'], $count)); }
                }
                set_transient($cache, array('hash' => $hash, 'reference' => (int) $body['Created']), DAY_IN_SECONDS);
                Shades_Booking_Records::capture($body['Created'], $kind, $payload, self::options());
                return new WP_REST_Response(array('Created' => (int) $body['Created']), 201);
            }
            if ($action === 'create' && ($body['Result'] ?? '') === 'Closed') {
                delete_option($lock); delete_transient($cache);
                return new WP_Error('closed', 'The selected date is closed.', array('status' => 422));
            }
        }
        return new WP_Error('unexpected_response', $action === 'create' ? 'The service did not confirm the result. Contact Shades before submitting again.' : 'The booking service returned an unexpected response.', array('status' => 502));
    }
}
add_action('shades_booking_unlock', function ($key) { if (strpos($key, 'shades_lock_') === 0) { delete_option($key); } });
require_once __DIR__ . '/includes/class-booking-records.php';
Shades_Booking_Records::boot();
require_once __DIR__ . '/includes/class-membership-catalogue.php';
require_once __DIR__ . '/includes/class-membership.php';
Shades_Booking_Membership::boot();
Shades_Booking_Connector::boot();
require_once __DIR__ . '/includes/class-github-updater.php';
Shades_Booking_GitHub_Updater::boot(__FILE__);

// Load after standalone plugins to avoid duplicate reports classes and menus.
add_action('plugins_loaded', function () {
    if (!class_exists('Shades_Staging_Reports')) {
        require_once __DIR__ . '/includes/staging-reports/shades-staging-reports.php';
    }
}, 20);

require_once __DIR__ . '/includes/class-hotel-requests.php';
Shades_Hotel_Requests::boot();
