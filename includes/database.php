<?php

if (!defined('ABSPATH')) {
    exit;
}

register_activation_hook(
    dirname(__DIR__) . '/alfeizar-invoices-for-woocommerce.php',
    'alfeizar_wc_create_invoices_table'
);

function alfeizar_wc_create_invoices_table()
{
    global $wpdb;

    $table = $wpdb->prefix . 'alfeizar_wc_invoices';
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        order_id BIGINT(20) UNSIGNED NOT NULL,
        invoice_number VARCHAR(50) NOT NULL,
        file_path TEXT,
        customer_name VARCHAR(255),
        email VARCHAR(255),
        dni VARCHAR(50),
        course_name TEXT,
        subtotal DECIMAL(20,6),
        iva DECIMAL(20,6),
        iva_percent VARCHAR(100),
        total DECIMAL(20,6),
        currency VARCHAR(10),
        created_at DATETIME,
        PRIMARY KEY  (id),
        UNIQUE KEY order_id (order_id),
        UNIQUE KEY invoice_number (invoice_number)
    ) $charset;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}
