<?php
/*
Plugin Name: Alfeizar Invoices for WooCommerce
Description: Generate and email PDF invoices for paid WooCommerce orders.
Version: 1.0.0
Requires at least: 6.7
Requires PHP: 8.0
Requires Plugins: woocommerce
Author: José Manuel Sánchez
Author URI: https://alfeizar.net
Text Domain: alfeizar-invoices-for-woocommerce
Domain Path: /languages
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html
*/

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

add_action('admin_notices', function () {
    if (class_exists('WooCommerce')) {
        return;
    }

    echo '<div class="notice notice-error"><p>'
        . esc_html__('Alfeizar Invoices for WooCommerce requires WooCommerce to be active.', 'alfeizar-invoices-for-woocommerce')
        . '</p></div>';
});

require_once __DIR__ . '/includes/database.php';

require_once __DIR__ . '/includes/invoice-functions.php';

require_once __DIR__ . '/includes/admin.php';