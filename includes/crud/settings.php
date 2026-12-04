<?php

if (!defined('ABSPATH')) {
    exit;
}

class DAAP_Settings_CRUD_API
{
    private $namespace = 'daap/v1';
    private $option_prefix = 'daap_';

    public function __construct() {}

    // Register REST API routes
    public function register_routes()
    {
        register_rest_route($this->namespace, '/settings', array(
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'get_settings'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
            array(
                'methods'  => 'PATCH',
                'callback' => array($this, 'update_settings'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));
    }

    // Get all settings - FIXED to return objects like original
    public function get_settings($request)
    {
        $settings = (object) [
            'appSettings' => (object) $this->get_app_settings(),
        ];

        return new WP_REST_Response($settings, 200);
    }

    // Update settings - FIXED to handle partial updates like original
    public function update_settings($request)
    {
        $data = $request->get_json_params();

        // Get current settings
        $current_app = $this->get_app_settings();

        // Merge new data with existing (handles partial updates)
        $new_app = isset($data['appSettings'])
            ? $data['appSettings']
            : $current_app;

        // Update options
        $this->update_app_settings($new_app);

        // Return response matching original format
        $response_data = (object) [];

        if (isset($data['appSettings'])) {
            $response_data->appSettings = (object) $new_app;
        }

        return new WP_REST_Response([
            'status' => 'SUCCESS',
            'data' => $response_data
        ], 200);
    }

    private function get_app_settings()
    {
        $settings = get_option($this->option_prefix . 'app_settings', null);

        // If no settings exist, return empty array like original
        if ($settings === null) {
            return [];
        }

        return $settings;
    }

    private function update_text_ai_settings($settings)
    {
        // Ensure it's an array before saving
        if (is_object($settings)) {
            $settings = (array) $settings;
        }

        return update_option($this->option_prefix . 'text_ai_settings', $settings, false);
    }

    private function update_app_settings($settings)
    {
        // Ensure it's an array before saving
        if (is_object($settings)) {
            $settings = (array) $settings;
        }

        return update_option($this->option_prefix . 'app_settings', $settings, false);
    }
}
