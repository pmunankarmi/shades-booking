<?php
defined('ABSPATH') || exit;

/** Native WordPress plugin updates from this plugin's published GitHub assets. */
final class Shades_Booking_GitHub_Updater {
    const REPO = 'pmunankarmi/shades-booking';
    const URL = 'https://github.com/pmunankarmi/shades-booking';
    const API = 'https://api.github.com/repos/pmunankarmi/shades-booking/releases/latest';
    const CACHE = 'shades_booking_github_release_v2';
    const CHECKED = 'shades_booking_github_checked_v1';
    private static $file;

    public static function boot($file) {
        self::$file = plugin_basename($file);
        add_filter('update_plugins_github.com', array(__CLASS__, 'update'), 10, 4);
        add_filter('plugins_api', array(__CLASS__, 'info'), 10, 3);
        add_filter('upgrader_pre_download', array(__CLASS__, 'download'), 10, 4);
        add_filter('plugin_action_links_' . self::$file, array(__CLASS__, 'links'));
        add_action('admin_post_shades_booking_check_updates', array(__CLASS__, 'check_now'));
        add_action('admin_init', array(__CLASS__, 'refresh'));
        add_action('upgrader_process_complete', array(__CLASS__, 'clear_after_update'), 10, 2);
    }

    public static function links($links) {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=shades-booking')) . '">Settings</a>');
        return $links;
    }

    public static function check_url() {
        return wp_nonce_url(admin_url('admin-post.php?action=shades_booking_check_updates'), 'shades_booking_check_updates');
    }

    public static function check_now() {
        if (!current_user_can('update_plugins')) { wp_die('You cannot update plugins.'); }
        check_admin_referer('shades_booking_check_updates');
        delete_site_transient(self::CACHE);
        delete_site_transient(self::CHECKED);
        wp_clean_plugins_cache(true);
        self::refresh();
        wp_update_plugins();
        wp_safe_redirect(admin_url('plugins.php'));
        exit;
    }

    /** Populate only our native update entry; preserve other plugins and core check timestamps. */
    public static function refresh() {
        if (!current_user_can('update_plugins')) { return; }
        if (($GLOBALS['pagenow'] ?? '') === 'update-core.php' && ($_GET['force-check'] ?? '') === '1') {
            delete_site_transient(self::CACHE);
            delete_site_transient(self::CHECKED);
        }
        if (get_site_transient(self::CHECKED)) { return; }
        set_site_transient(self::CHECKED, 1, 15 * MINUTE_IN_SECONDS);
        $release = self::release();
        if (!$release) { return; }
        $state = get_site_transient('update_plugins');
        if (!is_object($state)) { $state = new stdClass(); }
        foreach (array('response','no_update','checked') as $key) {
            if (!isset($state->$key) || !is_array($state->$key)) { $state->$key = array(); }
        }
        $entry = (object) array('id'=>self::URL,'slug'=>'shades-booking-connector','plugin'=>self::$file,
            'new_version'=>$release['version'],'url'=>self::URL,'package'=>$release['package'],
            'requires'=>'6.0','requires_php'=>'7.4');
        $state->checked[self::$file] = Shades_Booking_Connector::VERSION;
        unset($state->response[self::$file],$state->no_update[self::$file]);
        if (version_compare($release['version'],Shades_Booking_Connector::VERSION,'>')) {
            $state->response[self::$file] = $entry;
        } else {
            $state->no_update[self::$file] = $entry;
        }
        set_site_transient('update_plugins',$state);
    }

    public static function clear_after_update($upgrader,$extra) {
        if (($extra['type'] ?? '')==='plugin' && in_array(self::$file,$extra['plugins'] ?? array($extra['plugin'] ?? ''),true)) {
            delete_site_transient(self::CACHE);
            delete_site_transient(self::CHECKED);
        }
    }

    public static function release() {
        $cached = get_site_transient(self::CACHE);
        if ($cached !== false) { return $cached; }
        $response = wp_safe_remote_get(self::API, array(
            'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 262144,
            'headers' => array('Accept' => 'application/vnd.github+json'),
            'user-agent' => 'ShadesBookingConnector/' . Shades_Booking_Connector::VERSION,
        ));
        $release = array();
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (is_array($body) && empty($body['draft']) && empty($body['prerelease'])
                && preg_match('/^v?(\d+\.\d+\.\d+)$/', $body['tag_name'] ?? '', $match)) {
                $expected = self::URL . '/releases/download/' . $body['tag_name'] . '/shades-booking-connector.zip';
                foreach (($body['assets'] ?? array()) as $asset) {
                    if (($asset['name'] ?? '') === 'shades-booking-connector.zip'
                        && ($asset['browser_download_url'] ?? '') === $expected
                        && preg_match('/^sha256:([a-f0-9]{64})$/', $asset['digest'] ?? '', $digest)) {
                        $release = array('version' => $match[1], 'package' => $expected, 'sha256' => $digest[1], 'notes' => (string) ($body['body'] ?? ''));
                        break;
                    }
                }
            }
        }
        set_site_transient(self::CACHE, $release, empty($release) ? 5 * MINUTE_IN_SECONDS : 15 * MINUTE_IN_SECONDS);
        return $release;
    }

    public static function update($update, $plugin_data, $plugin_file, $locales) {
        if ($plugin_file !== self::$file) { return $update; }
        $release = self::release();
        if (!$release) { return $update; }
        return array('id' => self::URL, 'slug' => 'shades-booking-connector',
            'version' => $release['version'], 'url' => self::URL, 'package' => $release['package'],
            'requires' => '6.0', 'requires_php' => '7.4');
    }

    public static function info($result, $action, $args) {
        if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'shades-booking-connector') { return $result; }
        $release = self::release();
        if (!$release) { return $result; }
        return (object) array('name' => 'Shades Booking Connector', 'slug' => 'shades-booking-connector',
            'version' => $release['version'], 'homepage' => self::URL, 'requires' => '6.0', 'requires_php' => '7.4',
            'download_link' => $release['package'], 'sections' => array(
                'description' => 'Connect your custom WordPress form to the selected Shades booking service.',
                'changelog' => wpautop(esc_html($release['notes'])),
            ));
    }

    public static function download($reply, $package, $upgrader, $hook_extra) {
        if ($reply !== false || ($hook_extra['plugin'] ?? '') !== self::$file) { return $reply; }
        $release = self::release();
        if (!$release || $package !== $release['package']) {
            return new WP_Error('shades_update_package', 'The update is not a verified Shades GitHub release asset.');
        }
        if (!function_exists('download_url')) { require_once ABSPATH . 'wp-admin/includes/file.php'; }
        $file = download_url($package, 60);
        if (is_wp_error($file)) { return $file; }
        if (!hash_equals($release['sha256'], hash_file('sha256', $file))) {
            wp_delete_file($file);
            return new WP_Error('shades_update_checksum', 'The plugin ZIP checksum does not match the GitHub release.');
        }
        return $file;
    }
}
