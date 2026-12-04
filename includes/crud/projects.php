<?php

if (!defined('ABSPATH')) {
    exit;
}

class DAAP_Projects_CRUD_API
{
    private $namespace = 'daap/v1';
    private $post_type = 'daap_project';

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

    // Register REST API routes
    public function register_routes()
    {
        register_rest_route($this->namespace, '/projects', array(
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'get_projects'),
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
                'callback' => array($this, 'create_project'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));

        // Changed to numeric ID pattern since we're using post ID
        register_rest_route($this->namespace, '/projects/(?P<id>\d+)', array(
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'get_project'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
            array(
                'methods'  => 'PUT',
                'callback' => array($this, 'update_project'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
            array(
                'methods'  => 'DELETE',
                'callback' => array($this, 'delete_project'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));
    }

    // Get all projects (paginated) - NO CHANGES NEEDED HERE
    public function get_projects($request)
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
            'orderby' => 'modified',
            'order' => 'DESC',
        ];

        // Execute query
        $query = new WP_Query($args);

        // Prepare response data
        $projects = [];
        foreach ($query->posts as $post) {
            $projects[] = $this->prepare_project_response($post);
        }

        // Calculate pagination details
        $page_count = $query->max_num_pages;
        $is_first_page = $page === 1;
        $is_last_page = $page >= $page_count;
        $previous_page = $page > 1 ? $page - 1 : null;
        $next_page = $page < $page_count ? $page + 1 : null;

        // Build the response
        $response = array(
            'data' => $projects,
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

    // Get a single project by POST ID (not UUID)
    public function get_project($request)
    {
        $post_id = absint($request['id']);

        // Directly get post by ID - NO meta query!
        $post = get_post($post_id);

        if (!$post || $post->post_type !== $this->post_type) {
            return new WP_Error('not_found', 'Project not found', array('status' => 404));
        }

        $project = $this->prepare_project_response($post);

        return new WP_REST_Response($project, 200);
    }

    // Create a new project - Store description in post_content JSON
    public function create_project($request)
    {
        $data = $request->get_json_params();

        // Prepare project data JSON for post_content
        $project_data = [
            'version' => '1.0',
            'project' => $data['project'] ?? '',
            'preview' => $data['preview'] ?? '',
            'fonts' => $data['fonts'] ?? [],
            'metadata' => [
                'slides' => $data['slides'] ?? 0,
                'saveRevision' => $data['saveRevision'] ?? 1,
                'description' => sanitize_text_field($data['description']), // Store here!
                'created_at' => current_time('mysql', 1),
            ]
        ];

        // Create the post
        $post_id = wp_insert_post([
            'post_type' => $this->post_type,
            'post_title' => sanitize_text_field($data['name']),
            'post_content' => wp_slash(wp_json_encode($project_data, JSON_PRETTY_PRINT)),
            'post_status' => 'publish',
            'post_date' => current_time('mysql', 1),
            'post_modified' => current_time('mysql', 1),
        ]);

        if (is_wp_error($post_id)) {
            return new WP_Error('db_error', 'Failed to create project: ' . $post_id->get_error_message(), array('status' => 500));
        }

        // Get the created project
        $post = get_post($post_id);
        $project = $this->prepare_project_response($post);

        return new WP_REST_Response(array('status' => 'SUCCESS', 'data' => $project), 201);
    }

    // Update a project
    public function update_project($request)
    {
        $post_id = absint($request['id']);
        $data = $request->get_json_params();

        // Validate post exists
        $post = get_post($post_id);
        if (!$post || $post->post_type !== $this->post_type) {
            return new WP_Error('not_found', 'Project not found', array('status' => 404));
        }

        // Get existing project data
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

        if (isset($data['saveRevision'])) {
            $existing_data['metadata']['saveRevision'] = (int) $data['saveRevision'];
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
            return new WP_Error('db_error', 'Failed to update project: ' . $result->get_error_message(), array('status' => 500));
        }

        // Get updated project
        $updated_post = get_post($post_id);
        $project = $this->prepare_project_response($updated_post);

        return new WP_REST_Response(array('status' => 'SUCCESS', 'data' => $project), 200);
    }

    // Delete a project - Use post ID directly
    public function delete_project($request)
    {
        $post_id = absint($request['id']);

        // Validate post exists
        $post = get_post($post_id);
        if (!$post || $post->post_type !== $this->post_type) {
            return new WP_Error('not_found', 'Project not found', array('status' => 404));
        }

        // Permanently delete the post
        $result = wp_delete_post($post_id, true);

        if ($result) {
            return new WP_REST_Response(array('message' => 'Project deleted', 'id' => $post_id), 200);
        } else {
            return new WP_Error('db_error', 'Failed to delete project', array('status' => 500));
        }
    }

    // Helper: Prepare project response - Get description from JSON, not meta
    private function prepare_project_response($post)
    {
        // Decode project data from post_content
        $project_data = json_decode(wp_unslash($post->post_content), true);

        // Response with ALL content fields
        $response = [
            'id' => (string) $post->ID, // Use post ID as string for compatibility
            'name' => $post->post_title,
            'description' => $project_data['metadata']['description'] ?? '',
            'slides' => $project_data['metadata']['slides'] ?? 0,
            'created' => $post->post_date,
            'modified' => $post->post_modified,
            'project' => $project_data['project'] ?? '',
            'preview' => $project_data['preview'] ?? '',
            'fonts' => $project_data['fonts'] ?? [],
            'saveRevision' => $project_data['metadata']['saveRevision'] ?? 1,
            'metadata' => $project_data['metadata'] ?? [],
        ];

        return (object) $response;
    }
}
