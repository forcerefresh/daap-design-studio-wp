<?php

if (! defined('ABSPATH')) {
    exit;
}

global $wpdb;

$table_name = $wpdb->prefix . 'daap_extensions';
$charset_collate = $wpdb->get_charset_collate();

$sql = "CREATE TABLE $table_name (
    `id` VARCHAR(191) NOT NULL,
    `type` TEXT NOT NULL,
    `version` TEXT NOT NULL,
    `meta` LONGTEXT NOT NULL,
    `extensionType` TEXT NOT NULL,
    PRIMARY KEY (`id`)
) $charset_collate;";

require_once ABSPATH . 'wp-admin/includes/upgrade.php';
dbDelta($sql);
