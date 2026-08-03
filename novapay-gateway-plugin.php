<?php
/**
 * Plugin Name: NovaPay payment Plugin
 * Author: Anton Aleksieiev
 * Description: NovaPay integration
 * Version: 1.1.1
 * Tested up to: 6.8
 * Requires at least: 5.2
 * Requires PHP: 7.1
 * WC tested up to: 9.8
 * Text Domain: novapay-gateway-plugin
 * Domain Path: /languages
 * git: https://github.com/aaleksieiev/wordpress-development
 */

# This prevents a public user from directly accessing your .php files
if (!defined('ABSPATH')) {
    # Exit if accessed directly
    exit;
}

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

# Include admin into menu
require_once plugin_dir_path(__FILE__) . 'includes/class-novapay-gateway-menu.php';

# Create page and show in menu
new NovapayGatewayMenu();

# Define constant of plugin direction and path
define('NOVAPAYGATEWAY_DIR', plugin_dir_path(__FILE__));
define('NOVAPAYGATEWAY_PATH', plugin_dir_url(__FILE__));

# Add payment method to site
add_action('plugins_loaded', 'novapay_gateway_init_novapay_gateway_class', 11);
add_action('init', 'novapay_gateway_true_load_plugin_textdomain');
add_filter('woocommerce_payment_gateways', 'novapay_gateway_add_novapay_gateway_class');

function novapay_gateway_true_load_plugin_textdomain()
{
    # Get languages path
    $plugin_path = dirname(plugin_basename(__FILE__)) . '/languages';
    # Load languages
    load_plugin_textdomain('novapay-gateway-plugin', false, $plugin_path);
}

function novapay_gateway_init_novapay_gateway_class()
{
    if (class_exists('WC_Payment_Gateway')) {
        require_once NOVAPAYGATEWAY_DIR . '/includes/class-wc-novapay-gateway.php';
    }
}

function novapay_gateway_add_novapay_gateway_class($gateways)
{
    $gateways[] = 'WC_Gateway_Novapay_Gateway';

    # Return all methods
    return $gateways;
}

function novapay_gateway_loadNovapayLibrary()
{
    require_once NOVAPAYGATEWAY_DIR . '/includes/classes/SDK/bootstrap.php';
}

add_action('init', 'novapay_gateway_load_textdomain');

function novapay_gateway_load_textdomain()
{
    load_plugin_textdomain('novapay_gateway', false, dirname(plugin_basename(__FILE__)) . '/languages');
}

# Add filter block supports
add_action('woocommerce_blocks_loaded', 'novapay_gateway_gateway_block_support');

function novapay_gateway_gateway_block_support()
{
    if (!class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) {
        return;
    }

    # Including gateway blocks
    require_once NOVAPAYGATEWAY_DIR . 'includes/blocks/class-wc-gateway-novapay-blocks.php';

    # Registering the PHP class we have just included
    add_action(
        'woocommerce_blocks_payment_method_type_registration',
        function (Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry) {
            # Register an instance of WC_Gateway_Novapay_Gateway_Blocks
            $payment_method_registry->register(new WC_Gateway_Novapay_Gateway_Blocks);
        }
    );
}

add_action('init', 'force_phone_required_option');
function force_phone_required_option() {
    update_option('woocommerce_checkout_phone_field', 'required');
}


add_action('admin_init', 'stream_my_custom_file');

function stream_my_custom_file() {
    // 1. Check for the specific trigger and user permissions
    // section=novapay-gateway&action=novapay_log
    if (isset($_GET['section']) && $_GET['section'] === 'novapay-gateway' && isset($_GET['action']) && $_GET['action'] === 'novapay_log') {

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized access');
        }



        $file_path = WP_CONTENT_DIR . '/uploads/novapay-gateway-plugin/novapay-gatgeway-log.log';

        // 2. Validate file existence
        if (file_exists($file_path)) {
            // 3. Clear output buffer to prevent corrupted files
            if (ob_get_level()) {
                ob_end_clean();
            }

            // 4. Set Headers
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($file_path) . '"');
            header('Expires: 0');
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            header('Content-Length: ' . filesize($file_path));

            // 5. Stream the file
            readfile($file_path);
            exit; // Prevent further admin page loading
        }
    }
}


