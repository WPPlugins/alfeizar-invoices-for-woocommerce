<?php

if (!defined('ABSPATH')) {
    exit;
}

add_filter('woocommerce_checkout_fields', 'alfeizar_wc_add_classic_tax_id_field');

function alfeizar_wc_add_classic_tax_id_field($fields)
{
    $fields['billing']['billing_alfeizar_wc_tax_id'] = [
        'type' => 'text',
        'label' => esc_html__('NIF/CIF', 'alfeizar-invoices-for-woocommerce'),
        'required' => true,
        'class' => ['form-row-wide'],
        'priority' => 120,
        'autocomplete' => 'off',
    ];

    return $fields;
}

add_action('woocommerce_checkout_create_order', 'alfeizar_wc_save_classic_tax_id', 10, 2);

function alfeizar_wc_save_classic_tax_id($order, $data)
{
    $tax_id = sanitize_text_field($data['billing_alfeizar_wc_tax_id'] ?? '');
    if ($tax_id !== '') {
        $order->update_meta_data('_alfeizar_wc_invoice_tax_id', $tax_id);
    }
}

add_action('woocommerce_init', 'alfeizar_wc_register_block_tax_id_field');

function alfeizar_wc_register_block_tax_id_field()
{
    if (!function_exists('woocommerce_register_additional_checkout_field')) {
        return;
    }

    woocommerce_register_additional_checkout_field([
        'id' => 'alfeizar-wc-invoices/tax-id',
        'label' => esc_html__('NIF/CIF', 'alfeizar-invoices-for-woocommerce'),
        'location' => 'address',
        'type' => 'text',
        'required' => true,
        'attributes' => [
            'autocomplete' => 'off',
        ],
    ]);
}

add_action('woocommerce_payment_complete', 'alfeizar_wc_schedule_invoice_processing');
add_action('woocommerce_order_status_processing', 'alfeizar_wc_schedule_invoice_processing');
add_action('woocommerce_order_status_completed', 'alfeizar_wc_schedule_invoice_processing');
add_action('alfeizar_wc_process_invoice', 'alfeizar_wc_process_order_invoice');

function alfeizar_wc_schedule_invoice_processing($order_id)
{
    $order_id = absint($order_id);

    if (!$order_id || wp_next_scheduled('alfeizar_wc_process_invoice', [$order_id])) {
        return;
    }

    $scheduled = wp_schedule_single_event(
        time() + 10,
        'alfeizar_wc_process_invoice',
        [$order_id]
    );

    if (!$scheduled) {
        alfeizar_wc_log('Could not schedule invoice generation for order ' . $order_id . '.');
    }
}

function alfeizar_wc_log($message, $level = 'error')
{
    if (function_exists('wc_get_logger')) {
        wc_get_logger()->log(
            $level,
            $message,
            ['source' => 'alfeizar-invoices-for-woocommerce']
        );
    }
}

function alfeizar_wc_get_invoice_number($order)
{
    $invoice_number = $order->get_meta('_alfeizar_wc_invoice_number', true);
    if ($invoice_number !== '') {
        return $invoice_number;
    }

    global $wpdb;

    $year = wp_date('Y');
    $option_name = 'alfeizar_wc_invoice_counter_' . $year;
    // Keep sequence allocation atomic so simultaneous payments cannot receive duplicate numbers.
    $inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic allocation uses the options table directly to prevent duplicate invoice numbers on concurrent paid orders.
        $wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'no')",
            $option_name
        )
    );

    if ($inserted === false) {
        alfeizar_wc_log('Could not initialize the invoice number counter.');
        return '';
    }

    $updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic allocation uses the options table directly to prevent duplicate invoice numbers on concurrent paid orders.
        $wpdb->prepare(
            "UPDATE {$wpdb->options}
            SET option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1)
            WHERE option_name = %s",
            $option_name
        )
    );

    if ($updated !== 1) {
        alfeizar_wc_log('Could not increment the invoice number counter.');
        return '';
    }

    $sequence = (int) $wpdb->get_var('SELECT LAST_INSERT_ID()'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the connection-local result of the atomic invoice counter update above.
    if ($sequence < 1) {
        alfeizar_wc_log('The invoice number counter returned an invalid value.');
        return '';
    }

    $invoice_number = sprintf('FAC-%s-%06d', $year, $sequence);
    $order->update_meta_data('_alfeizar_wc_invoice_number', $invoice_number);
    $order->save();

    return $invoice_number;
}

function alfeizar_wc_get_tax_id($order)
{
    $tax_id = $order->get_meta('_alfeizar_wc_invoice_tax_id', true);

    if ($tax_id === '') {
        $tax_id = $order->get_meta('_wc_billing/alfeizar-wc-invoices/tax-id', true);
    }

    if ($tax_id === '') {
        $tax_id = $order->get_meta('_billing_alfeizar_wc_tax_id', true);
    }

    return sanitize_text_field($tax_id);
}

function alfeizar_wc_get_invoice_lines($order)
{
    $lines = [];

    foreach ($order->get_items('line_item') as $item) {
        $quantity = (float) $item->get_quantity();
        $description = $item->get_name();
        if ($quantity !== 1.0) {
            $description .= ' × ' . wc_format_decimal($quantity, 2);
        }

        $lines[] = [
            'description' => $description,
            'base' => (float) $item->get_total(),
            'tax' => (float) $item->get_total_tax(),
        ];
    }

    foreach ($order->get_items('shipping') as $item) {
        $lines[] = [
            'description' => sprintf(
                /* translators: %s: shipping method */
                __('Envío: %s', 'alfeizar-invoices-for-woocommerce'),
                $item->get_name()
            ),
            'base' => (float) $item->get_total(),
            'tax' => (float) $item->get_total_tax(),
        ];
    }

    foreach ($order->get_items('fee') as $item) {
        $lines[] = [
            'description' => $item->get_name(),
            'base' => (float) $item->get_total(),
            'tax' => (float) $item->get_total_tax(),
        ];
    }

    return $lines;
}

function alfeizar_wc_format_invoice_currency($amount, $currency)
{
    $formatted = wc_price(
        (float) $amount,
        ['currency' => $currency]
    );

    return html_entity_decode(
        wp_strip_all_tags($formatted),
        ENT_QUOTES,
        get_bloginfo('charset') ?: 'UTF-8'
    );
}

function alfeizar_wc_invoice_html($order, $invoice_number)
{
    $customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    if ($customer_name === '') {
        $customer_name = $order->get_billing_company();
    }

    $currency = $order->get_currency();
    $lines = alfeizar_wc_get_invoice_lines($order);
    $total = (float) $order->get_total();
    $tax_total = (float) $order->get_total_tax();
    $subtotal = $total - $tax_total;
    $paid_date = $order->get_date_paid();
    $invoice_date = $paid_date
        ? wp_date('d/m/Y', $paid_date->getTimestamp())
        : wp_date('d/m/Y');
    $tax_id = alfeizar_wc_get_tax_id($order);
    $payment_method = $order->get_payment_method_title();
    $customer_address = implode(', ', array_filter([
        $order->get_billing_address_1(),
        $order->get_billing_address_2(),
        trim($order->get_billing_postcode() . ' ' . $order->get_billing_city()),
        $order->get_billing_state(),
        $order->get_billing_country(),
    ]));

    $company_name = get_option('alfeizar_wc_company_name', '');
    $company_cif = get_option('alfeizar_wc_company_cif', '');
    $company_address = get_option('alfeizar_wc_company_address', '');
    $company_city = get_option('alfeizar_wc_company_city', '');
    $company_postcode = get_option('alfeizar_wc_company_postcode', '');
    $company_country = get_option('alfeizar_wc_company_country', '');
    $invoice_label = get_option('alfeizar_wc_invoice_label', __('FACTURA', 'alfeizar-invoices-for-woocommerce'));
    $invoice_footer = get_option('alfeizar_wc_invoice_footer', '');
    $logo_html = '';

    $custom_logo_id = get_theme_mod('custom_logo');
    if ($custom_logo_id) {
        $logo_path = get_attached_file($custom_logo_id);
        if ($logo_path && is_readable($logo_path)) {
            $image_data = file_get_contents($logo_path);
            $mime_type = wp_check_filetype($logo_path)['type'] ?? '';
            if (
                $image_data !== false
                && in_array($mime_type, ['image/png', 'image/jpeg', 'image/gif'], true)
            ) {
                $logo_html = '<img src="data:' . esc_attr($mime_type) . ';base64,'
                    . base64_encode($image_data) . '" style="max-width:140px;max-height:80px;">';
            }
        }
    }

    $line_rows = '';
    foreach ($lines as $line) {
        $line_total = $line['base'] + $line['tax'];
        $line_rows .= '<tr><td>' . esc_html($line['description']) . '</td>'
            . '<td class="amount">' . esc_html(alfeizar_wc_format_invoice_currency($line['base'], $currency)) . '</td>'
            . '<td class="amount">' . esc_html(alfeizar_wc_format_invoice_currency($line['tax'], $currency)) . '</td>'
            . '<td class="amount">' . esc_html(alfeizar_wc_format_invoice_currency($line_total, $currency)) . '</td></tr>';
    }

    if ($line_rows === '') {
        $line_rows = '<tr><td>' . esc_html__('Pedido', 'alfeizar-invoices-for-woocommerce') . '</td>'
            . '<td class="amount">' . esc_html(alfeizar_wc_format_invoice_currency($subtotal, $currency)) . '</td>'
            . '<td class="amount">' . esc_html(alfeizar_wc_format_invoice_currency($tax_total, $currency)) . '</td>'
            . '<td class="amount">' . esc_html(alfeizar_wc_format_invoice_currency($total, $currency)) . '</td></tr>';
    }

    $tax_rows = '';
    foreach ($order->get_items('tax') as $tax_item) {
        $tax_amount = (float) $tax_item->get_tax_total() + (float) $tax_item->get_shipping_tax_total();
        if ($tax_amount == 0.0 && $tax_item->get_rate_percent() == 0.0) {
            continue;
        }

        $tax_label = $tax_item->get_label();
        $rate = (float) $tax_item->get_rate_percent();
        if ($rate > 0) {
            $tax_label .= ' (' . wc_format_decimal($rate, 2) . '%)';
        }

        $tax_rows .= '<p><strong>' . esc_html($tax_label) . ':</strong> '
            . esc_html(alfeizar_wc_format_invoice_currency($tax_amount, $currency)) . '</p>';
    }

    $seller_address = implode(', ', array_filter([
        $company_address,
        trim($company_postcode . ' ' . $company_city),
        $company_country,
    ]));
    $logo_and_seller = $logo_html
        . '<h2>' . esc_html($company_name) . '</h2>'
        . '<p>' . esc_html__('NIF/CIF:', 'alfeizar-invoices-for-woocommerce') . ' '
        . esc_html($company_cif) . '<br>' . esc_html($seller_address) . '</p>';

    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#222}
        .seller{text-align:right;margin-bottom:24px}.header{border:1px solid #999;padding:12px;margin-bottom:20px}
        .title{font-size:18px;font-weight:bold}.muted{color:#555}
        table{width:100%;border-collapse:collapse;margin:18px 0}
        th,td{border:1px solid #ccc;padding:7px;text-align:left}
        th{background:#eee}.amount{text-align:right;white-space:nowrap}
        .totals{text-align:right;margin-top:18px}.grand-total{font-size:16px}
        .footer{border-top:1px solid #ccc;margin-top:35px;padding-top:10px;font-size:9px;color:#555;text-align:center}
        </style></head><body>'
        . '<div class="seller">' . $logo_and_seller . '</div>'
        . '<div class="header"><div class="title">' . esc_html($invoice_label) . '</div>'
        . '<p><strong>' . esc_html__('N.º:', 'alfeizar-invoices-for-woocommerce') . '</strong> '
        . esc_html($invoice_number) . '<br><strong>' . esc_html__('Fecha:', 'alfeizar-invoices-for-woocommerce')
        . '</strong> ' . esc_html($invoice_date) . '</p></div>'
        . '<p><strong>' . esc_html__('Cliente:', 'alfeizar-invoices-for-woocommerce') . '</strong> '
        . esc_html($customer_name) . '<br><strong>' . esc_html__('Email:', 'alfeizar-invoices-for-woocommerce')
        . '</strong> ' . esc_html($order->get_billing_email()) . '<br>'
        . esc_html($customer_address) . '<br><strong>'
        . esc_html__('NIF/CIF:', 'alfeizar-invoices-for-woocommerce') . '</strong> ' . esc_html($tax_id) . '</p>'
        . '<table><thead><tr><th>' . esc_html__('Concepto', 'alfeizar-invoices-for-woocommerce')
        . '</th><th class="amount">' . esc_html__('Base', 'alfeizar-invoices-for-woocommerce')
        . '</th><th class="amount">' . esc_html__('Impuestos', 'alfeizar-invoices-for-woocommerce')
        . '</th><th class="amount">' . esc_html__('Total', 'alfeizar-invoices-for-woocommerce')
        . '</th></tr></thead><tbody>' . $line_rows . '</tbody></table>'
        . '<div class="totals"><p><strong>' . esc_html__('Base imponible:', 'alfeizar-invoices-for-woocommerce')
        . '</strong> ' . esc_html(alfeizar_wc_format_invoice_currency($subtotal, $currency)) . '</p>'
        . $tax_rows . '<p class="grand-total"><strong>' . esc_html__('TOTAL:', 'alfeizar-invoices-for-woocommerce')
        . '</strong> ' . esc_html(alfeizar_wc_format_invoice_currency($total, $currency)) . '</p></div>'
        . '<p><strong>' . esc_html__('Método de pago:', 'alfeizar-invoices-for-woocommerce') . '</strong> '
        . esc_html($payment_method) . '</p>'
        . '<div class="footer">' . nl2br(esc_html($invoice_footer)) . '</div>'
        . '</body></html>';
}

function alfeizar_wc_generate_pdf($html)
{
    try {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        return $dompdf->output();
    } catch (\Throwable $exception) {
        alfeizar_wc_log('PDF generation failed: ' . $exception->getMessage());
        return false;
    }
}

function alfeizar_wc_get_invoice_row($order_id)
{
    global $wpdb;

    $cache_key = (string) absint($order_id);
    $cached_invoice = wp_cache_get($cache_key, 'alfeizar_wc_invoices');
    if ($cached_invoice !== false) {
        return $cached_invoice ?: null;
    }

    $table = $wpdb->prefix . 'alfeizar_wc_invoices';
    $invoice = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads this plugin's custom invoice table, and the result is cached by order ID.
        $wpdb->prepare(
            'SELECT * FROM %i WHERE order_id = %d LIMIT 1',
            $table,
            $order_id
        ),
        ARRAY_A
    );

    if ($wpdb->last_error !== '') {
        alfeizar_wc_log('Could not load invoice data for order ' . absint($order_id) . ': ' . $wpdb->last_error);
        return null;
    }

    wp_cache_set($cache_key, $invoice ?: [], 'alfeizar_wc_invoices', HOUR_IN_SECONDS);
    return $invoice;
}

function alfeizar_wc_path_is_within($file_path, $directory)
{
    $file_path = wp_normalize_path($file_path);
    $directory = trailingslashit(wp_normalize_path($directory));

    return stripos($file_path, $directory) === 0;
}

function alfeizar_wc_process_order_invoice($order_id)
{
    $order = wc_get_order(absint($order_id));
    if (!$order || !$order->is_paid() || (float) $order->get_total() <= 0) {
        return;
    }

    $existing_invoice = alfeizar_wc_get_invoice_row($order->get_id());
    $invoice_number = $existing_invoice['invoice_number'] ?? alfeizar_wc_get_invoice_number($order);
    if ($invoice_number === '') {
        return;
    }

    $upload_dir = wp_upload_dir();
    if (!empty($upload_dir['error'])) {
        alfeizar_wc_log('Could not access the uploads directory: ' . $upload_dir['error']);
        return;
    }

    $invoice_root = trailingslashit($upload_dir['basedir']) . 'alfeizar-wc-invoices';
    $target_dir = trailingslashit($invoice_root) . wp_date('Y/m');
    if (!wp_mkdir_p($target_dir)) {
        alfeizar_wc_log('Could not create the private invoice storage directory.');
        return;
    }

    $htaccess_path = trailingslashit($invoice_root) . '.htaccess';
    if (!file_exists($htaccess_path)) {
        if (file_put_contents($htaccess_path, "Require all denied\nDeny from all\n") === false) {
            alfeizar_wc_log('Could not protect the invoice storage directory.');
            return;
        }
    }
    $index_path = trailingslashit($invoice_root) . 'index.php';
    if (!file_exists($index_path)) {
        if (file_put_contents($index_path, "<?php\n") === false) {
            alfeizar_wc_log('Could not create the invoice storage index file.');
            return;
        }
    }
    $web_config_path = trailingslashit($invoice_root) . 'web.config';
    if (!file_exists($web_config_path)) {
        $web_config = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<configuration><system.webServer><directoryBrowse enabled="false" />'
            . '<security><authorization><deny users="*" /></authorization></security>'
            . '</system.webServer></configuration>';
        if (file_put_contents($web_config_path, $web_config) === false) {
            alfeizar_wc_log('Could not create the invoice storage access rules for IIS.');
            return;
        }
    }

    $file_suffix = substr(
        hash_hmac('sha256', (string) $order->get_id(), wp_salt('auth')),
        0,
        32
    );
    $file_path = trailingslashit($target_dir) . 'factura-' . $order->get_id() . '-' . $file_suffix . '.pdf';
    $invoice_file_exists = false;
    $existing_path = $existing_invoice['file_path'] ?? '';
    if ($existing_path !== '' && is_readable($existing_path)) {
        $real_root = realpath($invoice_root);
        $real_existing_path = realpath($existing_path);
        if (
            $real_root
            && $real_existing_path
            && alfeizar_wc_path_is_within($real_existing_path, $real_root)
        ) {
            $file_path = $real_existing_path;
            $invoice_file_exists = true;
        } else {
            alfeizar_wc_log('Stored invoice path is outside the private directory for order ' . $order->get_id() . '.');
        }
    }

    if (!$invoice_file_exists) {
        $pdf = alfeizar_wc_generate_pdf(alfeizar_wc_invoice_html($order, $invoice_number));
        if ($pdf === false) {
            return;
        }

        if (file_put_contents($file_path, $pdf) === false) {
            alfeizar_wc_log('Could not write the invoice PDF for order ' . $order->get_id() . '.');
            return;
        }
    }

    $tax_rates = [];
    foreach ($order->get_items('tax') as $tax_item) {
        $tax_rates[] = trim($tax_item->get_label() . ' ' . $tax_item->get_rate_percent() . '%');
    }

    $customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    if ($customer_name === '') {
        $customer_name = $order->get_billing_company();
    }

    $order_total = (float) $order->get_total();
    $order_tax = (float) $order->get_total_tax();
    $course_names = implode(', ', array_map(
        static function ($item) {
            return $item->get_name();
        },
        $order->get_items('line_item')
    ));

    $invoice_data = [
        'invoice_number' => $invoice_number,
        'file_path' => $file_path,
        'customer_name' => $customer_name,
        'email' => $order->get_billing_email(),
        'dni' => alfeizar_wc_get_tax_id($order),
        'course_name' => $course_names,
        'subtotal' => $order_total - $order_tax,
        'iva' => $order_tax,
        'iva_percent' => implode(', ', array_unique($tax_rates)),
        'total' => $order_total,
        'currency' => $order->get_currency(),
        'created_at' => current_time('mysql'),
    ];

    global $wpdb;
    $table = $wpdb->prefix . 'alfeizar_wc_invoices';
    if ($existing_invoice) {
        $result = $wpdb->update($table, $invoice_data, ['order_id' => $order->get_id()]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Updates this plugin's custom invoice table, which has no WordPress CRUD API.
    } else {
        $invoice_data['order_id'] = $order->get_id();
        $result = $wpdb->insert($table, $invoice_data); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserts into this plugin's custom invoice table, which has no WordPress CRUD API.
    }

    if ($result === false) {
        alfeizar_wc_log(
            'Could not save invoice data for order ' . $order->get_id() . ': ' . $wpdb->last_error
        );
        return;
    }

    $invoice_data['order_id'] = $order->get_id();
    wp_cache_set(
        (string) $order->get_id(),
        $invoice_data,
        'alfeizar_wc_invoices',
        HOUR_IN_SECONDS
    );
    wp_cache_delete('recent', 'alfeizar_wc_invoices');

    $order->update_meta_data('_alfeizar_wc_invoice_number', $invoice_number);
    $order->update_meta_data('_alfeizar_wc_invoice_path', $file_path);
    $order->save();

    alfeizar_wc_send_invoice_emails($order, $file_path);
}

function alfeizar_wc_send_invoice_emails($order, $file_path)
{
    if (!is_readable($file_path)) {
        alfeizar_wc_log('Invoice PDF is missing for order ' . $order->get_id() . '.');
        return;
    }

    $headers = ['Content-Type: text/html; charset=UTF-8'];
    $attachments = [$file_path];
    $site_name = get_bloginfo('name');
    $subject = sprintf(
        /* translators: %s: site name */
        __('Tu factura de compra - %s', 'alfeizar-invoices-for-woocommerce'),
        $site_name
    );
    $customer_email = sanitize_email($order->get_billing_email());
    $customer_sent = (bool) $order->get_meta('_alfeizar_wc_invoice_customer_sent', true);

    if (!$customer_sent) {
        if (!is_email($customer_email)) {
            alfeizar_wc_log('Order ' . $order->get_id() . ' has no valid customer billing email.');
        } else {
            $customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
            $message = sprintf(
                /* translators: %s: customer name */
                __('Hola %s,', 'alfeizar-invoices-for-woocommerce'),
                esc_html($customer_name)
            );
            $message .= '<br><br>' . esc_html__('Adjuntamos tu factura en PDF.', 'alfeizar-invoices-for-woocommerce');
            $message .= '<br><br>' . esc_html__('Un saludo,', 'alfeizar-invoices-for-woocommerce') . '<br>' . esc_html($site_name);

            if (alfeizar_wc_send_mail($customer_email, $subject, $message, $headers, $attachments, $order->get_id())) {
                $order->update_meta_data('_alfeizar_wc_invoice_customer_sent', 1);
            } else {
                alfeizar_wc_log('Customer invoice email failed for order ' . $order->get_id() . '.');
            }
        }
    }

    $admin_email = sanitize_email(get_option('alfeizar_wc_invoice_admin_email', get_option('admin_email')));
    $admin_sent = (bool) $order->get_meta('_alfeizar_wc_invoice_admin_sent', true);

    if (!$admin_sent) {
        if (!is_email($admin_email)) {
            alfeizar_wc_log('No valid administrative invoice email is configured.');
        } elseif (strtolower($admin_email) === strtolower($customer_email)) {
            $order->update_meta_data('_alfeizar_wc_invoice_admin_sent', 1);
        } else {
            $admin_message = sprintf(
                /* translators: %d: WooCommerce order ID */
                __('Adjuntamos la factura del pedido de WooCommerce #%d.', 'alfeizar-invoices-for-woocommerce'),
                $order->get_id()
            );

            if (alfeizar_wc_send_mail($admin_email, $subject, $admin_message, $headers, $attachments, $order->get_id())) {
                $order->update_meta_data('_alfeizar_wc_invoice_admin_sent', 1);
            } else {
                alfeizar_wc_log('Administrative invoice email failed for order ' . $order->get_id() . '.');
            }
        }
    }

    $order->save();
}

function alfeizar_wc_send_mail($to, $subject, $message, $headers, $attachments, $order_id)
{
    try {
        return wp_mail($to, $subject, $message, $headers, $attachments);
    } catch (\Throwable $exception) {
        alfeizar_wc_log(
            'Email transport threw an exception for order ' . $order_id . ': ' . $exception->getMessage()
        );
        return false;
    }
}

add_action('admin_post_alfeizar_wc_download_invoice', 'alfeizar_wc_download_invoice');

function alfeizar_wc_download_invoice()
{
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('No tienes permiso para descargar esta factura.', 'alfeizar-invoices-for-woocommerce'), '', ['response' => 403]);
    }

    $order_id = absint($_GET['order_id'] ?? 0);
    check_admin_referer('alfeizar_wc_download_invoice_' . $order_id);

    $invoice = alfeizar_wc_get_invoice_row($order_id);
    if (!$invoice || empty($invoice['file_path'])) {
        wp_die(esc_html__('No se encontró la factura.', 'alfeizar-invoices-for-woocommerce'), '', ['response' => 404]);
    }

    $upload_dir = wp_upload_dir();
    $private_root = realpath(trailingslashit($upload_dir['basedir']) . 'alfeizar-wc-invoices');
    $file_path = realpath($invoice['file_path']);

    if (
        !$private_root
        || !$file_path
        || !alfeizar_wc_path_is_within($file_path, $private_root)
        || !is_readable($file_path)
    ) {
        wp_die(esc_html__('No se encontró la factura.', 'alfeizar-invoices-for-woocommerce'), '', ['response' => 404]);
    }

    global $wp_filesystem;
    require_once ABSPATH . 'wp-admin/includes/file.php';

    if (!WP_Filesystem()) {
        wp_die(
            esc_html__('No se pudo acceder al sistema de archivos para leer la factura.', 'alfeizar-invoices-for-woocommerce'),
            '',
            ['response' => 500]
        );
    }

    $pdf_contents = $wp_filesystem->get_contents($file_path);
    if ($pdf_contents === false) {
        wp_die(
            esc_html__('No se pudo leer el archivo de la factura.', 'alfeizar-invoices-for-woocommerce'),
            '',
            ['response' => 500]
        );
    }

    nocache_headers();
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="factura-' . $order_id . '.pdf"');
    header('Content-Length: ' . strlen($pdf_contents));
    echo $pdf_contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- La respuesta es un PDF binario, no contenido HTML.
    exit;
}
