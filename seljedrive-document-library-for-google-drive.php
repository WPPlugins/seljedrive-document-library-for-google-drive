<?php
/**
 * Plugin Name: seljeDrive Document Library for Google Drive
 * Plugin URI: https://wordpress.org/plugins/seljedrive-document-library-for-google-drive/
 * Description: Displays a public Google Drive folder (shared link) as an explorer-style document library via shortcode.
 * Version: 1.2.1
 * Text Domain: seljedrive-document-library-for-google-drive
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Author: Tormod Seljenes
 * Author URI: https://seljenes.no
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('sgdl_uninstall_cleanup')) {
    function sgdl_uninstall_cleanup(): void
    {
        delete_option('sgdl_client_id');
        delete_option('sgdl_client_secret');
        delete_option('sgdl_token');
        delete_option('sgdl_libraries');

        delete_transient('sgdl_oauth_state');
    }
}

register_uninstall_hook(__FILE__, 'sgdl_uninstall_cleanup');

define('SGDL_PLUGIN_VERSION', '1.2.1');
define('SGDL_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SGDL_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SGDL_DONATION_URL', 'https://buy.stripe.com/28EbJ1aRyfwp3tncUWbQY0h');
define('SGDL_OPTIONS_CLIENT_ID', 'sgdl_client_id');
define('SGDL_OPTIONS_CLIENT_SECRET', 'sgdl_client_secret');
define('SGDL_OPTIONS_TOKEN', 'sgdl_token');
define('SGDL_OPTIONS_LIBRARIES', 'sgdl_libraries');
define('SGDL_TEXT_DOMAIN', 'seljedrive-document-library-for-google-drive');

require_once SGDL_PLUGIN_DIR . 'includes/class-sgdl-plugin.php';
require_once SGDL_PLUGIN_DIR . 'includes/class-sgdl-admin.php';
require_once SGDL_PLUGIN_DIR . 'includes/class-sgdl-rest.php';
require_once SGDL_PLUGIN_DIR . 'includes/class-sgdl-drive.php';
require_once SGDL_PLUGIN_DIR . 'includes/class-sgdl-token-store.php';
require_once SGDL_PLUGIN_DIR . 'includes/class-sgdl-crypto.php';
require_once SGDL_PLUGIN_DIR . 'includes/class-sgdl-library-store.php';

if (!function_exists('sgdl_plugin_action_links')) {
    function sgdl_plugin_action_links($links): array
    {
        if (!current_user_can('manage_options')) {
            return is_array($links) ? $links : [];
        }

        $url = admin_url('options-general.php?page=seljedrive-document-library-for-google-drive');
        $settings = '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'seljedrive-document-library-for-google-drive') . '</a>';

        $links = is_array($links) ? $links : [];
        array_unshift($links, $settings);
        return $links;
    }
}

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'sgdl_plugin_action_links');

add_action('plugins_loaded', static function () {
    $crypto = new SGDL_Crypto();
    $token_store = new SGDL_Token_Store($crypto);
    $libraries = new SGDL_Library_Store();
    $drive = new SGDL_Drive($token_store, $crypto);

    $plugin = new SGDL_Plugin(
        new SGDL_Admin($token_store, $libraries, $drive, $crypto),
        new SGDL_Rest($libraries, $drive)
    );

    $plugin->init();
});
