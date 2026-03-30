<?php

/**
 * Class for add NovaPay to wordpress menu
 *
 */
class NovapayGatewayMenu
{
    /**
     * Slug for page in Woo Tab Sections
     *
     * */
    public $slug = 'admin.php?page=wc-settings&tab=checkout&section=novapay-gateway';

    public function __construct()
    {
        # Add menu
        add_action('admin_menu', array($this, 'novapay_gateway_register_admin_menu'));
    }

    /**
     * Register menu page
     *
     * */
    public function novapay_gateway_register_admin_menu()
    {
        add_menu_page(__('NovaPay payment', 'novapay-gateway-plugin'), __('NovaPay payment', 'novapay-gateway-plugin'), 'manage_options', $this->slug, false, NOVAPAYGATEWAY_PATH . 'assets/images/novapay-logo-menu.svg', 26);
    }
}