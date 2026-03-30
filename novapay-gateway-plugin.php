<?php
/**
 * Plugin Name: NovaPay payment Plugin
 * Author: Anton Aleksieiev
 * Description: NovaPay integration
 * Version: 0.7.4
 * Tested up to: 6.8
 * Requires at least: 5.2
 * Requires PHP: 7.1
 * WC tested up to: 9.8
 * Text Domain: novapay-gateway-plugin
 * Domain Path: /languages
 */

# This prevents a public user from directly accessing your .php files
if (!defined('ABSPATH')) {
    # Exit if accessed directly
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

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

/** @TODO separate phone field */
/*
add_action('woocommerce_init', function () {
    if (!function_exists('woocommerce_register_additional_checkout_field')) {
        return;
    }

    woocommerce_register_additional_checkout_field(
        array(
            'id' => 'novapay-gateway/use-billing-phone-number',
            'label' => __('Use billing phone number for NovaPay', 'novapay-gateway-plugin'),
            'location' => 'order',
            'type' => 'checkbox',
            'required' => false,
            'default' => 'checked',
            'optionalLabel' => __('Use billing phone number for NovaPay', 'novapay-gateway-plugin'),
        )
    );

    woocommerce_register_additional_checkout_field(
        array(
            'id' => 'novapay-gateway/phone-number',
            'label' => __('NovaPay payment phone number1', 'novapay-gateway-gateway-plugin'),
            'location' => 'order',
            'type' => 'text',
            'optionalLabel' => __('NovaPay payment phone number2', 'novapay-gateway-plugin'),
            'attributes' => array(
                'autocomplete' => 'tel',
                'pattern' => '[0-9]{10}',
                'title' => __('Please enter at least 10-digit phone number', 'novapay-gateway-gateway-plugin'),
                'placeholder' => '380661234567',
            ),
        )
    );
});
*/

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

    # Including Mono gateway blocks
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

// custom from shop
//add_action('init', 'register_paid_order_status');
//function register_paid_order_status()
//{
//    register_post_status('wc-paid', array(
//        'label' => 'Оплачене',
//        'public' => true,
//        'exclude_from_search' => false,
//        'show_in_admin_all_list' => true,
//        'show_in_admin_status_list' => true,
//        'label_count' => _n_noop('Оплачене <span class="count">(%s)</span>', 'Оплачені <span class="count">(%s)</span>'),
//    ));
//}
//
//add_filter('wc_order_statuses', 'add_paid_to_order_statuses');
//function add_paid_to_order_statuses($order_statuses)
//{
//    $new_statuses = array();
//
//    foreach ($order_statuses as $key => $status) {
//        $new_statuses[$key] = $status;
//
//        // вставляємо новий статус після "processing"
//        if ('wc-processing' === $key) {
//            $new_statuses['wc-paid'] = 'Оплачене';
//        }
//    }
//
//    return $new_statuses;
//}



