<?php

if (!defined('ABSPATH')) {
    exit;
}

class DAAP_Medias_CRUD_API
{
    private $namespace = 'daap/v1';

    public function __construct()
    {
        // Register separate post types for each media type
        add_action('init', [$this, 'register_post_types']);
    }

    // Register separate post types for images and fonts
    public function register_post_types()
    {
        // Register CPT for fonts
        register_post_type('daap_font', [
            'public' => false,
            'show_ui' => false,
            'show_in_rest' => true,
            'supports' => ['title'],
            'capability_type' => 'post',
            'capabilities' => [
                'create_posts' => 'manage_options',
            ],
            'map_meta_cap' => true,
            'rewrite' => false,
        ]);

        // Register CPT for images
        register_post_type('daap_image', [
            'public' => false,
            'show_ui' => false,
            'show_in_rest' => true,
            'supports' => ['title'],
            'capability_type' => 'post',
            'capabilities' => [
                'create_posts' => 'manage_options',
            ],
            'map_meta_cap' => true,
            'rewrite' => false,
        ]);

        // Register CPT for vector
        register_post_type('daap_vector', [
            'public' => false,
            'show_ui' => false,
            'show_in_rest' => true,
            'supports' => ['title'],
            'capability_type' => 'post',
            'capabilities' => [
                'create_posts' => 'manage_options',
            ],
            'map_meta_cap' => true,
            'rewrite' => false,
        ]);

        // Register CPT for svg-mask
        register_post_type('daap_svg_mask', [
            'public' => false,
            'show_ui' => false,
            'show_in_rest' => true,
            'supports' => ['title'],
            'capability_type' => 'post',
            'capabilities' => [
                'create_posts' => 'manage_options',
            ],
            'map_meta_cap' => true,
            'rewrite' => false,
        ]);
    }

    private function type_to_post_type($type)
    {
        $map = [
            'font'     => 'daap_font',
            'image'    => 'daap_image',
            'vector'   => 'daap_vector',
            'svg-mask' => 'daap_svg_mask',
        ];
        return $map[$type] ?? null;
    }

    // Register REST API routes - KEEPING ORIGINAL ROUTES
    public function register_routes()
    {
        // /medias/{type}
        register_rest_route($this->namespace, '/medias/(?P<type>[a-zA-Z0-9-]+)', array(
            array(
                'methods'  => 'GET',
                'callback' => array($this, 'get_medias'),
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
            )
        ));

        // /media/{id} (but change to numeric ID)
        register_rest_route($this->namespace, '/media/(?P<id>\d+)', array(
            array(
                'methods'  => 'DELETE',
                'callback' => array($this, 'delete_media'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));

        // /medias/{type}/wp-media
        register_rest_route($this->namespace, '/medias/(?P<type>[a-zA-Z0-9-]+)/wp-media', array(
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'upload_to_wp_media'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));

        // /medias/{type}
        register_rest_route($this->namespace, '/medias/(?P<type>[a-zA-Z0-9-]+)', array(
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'upload_to_daap'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));

        // /medias/{type}/{id} (but change to numeric ID)
        register_rest_route($this->namespace, '/medias/(?P<type>[a-zA-Z0-9-]+)/(?P<id>\d+)', array(
            array(
                'methods'  => 'PATCH',
                'callback' => array($this, 'patch_media'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));

        // /medias/{type}/link
        register_rest_route($this->namespace, '/medias/(?P<type>[a-zA-Z0-9-]+)/link', array(
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'link_media'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),
            ),
        ));
    }

    // Update preview image for a media
    public function patch_media($request)
    {
        $type = $request['type'];
        $post_id = absint($request['id']);
        $data = $request->get_json_params();

        // Validate type
        if (!in_array($type, ['font', 'image', 'vector', 'svg-mask'])) {
            return new WP_Error('invalid_type', 'Unknown media type. Use "font", "image", "vector", or "svg-mask"', array('status' => 400));
        }

        // Validate post exists and matches type
        $post = get_post($post_id);
        $expected_post_type = $this->type_to_post_type($type);

        if (!$post || $post->post_type !== $expected_post_type) {
            return new WP_Error('not_found', 'Media not found', array('status' => 404));
        }

        $previewId = $post_id . "-preview";
        $extension = "png";

        // Save preview image
        $file_path = $this->saveMediaToUploads($previewId, $data["previewImageBase64"], $extension);
        if (is_wp_error($file_path)) {
            return $file_path;
        }
        $fileName = $previewId . "." . $extension;

        $previewSizes =  [
            (object) [
                "sizeType" => "original",
                "width" => 500,
                "height" => 60,
                "sourceFilename" => $fileName
            ]
        ];

        // Get existing media data
        $media_data = $this->get_media_data($post_id);

        // Update preview sizes
        $media_data['previewSizes'] = $previewSizes;

        // Update media data
        $this->update_media_data($post_id, $media_data);

        return new WP_REST_Response(['status' => 'SUCCESS'], 200);
    }

    // Upload media to DAAP storage
    public function upload_to_daap($request)
    {
        $data = $request->get_json_params();
        $type = $request["type"];

        // Validate type
        if (!in_array($type, ['font', 'image', 'vector', 'svg-mask'])) {
            return new WP_Error('invalid_type', 'Unknown media type. Use "font", "image", "vector", or "svg-mask"', array('status' => 400));
        }

        // Create the post
        $post_type = $this->type_to_post_type($type);
        $post_id = wp_insert_post([
            'post_type' => $post_type,
            'post_title' => sanitize_text_field($data["name"]),
            'post_status' => 'publish',
            'post_date' => current_time('mysql', 1),
        ]);

        if (is_wp_error($post_id)) {
            return new WP_Error('db_error', 'Failed to create media: ' . $post_id->get_error_message(), array('status' => 500));
        }

        // Store basic metadata
        update_post_meta($post_id, '_daap_description', $data['description'] ?? '');
        update_post_meta($post_id, '_daap_tags', wp_slash(wp_json_encode($data["tags"] ?? [])));
        update_post_meta($post_id, '_daap_filename', sanitize_file_name($data["filename"]));

        // Process file based on type
        if ($type === 'font') {
            $media_data = $this->processFont($post_id, $data["fileBase64"], $data["filename"]);
        } else {
            // image, vector, svg-mask all store as image file
            $media_data = $this->processImage($post_id, $data["fileBase64"], $data["filename"]);
        }

        if (is_wp_error($media_data)) {
            wp_delete_post($post_id, true);
            return $media_data;
        }

        // Update post with media data
        $this->update_media_data($post_id, $media_data);

        // Get the created media
        $media = $this->prepare_media_response($post_id, $type);

        return new WP_REST_Response([
            'status' => 'SUCCESS',
            "data" => (object) ["addedMedia" => $media]
        ], 201);
    }

    private function processFont($post_id, $fileBase64, $filename)
    {
        $file_info = pathinfo($filename);
        $extension = $file_info['extension'];

        $result = $this->saveMediaToUploads($post_id, $fileBase64, $extension);
        if (is_wp_error($result)) {
            return $result;
        }

        // Store format
        update_post_meta($post_id, '_daap_format', $extension);
        update_post_meta($post_id, '_daap_width', 0);
        update_post_meta($post_id, '_daap_height', 0);

        $mediaSizes = [
            (object) [
                "sizeType" => "original",
                "width" => 0,
                "height" => 0,
                "sourceFilename" => $post_id . "." . $extension
            ]
        ];

        return [
            "mediaSizes" => $mediaSizes,
            "previewSizes" => [],
            "metadata" => ["width" => 0, "height" => 0]
        ];
    }

    private function processImage($post_id, $fileBase64, $filename)
    {
        $file_info = pathinfo($filename);
        $extension = $file_info['extension'];

        $file_path = $this->saveMediaToUploads($post_id, $fileBase64, $extension);
        if (is_wp_error($file_path)) {
            return $file_path;
        }

        // Get image dimensions
        $size = getimagesize($file_path);
        $width = $size[0] ?? 0;
        $height = $size[1] ?? 0;

        // Store format and dimensions
        update_post_meta($post_id, '_daap_format', $extension);
        update_post_meta($post_id, '_daap_width', $width);
        update_post_meta($post_id, '_daap_height', $height);

        $mediaSizes = [
            (object) [
                "sizeType" => "original",
                "width" => $width,
                "height" => $height,
                "sourceFilename" => $post_id . "." . $extension
            ]
        ];

        return [
            "mediaSizes" => $mediaSizes,
            "previewSizes" => [],
            "metadata" => ["width" => $width, "height" => $height]
        ];
    }

    private function saveMediaToUploads($mediaId, $fileBase64, $extension)
    {
        // Allowlist of permitted extensions mapped to their valid MIME types.
        // Fonts often decode to application/octet-stream so that is included.
        $allowed = [
            'png'   => ['image/png'],
            'jpg'   => ['image/jpeg'],
            'jpeg'  => ['image/jpeg'],
            'gif'   => ['image/gif'],
            'webp'  => ['image/webp'],
            'svg'   => ['image/svg+xml'],
            'woff'  => ['font/woff', 'application/font-woff', 'application/octet-stream'],
            'woff2' => ['font/woff2', 'application/octet-stream'],
            'ttf'   => ['font/ttf', 'application/x-font-ttf', 'application/octet-stream'],
            'otf'   => ['font/otf', 'application/x-font-otf', 'application/octet-stream'],
        ];

        $ext = strtolower($extension);
        if (!array_key_exists($ext, $allowed)) {
            return new WP_Error('invalid_extension', 'File type not permitted.', ['status' => 400]);
        }

        // Decode the base64 data (handle both raw base64 and data URI formats)
        $parts = explode('base64,', $fileBase64);
        $fileBase64Clean = count($parts) > 1 ? $parts[1] : $parts[0];
        $decoded_image = base64_decode($fileBase64Clean, true);

        if ($decoded_image === false) {
            return new WP_Error('invalid_image', 'Invalid base64 data', ['status' => 400]);
        }

        // Verify file content matches the declared extension
        if (function_exists('finfo_buffer')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detected_mime = finfo_buffer($finfo, $decoded_image);
            finfo_close($finfo);

            if (!in_array($detected_mime, $allowed[$ext], true)) {
                return new WP_Error('mime_mismatch', 'File content does not match declared type.', ['status' => 400]);
            }
        }

        // Strip XSS vectors from SVG files before writing to disk
        if ($ext === 'svg') {
            $sanitized = $this->sanitize_svg($decoded_image);
            if ($sanitized === false || $sanitized === '') {
                return new WP_Error('invalid_svg', 'SVG sanitization failed.', ['status' => 400]);
            }
            $decoded_image = $sanitized;
        }

        // Get the upload directory
        $upload_dir = wp_upload_dir();
        $plugin_dir = $upload_dir['basedir'] . '/daap-design-studio/media';

        if (!file_exists($plugin_dir)) {
            wp_mkdir_p($plugin_dir);
        }

        $file_path = $plugin_dir . '/' . $mediaId . '.' . $ext;
        file_put_contents($file_path, $decoded_image);

        return $file_path;
    }

    private function sanitize_svg(string $svg_content)
    {
        // Elements that can execute or embed arbitrary content
        $dangerous_elements = ['script', 'iframe', 'object', 'embed', 'base', 'foreignObject', 'animate'];

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        // LIBXML_NONET prevents XXE / SSRF via external entity references
        $loaded = $dom->loadXML($svg_content, LIBXML_NONET);
        libxml_clear_errors();

        if (!$loaded) {
            return false;
        }

        // Remove dangerous elements (iterate in reverse; live NodeList shrinks on removal)
        foreach ($dangerous_elements as $tag) {
            $nodes = $dom->getElementsByTagName($tag);
            for ($i = $nodes->length - 1; $i >= 0; $i--) {
                $node = $nodes->item($i);
                $node->parentNode->removeChild($node);
            }
        }

        // Strip dangerous attributes from every remaining element
        $xpath = new DOMXPath($dom);
        $all_elements = $xpath->query('//*');
        foreach ($all_elements as $element) {
            $to_remove = [];
            foreach ($element->attributes as $attr) {
                $name  = strtolower($attr->name);
                $value = ltrim($attr->value);
                // on* event handlers (onclick, onload, onerror, …)
                if (substr($name, 0, 2) === 'on') {
                    $to_remove[] = $attr->name;
                    continue;
                }
                // javascript: protocol in link/source attributes
                if (in_array($name, ['href', 'src', 'action', 'formaction', 'xlink:href'], true)
                    && stripos($value, 'javascript:') === 0
                ) {
                    $to_remove[] = $attr->name;
                }
            }
            foreach ($to_remove as $attr_name) {
                $element->removeAttribute($attr_name);
            }
        }

        $result = $dom->saveXML($dom->documentElement);
        return ($result === false) ? false : $result;
    }

    // Get media data
    private function get_media_data($post_id)
    {
        $data = get_post_meta($post_id, '_daap_media_data', true);
        return $data ? json_decode($data, true) : [
            'mediaSizes' => [],
            'previewSizes' => [],
            'metadata' => []
        ];
    }

    // Update media data
    private function update_media_data($post_id, $media_data)
    {
        update_post_meta($post_id, '_daap_media_data', wp_slash(wp_json_encode($media_data)));
    }

    // Upload to WordPress media library
    public function upload_to_wp_media($request)
    {
        $data = $request->get_json_params();

        $file_info = pathinfo($data['filename']);
        $name = $file_info['filename'];
        $extension = $file_info['extension'];

        $base64_image = $data['fileBase64'];

        if (empty($base64_image)) {
            return new WP_Error('no_image', 'No image provided', array('status' => 400));
        }

        $decoded_image = base64_decode($base64_image);

        if (!$decoded_image) {
            return new WP_Error('invalid_image', 'Invalid Base64 image', array('status' => 400));
        }

        // Save the image to the WordPress media library
        $upload_dir = wp_upload_dir();
        $filename = $name . "-" . uniqid() . '.' . $extension;
        $file_path = $upload_dir['path'] . '/' . $filename;

        file_put_contents($file_path, $decoded_image);

        // Prepare the file for the media library
        $filetype = wp_check_filetype($filename, null);
        $attachment = array(
            'post_mime_type' => $filetype['type'],
            'post_title' => sanitize_file_name($filename),
            'post_content' => '',
            'post_status' => 'inherit'
        );

        // Insert the attachment into the media library
        $attach_id = wp_insert_attachment($attachment, $file_path);

        if (is_wp_error($attach_id)) {
            return new WP_Error('upload_failed', 'Failed to upload image', array('status' => 500));
        }

        // Generate metadata and update the attachment
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        $attach_data = wp_generate_attachment_metadata($attach_id, $file_path);
        wp_update_attachment_metadata($attach_id, $attach_data);

        return new WP_REST_Response(array('status' => 'SUCCESS'), 201);
    }

    // Get all medias by type - NO META QUERY!
    public function get_medias($request)
    {
        $type = $request['type'];
        $page = isset($request['page']) ? absint($request['page']) : 1;
        $per_page = isset($request['per_page']) ? absint($request['per_page']) : 10;

        // Validate type
        if (!in_array($type, ['font', 'image', 'vector', 'svg-mask'])) {
            return new WP_Error('invalid_type', 'Unknown media type. Use "font", "image", "vector", or "svg-mask"', array('status' => 400));
        }

        // Determine post type based on type parameter
        $post_type = $this->type_to_post_type($type);

        // Query arguments - Simple, no meta_query!
        $args = [
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => $per_page,
            'paged' => $page,
            'orderby' => 'date',
            'order' => 'DESC',
        ];

        // Execute query
        $query = new WP_Query($args);

        // Prepare response data
        $medias = [];
        foreach ($query->posts as $post) {
            $medias[] = $this->prepare_media_response($post->ID, $type);
        }

        // Calculate pagination details
        $page_count = $query->max_num_pages;
        $is_first_page = $page === 1;
        $is_last_page = $page >= $page_count;
        $previous_page = $page > 1 ? $page - 1 : null;
        $next_page = $page < $page_count ? $page + 1 : null;

        // Build the response
        $response = array(
            'data' => $medias,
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

    // Link media from WP to DAAP
    public function link_media($request)
    {
        $type = $request['type'];
        $data = $request->get_json_params();
        $images = $data["images"];

        // Validate type
        if (!in_array($type, ['font', 'image', 'vector', 'svg-mask'])) {
            return new WP_Error('invalid_type', 'Unknown media type. Use "font", "image", "vector", or "svg-mask"', array('status' => 400));
        }

        $post_type = $this->type_to_post_type($type);

        foreach ($images as $image) {
            $post_id = wp_insert_post([
                'post_type' => $post_type,
                'post_title' => sanitize_text_field($image['name']),
                'post_status' => 'publish',
                'post_date' => current_time('mysql', 1),
            ]);

            if ($post_id) {
                // Store all data
                update_post_meta($post_id, '_daap_description', sanitize_text_field($image['description']));
                update_post_meta($post_id, '_daap_tags', wp_slash(wp_json_encode([])));
                update_post_meta($post_id, '_daap_filename', sanitize_file_name($image['filename']));
                update_post_meta($post_id, '_daap_format', sanitize_text_field($image['format']));
                update_post_meta(
                    $post_id,
                    '_daap_width',
                    $this->get_dimension_value($image['width']),
                );
                update_post_meta(
                    $post_id,
                    '_daap_height',
                    $this->get_dimension_value($image['height']),
                );


                // Store structured data
                $media_data = [
                    'mediaSizes' => $this->set_default_dimensions_to_sizes($image['mediaSizes']),
                    'previewSizes' => $this->set_default_dimensions_to_sizes($image['mediaSizes']),
                ];

                update_post_meta($post_id, '_daap_media_data', wp_slash(wp_json_encode($media_data)));
            }
        }

        return new WP_REST_Response(array('status' => 'SUCCESS'), 201);
    }

    // Delete a media
    public function delete_media($request)
    {
        $post_id = absint($request['id']);

        // Validate post exists
        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, ['daap_font', 'daap_image', 'daap_vector', 'daap_svg_mask'])) {
            return new WP_Error('not_found', 'Media not found', array('status' => 404));
        }

        // Get filename to delete from uploads
        $filename = get_post_meta($post_id, '_daap_filename', true);
        $media_data = $this->get_media_data($post_id);

        // Delete associated files from uploads
        if ($filename && !empty($media_data['mediaSizes'])) {
            $upload_dir = wp_upload_dir();
            $plugin_dir = $upload_dir['basedir'] . '/daap-design-studio/media';

            foreach ($media_data['mediaSizes'] as $size) {
                $file_path = $plugin_dir . '/' . $size->sourceFilename;
                if (file_exists($file_path)) {
                    wp_delete_file($file_path);
                }
            }

            foreach ($media_data['previewSizes'] as $size) {
                $file_path = $plugin_dir . '/' . $size->sourceFilename;
                if (file_exists($file_path)) {
                    wp_delete_file($file_path);
                }
            }
        }

        // Permanently delete the post
        $result = wp_delete_post($post_id, true);

        if ($result) {
            return new WP_REST_Response(array('message' => 'Media deleted', 'id' => $post_id), 200);
        } else {
            return new WP_Error('db_error', 'Failed to delete media', array('status' => 500));
        }
    }

    // Helper: Prepare media response
    private function prepare_media_response($post_id, $type = null)
    {
        // If type not provided, determine from post type
        if (!$type) {
            $post = get_post($post_id);
            $type = $post->post_type === 'daap_font' ? 'font' : 'image';
        }

        $media_data = $this->get_media_data($post_id);

        $response = [
            'id' => (string) $post_id,
            'type' => $type,
            'name' => get_the_title($post_id),
            'description' => get_post_meta($post_id, '_daap_description', true),
            'tags' => json_decode(get_post_meta($post_id, '_daap_tags', true) ?: '[]'),
            'filename' => get_post_meta($post_id, '_daap_filename', true),
            'format' => get_post_meta($post_id, '_daap_format', true),
            'width' => (int) get_post_meta($post_id, '_daap_width', true),
            'height' => (int) get_post_meta($post_id, '_daap_height', true),
            'mediaSizes' => $media_data['mediaSizes'] ?? [],
            'previewSizes' => $media_data['previewSizes'] ?? [],
            'created' => get_the_date('Y-m-d H:i:s', $post_id),
            'mediaType' => "media",
            'sourceType' => "local",
            'sizeType' => "original",
        ];

        return (object) $response;
    }

    private function get_dimension_value($dimension, $default = 100)
    {
        return isset($dimension) && !empty($dimension) ? (int) $dimension : $default;
    }

    private function set_default_dimensions_to_sizes($sizes)
    {
        foreach ($sizes as $key => $size) {
            $sizes[$key]['width'] = $this->get_dimension_value($size['width'] ?? null);
            $sizes[$key]['height'] = $this->get_dimension_value($size['height'] ?? null);
        }
        return $sizes;
    }
}
