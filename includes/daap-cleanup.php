<?php
if (!defined('ABSPATH')) {
    exit;
}

class DAAP_Cleanup
{
    // List of all our custom post types
    private static $post_types = [
        'daap_project',
        'daap_template',
        'daap_font',
        'daap_image',
        'daap_vector',
    ];

    // List of all our options
    private static $options = [
        'daap_app_settings',
    ];

    // Cache group for our queries
    private static $cache_group = 'daap_cleanup';

    // Run on plugin uninstall
    public static function uninstall_all()
    {
        // Delete all custom posts
        self::delete_all_custom_posts();

        // Delete all options
        self::delete_all_options();

        // Delete uploaded files
        self::delete_uploaded_files();

        // Clear all caches
        self::clear_all_caches();
    }

    // Delete all posts of our custom types
    private static function delete_all_custom_posts()
    {
        foreach (self::$post_types as $post_type) {
            // Use cache key for this post type
            $cache_key = 'posts_' . $post_type;
            $posts = wp_cache_get($cache_key, self::$cache_group);

            if (false === $posts) {
                // Use WP_Query instead of direct database calls
                $query = new WP_Query([
                    'post_type' => $post_type,
                    'posts_per_page' => -1,
                    'post_status' => 'any',
                    'fields' => 'ids',
                    'no_found_rows' => true, // Improves performance
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false
                ]);

                $posts = $query->posts;
                wp_cache_set($cache_key, $posts, self::$cache_group, HOUR_IN_SECONDS);
            }

            foreach ($posts as $post_id) {
                // Use WordPress functions instead of direct DB calls
                wp_delete_post($post_id, true);
            }

            // Also handle trashed posts
            $trash_cache_key = 'trash_posts_' . $post_type;
            $trash_posts = wp_cache_get($trash_cache_key, self::$cache_group);

            if (false === $trash_posts) {
                $trash_query = new WP_Query([
                    'post_type' => $post_type,
                    'posts_per_page' => -1,
                    'post_status' => 'trash',
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false
                ]);

                $trash_posts = $trash_query->posts;
                wp_cache_set($trash_cache_key, $trash_posts, self::$cache_group, HOUR_IN_SECONDS);
            }

            foreach ($trash_posts as $post_id) {
                // Use wp_delete_post with force=true to bypass trash
                wp_delete_post($post_id, true);
            }
        }
    }

    // Delete all our options
    private static function delete_all_options()
    {
        foreach (self::$options as $option) {
            // Use WordPress functions which handle caching automatically
            delete_option($option);
            delete_site_option($option); // For multisite
        }

        wp_cache_flush_group('options');
    }

    // Delete uploaded files
    private static function delete_uploaded_files()
    {
        $upload_dir = wp_upload_dir();
        $plugin_dir = $upload_dir['basedir'] . '/daap-design-studio';

        if (file_exists($plugin_dir)) {
            self::delete_directory($plugin_dir);
        }

        // Clear filesystem cache
        clearstatcache();
    }

    // Helper: Recursively delete directory
    // Helper: Recursively delete directory using WP_Filesystem
    private static function delete_directory($dir)
    {
        global $wp_filesystem;

        // Initialize WP_Filesystem if not already done
        if (empty($wp_filesystem)) {
            require_once ABSPATH . '/wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if (!$wp_filesystem->exists($dir)) {
            return true;
        }

        if (!$wp_filesystem->is_dir($dir)) {
            return $wp_filesystem->delete($dir);
        }

        // Get directory contents
        $items = $wp_filesystem->dirlist($dir);
        if (empty($items)) {
            return false;
        }

        foreach ($items as $item => $item_data) {
            if ($item == '.' || $item == '..') {
                continue;
            }

            $path = trailingslashit($dir) . $item;

            if ($item_data['type'] == 'd') {
                self::delete_directory($path);
            } else {
                $wp_filesystem->delete($path);
            }
        }

        // Delete the now-empty directory
        return $wp_filesystem->rmdir($dir);
    }

    // Clear all caches
    private static function clear_all_caches()
    {
        // Clear WordPress object cache for our group
        wp_cache_flush_group(self::$cache_group);

        // Clear WordPress rewrite cache
        delete_option('rewrite_rules');

        // Clear WordPress post cache
        foreach (self::$post_types as $post_type) {
            wp_cache_delete('posts_' . $post_type, self::$cache_group);
            wp_cache_delete('trash_posts_' . $post_type, self::$cache_group);
        }

        // Clear transients
        delete_transient('daap_cleanup_in_progress');

        // If using persistent cache, trigger a flush
        if (wp_using_ext_object_cache()) {
            wp_cache_flush();
        }
    }
}
