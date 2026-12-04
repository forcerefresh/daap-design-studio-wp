<?php

/**
 * Plugin Name:       DAAP - Design Studio
 * Plugin URI:        https://learn.daap.forcerefresh.io/wordpress
 * Description:       Professional in-browser graphic design tool for WordPress with thousands of templates and an intuitive visual editor for creating social media content.
 * Version:           1.0.29
 * Requires at least: 5.0
 * Requires PHP:      7.4
 * Tested up to:      6.9
 * Author:            ForceRefresh Team
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       daap-design-studio
 * Network:           true
 * Delete Data:       true
 *
 * @package DAAP_Design_Studio
 * @category Design Tools
 * @copyright ForceRefresh Team
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

$DAAP_Forcerefresh_devInclude = plugin_dir_path(__FILE__) . 'daap-design-studio-dev.php';
if (file_exists($DAAP_Forcerefresh_devInclude)) {
    include $DAAP_Forcerefresh_devInclude;
}

// Define plugin constants
define('DAAP_FORCEREFRESH_PLUGIN_VERSION', '1.0.0');
define('DAAP_FORCEREFRESH_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DAAP_FORCEREFRESH_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once plugin_dir_path(__FILE__) . 'includes/crud-common-callbacks.php';
require_once plugin_dir_path(__FILE__) . 'includes/daap-cleanup.php';

// Include the main plugin class
if (!class_exists('Daap_Forcerefresh')) {
    class Daap_Forcerefresh
    {
        public function __construct()
        {
            $this->init();
            $this->register_uninstall();
        }

        // Initialize the plugin
        public function init()
        {
            add_action('admin_head', 'DAAP_Forcerefresh_disable_dolly_for_my_plugin');
            add_action('admin_head', 'DAAP_Forcerefresh_remove_wpfooter_for_my_plugin');
            add_action('admin_head', 'DAAP_Forcerefresh_hide_wp_update_notice_on_my_plugin_page', 1);

            register_activation_hook(__FILE__, array($this, 'activate'));
            register_deactivation_hook(__FILE__, array($this, 'deactivate'));

            add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_support_link'));

            add_action('admin_menu', array($this, 'add_admin_menu'));
            add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'), -9999);
            add_filter('upload_mimes', 'DAAP_Forcerefresh_daap_allow_additional_file_types', 100, 1);
        }

        // Uninstall hook
        private function register_uninstall()
        {
            register_uninstall_hook(__FILE__, ['DAAP_Cleanup', 'uninstall_all']);
        }

        // Plugin activation hook
        public function activate() {}

        // Plugin deactivation hook
        public function deactivate() {}

        // Add support forum link method
        public function add_support_link($links)
        {
            $support_link = '<a href="https://support.forcerefresh.io" target="_blank">Support Forum</a>';
            array_push($links, $support_link);
            return $links;
        }

        // Add admin menu page
        public function add_admin_menu()
        {
            $icon_url = plugins_url('assets/daap-mini-logo.svg', __FILE__);

            add_menu_page(
                __('DAAP - Design Studio', 'daap-design-studio'), // Page title
                __('DAAP - Design Studio', 'daap-design-studio'), // Menu title
                'manage_options', // Capability
                'daap-design-studio', // Menu slug
                array($this, 'admin_page'),
                $icon_url,
                100
            );
        }

        // Admin page content
        public function admin_page()
        {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'daap-design-studio'));
            }

            printf(
                '<div id="daap-forcerefresh-container" class="wrap">
                        <div style="position: absolute; height: 96vh; width: 80vw; display: flex; align-items: center; justify-content: center;">%s</div>
                        <div id="daap-forcerefresh-root"></div>
                    </div>',
                esc_html__('Loading...', 'daap-design-studio')
            );
        }

        // Enqueue admin scripts and styles
        public function admin_enqueue_scripts($hook)
        {

            if ($hook !== 'toplevel_page_daap-design-studio') {
                return;
            }

            wp_enqueue_media();

            wp_enqueue_style(
                'daap-design-studio-admin-style',
                plugins_url('css/admin-style.css', __FILE__),
                array(),
                DAAP_FORCEREFRESH_PLUGIN_VERSION
            );

            $daapSource = plugins_url('js/dist/index.js', __FILE__);

            if (defined("DAAP_FORCEREFRESH_DEVELOPMENT_MODE")) {
                $devMode = constant("DAAP_FORCEREFRESH_DEVELOPMENT_MODE");

                if ($devMode === "true") {
                    $daapSource = 'http://127.0.0.1:8080/index.js';
                }
            }


            wp_enqueue_script(
                'daap-design-studio-bundle-js',
                $daapSource,
                array('jquery'),
                '1.0.0',
                true
            );

            wp_enqueue_script(
                'daap-design-studio-dirty-check',
                plugins_url('js/dirty-check.js', __FILE__),
                array('jquery'),
                '1.0.0',
                true
            );

            $upload_dir = wp_upload_dir();
            $baseMediaUrl =  $upload_dir['baseurl'] . '/daap-design-studio/media';

            // Get app settings
            $app_settings = get_option('daap_app_settings', []);
            $home_page = isset($app_settings['homePage']) ? sanitize_text_field($app_settings['homePage']) : 'intro';

            // Localize the script with the REST API nonce
            wp_localize_script('daap-design-studio-bundle-js', 'daapForcerefreshSettings', array(
                'root'  => esc_url_raw(rest_url()), // REST API root URL
                'nonce' => wp_create_nonce('wp_rest'), // Generate nonce for REST API
                'baseMediaUrl'  => esc_url_raw($baseMediaUrl), // Base url for DAAP assets
                'homePage'      => $home_page, // Add the homePage setting

            ));
        }
    }

    new Daap_Forcerefresh();
}

function DAAP_Forcerefresh_disable_dolly_for_my_plugin()
{
    $screen = get_current_screen();

    if ($screen->id === 'toplevel_page_daap-design-studio') {
        // Remove Dolly's hook
        remove_action('admin_notices', 'hello_dolly');
    }
}

function DAAP_Forcerefresh_hide_wp_update_notice_on_my_plugin_page()
{
    $screen = get_current_screen();

    if ($screen->id === 'toplevel_page_daap-design-studio') {
        // Remove wp update message
        remove_action('admin_notices', 'update_nag', 3);
    }
}

function DAAP_Forcerefresh_remove_wpfooter_for_my_plugin()
{
    $screen = get_current_screen();
    if ($screen->id === 'toplevel_page_daap-design-studio') {
        // Remove the default admin footer text
        add_filter('admin_footer_text', '__return_empty_string');

        // Remove the WordPress version number in the footer
        add_filter('update_footer', '__return_empty_string', 11);
    }
}

add_action('rest_api_init', function () {
    require_once plugin_dir_path(__FILE__) . 'includes/crud/projects.php';
    require_once plugin_dir_path(__FILE__) . 'includes/crud/templates.php';
    require_once plugin_dir_path(__FILE__) . 'includes/crud/settings.php';
    require_once plugin_dir_path(__FILE__) . 'includes/crud/medias.php';

    // Register routes
    $projects_crud_api = new DAAP_Projects_CRUD_API();
    $projects_crud_api->register_routes();
    $templates_crud_api = new DAAP_Templates_CRUD_API();
    $templates_crud_api->register_routes();
    $settings_crud_api = new DAAP_Settings_CRUD_API();
    $settings_crud_api->register_routes();
    $medias_crud_api = new DAAP_Medias_CRUD_API();
    $medias_crud_api->register_routes();
}, 10);

function DAAP_Forcerefresh_daap_allow_additional_file_types($mimes)
{
    // Allow SVG files
    $mimes['svg'] = 'image/svg+xml';
    return $mimes;
}

function DAAP_Forcerefresh_log($message)
{
    if (defined('WP_DEBUG') && WP_DEBUG) {
        if (is_array($message) || is_object($message)) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log,WordPress.PHP.DevelopmentFunctions.error_log_print_r
            error_log(print_r($message, true));
        } else {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log($message);
        }
    }
}
