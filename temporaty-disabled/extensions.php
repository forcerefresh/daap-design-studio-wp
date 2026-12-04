<?php

if (!defined('ABSPATH')) {
    exit;
}

global $wp_filesystem;
WP_Filesystem();

class DAAP_Extensions_CRUD_API
{
    private $namespace = 'daap/v1';
    private $table_name;

    public function __construct()
    {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'daap_extensions';
    }

    // Register REST API routes
    public function register_routes()
    {
        // List all extensions
        register_rest_route($this->namespace, '/extensions', array(
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'get_extensions'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            )
        ));

        // Install extension
        register_rest_route($this->namespace, '/extensions/install', array(
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'install_extension'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            )
        ));

        // Uninstall extension
        register_rest_route($this->namespace, '/extensions/uninstall', array(
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'uninstall_extension'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            )
        ));
    }

    /**
     * Get all extensions
     */
    public function get_extensions($request)
    {
        global $wpdb;
        $results = $wpdb->get_results($wpdb->prepare("SELECT id, number, type, version, metadata FROM %s", $this->table_name));

        if ($results) {
            // Decode metadata JSON for each extension
            foreach ($results as $result) {
                $result->metadata = json_decode($result->metadata);
            }
            return new WP_REST_Response($results, 200);
        }

        return new WP_REST_Response(array(), 200);
    }

    /**
     * Install extension
     */
    public function install_extension($request)
    {
        global $wpdb;

        // Get query parameters
        $type = sanitize_text_field($request->get_param('type'));
        $version = sanitize_text_field($request->get_param('version'));

        $upload_dir = wp_upload_dir();
        $extensions_dir = $upload_dir['basedir'] . '/daap-design-studio/extensions';
        $extension_dir =  $extensions_dir . "/" . $type . "-" . $version;

        // Check if extension already exists
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM %i WHERE type = %s AND version = %s",
            $this->table_name,
            $type,
            $version
        ));

        if ($existing) {
            $this->remove_directory($extension_dir); // Clean up extracted files
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Extension already installed'
            ), 409);
        }

        // Validate parameters
        if (empty($type) || empty($version)) {
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Both type and version parameters are required'
            ), 400);
        }

        // Construct download URL
        $download_url = "https://extensions.bucket.forcerefresh.io/" . $type . "-" . $version . ".zip";

        // Create directory if it doesn't exist
        if (!file_exists($extensions_dir)) {
            wp_mkdir_p($extensions_dir);
        }

        // Download the extension file
        $response = wp_remote_get($download_url);

        // Check for download errors
        if (is_wp_error($response)) {
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Failed to download extension: ' . $response->get_error_message()
            ), 500);
        }

        $zip_content = wp_remote_retrieve_body($response);
        if (empty($zip_content)) {
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Received empty extension file'
            ), 500);
        }

        // Save the ZIP file
        $zip_filename = $type . "-" . $version . ".zip";

        $file_path = $extensions_dir . '/' . $zip_filename;
        $file_saved = file_put_contents($file_path, $zip_content);

        if ($file_saved === false) {
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Failed to save extension file'
            ), 500);
        }

        // Initialize ZIP archive
        $zip = new ZipArchive();

        if ($zip->open($file_path) !== true) {
            wp_delete_file($file_path);
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Could not open extension package'
            ), 500);
        }

        // Create target directory
        if (!file_exists($extension_dir)) {
            wp_mkdir_p($extension_dir);
        }

        // Extract ZIP contents
        if (!$zip->extractTo($extension_dir)) {
            $zip->close();
            wp_delete_file($file_path);
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Failed to extract extension files'
            ), 500);
        }
        $zip->close();

        // Read meta.json
        $meta_path = $extension_dir . '/meta.json';
        if (!file_exists($meta_path)) {
            // $this->remove_directory($extension_dir); // Clean up extracted files
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Extension is missing meta.json'
            ), 500);
        }

        $meta_content = file_get_contents($meta_path);
        $meta_data = json_decode($meta_content, true);

        if (json_last_error() !== JSON_ERROR_NONE || !$meta_data) {
            $this->remove_directory($extension_dir); // Clean up extracted files
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Invalid meta.json format: ' . json_last_error_msg()
            ), 500);
        }

        // Validate required meta fields
        if (!isset($meta_data['extensionType'])) {
            $this->remove_directory($extension_dir); // Clean up extracted files
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'meta.json is missing required extensionType field'
            ), 500);
        }

        // Prepare database data
        $extension_type = sanitize_text_field($meta_data['extensionType']);

        // Insert into database
        $result = $wpdb->insert($this->table_name, array(
            'id' => wp_generate_uuid4(),
            'type' => $type,
            'version' => $version,
            'extensionType' => $extension_type,
            'meta' => json_encode($meta_data),
        ));

        if ($result === false) {
            $this->remove_directory($extension_dir); // Clean up extracted files
            return new WP_REST_Response(array(
                'status' => 'ERROR',
                'message' => 'Failed to save extension record to database'
            ), 500);
        }

        return new WP_REST_Response(array(
            'status' => 'SUCCESS',
            'message' => 'Extension installed successfully',
            'data' => array(
                'type' => $type,
                'version' => $version,
                'extensionType' => $extension_type,
                'install_path' => $extension_dir
            )
        ), 200);
    }

    /**
     * Uninstall extension (stub implementation)
     */
    public function uninstall_extension($request)
    {
        // Implementation would go here
        return new WP_REST_Response(array(
            'status' => 'SUCCESS',
            'message' => 'Extension uninstall endpoint - implement logic here'
        ), 200);
    }


    /**
     * Helper function to remove directory recursively
     */
    private function remove_directory($dir)
    {
        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        global $wp_filesystem;

        WP_Filesystem();

        if ($wp_filesystem && $wp_filesystem->exists($dir)) {
            $wp_filesystem->rmdir($dir, true);
        }
    }
}
