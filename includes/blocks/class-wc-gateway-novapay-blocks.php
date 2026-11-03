<?php
use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class WC_Gateway_Novapay_Gateway_Blocks extends AbstractPaymentMethodType
{
    /**
     * The gateway instance.
     *
     * @var novapay-gateway-plugin
     */
    private $gateway;

    /**
     * Payment method slug.
     *
     * @var string
     */
    protected $name = 'novapay-gateway';

    /**
     * Initializes payment method type.
     */
    public function initialize() 
    {
        # Get payment gateway settings
        $this->settings = get_option( "woocommerce_{$this->name}_settings", array() );

        # Initialize payment gateway
        $this->gateway = new WC_Gateway_Novapay_Gateway();
    }

    /**
     * Returns if this payment method active
     *
     * @return boolean
     */
    public function is_active() 
    {
        # Check if method enabled
        return $this->gateway->is_available();
    }

    /**
     * Returns an array of scripts registered
     *
     * @return array
     */
    public function get_payment_method_script_handles() 
    {
        # Register script
        wp_register_script(
            'novapay-gateway-blocks-integration',
            NOVAPAYGATEWAY_PATH . 'assets/js/frontend/novapay-gateway-blocks.js',
            array(
                'wc-blocks-registry',
                'wc-settings',
                'wp-element',
                'wp-html-entities',
            ),
            null,
            true
        );

        # Return data
        return array( 'novapay-gateway-blocks-integration' );
    }

    /**
     * Returns payment method data availible
     *
     * @return array
     */
    public function get_payment_method_data() 
    {
        $pData = [
            'title' => $this->gateway->title,
        ];

        if ($this->gateway->showMethodDescription) {
            $pData['description'] = $this->gateway->description;
        }

        if ($this->gateway->showMethodIcon) {
           $pData['icon'] = NOVAPAYGATEWAY_PATH . 'assets/images/novapay-logo-menu.svg';
        }

        // if ($this->gateway->supports) {
        //     $pData['supports'] = $this->gateway->supports;
        // }

        # Create payment data
        return $pData;
    }
}