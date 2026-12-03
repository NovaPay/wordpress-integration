<?php

require_once NOVAPAYGATEWAY_DIR . '/includes/classes/Novapay/ApiClient.php';
require_once NOVAPAYGATEWAY_DIR . '/includes/classes/Novapay/Request/GetStatus.php';
require_once NOVAPAYGATEWAY_DIR . '/includes/classes/Novapay/Request/Session.php';
require_once NOVAPAYGATEWAY_DIR . '/includes/classes/Novapay/Request/Payment.php';
require_once NOVAPAYGATEWAY_DIR . '/includes/classes/Novapay/Request/CompleteHold.php';
require_once NOVAPAYGATEWAY_DIR . '/includes/classes/Novapay/Request/VoidSession.php';

use Novapay\Api\ApiClient;

class WC_Gateway_Novapay_Gateway extends WC_Payment_Gateway
{
    public $showMethodIcon;
    public $showMethodDescription;
    public $novapayApiClient;
    private const  NOVAPAY_GATEWAY_PAYMENT_TYPE_HOLD = 'HOLD';
    private $novapay_gateway_merchant_id;
    private $isHold;

    public function __construct()
    {
        # Get settings        
        $this->id = 'novapay-gateway';
        if ('yes' === get_option('novapay_gateway_method_show_icon')) {
            $this->icon = apply_filters('woocommerce_novapay_icon', NOVAPAYGATEWAY_PATH . 'assets/images/novapay-logo-menu.svg');
        }

        $this->method_title = 'Оплата через НоваПей';//__('Novapay Gateway', 'novapay-gateway-plugin');
        $this->method_description = __('Accept credit card payments on your website via Novapay gateway.', 'novapay-gateway-plugin');
        $this->supports = ['direct payment', 'hold', 'cancellation', 'refunds'];

        # Load the settings
        $this->init_form_fields();
        $this->init_settings();

        $this->showMethodIcon = true;
        if ($this->get_option('novapay_gateway_method_show_icon') !== 'yes') {
            $this->showMethodIcon = false;
        }

        $this->showMethodDescription = true;
        if ($this->get_option('novapay_gateway_method_show_description') !== 'yes') {
            $this->showMethodDescription = false;
        }

        # Get settings
        $this->title = $this->get_option('novapay_gateway_method_title');//__('NovaPay payment', 'novapay-gateway-plugin');
        $this->description = $this->get_option('novapay_gateway_method_description');//__('Accept credit card payments on your website via Novapay gateway.', 'novapay-gateway-plugin');


        $isLive = true;
        if ('yes' === $this->get_option('enabled_test_mode')) {
            $isLive = false;
        }

        $this->isHold = $this->get_option('novapay_gateway_payment_type') === self::NOVAPAY_GATEWAY_PAYMENT_TYPE_HOLD;

        $this->novapayApiClient = new Novapay\Api\ApiClient(
            $this->get_option('novapay_gateway_public_key'),
            $this->get_option('novapay_gateway_private_key'),
            $isLive
        );

        # Include functions
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('woocommerce_api_novapay-gateway', array($this, 'novapay_gateway_callback_success'));

        # Callback function
        add_action('woocommerce_thankyou_' . $this->id, array($this, 'return_handler'));

        # Add payment image
        add_filter('woocommerce_gateway_icon', array($this, 'novapay_gateway_gateway_icon'), 100, 2);
        add_filter('woocommerce_gateway_description', array($this, 'novapay_gateway_gateway_description'), 20, 2);

        # Check if payment settings
        if (isset($_GET['page']) && $_GET['page'] == 'wc-settings' && isset($_GET['section']) && $_GET['section'] == 'novapay-gateway') {
            # Include styles
            add_action('admin_head', array($this, 'novapay_gateway_style_settings'));
            # Include scripts
            //add_action('admin_enqueue_scripts', array($this, 'novapay_gateway_scripts_settings'));
        }

        // add_action('woocommerce_order_status_changed', array($this, 'novapay_gateway_finalize_hold'), 10, 4);

        add_action('wp_enqueue_scripts', array($this, 'novapay_gateway_scripts'));

        wp_enqueue_style( 'novapay-style', NOVAPAYGATEWAY_PATH . 'assets/css/novapay-style.css' );

        if (isset($_GET['novapay-payment']) && $_GET['novapay-payment'] === 'failed') {
            wc_clear_notices();
            if ( isset( $_GET['key'] ) && ! empty( $_GET['key'] ) ) {
                wc_add_notice('NovaPay: невдала оплата', 'error');
                $order_key = sanitize_text_field( wp_unslash( $_GET['key'] ) );
                $order_id = wc_get_order_id_by_order_key( $order_key );
                $order = new WC_Order($order_id);

                if ($order->get_payment_method() === 'novapay-gateway') {
                    $order->add_order_note('NovaPay: невдала оплата', false, false);
                    //$newOrderStatus = $this->get_option('novapay_order_status_Payment-Action-failed');
                    //$order->update_status($newOrderStatus);
                    $order->save();
                }
            }
        }
    }

    /**
     * Initialise Gateway Settings Form Fields
     *
     */
    public function init_form_fields()
    {
        $all_order_statuses = wc_get_order_statuses();
        $correct_order_statuses = array();

        foreach ($all_order_statuses as $k => $v) {
            $k = str_replace('wc-', '', $k);
            $correct_order_statuses[$k] = $v;
        }

        $success_url = $this->get_return_url();
        $fail_url = add_query_arg(['novapay-payment' => 'failed', 'orderId' => ''], wc_get_checkout_url());

        # Create fields gateway
        $this->form_fields = array(
            'enabled' => array(
                'title' => __('Enable/Disable', 'novapay-gateway-plugin'),
                'type' => 'checkbox',
                'label' => '<span>' . __('Enable Novapay Gateway', 'novapay-gateway-plugin') . '</span>',
                'default' => 'yes'
            ),
            'enabled_test_mode' => array(
                'title' => __('Test mode', 'novapay-gateway-plugin'),
                'type' => 'checkbox',
                'label' => '<span>' . __('Enable Test mode', 'novapay-gateway-plugin') . '</span>',
                'default' => 'yes'
            ),
            'enabled_logging' => array(
                'title' => __('Log request/response', 'novapay-gateway-plugin'),
                'type' => 'checkbox',
                'label' => '<span>' . __('Log request/response', 'novapay-gateway-plugin') . '</span>',
                'description' => '<a href="' . get_site_url() . '/wp-admin/admin.php?page=wc-settings&tab=checkout&section=novapay-gateway&action=novapay_log">log file link</a>',
                'default' => 'no'
            ),
            'novapay_gateway_merchant_id' => array(
                'title' => __('Merchant id', 'novapay-gateway-plugin'),
                'type' => 'text',
                'description' => __('Obtain merchant id after Novapay activation', 'novapay-gateway-plugin'),
                'default' => '',
            ),
            'novapay_gateway_recipient_identifier' => array(
                'title' => __('Ідентифікатор (ЄДРПОУ)', 'novapay-gateway-plugin'),
                'type' => 'text',
                'description' => __('Ідентифікатор (ЄДРПОУ) іншого отримувача', 'novapay-gateway-plugin'),
                'default' => '',
            ),
            'novapay_gateway_method_show_icon' => array(
                'title' => __('Show method icon', 'novapay-gateway-plugin'),
                'type' => 'checkbox',
                'description' => __('Show method icon ', 'novapay-gateway-plugin'),
                'default' => 'yes',
            ),
            'novapay_gateway_method_title' => array(
                'title' => __('Method title', 'novapay-gateway-plugin'),
                'type' => 'text',
                'description' => __('Method title ', 'novapay-gateway-plugin'),
                'default' => 'Оплата карткою, Apple Pay або Google Pay',
            ),
            'novapay_gateway_method_show_description' => array(
                'title' => __('Show method description', 'novapay-gateway-plugin'),
                'type' => 'checkbox',
                'description' => __('Show method description ', 'novapay-gateway-plugin'),
                'default' => 'yes',
            ),
            'novapay_gateway_method_description' => array(
                'title' => __('Method description', 'novapay-gateway-plugin'),
                'type' => 'text',
                'description' => __('Method description ', 'novapay-gateway-plugin'),
                'default' => 'Оплата карткою, Apple Pay або Google Pay через шлюз НоваПей',
            ),
            'novapay_gateway_public_key' => array(
                'title' => __('Public key', 'novapay-gateway-plugin'),
                'type' => 'textarea',
                'description' => __('Public key', 'novapay-gateway-plugin'),
                'default' => '',
                'desc_tip' => true,
            ),
            'novapay_gateway_private_key' => array(
                'title' => __('Private key', 'novapay-gateway-plugin'),
                'type' => 'textarea',
                'description' => __('Private key', 'novapay-gateway-plugin'),
                'default' => '',
                'desc_tip' => true,
            ),
            'novapay_gateway_payment_type' => array(
                'title' => __('Payment type', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => 'Спосіб зняття коштів',
                'options' => ['DIRECT' => 'прямий', 'HOLD' => 'утримання'],
                'default' => 'DIRECT',
            ),
            'novapay_gateway_success_url' => array(
                'title' => __('Success url', 'novapay-gateway-plugin'),
                'type' => 'text',
                'description' => 'Переадресація після успаішної оплати. За замовчюванням використовуватиметься: ' . $success_url,
            ),
            'novapay_gateway_fail_url' => array(
                'title' => __('Fail url', 'novapay-gateway-plugin'),
                'type' => 'text',
                'description' => 'Переадресація після не успаішної оплати. За замовчюванням використовуватиметься: ' . $fail_url,
            ),
            'success_redirect_timeout' => array(
                'title' => __('Success redirect timeout', 'novapay-gateway-plugin'),
                'type' => 'text',
                'description' => __('Success redirect timeout', 'novapay-gateway-plugin'),
            ),
            'novapay_order_status_Payment-Action-created' => array(
                'title' => __('Status when Payment Action Created', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action Created', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'processing',
            ),
            'novapay_order_status_Payment-Action-expired' => array(
                'title' => __('Status when Payment Action Expired', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action Expired', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'cancelled',
            ),
            'novapay_order_status_Payment-Action-processing' => array(
                'title' => __('Status when Payment Action Processing', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action Processing', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'pending',
            ),
            'novapay_order_status_Payment-Action-holded' => array(
                'title' => __('Status when Payment Action Holded', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action Holded', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'on-hold',
            ),
            'novapay_order_status_Payment-Action-hold_confirmed' => array(
                'title' => __('Status when Payment Action Hold Confirmed', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action Hold Confirmed', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'completed',
            ),
            'novapay_order_status_Payment-Action-processing_hold_completion' => array(
                'title' => __('Status when Payment Action Hold Completion', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action Hold Completion', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'processing',
            ),
            'novapay_order_status_Payment-Action-paid' => array(
                'title' => __('Status when Payment Action Paid', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action Paid', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'completed',
            ),
            'novapay_order_status_Payment-Action-failed' => array(
                'title' => __('Status when Payment Action failed', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action failed', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'failed',
            ),
            'novapay_order_status_Payment-Action-processing_void' => array(
                'title' => __('Status when Payment Action void', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action void', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'processing',
            ),
            'novapay_order_status_Payment-Action-voided' => array(
                'title' => __('Status when Payment Action voided', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action voided', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'refunded',
            ),
        );
    }

    /**
     * Automatically called by WooCommerce to validate the 'api_key' field
     */
    public function validate_novapay_gateway_success_url_field( $key, $value ) {
        $value = trim( $value );

        // Check if the field is empty or doesn't meet requirements
        if ( strlen( $value ) > 255 ) {
            // Add an admin error notice
            WC_Admin_Settings::add_error( __( 'The "Success Url" is invalid. Max length is 255 characters.', 'novapay_gateway' ) );
            
            // Return the old value from the database to discard the new invalid input
            return $this->get_option( $key );
        }

        // Return the sanitized value if valid
        return sanitize_text_field( $value );
    }

     /**
     * Automatically called by WooCommerce to validate the 'api_key' field
     */
    public function validate_novapay_gateway_fail_url_field( $key, $value ) {
        $value = trim( $value );

        // Check if the field is empty or doesn't meet requirements
        if ( strlen( $value ) > 255 ) {
            // Add an admin error notice
            WC_Admin_Settings::add_error( __( 'The "Fail Url" is invalid. Max length is 255 characters.', 'novapay_gateway' ) );
            
            // Return the old value from the database to discard the new invalid input
            return $this->get_option( $key );
        }

        // Return the sanitized value if valid
        return sanitize_text_field( $value );
    }

    public function process_payment($order_id)
    {
        global $woocommerce;

        if (empty($this->get_option('novapay_gateway_private_key')) || empty($this->get_option('novapay_gateway_public_key'))) {
            wc_add_notice(__('Please finish novapay payment module installation', 'novapay-gateway-plugin'), 'error');
            return [
                'result' => 'failure',
            ];
        }

        $order = new WC_Order($order_id);
        $order_key = $order->get_order_key();
        $web_url = get_site_url();
        if ($web_url) {
            $postback_url = $web_url . '/?wc-api=novapay-gateway';
            $success_url = $this->get_return_url($order);
            $fail_url = add_query_arg(['novapay-payment' => 'failed', 'key' => $order_key], wc_get_checkout_url());

            if (!empty($this->get_option('novapay_gateway_success_url'))) {
                $success_url = $this->get_option('novapay_gateway_success_url') . '?key=' . $order_key;
            }
            if (!empty($this->get_option('novapay_gateway_fail_url'))) {
                $fail_url = $this->get_option('novapay_gateway_fail_url') . '?key=' . $order_key;
            }
        }

        $wooVer = null;
        if (defined('WC_VERSION')) $wooVer = WC_VERSION;
        $version = explode('.', $wooVer);
        $version = $version[0] ?? 'undefined';

        try {
            $bodyParams = [
                'merchant_id' => $this->get_option('novapay_gateway_merchant_id'),
                'client_first_name' => $order->get_billing_first_name(),
                'client_last_name' => $order->get_billing_last_name(),
                'client_patronymic' => '',
                'client_phone' => $order->get_billing_phone(),
                'client_email' => $order->get_billing_email(),
                'metadata' => [
                    'order_id' => $order_id,
                    'source_name' => 'WooCommerce',
                    'version' => $version,
                    'build' => $wooVer
                ],
                'callback_url' => $postback_url,
                'success_url' => $success_url,
                'fail_url' => $fail_url,
                'success_redirect_timeout' => $this->get_option('success_redirect_timeout')
            ];

            $sessionResponse = $this->novapayApiClient->send('POST', '/session', $bodyParams);

            $sessionId = isset($sessionResponse['id']) ? $sessionResponse['id'] : null;
            if ('yes' == $this->get_option('enabled_logging')) {
                $this->custom_log2($this->novapayApiClient->getFormattedLogData());
            }
        } catch (\Exception $e) {
            $this->custom_log2($this->novapayApiClient->getFormattedLogData());

            $error = wc_add_notice(__($e->getMessage(), 'novapay-gateway-plugin'), 'error');

            $note = sprintf(
            /* translators: %s: text from NovaPay processed wit gettext or default text */
                __('NovaPay Error: "%s"', 'novapay-gateway-plugin'),
                $error
            );

            wc_add_notice($note, 'error');

            return [
                'result' => 'failure',
            ];
        }

        $order->update_meta_data('novapay_gateway_session_id', $sessionId);

        $products = [];

        foreach ($order->get_items() as $item_id => $item) {
            $products[] = [
                'description' => mb_substr(wp_strip_all_tags($item->get_name()), 0, 250),
                'count' => (int) $item->get_quantity(),
                'price' => round($item->get_subtotal() / $item->get_quantity(), 2),
            ];
        }

        $shipping_total = $order->get_shipping_total();
        if ($shipping_total > 0) {
            $products[] = [
                'description' => mb_substr(wp_strip_all_tags($order->get_shipping_method()), 0, 250) ?: 'Delivery',
                'count' => 1,
                'price' => round($shipping_total, 2)
            ];
        }

        foreach ($order->get_fees() as $fee) {
            if ($fee->get_total() == 0) continue;
            $products[] = [
                'description' => mb_substr(wp_strip_all_tags($fee->get_name()), 0, 250),
                'count' => 1,
                'price' => round($fee->get_total(), 2),
            ];
        }

        $total = $order->get_total();

        try {
            $bodyPArams = [
                    'merchant_id' => $this->get_option('novapay_gateway_merchant_id'),
                    'session_id' => $sessionId,
                    'amount' => $total,
                    'external_id' => $order_id,
                    'use_hold' => $this->isHold,
                    'products' => $products
            ];
            $paymentReposne = $this->novapayApiClient->send('POST', '/payment', $bodyPArams);
            if ('yes' == $this->get_option('enabled_logging')) {
                $this->custom_log2($this->novapayApiClient->getFormattedLogData());
            }
            $order->update_meta_data('novapay_gw_is_hold', $this->isHold ? 'yes' : 'no');
            $order->update_meta_data('novapay_gateway_payment_id', isset($paymentReposne['id']) ? $paymentReposne['id'] : null);
            $newOrderStatus = $this->get_option('novapay_order_status_Payment-Action-created');

            # Update status
            $order->update_status($newOrderStatus);
            $order->set_transaction_id(isset($paymentReposne['id']) ? $paymentReposne['id'] : null);
            $order->save();
            
            if (WC()->cart && ! WC()->cart->is_empty() ) {   
                WC()->cart->empty_cart( true );
                WC()->session->save_data();
            }

            return [
                'result' => 'success',
                'redirect' => $paymentReposne['url'],
            ];
        } catch (\Exception $e) {
            $this->custom_log2($this->novapayApiClient->getFormattedLogData());
            $res = $e->getMessage();
            wc_add_notice(__($res, 'novapay-gateway-plugin'), 'error');
            return [
                'result' => 'failure',
            ];
        }

        return [
            'result' => 'success',
            'redirect' => $success_url,
        ];
    }

    function novapay_gateway_gateway_icon($icon, $id)
    {
        if ($id === 'novapay-gateway' && !is_admin() && ('yes' === $this->get_option('novapay_gateway_method_show_icon'))) {
            return '<img src="/wp-content/plugins/novapay-gateway-plugin/assets/images/novapay-logo.png" > ';
        }
    }

    function novapay_gateway_gateway_description($description, $payment_id) {
        if ($payment_id === 'novapay-gateway' && !is_admin()) {
            if ('yes' === $this->get_option('novapay_gateway_method_show_description')) {
                $description = $this->get_option('novapay_gateway_method_description');
            } else {
                $description = '';
            }
            }
        return $description;
    }

    /**
     * Get gateway icon url
     * */
    public function get_icon_url()
    {
        return '/wp-content/plugins/novapay-gateway-plugin/assets/images/novapay-logo.png';
    }

    /**
     * Add Callback function. Handle
     * */
    public function return_handler()
    {
        # Main callback
        $this->novapay_gateway_callback_success();
    }

    public function novapay_gateway_callback_success()
    {
        global $receivedItemHooks;

        if ('POST' === $_SERVER['REQUEST_METHOD']) {

            try {
                $postBack2 = $this->novapayApiClient->handlePostback();
            } catch (\Exception $e) {
                $this->custom_log2($this->novapayApiClient->getFormattedLogData());
                die();
            }

            $postbackStatus = $postBack2['status'];
            $postbackSessionId = $postBack2['id'];

            $orders = wc_get_orders( 
                array(
                    'limit'        => 1,
                    'return'       => 'ids', // Can be 'objects' or 'ids'
                    'meta_key'     => 'novapay_gateway_session_id',
                    'meta_value'   => $postbackSessionId,
                    'meta_compare' => '=',
                ) 
            );

            if ( ! empty( $orders ) ) {
                $orderId = reset( $orders );
            } else {
                $this->custom_log2('Order not found');
                die();
            }

            try {
                $order = new WC_Order($orderId);
            } catch (Exception $exception) {
                $this->custom_log2('Can not load order');
                die();
            }

            if ($order->get_meta('novapay_gateway_session_id') !== $postbackSessionId) {
                $this->custom_log2('seassion id of loaded order not equiel of postback session id');
                die();
            }

            if (isset($receivedItemHooks)
                && $receivedItemHooks) {
                return;
            }
            $this->custom_log2($this->novapayApiClient->getFormattedLogData());

            $receivedItemHooks = true;

            $paidStstua = $this->get_option('novapay_order_status_Payment-Action-paid');
            if ($order->has_status( $paidStstua ) && $postbackStatus === 'failed') {
                $this->custom_log2('status already paid');
                die();
            }

            $newOrderStatus = $this->get_option('novapay_order_status_Payment-Action-' . $postbackStatus);

            $old_order_status = $order->get_status();

            $note = sprintf(
            /* translators: %s: postback status */
                __('NovaPay Postback: "%s"', 'novapay-gateway-plugin'),
                __($postbackStatus, 'novapay-gateway-plugin')
            );
            $order->add_order_note($note, false, false);
            $order->update_meta_data( 'novapay_gateway_postback_status_recieved', $postbackStatus);

            if ($newOrderStatus !== $old_order_status) {
                $order->update_status($newOrderStatus);
                $order->save();
            } else {
                $note = sprintf(
                /* translators: %s: status */
                    __('NovaPay Postback: order already in "%s" status', 'novapay-gateway-plugin'),
                    $newOrderStatus
                );
                $order->add_order_note($note, false, false);
            }
        }
    }

    public function novapay_gateway_get_order_status_success()
    {
        # Get status
        $new_order_status = ($this->get_option('novapay_order_status_success')
            && $this->get_option('novapay_order_status_success') != '')
            ? $this->get_option('novapay_order_status_success') : 'processing';
        # Return data
        return $new_order_status;

    }

    public function novapay_gateway_can_refund_order($order)
    {
        $merchant_id = $this->novapay_gateway_getMerchantId();
        # Return data
        return $order && $order->get_transaction_id() && $merchant_id;

    }

    public function process_refund($order_id, $amount = null, $reason = '')
    {
        global $receivedItemHooks;

        $order = new WC_Order($order_id);
        $hold_confirmed_sum = (float) $order->get_meta('novapay_gateway_hold_confirmed_sum');

        $sessionId = $order->get_meta('novapay_gateway_session_id');

        $postbackKey = 'novapay_order_status_Payment-Action-' . 'voided' . '_' . $order_id;
        if (isset($receivedItemHooks[$postbackKey])) {
            if ($receivedItemHooks[$postbackKey] === $sessionId) {
                return true;
            }
        }

        if ( $hold_confirmed_sum > 0 ) {
            if ( $amount > $hold_confirmed_sum + 0.000001 ) {
                return new WP_Error(
                    'novapay_refund_limit_exceeded',
                    __( 'Сума повернення має бути менша чи дорівнювати сумі утримання', 'novapay-gateway-plugin' )
                );
            }
        }

        $bodyParams = [
               'merchant_id' => $this->get_option('novapay_gateway_merchant_id'),
               'session_id' => $order->get_meta('novapay_gateway_session_id'),
        ];

        if ( $amount != (float) $order->get_total() && $amount != $hold_confirmed_sum ) {

            try {
                $result = $this->novapayApiClient->send('POST', '/get-status', $bodyParams);
                $payment_system_public_id = isset($result['operations'][0]['transaction_id']) 
                    ? $result['operations'][0]['transaction_id'] : null;

                if (!empty($payment_system_public_id)) {
                    if ($payment_system_public_id != $order->get_meta('novapay_gateway_payment_id')) {
                        $order->update_meta_data('novapay_gateway_payment_id', $payment_system_public_id);
                    }
                }   
                
                if ('yes' == $this->get_option('enabled_logging')) {
                    $this->custom_log2($this->novapayApiClient->getFormattedLogData());
                }

            } catch (\Exception $e) {
                $this->custom_log2($this->novapayApiClient->getFormattedLogData());

                $note = sprintf(
                    /* translators: %s: text of error */
                    __('NovaPay: помилка при поверненні - %s', 'novapay-gateway-plugin'),
                    __($e->getMessage(), 'novapay-gateway-plugin')
                );

                WC_Admin_Meta_Boxes::add_error( $note);
                
                $order->add_order_note($note, false, false);

                return false;
            }

            if (empty($payment_system_public_id)) {
                $note = sprintf(
                    /* translators: %s: text of error */
                    __('NovaPay: помилка при поверненні - не знайдено ід операціїї для повернення', 'novapay-gateway-plugin'),
                    __($e->getMessage(), 'novapay-gateway-plugin')
                );

                WC_Admin_Meta_Boxes::add_error( $note);
                
                $order->add_order_note($note, false, false);

                return false;
            }

            $bodyParams['operations'][] = [
                    'id' => $payment_system_public_id,
                    'refund_amount' => $amount   
            ];
        }

        try {
            $this->novapayApiClient->send('POST', '/void', $bodyParams);
            if ('yes' == $this->get_option('enabled_logging')) {
                $this->custom_log2($this->novapayApiClient->getFormattedLogData());
            }
        } catch (Exception $e) {
            $this->custom_log2($this->novapayApiClient->getFormattedLogData());
            $note = sprintf(
            /* translators: %s: text of error */
                __('NovaPay: помилка при поверненні - %s', 'novapay-gateway-plugin'),
                __($e->getMessage(), 'novapay-gateway-plugin')
            );

            WC_Admin_Meta_Boxes::add_error( $note);
            
            $order->add_order_note($note, false, false);

            return false;
        }

        $order->update_meta_data('novapay_gateway_refund_amount_send', $amount);
        $order->save();
        $order->add_order_note(__('NovaPay: запит на повернення направлено', 'novapay-gateway-plugin'), false, false);

        return true;
    }

    protected function novapay_gateway_getMerchantId()
    {
        return $this->novapay_gateway_merchant_id;
    }

    public function novapay_gateway_style_settings()
    {
        //wp_enqueue_style('novapay-setting-style', NOVAPAYGATEWAY_PATH . 'assets/css/novapay-setting-style.css');
    }

    public function novapay_gateway_scripts()
    {
        wp_enqueue_script('novapay-gateway-setting-script', NOVAPAYGATEWAY_PATH . 'assets/js/novapay-gateway-setting-script.js');
        // wp_enqueue_script('novapay-gateway-script', NOVAPAYGATEWAY_PATH . 'assets/js/novapay-gateway-script.js');
    }

    public function get_novapay_gateway_hold_status_final()
    {
        if ($this->get_option('novapay_order_status_Payment-Action-processing_hold_completion')) {
            return $this->get_option('novapay_order_status_Payment-Action-processing_hold_completion');
        } else {
            return false;
        }
    }

    public function get_novapay_gateway_hold_enabled()
    {
        if ($this->get_option('use_holds') && $this->get_option('use_holds') == 'yes') {
            return true;
        } else {
            return false;
        }
    }

    public  function custom_log2($logLine)
    {
        $uploads = wp_upload_dir(null, false);
        $log_dir = $uploads['basedir'] . '/novapay-gateway-plugin';

        if (!is_dir($log_dir)) {
            if (!mkdir($log_dir, 0755, true) && !is_dir($log_dir)) {
                throw new \RuntimeException(sprintf('Directory "%s" was not created', $log_dir));
            }
        }

        if (!file_exists($uploads['basedir'] . '/novapay-gateway-plugin/.htaccess')) {
            $htaccess_content = <<<'TXT'
<Files "*.log">
    Order deny,allow
    Deny from all
</Files>
TXT;
            file_put_contents($uploads['basedir'] . '/novapay-gateway-plugin/.htaccess', $htaccess_content);
        }


        $log_file = $log_dir . '/novapay-gatgeway-log.log';
        $timestamp = date('Y-m-d H:i:s');

        $log_message = "[{$timestamp}] {$logLine}\n\n";
        file_put_contents($log_file, $log_message, FILE_APPEND);
        return;
    }
}
