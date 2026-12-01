<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'alfeizar_wc_invoice_admin_menu');

function alfeizar_wc_invoice_admin_menu()
{
    add_menu_page(
        esc_html__('Facturas', 'alfeizar-invoices-for-woocommerce'),
        esc_html__('Facturas', 'alfeizar-invoices-for-woocommerce'),
        'manage_woocommerce',
        'alfeizar-wc-invoices',
        'alfeizar_wc_invoice_list_page',
        'dashicons-media-document',
        56
    );

    add_submenu_page(
        'alfeizar-wc-invoices',
        esc_html__('Datos de empresa', 'alfeizar-invoices-for-woocommerce'),
        esc_html__('Datos de empresa', 'alfeizar-invoices-for-woocommerce'),
        'manage_woocommerce',
        'alfeizar-wc-company',
        'alfeizar_wc_company_page'
    );
}

function alfeizar_wc_company_page()
{
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('No tienes permiso para acceder a esta página.', 'alfeizar-invoices-for-woocommerce'));
    }

    if (
        isset($_SERVER['REQUEST_METHOD'])
        && sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) === 'POST'
    ) {
        check_admin_referer('alfeizar_wc_save_company_data');
        $post_data = wp_unslash($_POST);

        $fields = [
            'alfeizar_wc_company_name' => 'company_name',
            'alfeizar_wc_company_cif' => 'company_cif',
            'alfeizar_wc_company_address' => 'company_address',
            'alfeizar_wc_company_city' => 'company_city',
            'alfeizar_wc_company_postcode' => 'company_postcode',
            'alfeizar_wc_company_country' => 'company_country',
            'alfeizar_wc_invoice_label' => 'invoice_label',
            'alfeizar_wc_invoice_footer' => 'invoice_footer',
        ];

        foreach ($fields as $option_name => $field_name) {
            $posted_value = $post_data[$field_name] ?? '';
            $value = is_string($posted_value) ? $posted_value : '';
            update_option(
                $option_name,
                $field_name === 'invoice_footer' ? sanitize_textarea_field($value) : sanitize_text_field($value)
            );
        }

        update_option(
            'alfeizar_wc_invoice_admin_email',
            sanitize_email(
                is_string($post_data['admin_email'] ?? null)
                    ? $post_data['admin_email']
                    : ''
            )
        );

        echo '<div class="notice notice-success is-dismissible"><p>'
            . esc_html__('Datos guardados.', 'alfeizar-invoices-for-woocommerce')
            . '</p></div>';
    }

    $settings = [
        'invoice_label' => [
            'label' => __('Etiqueta de factura', 'alfeizar-invoices-for-woocommerce'),
            'option' => 'alfeizar_wc_invoice_label',
            'default' => __('FACTURA', 'alfeizar-invoices-for-woocommerce'),
            'type' => 'text',
        ],
        'company_name' => [
            'label' => __('Nombre de empresa', 'alfeizar-invoices-for-woocommerce'),
            'option' => 'alfeizar_wc_company_name',
            'type' => 'text',
        ],
        'company_cif' => [
            'label' => __('NIF/CIF de empresa', 'alfeizar-invoices-for-woocommerce'),
            'option' => 'alfeizar_wc_company_cif',
            'type' => 'text',
        ],
        'company_address' => [
            'label' => __('Dirección fiscal', 'alfeizar-invoices-for-woocommerce'),
            'option' => 'alfeizar_wc_company_address',
            'type' => 'text',
        ],
        'company_city' => [
            'label' => __('Ciudad', 'alfeizar-invoices-for-woocommerce'),
            'option' => 'alfeizar_wc_company_city',
            'type' => 'text',
        ],
        'company_postcode' => [
            'label' => __('Código postal', 'alfeizar-invoices-for-woocommerce'),
            'option' => 'alfeizar_wc_company_postcode',
            'type' => 'text',
        ],
        'company_country' => [
            'label' => __('País', 'alfeizar-invoices-for-woocommerce'),
            'option' => 'alfeizar_wc_company_country',
            'type' => 'text',
        ],
        'admin_email' => [
            'label' => __('Email para copia administrativa', 'alfeizar-invoices-for-woocommerce'),
            'option' => 'alfeizar_wc_invoice_admin_email',
            'default' => get_option('admin_email'),
            'type' => 'email',
        ],
        'invoice_footer' => [
            'label' => __('Texto legal o nota al pie', 'alfeizar-invoices-for-woocommerce'),
            'option' => 'alfeizar_wc_invoice_footer',
            'type' => 'textarea',
        ],
    ];

    echo '<div class="wrap"><h1>' . esc_html__('Datos de empresa', 'alfeizar-invoices-for-woocommerce') . '</h1>';
    echo '<p>' . esc_html__('Los importes, impuestos y moneda se toman del pedido de WooCommerce.', 'alfeizar-invoices-for-woocommerce') . '</p>';
    echo '<div class="notice notice-info inline"><p><strong>'
        . esc_html__('¿Necesitas más herramientas para gestionar tus facturas?', 'alfeizar-invoices-for-woocommerce')
        . '</strong> '
        . esc_html__('WooCommerce Pro añade filtros, exportación a CSV y borrado masivo de facturas.', 'alfeizar-invoices-for-woocommerce')
        . ' <a class="button button-secondary" href="' . esc_url('https://alfeizar.net/courses/alfeizar-invoices-para-woocommerce/') . '" target="_blank" rel="noopener noreferrer">'
        . esc_html__('Obtener WooCommerce Pro', 'alfeizar-invoices-for-woocommerce')
        . '</a></p></div>';
    echo '<form method="post">';
    wp_nonce_field('alfeizar_wc_save_company_data');
    echo '<table class="form-table"><tbody>';

    foreach ($settings as $field_name => $field) {
        $value = get_option($field['option'], $field['default'] ?? '');
        echo '<tr><th scope="row"><label for="' . esc_attr($field_name) . '">'
            . esc_html($field['label'])
            . '</label></th><td>';

        if ($field['type'] === 'textarea') {
            echo '<textarea id="' . esc_attr($field_name) . '" name="' . esc_attr($field_name)
                . '" rows="4" class="large-text">' . esc_textarea($value) . '</textarea>';
        } else {
            echo '<input id="' . esc_attr($field_name) . '" name="' . esc_attr($field_name)
                . '" type="' . esc_attr($field['type']) . '" value="' . esc_attr($value)
                . '" class="regular-text">';
        }

        echo '</td></tr>';
    }

    echo '</tbody></table><p><button type="submit" class="button button-primary">'
        . esc_html__('Guardar cambios', 'alfeizar-invoices-for-woocommerce')
        . '</button></p></form></div>';
}

function alfeizar_wc_invoice_list_page()
{
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('No tienes permiso para acceder a esta página.', 'alfeizar-invoices-for-woocommerce'));
    }

    global $wpdb;

    $table = $wpdb->prefix . 'alfeizar_wc_invoices';
    $cache_key = 'recent';
    $invoices = wp_cache_get($cache_key, 'alfeizar_wc_invoices');

    if ($invoices === false) {
        $invoices = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the plugin's custom invoice table; this result is cached and invalidated whenever invoice data changes.
            $wpdb->prepare(
                'SELECT order_id, invoice_number, customer_name, email, total, currency, created_at, file_path
                FROM %i ORDER BY id DESC LIMIT 100',
                $table
            ),
            ARRAY_A
        );

        if ($wpdb->last_error !== '') {
            alfeizar_wc_log('Could not load the invoice list: ' . $wpdb->last_error);
            $invoices = [];
        } else {
            wp_cache_set($cache_key, $invoices, 'alfeizar_wc_invoices', MINUTE_IN_SECONDS);
        }
    }

    echo '<div class="wrap"><h1>' . esc_html__('Facturas', 'alfeizar-invoices-for-woocommerce') . '</h1>';

    if (empty($invoices)) {
        echo '<p>' . esc_html__('Todavía no se han generado facturas.', 'alfeizar-invoices-for-woocommerce') . '</p></div>';
        return;
    }

    echo '<table class="widefat striped"><thead><tr>';
    foreach ([
        __('Número', 'alfeizar-invoices-for-woocommerce'),
        __('Pedido', 'alfeizar-invoices-for-woocommerce'),
        __('Cliente', 'alfeizar-invoices-for-woocommerce'),
        __('Email', 'alfeizar-invoices-for-woocommerce'),
        __('Fecha', 'alfeizar-invoices-for-woocommerce'),
        __('Total', 'alfeizar-invoices-for-woocommerce'),
        __('PDF', 'alfeizar-invoices-for-woocommerce'),
    ] as $heading) {
        echo '<th>' . esc_html($heading) . '</th>';
    }
    echo '</tr></thead><tbody>';

    foreach ($invoices as $invoice) {
        $order_id = absint($invoice['order_id']);
        $download_url = wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'alfeizar_wc_download_invoice',
                    'order_id' => $order_id,
                ],
                admin_url('admin-post.php')
            ),
            'alfeizar_wc_download_invoice_' . $order_id
        );
        $order_url = add_query_arg(
            [
                'page' => 'wc-orders',
                'action' => 'edit',
                'id' => $order_id,
            ],
            admin_url('admin.php')
        );
        $total = wc_price(
            (float) $invoice['total'],
            ['currency' => $invoice['currency']]
        );

        echo '<tr>';
        echo '<td>' . esc_html($invoice['invoice_number']) . '</td>';
        echo '<td><a href="' . esc_url($order_url) . '">#' . esc_html((string) $order_id) . '</a></td>';
        echo '<td>' . esc_html($invoice['customer_name']) . '</td>';
        echo '<td>' . esc_html($invoice['email']) . '</td>';
        echo '<td>' . esc_html($invoice['created_at']) . '</td>';
        echo '<td>' . wp_kses_post($total) . '</td>';
        echo '<td><a class="button" href="' . esc_url($download_url) . '">'
            . esc_html__('Ver PDF', 'alfeizar-invoices-for-woocommerce')
            . '</a></td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
    echo '<p>' . esc_html__('Se muestran las 100 facturas más recientes.', 'alfeizar-invoices-for-woocommerce') . '</p></div>';
}
