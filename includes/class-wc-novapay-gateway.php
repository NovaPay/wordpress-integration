<?php

use Novapay\Payment\SDK\Model\Model;
use Novapay\Payment\SDK\Model\Payment;
use Novapay\Payment\SDK\Model\Postback;
use Novapay\Payment\SDK\Model\Session;
use Novapay\Payment\SDK\Schema\Callback;
use Novapay\Payment\SDK\Schema\Client;
use Novapay\Payment\SDK\Schema\Metadata;
use Novapay\Payment\SDK\Schema\Product;

class WC_Gateway_Novapay_Gateway extends WC_Payment_Gateway
{
    private const  NOVAPAY_GATEWAY_PAYMENT_TYPE_HOLD = 'HOLD';
    private $novapay_gateway_merchant_id;
    private $isHold;
    public $showMethodIcon;
    public $showMethodDescription;

    public function __construct()
    {
        novapay_gateway_loadNovapayLibrary();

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

        Model::setPrivateKey($this->get_option('novapay_gateway_private_key'));
        Model::setPublicKey($this->get_option('novapay_gateway_public_key'));
        Model::setMerchantId($this->get_option('novapay_gateway_merchant_id'));

        Model::enableLiveMode();
        if ('yes' === $this->get_option('enabled_test_mode')) {
            Model::disableLiveMode();
            Model::enableTracing();
        }

        if ('yes' === $this->get_option('enabled_logging')) {
            Model::enableTracing();
        }

        $this->isHold = $this->get_option('novapay_gateway_payment_type') === self::NOVAPAY_GATEWAY_PAYMENT_TYPE_HOLD;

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

        add_action('woocommerce_order_status_changed', array($this, 'novapay_gateway_finalize_hold'), 10, 4);

        add_action('wp_enqueue_scripts', array($this, 'novapay_gateway_scripts'));

        wp_enqueue_style( 'novapay-style', NOVAPAYGATEWAY_PATH . 'assets/css/novapay-style.css' );
//???
        if (isset($_GET['novapay-payment']) && $_GET['novapay-payment'] === 'failed') {
            wc_clear_notices();
            wc_add_notice('NovaPay: payment failed', 'error');

            if (isset($_GET['orderId'])) {
                $order = new WC_Order($_GET['orderId']);
                $order->add_order_note('NovaPay: payment failed', false, false);
                $newOrderStatus = $this->get_option('novapay_order_status_Payment-Action-failed');
                $order->update_status($newOrderStatus);
                $order->save();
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
        $fail_url = add_query_arg(['novapay-payment' => 'failed'/*, 'orderId' => ''*/], wc_get_checkout_url());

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
                'default' => 'Оплата через НоваПей',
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
                'default' => 'Приймайте платежі кредитною карткою на своєму веб-сайті через шлюз НоваПей',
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
                'default' => 'failed',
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
                'default' => 'pending',
            ),
            'novapay_order_status_Payment-Action-hold_confirmed' => array(
                'title' => __('Status when Payment Action Hold Confirmed', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action Hold Confirmed', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'pending',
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
                'default' => 'processing',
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
                'default' => 'failed',
            ),
            'novapay_order_status_Payment-Action-voided' => array(
                'title' => __('Status when Payment Action voided', 'novapay-gateway-plugin'),
                'type' => 'select',
                'description' => __('Select the status to which the order status will change after Payment Action voided', 'novapay-gateway-plugin'),
                'label' => __('Courier', 'novapay-gateway-plugin'),
                'options' => $correct_order_statuses,
                'default' => 'failed',
            ),
        );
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

        $ukrNumberStr = preg_replace('/[^0-9]/', '', $order->get_billing_phone());

        $validPhoneNumber = false;
        if (strpos($ukrNumberStr, '380') !== 0 && strlen($ukrNumberStr) === 9) {
            $validPhoneNumber = true;
            $ukrNumberStr = "380" . $ukrNumberStr;
        }
        if (!$validPhoneNumber && strpos($ukrNumberStr, '38') !== 0 && strlen($ukrNumberStr) === 10) {
            $validPhoneNumber = true;
            $ukrNumberStr = "38" . $ukrNumberStr;
        }
        if (!$validPhoneNumber && strpos($ukrNumberStr, '3') !== 0 && strlen($ukrNumberStr) === 11) {
            $validPhoneNumber = true;
            $ukrNumberStr = "3" . $ukrNumberStr;
        }
        if(!$validPhoneNumber && strlen($ukrNumberStr) === 12 && strpos($ukrNumberStr, '380') == 0) {
            $validPhoneNumber = true;
        }

        if(!$validPhoneNumber) {
            wc_add_notice('NovaPay: not valid phone number. Phone number format is 380 (xx) xxx xxxx', 'error');
            return [
                'result' => 'failure',
            ];
        }

        $ukrNumberStr = "+" . $ukrNumberStr;

        $session = new Session();

        $callback = new Callback();
        $web_url = get_site_url();
        if ($web_url) {
            $postback_url = $web_url . '/?wc-api=novapay-gateway';
            $success_url = $this->get_return_url($order);
            $fail_url = add_query_arg(['novapay-payment' => 'failed', 'orderId' => $order_id], wc_get_checkout_url());

            if (!empty($this->get_option('novapay_gateway_success_url'))) {
                $success_url = $this->get_option('novapay_gateway_success_url') . '?orderId=' . $order_id;
            }
            if (!empty($this->get_option('novapay_gateway_fail_url'))) {
                $fail_url = $this->get_option('novapay_gateway_fail_url') . '?orderId=' . $order_id;
            }

            $callback = new Callback(
                $postback_url,
                $success_url,
                $fail_url
            );
        }

        $wooVer = null;
        if (defined('WC_VERSION')) $wooVer = WC_VERSION;
        $version = explode('.', $wooVer);
        $version = $version[0] ?? 'undefined';

        $ok = $session->create(
            Model::getMerchantId(),
            new Client(
                $order->get_billing_first_name(),
                $order->get_billing_last_name(),
                '', //patronymic
                $ukrNumberStr,
                $order->get_billing_email()
            ),
            new Metadata([
                'order_id' => $order_id,
                'source_name' => 'WooCommerce',
                'version' => $version,
                'build' => $wooVer
            ]),
            $callback,
            $this->get_option('success_redirect_timeout')
        );

        $this->custom_log($session);

        if (!$ok) {
            $res = $session->getResponse();

            $error = $res instanceof Novapay\Payment\SDK\Schema\Response\Error\Error
                ? wc_add_notice(__($res->getMessage(), 'novapay-gateway-plugin'), 'error')
                : wc_add_notice(__('Cannot create payment session.', 'novapay-gateway-plugin'), 'error');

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

        $order->update_meta_data('novapay_gateway_session_id', $session->id);

        $products = [];
        $cart_info = $woocommerce->cart->get_cart();

        foreach ($cart_info as $_product) {
            $product_name = wp_strip_all_tags($_product['data']->get_name());
            $product_name = str_replace(['"', '“', '”', '„', '‟', '«', '»', "'", '‘', '’', '‚', '`', '´'], '', $product_name);
            $quantity = (int)$_product['quantity'];
            $price = round($_product['line_total'], 2) / $quantity;
            $products[] = new Product($product_name, $price, $quantity);
        }

        $total = $order->get_total();

        $payment = new Payment();

        $ok = $payment->create(Model::getMerchantId(), $session->id, $products, $total, $this->isHold, $order_id, null);
        $this->custom_log($payment);

        if ($ok) {
            $order->update_meta_data('novapay_gw_is_hold', $this->isHold ? 'yes' : 'no');
            $newOrderStatus = $this->get_option('novapay_order_status_Payment-Action-created');
            if ($this->isHold) {
                $newOrderStatus = $this->get_option('novapay_order_status_Payment-Action-holded');
            }

            # Update status
            $order->update_status($newOrderStatus);

            $order->save();

            return [
                'result' => 'success',
                'redirect' => $payment->url,
            ];
        } else {
            $res = $payment->getResponse()->message ?? 'Cannot create payment';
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

        //трансактіон записати ід трансакціїї чи щось таке

        if ('POST' === $_SERVER['REQUEST_METHOD']) {
            $postback = new Postback(
                file_get_contents('php://input'),
                apache_request_headers(),
                $_SERVER['REQUEST_METHOD'] ?? 'GET',
                $_SERVER['REDIRECT_STATUS'] ?? 200,
                $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1'
            );

            $orderId = $postback->getSession()->metadata->order_id;

            try {
                $order = new WC_Order($orderId);
            } catch (Exception $exception) {
                die();
            }

            if (isset($receivedItemHooks)
                && $receivedItemHooks) {
                return;
            }
            $receivedItemHooks = true;

            $this->custom_log($postback);

            if (!$postback->verify(OPENSSL_ALGO_SHA1)) {
                $order->add_order_note(__('Invalid postback verification', 'novapay-gateway-plugin'), false, false);
                $this->custom_log('Invalid postback verification');
                return;
            }

            $newOrderStatus = $this->get_option('novapay_order_status_Payment-Action-' . $postback->getSession()->status);

            $old_order_status = $order->get_status();

            $note = sprintf(
            /* translators: %s: postback status */
                __('NovaPay Postback: "%s"', 'novapay-gateway-plugin'),
                __($postback->getSession()->status, 'novapay-gateway-plugin')
            );
            $order->add_order_note($note, false, false);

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

        $sessionId = $order->get_meta('novapay_gateway_session_id');

        $postbackKey = 'novapay_order_status_Payment-Action-' . 'voided' . '_' . $order_id;
        if (isset($receivedItemHooks[$postbackKey])) {
            if ($receivedItemHooks[$postbackKey] === $sessionId) {
                return true;
            }
        }

        $payment = new Payment();
        $payment->cancel(Model::getMerchantId(), $sessionId);
        $this->custom_log($payment);

        if (!empty($payment->getResponse()->error)) {
            $note = sprintf(
            /* translators: %s: text of error */
                __('NovaPay: Refund failed - %s', 'novapay-gateway-plugin'),
                __($payment->getResponse()->error, 'novapay-gateway-plugin')
            );

            $order->add_order_note($note, false, false);

            return false;
        } else {
            $order->add_order_note(__('NovaPay Refund completed', 'novapay-gateway-plugin'), false, false);
            return true;
        }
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
        wp_enqueue_script('novapay-gateway-script', NOVAPAYGATEWAY_PATH . 'assets/js/novapay-gateway-script.js');
    }

    public function novapay_gateway_finalize_hold($order_id, $old_status, $new_status, $order)
    {
        global $receivedItemHooks;

        if ($receivedItemHooks) {
            return;
        }

        # Get payment method
        $payment_method = $order->get_payment_method();

        # Check novapay-gateway method
        if ('novapay-gateway' == $payment_method) {
            if ($order->get_meta('novapay_gateway_refunded') !== 'yes') {
                if ('refunded' === $new_status || 'cancelled' === $new_status) {
                    $result = $this->process_refund($order_id);
                    if ($result !== true) {
                        $order->update_meta_data('novapay_gateway_refunded', 'no');
                        $order->save();
                        return new WP_Error('error', __('Nova pay: Refund failed.', 'novapay-gateway-plugin'));
                    }
                    $order->update_meta_data('novapay_gateway_refunded', 'yes');
                    $order->save();
                    return;
                }
            }

            $wc_gateways = WC()->payment_gateways();
            $payment_gateways = $wc_gateways->get_available_payment_gateways();
            /** @var WC_Gateway_Novapay_Gateway $novapay_gateway_payment_gateway */
            $novapay_gateway_payment_gateway = $payment_gateways['novapay-gateway'];

            /** Робити висновок про необхіднісь закінчювати холд по мітці в замовленні */
            $isOrderPaymentWithHoldStatus = $order->get_meta('novapay_gw_is_hold') === 'yes';

            if ($isOrderPaymentWithHoldStatus) {
                $status_hold = $novapay_gateway_payment_gateway->get_novapay_gateway_hold_status_final();
                $is_finalize_hold = false;
                if ($status_hold !== false) {
                    if ($new_status === $status_hold) {
                        $is_finalize_hold = true;
                    }
                } elseif ($new_status == 'completed') {
                    $is_finalize_hold = true;
                }

                if ($order->get_meta('novapay_gateway_hold-complete') === 'yes') {
                    $is_finalize_hold = false;
                }

                if ($is_finalize_hold) {
                    $payment = new Payment();
                    $sessionId = $order->get_meta('novapay_gateway_session_id');
                    $amount = $order->get_total();
                    $payment->complete(Model::getMerchantId(), $sessionId, $amount);

                    $this->custom_log($payment);

                    if (!empty($payment->getResponse()->error)) {
                        $res = $payment->getResponse()->message ?? __('Cannot complete hold', 'novapay-gateway-plugin');
                        $note = sprintf(
                        /* translators: %s: text of error */
                            __('NovaPay: Failed to finalize invoice "%s"', 'novapay-gateway-plugin'),
                            addslashes($res)
                        );
                        $order->add_order_note($note);
                        $order->update_status($old_status);
                        $order->update_meta_data('novapay_gateway_hold-complete', 'no');
                        $order->save();
                        return new WP_Error('error', $payment->getResponse()->error);
                    }
                    $order->update_meta_data('novapay_gateway_hold-complete', 'yes');
                    $order->update_status($new_status);
                    $order->add_order_note(__('NovaPay: Hold finalized', 'novapay-gateway-plugin'));
                    $order->payment_complete($payment->getResponse()->uuid ?? null);
                    $order->save();
                    return;
                }
            }
        }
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

    function custom_log($model)
    {
        if ('yes' !== $this->get_option('enabled_logging')) {
            return;
        }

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

        if (is_string($model)) {
            $log_message = "[{$timestamp}] {$model}\n\n";
            file_put_contents($log_file, $log_message, FILE_APPEND);
            return;
        }

         if (!($model instanceof Novapay\Payment\SDK\Model\Model)) {
            return;
         }

        $className = get_class($model);
        $message = json_encode($model::getLog());
        $log_message = "[{$timestamp}] {$className} : {$message}\n";
        file_put_contents($log_file, $log_message, FILE_APPEND);
        $message = json_encode($model->getRequest()->jsonSerialize());
        $log_message = "[{$timestamp}] {$className} request : {$message}\n";
        file_put_contents($log_file, $log_message, FILE_APPEND);
        $message = json_encode($model->getResponse()->jsonSerialize());
        $log_message = "[{$timestamp}] {$className} response : {$message}\n\n";
        file_put_contents($log_file, $log_message, FILE_APPEND);
    }
}
