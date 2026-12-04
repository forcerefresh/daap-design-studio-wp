<?php

if (! defined('ABSPATH')) {
    exit;
}

class DAAP_CRUD_Common_Callbacks
{
    /**
     * Check permissions for REST API requests.
     *
     * @param WP_REST_Request $request The request object.
     * @return bool|WP_Error True if the request has permission, WP_Error otherwise.
     */

    public static function rest_api_permission_check($request)
    {
        if (!is_user_logged_in()) {
            DAAP_Forcerefresh_log('User is not logged in.');
            return false;
        }
        if (!current_user_can('manage_options')) {
            DAAP_Forcerefresh_log('User does not have manage_options capability.');
            return false;
        }

        return true;
    }
}
