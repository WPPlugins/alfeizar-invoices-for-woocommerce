=== Alfeizar Invoices for WooCommerce ===
Contributors: alfeizar
Tags: woocommerce, invoice, pdf, billing, vat
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.0
Requires Plugins: WooCommerce
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Generate and email PDF invoices for paid WooCommerce orders.

== Description ==

Alfeizar Invoices for WooCommerce creates a numbered PDF invoice after a paid order, emails a copy to the customer and the configured administrative address, and keeps a recent invoice list in the dashboard.

Features:

* Automatic PDF invoices for paid WooCommerce orders.
* Required NIF/CIF field for classic checkout and WooCommerce Checkout Blocks.
* Invoice emails to the customer and administrator.
* Invoice numbering in the format FAC-YYYY-NNNNNN.
* Product, shipping and fee details from the order.
* Order-specific totals, tax breakdown and currency from WooCommerce.
* Company details, invoice label and footer settings.
* Dashboard list of the 100 most recent invoices with protected PDF access.

Checkout Blocks field registration requires WooCommerce 8.9 or later. Classic checkout support is also included.

This plugin generates invoice documents from WooCommerce order data. It does not certify compliance with the tax and invoicing laws of any jurisdiction. Review your invoice requirements with a qualified tax professional before using invoices for bookkeeping or filing.

Invoice files are stored in a protected uploads subdirectory and are served to administrators through a capability-checked endpoint. On Nginx servers, add a server rule denying direct requests to `/wp-content/uploads/alfeizar-wc-invoices/`; Nginx does not read `.htaccess` files.

== Installation ==

1. Upload the `alfeizar-invoices-for-woocommerce` folder from `FREE` to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen. WooCommerce must be installed and active.
3. Go to Facturas > Datos de empresa and enter your business details and administrative email.
4. Ensure WooCommerce taxes, products, prices and checkout address settings are configured correctly.
5. A PDF invoice will be generated after a paid order reaches a paid WooCommerce status.

== Frequently Asked Questions ==

= Are free or unpaid orders invoiced? =

No. Invoices are generated only for orders in a WooCommerce paid status with a positive total.

= How are taxes calculated? =

The invoice uses the totals and tax lines recorded on the WooCommerce order. Configure the product and tax settings in WooCommerce; the plugin does not apply a separate fixed tax rate.

= Does it support the Checkout block? =

Yes. The plugin registers the required NIF/CIF field for both the classic checkout and the WooCommerce Checkout block.

= Will a refund create a corrective invoice? =

No. Refunds and corrective invoices are not automated in this version. Handle them according to your local requirements.

= Why has the email not arrived? =

The plugin sends email through WordPress `wp_mail()`. Configure a mail transport or SMTP plugin and check the WooCommerce logs for `alfeizar-invoices-for-woocommerce` errors.

== Changelog ==

= 1.0.0 =
* Initial WooCommerce version.
