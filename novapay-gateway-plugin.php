<?php
/**
 * Plugin Name: NovaPay payment Plugin
 * Author: Antin Aleksieiev
 * Description: NovaPay integration
 * Version: 1.4.4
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

add_action('init', 'novapay_gateway_force_phone_required_option');
function novapay_gateway_force_phone_required_option() {
    update_option('woocommerce_checkout_phone_field', 'required');
}


add_action('admin_init', 'novapay_gateway_stream_my_custom_file');
function novapay_gateway_stream_my_custom_file() {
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

/**
 * Add a custom block/row right after the Order Total row
 */
add_action( 'woocommerce_admin_order_totals_after_total', 'ts_add_block_after_order_total', 10, 1 );
function ts_add_block_after_order_total( $order_id ) {
    // Get the order object if you need to fetch specific details
    $options = get_option('woocommerce_novapay-gateway_settings');
    $publicKey = isset($options['novapay_gateway_public_key']) ? $options['novapay_gateway_public_key'] : null;
    $privateKey = isset($options['novapay_gateway_private_key']) ? $options['novapay_gateway_private_key'] : null;
    $merchantId = isset($options['novapay_gateway_merchant_id']) ? $options['novapay_gateway_merchant_id'] : null;
    $testMode = isset($options['enabled_test_mode']) ? $options['enabled_test_mode'] : 'yes';
    $isLive = true;
    if ('yes' === $testMode) {
        $isLive = false;
    }

    $novapayApiClient = new Novapay\Api\ApiClient($publicKey, $privateKey, $isLive);

    $order = wc_get_order( $order_id );

    try {
        $result = $novapayApiClient->send('POST', '/get-status', [
            'merchant_id' => $merchantId,
            'session_id' => $order->get_meta('novapay_gateway_session_id')
        ]);
        $status = isset($result['status']) ? $result['status'] : 'processing';

        if ('yes' === $testMode) {
                $uploads = wp_upload_dir(null, false);
                $log_dir = $uploads['basedir'] . '/novapay-gateway-plugin';
                $log_file = $log_dir . '/novapay-gatgeway-log.log';
                $timestamp = date('Y-m-d H:i:s');
                $log_message = "[{$timestamp}] {$novapayApiClient->getFormattedLogData()}\n\n";
                file_put_contents($log_file, $log_message, FILE_APPEND);
        }
    } catch (\Exception $e) {
                $uploads = wp_upload_dir(null, false);
                $log_dir = $uploads['basedir'] . '/novapay-gateway-plugin';
                $log_file = $log_dir . '/novapay-gatgeway-log.log';
                $timestamp = date('Y-m-d H:i:s');
                $log_message = "[{$timestamp}] {$novapayApiClient->getFormattedLogData()}\n\n";
                file_put_contents($log_file, $log_message, FILE_APPEND);
                $status = 'processing';
    }

    $valueToShow = $options['novapay_order_status_Payment-Action-' . $status] ?? null;
    $valueToShow =  $valueToShow ? wc_get_order_status_name($valueToShow) :  $valueToShow;
    
    // Define your custom label and value
    $label = __( 'Статус оплати в Novapay', 'woocommerce' );
    ?>
    <tr>
        <td colspan="3" style="display:none" id="novapay-return-alert"></td>
    </tr>
    <tr>
        <td class="label"><?php echo esc_html( $label ); ?>:</td>
        <td width="1%"></td>
        <td class="total">
            <?php echo esc_html( $valueToShow ); ?>
        </td>
    </tr>
    <?php
}

 
add_action( 'woocommerce_order_actions_end', 'novapay_add_custom_complete_order_button' );
 
function novapay_add_custom_complete_order_button( $order_id ) {
 
    $order = wc_get_order( $order_id );

    if ( ! $order || $order->has_status( 'completed' ) ) return;

    $payment_method = $order->get_payment_method();

    if ('novapay-gateway' !== $payment_method) return;

    $isOrderPaymentWithHoldStatus = $order->get_meta('novapay_gw_is_hold') === 'yes';

    if (!$isOrderPaymentWithHoldStatus) return;

    $options = get_option('woocommerce_novapay-gateway_settings');
    $holdStatus = $options['novapay_order_status_Payment-Action-holded'];

    if (!$order->has_status( $holdStatus )) return;

    $date_created_dt = $order->get_date_created(); // Get order date created WC_DateTime Object
    $timezone        = $date_created_dt->getTimezone(); // Get the timezone
    $date_created_ts = $date_created_dt->getTimestamp(); // Get the timestamp in seconds

    $now_dt = new WC_DateTime(); // Get current WC_DateTime object instance
    $now_dt->setTimezone( $timezone ); // Set the same time zone
    $now_ts = $now_dt->getTimestamp(); // Get the current timestamp in seconds

    $days29 = 29 * 24 * 60 * 60;
    $diff_in_seconds = $now_ts - $date_created_ts; // Get the difference (in seconds)

    if ( $diff_in_seconds > $days29 ) return;

    if (!$order->get_meta('novapay_gateway_session_id')) return;

    if ($order->get_meta('novapay_gateway_hold_confirmed_sum') > 0) return;

    $orderTotal = $order->get_total();

    $hold_confirmed_sum = $order->get_meta('novapay_gateway_hold_confirmed_sum');
    $is_button_active = true;
    if ($hold_confirmed_sum > 0) {
        $is_button_active = false;
    }

    $cheapest_price = 0;
    ?>
    <div class="custom-sidebar-action-form" style="padding: 12px 0 0 0; margin-top: 10px; border-top: 1px solid #ddd;">
        
        <?php wp_nonce_field( 'save_sidebar_action_field', 'sidebar_field_nonce' ); ?>

        <p style="margin: 0 0 8px 0;">
            <label for="hold_sum" style="display:block; font-weight:600; margin-bottom:4px;">
                <?php printf( __( 'Сума (від %s до %s):', 'woocommerce' ), wc_price($cheapest_price), wc_price($orderTotal) ); ?>
            </label>
            <!-- Додано type="number", min, max та step для валідації в браузері -->
            <input 
                type="number" 
                id="hold_sum" 
                name="hold_sum" 
                value="<?php echo esc_attr( $orderTotal ); ?>" 
                min="<?php echo esc_attr($cheapest_price ); ?>" 
                max="<?php echo esc_attr( $orderTotal ); ?>" 
                step="any"
                style="width:100%;" 
                placeholder="Введіть число..."
                required
            >
        </p>

        <button type="submit" name="execute_novapay_complete_hold_sidebar_action" class="button button-secondary" style="width: 100%; text-align: center; justify-content: center;" <?php if(!$is_button_active) { ?> disabled <?php } ?> >
            <?php _e( 'Підтвердити утримання', 'woocommerce' ); ?>
        </button>
    </div>
    <?php
}


add_action( 'woocommerce_process_shop_order_meta', 'save_and_process_sidebar_action_field', 20, 2 );
function save_and_process_sidebar_action_field( $order_id, $post ) {
    // 1. Перевіряємо, чи натиснута саме наша кнопка
    if ( ! isset( $_POST['execute_novapay_complete_hold_sidebar_action'] ) ) {
        return;
    }

    // 2. Перевірка безпеки (Nonce)
    if ( ! isset( $_POST['sidebar_field_nonce'] ) || ! wp_verify_nonce( $_POST['sidebar_field_nonce'], 'save_sidebar_action_field' ) ) {
        return;
    }

    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        return;
    }

    // 3. Перевірка та валідація значення
    if ( isset( $_POST['hold_sum'] ) ) {
        $raw_value = trim( (string) wp_unslash( $_POST['hold_sum'] ) );

        // Перетворюємо кому на крапку перед числовими обчисленнями та запитом до NovaPay.
        $field_value = (float) str_replace( ',', '.', $raw_value );
        $max_allowed_value = floatval( $order->get_total() ); // Наша верхня межа

        // Умова валідації: число має бути строго більше 0 ТА менше або дорівнювати максу
        if ( $field_value <= 0 || $field_value > $max_allowed_value ) {
            
            // Якщо валідація не пройдена — створюємо глобальну помилку в адмінці WooCommerce
            WC_Admin_Meta_Boxes::add_error( 
                sprintf( 
                    __( 'Помилка валідації! Значення повинно бути більше 0, але не перевищувати %s.', 'woocommerce' ), 
                    $max_allowed_value 
                ) 
            );
            return; // Перериваємо виконання логіки, дані не зберігаються
        }

        $orderTotal = $order->get_total();
        $hold_sum = floatval($field_value);

        // 4. Якщо валідація успішна — зберігаємо дані та виконуємо логіку

        $options = get_option('woocommerce_novapay-gateway_settings');

        $publicKey = isset($options['novapay_gateway_public_key']) ? $options['novapay_gateway_public_key'] : null;
        $privateKey = isset($options['novapay_gateway_private_key']) ? $options['novapay_gateway_private_key'] : null;
        $merchantId = isset($options['novapay_gateway_merchant_id']) ? $options['novapay_gateway_merchant_id'] : null;
        $testMode = isset($options['enabled_test_mode']) ? $options['enabled_test_mode'] : 'yes';
        $isLive = true;
        if ('yes' === $testMode) {
            $isLive = false;
        }

        $novapayApiClient = new Novapay\Api\ApiClient($publicKey, $privateKey, $isLive);

        try {
            $params = [
               'merchant_id' => $merchantId,
               'session_id' => $order->get_meta('novapay_gateway_session_id'),
            ];

            if ($hold_sum < $orderTotal) {
               $params['operations'][] = [
                    'id' => $order->get_meta('novapay_gateway_payment_id'),
                    'amount' => $hold_sum,
                    'recipient_identifier' => $options['novapay_gateway_recipient_identifier'] 
                        ? $options['novapay_gateway_recipient_identifier'] 
                        : null
               ];
            }

            $result = $novapayApiClient->send('POST', '/complete-hold', $params);

            if ('yes' === $testMode) {
                $uploads = wp_upload_dir(null, false);
                $log_dir = $uploads['basedir'] . '/novapay-gateway-plugin';
                $log_file = $log_dir . '/novapay-gatgeway-log.log';
                $timestamp = date('Y-m-d H:i:s');
                $log_message = "[{$timestamp}] {$novapayApiClient->getFormattedLogData()}\n\n";
                file_put_contents($log_file, $log_message, FILE_APPEND);
            }

        } catch (\Exception $e) {
                $uploads = wp_upload_dir(null, false);
                $log_dir = $uploads['basedir'] . '/novapay-gateway-plugin';
                $log_file = $log_dir . '/novapay-gatgeway-log.log';
                $timestamp = date('Y-m-d H:i:s');
                $log_message = "[{$timestamp}] {$novapayApiClient->getFormattedLogData()}\n\n";
                file_put_contents($log_file, $log_message, FILE_APPEND);

                $order->add_order_note( sprintf( 
                    __( 'Помилка підтвердження утримання %s.', 'woocommerce' ), 
                    $e->getMessage() 
                )  );

            WC_Admin_Meta_Boxes::add_error( 
                sprintf( 
                    __( 'Помилка підтвердження утримання %s.', 'woocommerce' ), 
                    $e->getMessage() 
                ) 
            );
            return;
        }

        $order->update_meta_data( 'novapay_gateway_hold_confirmed_sum', $hold_sum );
        $order->add_order_note( sprintf( __( 'Novapay: запит на підтвердженя утримання: %s', 'woocommerce' ), $hold_sum ) );
        $order->save();
    }
}

add_action( 'admin_head', 'restrict_admin_refund_button' );
function restrict_admin_refund_button() {
    global $pagenow;

    // 1. Перевіряємо, чи ми знаходимося на сторінці редагування замовлення в адмінці
    $is_order_page = ( $pagenow === 'post.php' && isset( $_GET['post'] ) && get_post_type( $_GET['post'] ) === 'shop_order' ) ||
                     ( $pagenow === 'admin.php' && isset( $_GET['page'] ) && $_GET['page'] === 'wc-orders' && isset( $_GET['id'] ) );

    if ( ! $is_order_page ) {
        return;
    }

    // Отримуємо ID замовлення залежно від типу інтерфейсу (класичний чи HPOS)
    $order_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : ( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
    $order    = wc_get_order( $order_id );

    if ( ! $order ) {
        return;
    }

    // --- НАЛАШТУВАННЯ ПРАВИЛ ---
    // Вкажіть статуси, при яких повернення ДОЗВОЛЕНО (без префіксу wc-)
    $options = get_option('woocommerce_novapay-gateway_settings');
    $allowed_statuses = array( $options['novapay_order_status_Payment-Action-holded'] ?? null, $options['novapay_order_status_Payment-Action-paid'] ?? null); 
    
    $allowed_payment_method = 'novapay-gateway'; 
    // ----------------------------

    $current_status = $order->get_status();
    $current_payment = $order->get_payment_method();
    $refund_amount_send = (float) $order->get_meta( 'novapay_gateway_refund_amount_send' );
    $hold_confirmed_sum = (float) $order->get_meta( 'novapay_gateway_hold_confirmed_sum' );
    $refund_limit = $hold_confirmed_sum > 0
        ? $hold_confirmed_sum
        : 0;

    if ( $current_payment === $allowed_payment_method && $current_status === $options['novapay_order_status_Payment-Action-voided'] && $refund_amount_send > 0 ) {
        ?>
        <script type="text/javascript">
            jQuery(document).ready(function($) {
                var refundAmountHtml = <?php echo wp_json_encode( wc_price( $refund_amount_send ) ); ?>;

                function updateDisplayedRefundAmount() {
                    var $orderTotal = $('td.refunded-total .woocommerce-Price-amount.amount').last();
                    var $refundAmount = $(refundAmountHtml).first();

                    if ($orderTotal.length && $refundAmount.length) {
                        $orderTotal.replaceWith($refundAmount);
                    }
                }

                $('#order_refunds').hide();

                updateDisplayedRefundAmount();
            });
        </script>
        <?php
    }

    // Якщо статус АБО метод оплати НЕ збігаються з дозволеними — ховаємо кнопку
    if ($current_payment == $allowed_payment_method && !in_array( $current_status, $allowed_statuses ) ) {
        ?>
        <script type="text/javascript">
            jQuery(document).ready(function($) {
                // Додатково видаляємо кнопку через JS про всяк випадок
                $('#woocommerce-order-items button.refund-items').remove();
            });
        </script>
        <?php
    } 

    if ($current_payment == $allowed_payment_method && in_array( $current_status, $allowed_statuses ) ) {

        ?>
         <script type="text/javascript">
            jQuery(document).ready(function($) {
                $('.refund-actions').before('<div class="my-custom-refund-div" style="padding: 10px; margin-bottom: 10px; background: #fff3cd; color: #856404; border: 1px solid #ffeeba; border-radius: 4px;">Часткове повернення можливе якщо Оплата замовлення була на рахунок в NovaPay</div>');
            });
        </script>
        <?php
    }

    if ( $current_payment === $allowed_payment_method && $refund_amount_send > 0 ) {
        ?>
        <script type="text/javascript">
            jQuery(document).ready(function($) {
                $('#woocommerce-order-items button.refund-items, .refund-actions .do-api-refund, .refund-actions .do-manual-refund').remove();
                $('.refunded').hide();
            });
        </script>
        <?php
    }
    
    if($current_payment == $allowed_payment_method) {
            $refunded_quantities = array();
            foreach ( $order->get_items() as $item ) {
                $refunded_quantities[ $item->get_id() ] = abs( (float) $order->get_qty_refunded_for_item( $item->get_id() ) );
            }
            ?>
                <script type="text/javascript">
                    jQuery(document).ready(function($) {
                    var refundedQuantities = <?php echo wp_json_encode( $refunded_quantities ); ?>;
                    var refundLimit = <?php echo wp_json_encode( $refund_limit ); ?>;
                    var holdConfirmedSum = <?php echo wp_json_encode( $hold_confirmed_sum ); ?>;
                    var orderTotal = <?php echo wp_json_encode( (float) $order->get_total() ); ?>;
                    var isHoldedStatus = <?php echo wp_json_encode( $current_status === ( $options['novapay_order_status_Payment-Action-holded'] ?? null ) ); ?>;
                    if (holdConfirmedSum > 0 && isHoldedStatus) {
                        $('#refund_amount').attr('max', refundLimit);
                        $('table.woocommerce_order_items input.refund_line_total, table.woocommerce_order_items input.refund_order_item_total, table.woocommerce_order_items input.refund_order_item_tax')
                            .prop('readonly', true)
                            .hide();
                    }
                    document.addEventListener('submit', function(event) {
                        var $currentRefundAmount = $('#refund_amount');
                        if ($currentRefundAmount.length && event.target instanceof HTMLFormElement && event.target.contains($currentRefundAmount[0])) {
                            var submittedAmount = parseFloat(String($currentRefundAmount.val()).replace(',', '.')) || 0;
                            if (submittedAmount <= 0) {
                                $currentRefundAmount.val(orderTotal);
                            }
                        }
                    }, true);

                    document.addEventListener('click', function(event) {
                        if (event.target instanceof Element && event.target.closest('.refund-actions button.button.button-primary.do-api-refund')) {
                            var $currentRefundAmount = $('#refund_amount');
                            var currentRefundAmount = parseFloat(String($currentRefundAmount.val()).replace(',', '.')) || 0;

                            if (currentRefundAmount <= 0) {
                                currentRefundAmount = orderTotal;

                                if (holdConfirmedSum > 0) {
                                    currentRefundAmount = holdConfirmedSum;
                                }

                                $currentRefundAmount.val(currentRefundAmount);
                            }

                            if (holdConfirmedSum > 0 && isHoldedStatus && currentRefundAmount > refundLimit + 0.000001) {
                                event.preventDefault();
                                event.stopImmediatePropagation();
                                window.alert('<?php echo esc_js( __( 'Сума повернення має бути менша чи дорівнювати сумі утримання', 'novapay-gateway-plugin' ) ); ?>');
                            }
                        }
                    }, true);

                    $('table.woocommerce_order_items tr.item').each(function() {
                        var $row = $(this);
                        var $qtyInput = $row.find('input.refund_order_item_qty');
                        
                        if (isHoldedStatus && $qtyInput.length) {
                            if (holdConfirmedSum > 0 && holdConfirmedSum < orderTotal) {
                                $qtyInput.hide();
                            }

                            var maxQty = $qtyInput.attr('max') || $row.attr('data-qty');
                            maxQty = parseFloat(maxQty);
                            
                            if ( !isNaN(maxQty) && maxQty > 0 ) {
                                var refundedQty = parseFloat(refundedQuantities[$row.attr('data-order_item_id')]) || 0;
                                maxQty = Math.max(0, maxQty - refundedQty);
                                $qtyInput.attr('max', maxQty);
                                $qtyInput.val(maxQty).trigger('change');

                                <?php
                                if ($current_status === $options['novapay_order_status_Payment-Action-holded']) {
                                ?>    
                                // Приховуємо інпут кількості (користувач його більше не побачить)
                                $qtyInput.hide(); 
                                <?php if ( $hold_confirmed_sum <= 0 ) { ?>
                                // Додатково ховаємо інпути вартості для конкретного рядка товару, якщо вони з'явилися
                                $row.find('input.refund_order_item_total, input.refund_order_item_tax').hide();

                                // ХОВАЄМО ІНПУТИ СУМИ ДЛЯ КОЖНОГО РЯДКА (refund_line_total)
                                $row.find('input.refund_line_total, input.refund_order_item_tax').hide();
                                <?php } ?>
                                <?php 
                                }
                                ?>
                            }
                        }
                    });

                    <?php
                        if ($current_status === ( $options['novapay_order_status_Payment-Action-holded'] ?? null ) || $current_status === ( $options['novapay_order_status_Payment-Action-paid'] ?? null )) {
                    ?>
                    function applyRefundAmountReadonly() {
                        $('#refund_amount').prop('readonly', true).css({
                            'background-color': '#f0f0f1',
                            'color': '#646970',
                            'cursor': 'not-allowed'
                        });
                    }

                    $('table.woocommerce_order_items tr.shipping input.refund_line_total').hide();
                    applyRefundAmountReadonly();

                    var refundAmountObserver = new MutationObserver(function(mutations) {
                        var refundAmountNeedsReadonly = mutations.some(function(mutation) {
                            if (mutation.type === 'attributes') {
                                return mutation.target.id === 'refund_amount' && !mutation.target.readOnly;
                            }

                            return Array.prototype.some.call(mutation.addedNodes, function(node) {
                                return node.nodeType === Node.ELEMENT_NODE &&
                                    (node.id === 'refund_amount' || node.querySelector('#refund_amount'));
                            });
                        });

                        if (refundAmountNeedsReadonly) {
                            applyRefundAmountReadonly();
                        }
                    });
                    refundAmountObserver.observe(document.body, {
                        attributes: true,
                        attributeFilter: ['readonly'],
                        childList: true,
                        subtree: true
                    });
                    <?php 
                        }
                    ?>

                    // Автоматический перерасчет сумм через встроенный триггер WooCommerce
                    setTimeout(function() {
                        if (holdConfirmedSum > 0 && isHoldedStatus) {
                            var formattedHoldConfirmedSum = String(holdConfirmedSum);
                            if (formattedHoldConfirmedSum.indexOf('.') !== -1) {
                                formattedHoldConfirmedSum = formattedHoldConfirmedSum.replace('.', ',');
                            }
                            $('#refund_amount').val(formattedHoldConfirmedSum).trigger('change').prop('readonly', true).css({
                                'background-color': '#f0f0f1',
                                'color': '#646970',
                                'cursor': 'not-allowed'
                            });
                        } else if (isHoldedStatus) {
                            $('button.do-refund-amount').trigger('click');
                        }
                    }, 100);


                    });
                
                </script>
            <?php
        }
}


add_action( 'woocommerce_order_status_changed', 'restore_custom_gateway_status_after_refund', 10, 4 );

// Revert the status change if the order belongs to your custom gateway
function restore_custom_gateway_status_after_refund( $order_id, $old_status, $new_status, $order ) {
    if ( 'refunded' !== $new_status || ! ( $order instanceof WC_Order ) ) {
        return;
    }

    $voided = $order->get_meta('novapay_gateway_postback_status_recieved') === 'voided';

    if ($voided) {
        return;
    }

    if ( 'novapay-gateway' !== $order->get_payment_method() ) {
        return;
    }

    $order->update_status(
        $old_status,
        __( 'Зміну статусу заблоковано для повернення коштів. Очікується оновлення Новапей', 'novapay-gateway-plugin' )
    );
}

add_action( 'template_redirect', 'my_plugin_before_order_received_loads', 5 );

function my_plugin_before_order_received_loads() {
    // Run only on the order-received endpoint
    if ( ! is_wc_endpoint_url( 'order-received' ) || is_admin() ) {
        return;
    }

    global $wp;
    $order_key = sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) );
    $order_id = wc_get_order_id_by_order_key( $order_key );
    $order     = $order_id ? wc_get_order( $order_id ) : false;

    // Validate order and order key
    if ( ! $order || ! $order_key || ! hash_equals( $order->get_order_key(), $order_key ) ) {
        return;
    }

    if ( 'novapay-gateway' !== $order->get_payment_method() ) {
        return;
    }

    if (WC()->cart && ! WC()->cart->is_empty() ) {
        WC()->cart->empty_cart( true );
        WC()->session->save_data();
    }
}