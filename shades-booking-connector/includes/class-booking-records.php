<?php
defined('ABSPATH') || exit;

/** Local receipts only. This class never creates or changes a service booking. */
final class Shades_Booking_Records {
    const SCHEMA = '1';
    const SCHEMA_OPTION = 'shades_booking_records_schema';
    const FAILURE_OPTION = 'shades_booking_records_write_failed';

    public static function boot() {
        add_action('init', array(__CLASS__, 'install'));
        add_action('admin_menu', array(__CLASS__, 'menu'), 15);
        add_action('admin_post_shades_booking_record_existing', array(__CLASS__, 'import_existing'));
    }

    public static function table() { global $wpdb; return $wpdb->prefix . 'shades_booking_records'; }

    private static function limit($text, $length) {
        return function_exists('mb_substr') ? mb_substr($text, 0, $length, 'UTF-8') : substr($text, 0, $length);
    }

    public static function install() {
        if (get_option(self::SCHEMA_OPTION) === self::SCHEMA) { return; }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $collate = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            service_key char(64) NOT NULL,
            service_url varchar(255) NOT NULL,
            destination varchar(16) NOT NULL,
            service_reference bigint(20) unsigned NOT NULL,
            booking_kind varchar(10) NOT NULL,
            date_start date NOT NULL,
            date_end date DEFAULT NULL,
            booking_selection varchar(64) NOT NULL DEFAULT '',
            guest_count smallint(5) unsigned NOT NULL,
            primary_name varchar(255) NOT NULL DEFAULT '',
            primary_email varchar(254) NOT NULL DEFAULT '',
            primary_phone varchar(64) NOT NULL DEFAULT '',
            total_sar decimal(12,2) DEFAULT NULL,
            record_source varchar(16) NOT NULL,
            recorded_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY service_receipt (service_key,service_reference,booking_kind),
            KEY destination_date (destination,date_start)
        ) $collate;");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
            update_option(self::SCHEMA_OPTION, self::SCHEMA, false);
        }
    }

    private static function quote_key($kind, $payload, $options) {
        $guests = json_decode($payload['GuestData'] ?? '[]', true) ?: array();
        $plan = array_map(function ($guest) { return array($guest['gender'] ?? '', $guest['age'] ?? ''); }, $guests);
        $selection = $kind === 'visit'
            ? array($payload['SearchDate'] ?? '', $payload['TimeSlot'] ?? '', $plan)
            : array($payload['SearchDateStart'] ?? '', $payload['SearchDateEnd'] ?? '', $payload['SearchType'] ?? '', (int) ($payload['SearchGuests'] ?? count($guests)));
        return 'shades_record_quote_' . hash_hmac('sha256', $options['base'] . $kind . ($_COOKIE['shades_booking_session'] ?? '') . wp_json_encode($selection), wp_salt('auth'));
    }

    public static function remember_quote($kind, $payload, $total, $options) {
        set_transient(self::quote_key($kind, $payload, $options), number_format((float) $total, 2, '.', ''), 10 * MINUTE_IN_SECONDS);
    }

    public static function capture($reference, $kind, $payload, $options) {
        // Recording must never turn an accepted service booking into a retryable failure.
        try {
            global $wpdb;
            if (!isset($wpdb)) { return false; }
            $guests = json_decode($payload['GuestData'] ?? '[]', true) ?: array();
            $primary = array();
            foreach ($guests as $guest) { if (!empty($guest['isPrimary'])) { $primary = $guest; break; } }
            $quote = get_transient(self::quote_key($kind, $payload, $options));
            return self::save(array(
                'service_reference' => (int) $reference, 'booking_kind' => $kind,
                'date_start' => $payload[$kind === 'visit' ? 'SearchDate' : 'SearchDateStart'],
                'date_end' => $kind === 'stay' ? $payload['SearchDateEnd'] : null,
                'booking_selection' => $payload[$kind === 'visit' ? 'TimeSlot' : 'SearchType'],
                'guest_count' => count($guests),
                'primary_name' => self::limit(trim(($primary['forename'] ?? '') . ' ' . ($primary['surname'] ?? '')), 255),
                'primary_email' => self::limit($primary['email'] ?? '', 254), 'primary_phone' => self::limit($primary['phone'] ?? '', 64),
                'total_sar' => $quote === false ? null : $quote, 'record_source' => 'connector',
            ), $options);
        } catch (Throwable $error) {
            update_option(self::FAILURE_OPTION, time(), false);
            return false;
        }
    }

    public static function save($data, $options) {
        global $wpdb;
        self::install();
        $base = trailingslashit($options['base']);
        $row = array_merge(array(
            'service_key' => hash('sha256', $base), 'service_url' => $base,
            'destination' => $options['target'], 'recorded_at' => current_time('mysql', true),
        ), $data);
        $columns = array(); $formats = array(); $values = array();
        foreach ($row as $column => $value) {
            $columns[] = '`' . $column . '`';
            $formats[] = $value === null ? 'NULL' : '%s';
            if ($value !== null) { $values[] = $value; }
        }
        // The unique service/kind/reference key also prevents duplicates on cached replays.
        $sql = 'INSERT INTO ' . self::table() . ' (' . implode(',', $columns) . ') VALUES (' . implode(',', $formats) . ') ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)';
        $result = $wpdb->query($wpdb->prepare($sql, $values));
        if ($result === false) { update_option(self::FAILURE_OPTION, time(), false); return false; }
        return true;
    }

    public static function menu() {
        add_submenu_page('shades-booking', 'Booking Records', 'Booking Records', 'manage_options', 'shades-booking-records', array(__CLASS__, 'page'));
    }

    public static function page() {
        if (!current_user_can('manage_options')) { wp_die('You do not have permission to view booking records.'); }
        global $wpdb;
        $search = substr(sanitize_text_field(wp_unslash($_GET['s'] ?? '')), 0, 80);
        $target = sanitize_key($_GET['destination'] ?? '');
        $page = max(1, (int) ($_GET['paged'] ?? 1));
        $where = '1=1'; $args = array();
        if (in_array($target, array('local', 'staging', 'live'), true)) { $where .= ' AND destination=%s'; $args[] = $target; }
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where .= ' AND (service_reference LIKE %s OR primary_name LIKE %s OR primary_email LIKE %s)';
            array_push($args, $like, $like, $like);
        }
        $table = self::table();
        $count_sql = "SELECT COUNT(*) FROM $table WHERE $where";
        $count = (int) $wpdb->get_var($args ? $wpdb->prepare($count_sql, $args) : $count_sql);
        $page = min($page, max(1, (int) ceil($count / 20)));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", array_merge($args, array(20, ($page - 1) * 20))), ARRAY_A);
        echo '<div class="wrap"><h1>Booking Records</h1><p>Local records of requests accepted by the booking service. Service approval, payment and later status changes are managed in the service dashboard and are not synchronized here.</p>';
        if (get_option(self::FAILURE_OPTION)) { echo '<div class="notice notice-error"><p>A service booking was accepted but a local record could not be saved. Check the service dashboard and database; do not submit the booking again.</p></div>'; }
        if (isset($_GET['recorded'])) { echo '<div class="notice notice-success"><p>Existing booking reference recorded locally. No booking was submitted to the service.</p></div>'; }
        echo '<form method="get"><input type="hidden" name="page" value="shades-booking-records"><label>Destination <select name="destination"><option value="">All destinations</option>';
        foreach (array('local', 'staging', 'live') as $value) { echo '<option value="' . esc_attr($value) . '" ' . selected($target, $value, false) . '>' . esc_html(ucfirst($value)) . '</option>'; }
        echo '</select></label> <label>Search reference, guest or email <input name="s" value="' . esc_attr($search) . '"></label> <button class="button">Filter</button></form><p>' . esc_html($count) . ' record(s). Times shown in UTC.</p><table class="widefat striped"><thead><tr><th>Service reference</th><th>Destination</th><th>Booking</th><th>Dates</th><th>Guests</th><th>Primary guest</th><th>Total SAR</th><th>Record</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr><td>#' . esc_html($row['service_reference']) . '</td><td>' . esc_html(ucfirst($row['destination'])) . '</td><td>' . esc_html(ucfirst($row['booking_kind'])) . '<br>' . esc_html($row['booking_selection']) . '</td><td>' . esc_html($row['date_start']) . ($row['date_end'] ? '<br>to ' . esc_html($row['date_end']) : '') . '</td><td>' . esc_html($row['guest_count']) . '</td><td>' . esc_html($row['primary_name']) . '<details><summary>Contact</summary>' . esc_html($row['primary_email']) . '<br>' . esc_html($row['primary_phone']) . '</details></td><td>' . ($row['total_sar'] === null ? 'See service' : esc_html(number_format((float) $row['total_sar'], 2))) . '</td><td>' . esc_html($row['record_source'] === 'connector' ? 'Service accepted' : 'Manually recorded') . '<br>' . esc_html($row['recorded_at']) . '</td></tr>';
        }
        if (!$rows) { echo '<tr><td colspan="8">No booking records yet. New successful connector bookings will appear here.</td></tr>'; }
        echo '</tbody></table>';
        echo wp_kses_post(paginate_links(array('base' => add_query_arg('paged', '%#%'), 'format' => '', 'current' => $page, 'total' => max(1, (int) ceil($count / 20)))));
        self::import_form();
        echo '</div>';
    }

    private static function import_form() {
        echo '<details style="margin-top:24px"><summary>Add an existing service booking</summary><p>Use this only after verifying the reference in the service dashboard. This records a local copy and does not create, approve or change a service booking. Older bookings are not imported automatically.</p><p>Destination: <strong>' . esc_html(ucfirst(Shades_Booking_Connector::options()['target'])) . '</strong> (current connector setting).</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="shades_booking_record_existing">';
        wp_nonce_field('shades_booking_record_existing');
        echo '<p><label>Service reference <input type="number" min="1" name="reference" required></label> <label>Booking type <select name="kind"><option value="visit">Visit</option><option value="stay">Stay</option></select></label></p>';
        foreach (array('date_start'=>'Arrival / visit date', 'date_end'=>'Departure date (stays only)', 'booking_selection'=>'Visit period / accommodation code', 'guest_count'=>'Guest count', 'primary_name'=>'Primary guest name', 'primary_email'=>'Primary guest email', 'primary_phone'=>'Primary guest phone', 'total_sar'=>'Verified total SAR (optional)') as $name=>$label) {
            $type = in_array($name, array('date_start','date_end'), true) ? 'date' : ($name === 'primary_email' ? 'email' : ($name === 'guest_count' ? 'number' : 'text'));
            echo '<p><label>' . esc_html($label) . ' <input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" ' . (in_array($name, array('date_start','guest_count','booking_selection','primary_name'), true) ? 'required' : '') . '></label></p>';
        }
        echo '<button class="button">Record existing booking locally</button></form></details>';
    }

    public static function import_existing() {
        if (!current_user_can('manage_options')) { wp_die('You do not have permission to add booking records.'); }
        check_admin_referer('shades_booking_record_existing');
        $input = wp_unslash($_POST);
        $kind = $input['kind'] ?? '';
        $reference = filter_var($input['reference'] ?? '', FILTER_VALIDATE_INT);
        $guests = filter_var($input['guest_count'] ?? '', FILTER_VALIDATE_INT);
        $date = sanitize_text_field($input['date_start'] ?? '');
        $end = sanitize_text_field($input['date_end'] ?? '');
        $valid_date = function ($value) { $parsed = DateTime::createFromFormat('!Y-m-d', $value); return $parsed && $parsed->format('Y-m-d') === $value; };
        if (!$reference || $reference < 1 || !in_array($kind, array('visit','stay'), true) || !$guests || $guests < 1 || $guests > 20 || !$valid_date($date) || ($kind === 'stay' && (!$valid_date($end) || $end <= $date))) { wp_die('Provide a valid reference, booking type, guest count and dates.'); }
        $data = array('service_reference'=>$reference, 'booking_kind'=>$kind, 'date_start'=>$date, 'date_end'=>$kind === 'stay' ? $end : null, 'guest_count'=>$guests, 'record_source'=>'manual');
        foreach (array('booking_selection'=>64,'primary_name'=>255,'primary_email'=>254,'primary_phone'=>64) as $key=>$limit) { $data[$key] = self::limit(sanitize_text_field($input[$key] ?? ''), $limit); }
        if (!$data['booking_selection'] || !$data['primary_name'] || ($data['primary_email'] && !is_email($data['primary_email']))) { wp_die('Provide a guest name, booking selection and valid email if supplied.'); }
        $amount = trim((string) ($input['total_sar'] ?? ''));
        if ($amount !== '' && (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $amount) || (float) $amount <= 0)) { wp_die('Provide a positive total with up to two decimal places, or leave it blank.'); }
        $data['total_sar'] = $amount === '' ? null : number_format((float) $amount, 2, '.', '');
        if (!self::save($data, Shades_Booking_Connector::options())) { wp_die('The local record could not be saved. No service booking was made.'); }
        wp_safe_redirect(admin_url('admin.php?page=shades-booking-records&recorded=1'));
        exit;
    }
}
