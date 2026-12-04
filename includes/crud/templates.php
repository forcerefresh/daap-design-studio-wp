<?php

if (!defined('ABSPATH')) {
    exit;
}

class DAAP_Templates_CRUD_API
{
    private $namespace = 'daap/v1';
    private $post_type = 'daap_template';

    public function __construct()
    {
        // Register the custom post type
        add_action('init', [$this, 'register_post_type']);
    }

    // Register the custom post type
    public function register_post_type()
    {
        register_post_type($this->post_type, [
            'public' => false,                    // Private, not visible on frontend
            'show_ui' => false,                   // Don't show in admin UI
            'show_in_menu' => false,              // Don't show in admin menu
            'show_in_rest' => true,               // Enable REST API
            'supports' => ['title', 'editor'],    // Title = name, Editor = post_content
            'capability_type' => 'post',
            'capabilities' => [
                'create_posts' => 'manage_options', // Only admins can create
            ],
            'map_meta_cap' => true,
            'rewrite' => false,                   // No pretty URLs needed
        ]);
    }

    // Register REST API routes - Changed ID pattern to numeric
    public function register_routes()
    {
        register_rest_route($this->namespace, '/templates', array(
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'get_templates'),
                'args'     => array(
                    'page' => array(
                        'default'           => 1,
                        'sanitize_callback' => 'absint',
                    ),
                    'per_page' => array(
                        'default'           => 10,
                        'sanitize_callback' => 'absint',
                    ),
                ),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'create_template'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));

        register_rest_route($this->namespace, '/templates/(?P<id>\d+)', array( // Changed to \d+ for numeric IDs
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'get_template'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
            array(
                'methods'  => 'PUT',
                'callback' => array($this, 'update_template'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
            array(
                'methods'  => 'DELETE',
                'callback' => array($this, 'delete_template'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));
    }

    // Get all templates (paginated) - NO CHANGES NEEDED
    public function get_templates($request)
    {
        // Pagination parameters
        $page = isset($request['page']) ? absint($request['page']) : 1;
        $per_page = isset($request['per_page']) ? absint($request['per_page']) : 10;

        // Query arguments - NO meta_query!
        $args = [
            'post_type' => $this->post_type,
            'post_status' => 'publish',
            'posts_per_page' => $per_page,
            'paged' => $page,
            'orderby' => 'date',
            'order' => 'DESC',
        ];

        // Execute query
        $query = new WP_Query($args);

        // Prepare response data
        $templates = [];
        foreach ($query->posts as $post) {
            $templates[] = $this->prepare_template_response($post);
        }

        // Calculate pagination details
        $page_count = $query->max_num_pages;
        $is_first_page = $page === 1;
        $is_last_page = $page >= $page_count;
        $previous_page = $page > 1 ? $page - 1 : null;
        $next_page = $page < $page_count ? $page + 1 : null;

        // Build the response
        $response = array(
            'data' => $templates,
            'pagination' => array(
                'isFirstPage'  => $is_first_page,
                'isLastPage'   => $is_last_page,
                'currentPage'  => $page,
                'previousPage' => $previous_page,
                'nextPage'     => $next_page,
                'pageCount'    => $page_count,
                'totalCount'   => $query->found_posts,
            ),
        );

        return new WP_REST_Response($response, 200);
    }

    // Get a single template by POST ID (not UUID)
    public function get_template($request)
    {
        $post_id = absint($request['id']);

        // Directly get post by ID - NO meta query!
        $post = get_post($post_id);

        if (!$post || $post->post_type !== $this->post_type) {
            return new WP_Error('not_found', 'Template not found', array('status' => 404));
        }

        $template = $this->prepare_template_response($post);

        return new WP_REST_Response($template, 200);
    }

    // Create a new template - Store description in post_content JSON
    public function create_template($request)
    {
        $data = $request->get_json_params();

        // Prepare template data JSON for post_content
        $template_data = [
            'version' => '1.0',
            'project' => $data['project'] ?? '',
            'preview' => $data['preview'] ?? '',
            'fonts' => $data['fonts'] ?? [],
            'metadata' => [
                'slides' => $data['slides'] ?? 0,
                'description' => sanitize_text_field($data['description']), // Store here!
                'created_at' => current_time('mysql', 1),
            ]
        ];

        // Create the post
        $post_id = wp_insert_post([
            'post_type' => $this->post_type,
            'post_title' => sanitize_text_field($data['name']),
            'post_content' => wp_slash(wp_json_encode($template_data, JSON_PRETTY_PRINT)),
            'post_status' => 'publish',
            'post_date' => current_time('mysql', 1),
            'post_modified' => current_time('mysql', 1),
        ]);

        if (is_wp_error($post_id)) {
            return new WP_Error('db_error', 'Failed to create template: ' . $post_id->get_error_message(), array('status' => 500));
        }

        // Get the created template
        $post = get_post($post_id);
        $template = $this->prepare_template_response($post);

        return new WP_REST_Response(array('status' => 'SUCCESS', 'data' => $template), 201);
    }

    // Update a template
    public function update_template($request)
    {
        $post_id = absint($request['id']);
        $data = $request->get_json_params();

        // Validate post exists
        $post = get_post($post_id);
        if (!$post || $post->post_type !== $this->post_type) {
            return new WP_Error('not_found', 'Template not found', array('status' => 404));
        }

        // Get existing template data
        $existing_data = json_decode(wp_unslash($post->post_content), true);

        // Merge new data with existing
        if (isset($data['project'])) {
            $existing_data['project'] = $data['project'];
        }

        if (isset($data['preview'])) {
            $existing_data['preview'] = $data['preview'];
        }

        if (isset($data['fonts'])) {
            $existing_data['fonts'] = $data['fonts'] ?? [];
        }

        if (isset($data['slides'])) {
            $existing_data['metadata']['slides'] = (int) $data['slides'];
        }

        if (isset($data['description'])) {
            $existing_data['metadata']['description'] = sanitize_text_field($data['description']);
        }

        $existing_data['metadata']['updated_at'] = current_time('mysql', 1);

        // Prepare post update data
        $post_data = [
            'ID' => $post_id,
            'post_modified' => current_time('mysql', 1),
        ];

        if (isset($data['name'])) {
            $post_data['post_title'] = sanitize_text_field($data['name']);
        }

        $post_data['post_content'] = wp_slash(wp_json_encode($existing_data, JSON_PRETTY_PRINT));

        // Update the post
        $result = wp_update_post($post_data, true);

        if (is_wp_error($result)) {
            return new WP_Error('db_error', 'Failed to update template: ' . $result->get_error_message(), array('status' => 500));
        }

        // Get updated template
        $updated_post = get_post($post_id);
        $template = $this->prepare_template_response($updated_post);

        return new WP_REST_Response(array('status' => 'SUCCESS', 'data' => $template), 200);
    }

    // Delete a template - Use post ID directly
    public function delete_template($request)
    {
        $post_id = absint($request['id']);

        // Validate post exists
        $post = get_post($post_id);
        if (!$post || $post->post_type !== $this->post_type) {
            return new WP_Error('not_found', 'Template not found', array('status' => 404));
        }

        // Permanently delete the post
        $result = wp_delete_post($post_id, true);

        if ($result) {
            return new WP_REST_Response(array('message' => 'Template deleted', 'id' => $post_id), 200);
        } else {
            return new WP_Error('db_error', 'Failed to delete template', array('status' => 500));
        }
    }

    // Helper: Prepare template response - Get description from JSON, not meta
    private function prepare_template_response($post)
    {
        // Decode template data from post_content
        $template_data = json_decode(wp_unslash($post->post_content), true);

        // Response with ALL content fields
        $response = [
            'id' => (string) $post->ID, // Use post ID as string for compatibility
            'name' => $post->post_title,
            'description' => $template_data['metadata']['description'] ?? '',
            'slides' => $template_data['metadata']['slides'] ?? 0,
            'created' => $post->post_date,
            'modified' => $post->post_modified,
            'project' => $template_data['project'] ?? '',
            'preview' => $template_data['preview'] ?? '',
            'fonts' => $template_data['fonts'] ?? [],
            'metadata' => $template_data['metadata'] ?? [],
        ];

        return (object) $response;
    }
}
