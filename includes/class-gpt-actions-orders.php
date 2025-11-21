<?php
/**
 * Orders handler for GPT Actions API
 *
 * @package WooCommerce_GPT_Actions
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Orders API class
 */
class WC_GPT_Actions_Orders {

    /**
     * Create a new order
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function create_order($request) {
        $items = $request->get_param('items');
        $customer = $request->get_param('customer');
        $billing = $request->get_param('billing');
        $shipping = $request->get_param('shipping');
        $shipping_method = $request->get_param('shipping_method');
        $customer_note = $request->get_param('customer_note');

        // Validate items
        if (empty($items) || !is_array($items)) {
            return new WP_Error(
                'invalid_items',
                __('Order items are required.', 'wc-gpt-actions'),
                array('status' => 400)
            );
        }

        // Validate customer
        if (empty($customer['email']) || !is_email($customer['email'])) {
            return new WP_Error(
                'invalid_email',
                __('Valid customer email is required.', 'wc-gpt-actions'),
                array('status' => 400)
            );
        }

        try {
            // Create order
            $order = wc_create_order();

            // Add line items
            foreach ($items as $item) {
                $product_id = absint($item['product_id']);
                $quantity = absint($item['quantity']);
                $variation_id = isset($item['variation_id']) ? absint($item['variation_id']) : 0;

                $product = wc_get_product($variation_id ? $variation_id : $product_id);

                if (!$product) {
                    throw new Exception(
                        sprintf(__('Product ID %d not found.', 'wc-gpt-actions'), $product_id)
                    );
                }

                if (!$product->is_in_stock()) {
                    throw new Exception(
                        sprintf(__('Product "%s" is out of stock.', 'wc-gpt-actions'), $product->get_name())
                    );
                }

                $order->add_product($product, $quantity);
            }

            // Set customer data
            $order->set_billing_first_name(sanitize_text_field($customer['first_name']));
            $order->set_billing_last_name(sanitize_text_field($customer['last_name']));
            $order->set_billing_email(sanitize_email($customer['email']));
            $order->set_billing_phone(sanitize_text_field($customer['phone']));

            // Set billing address
            if (!empty($billing)) {
                $this->set_address($order, $billing, 'billing');
            }

            // Set shipping address (defaults to billing if not provided)
            if (!empty($shipping)) {
                $this->set_address($order, $shipping, 'shipping');
            } else {
                // Copy billing to shipping
                $order->set_shipping_first_name($order->get_billing_first_name());
                $order->set_shipping_last_name($order->get_billing_last_name());
                $order->set_shipping_address_1($order->get_billing_address_1());
                $order->set_shipping_address_2($order->get_billing_address_2());
                $order->set_shipping_city($order->get_billing_city());
                $order->set_shipping_state($order->get_billing_state());
                $order->set_shipping_postcode($order->get_billing_postcode());
                $order->set_shipping_country($order->get_billing_country());
            }

            // Add shipping method
            if (!empty($shipping_method)) {
                $this->add_shipping_to_order($order, $shipping_method);
            }

            // Set customer note
            if (!empty($customer_note)) {
                $order->set_customer_note(sanitize_textarea_field($customer_note));
            }

            // Calculate totals
            $order->calculate_totals();

            // Set order status to pending payment
            $order->set_status('pending');

            // Add order note about GPT creation
            $order->add_order_note(
                __('Order created via ChatGPT GPT Actions API.', 'wc-gpt-actions'),
                false,
                true
            );

            // Add meta for tracking
            $order->update_meta_data('_created_via', 'gpt-actions');
            $order->update_meta_data('_gpt_order', 'yes');

            // Save order
            $order->save();

            // Generate payment link
            $payment_url = $order->get_checkout_payment_url();

            // Log order creation
            $this->log_order_creation($order);

            return rest_ensure_response(array(
                'success' => true,
                'order_id' => $order->get_id(),
                'order_number' => $order->get_order_number(),
                'status' => $order->get_status(),
                'total' => $order->get_total(),
                'currency' => $order->get_currency(),
                'payment_url' => $payment_url,
                'message' => sprintf(
                    __('Order #%s created successfully. Please complete payment at: %s', 'wc-gpt-actions'),
                    $order->get_order_number(),
                    $payment_url
                ),
            ));

        } catch (Exception $e) {
            return new WP_Error(
                'order_creation_failed',
                $e->getMessage(),
                array('status' => 400)
            );
        }
    }

    /**
     * Get order details
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function get_order($request) {
        $order_id = $request->get_param('id');
        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_Error(
                'order_not_found',
                __('Order not found.', 'wc-gpt-actions'),
                array('status' => 404)
            );
        }

        return rest_ensure_response($this->format_order($order));
    }

    /**
     * Get order status
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function get_order_status($request) {
        $order_id = $request->get_param('id');
        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_Error(
                'order_not_found',
                __('Order not found.', 'wc-gpt-actions'),
                array('status' => 404)
            );
        }

        $status_label = wc_get_order_status_name($order->get_status());

        return rest_ensure_response(array(
            'order_id' => $order->get_id(),
            'order_number' => $order->get_order_number(),
            'status' => $order->get_status(),
            'status_label' => $status_label,
            'is_paid' => $order->is_paid(),
            'date_created' => $order->get_date_created() ? $order->get_date_created()->format('c') : null,
            'date_modified' => $order->get_date_modified() ? $order->get_date_modified()->format('c') : null,
            'date_paid' => $order->get_date_paid() ? $order->get_date_paid()->format('c') : null,
        ));
    }

    /**
     * Set address on order
     *
     * @param WC_Order $order Order object
     * @param array $address Address data
     * @param string $type Address type (billing/shipping)
     */
    private function set_address($order, $address, $type) {
        $setter_map = array(
            'first_name' => 'set_' . $type . '_first_name',
            'last_name' => 'set_' . $type . '_last_name',
            'company' => 'set_' . $type . '_company',
            'address_1' => 'set_' . $type . '_address_1',
            'address_2' => 'set_' . $type . '_address_2',
            'city' => 'set_' . $type . '_city',
            'state' => 'set_' . $type . '_state',
            'postcode' => 'set_' . $type . '_postcode',
            'country' => 'set_' . $type . '_country',
        );

        foreach ($setter_map as $key => $method) {
            if (isset($address[$key]) && method_exists($order, $method)) {
                $order->$method(sanitize_text_field($address[$key]));
            }
        }
    }

    /**
     * Add shipping to order
     *
     * @param WC_Order $order Order object
     * @param string $method_id Shipping method ID
     */
    private function add_shipping_to_order($order, $method_id) {
        // Get available shipping methods
        $shipping_zones = WC_Shipping_Zones::get_zones();

        foreach ($shipping_zones as $zone) {
            foreach ($zone['shipping_methods'] as $method) {
                if ($method->id === $method_id || $method->get_rate_id() === $method_id) {
                    $item = new WC_Order_Item_Shipping();
                    $item->set_method_title($method->get_title());
                    $item->set_method_id($method->id);

                    // Get shipping cost
                    if (method_exists($method, 'get_option')) {
                        $cost = $method->get_option('cost', 0);
                        $item->set_total($cost);
                    }

                    $order->add_item($item);
                    return;
                }
            }
        }

        // Also check default zone (rest of world)
        $default_zone = new WC_Shipping_Zone(0);
        foreach ($default_zone->get_shipping_methods() as $method) {
            if ($method->id === $method_id || $method->get_rate_id() === $method_id) {
                $item = new WC_Order_Item_Shipping();
                $item->set_method_title($method->get_title());
                $item->set_method_id($method->id);
                $order->add_item($item);
                return;
            }
        }
    }

    /**
     * Format order data for response
     *
     * @param WC_Order $order Order object
     * @return array
     */
    private function format_order($order) {
        // Get line items
        $line_items = array();
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            $line_items[] = array(
                'id' => $item->get_id(),
                'product_id' => $item->get_product_id(),
                'variation_id' => $item->get_variation_id(),
                'name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'subtotal' => $item->get_subtotal(),
                'total' => $item->get_total(),
                'sku' => $product ? $product->get_sku() : '',
            );
        }

        // Get shipping
        $shipping_items = array();
        foreach ($order->get_shipping_methods() as $shipping) {
            $shipping_items[] = array(
                'method_id' => $shipping->get_method_id(),
                'method_title' => $shipping->get_method_title(),
                'total' => $shipping->get_total(),
            );
        }

        return array(
            'id' => $order->get_id(),
            'order_number' => $order->get_order_number(),
            'status' => $order->get_status(),
            'status_label' => wc_get_order_status_name($order->get_status()),
            'currency' => $order->get_currency(),
            'subtotal' => $order->get_subtotal(),
            'shipping_total' => $order->get_shipping_total(),
            'discount_total' => $order->get_discount_total(),
            'total' => $order->get_total(),
            'is_paid' => $order->is_paid(),
            'payment_method' => $order->get_payment_method(),
            'payment_method_title' => $order->get_payment_method_title(),
            'payment_url' => $order->get_checkout_payment_url(),
            'date_created' => $order->get_date_created() ? $order->get_date_created()->format('c') : null,
            'date_paid' => $order->get_date_paid() ? $order->get_date_paid()->format('c') : null,
            'customer' => array(
                'first_name' => $order->get_billing_first_name(),
                'last_name' => $order->get_billing_last_name(),
                'email' => $order->get_billing_email(),
                'phone' => $order->get_billing_phone(),
            ),
            'billing' => array(
                'first_name' => $order->get_billing_first_name(),
                'last_name' => $order->get_billing_last_name(),
                'company' => $order->get_billing_company(),
                'address_1' => $order->get_billing_address_1(),
                'address_2' => $order->get_billing_address_2(),
                'city' => $order->get_billing_city(),
                'state' => $order->get_billing_state(),
                'postcode' => $order->get_billing_postcode(),
                'country' => $order->get_billing_country(),
            ),
            'shipping' => array(
                'first_name' => $order->get_shipping_first_name(),
                'last_name' => $order->get_shipping_last_name(),
                'company' => $order->get_shipping_company(),
                'address_1' => $order->get_shipping_address_1(),
                'address_2' => $order->get_shipping_address_2(),
                'city' => $order->get_shipping_city(),
                'state' => $order->get_shipping_state(),
                'postcode' => $order->get_shipping_postcode(),
                'country' => $order->get_shipping_country(),
            ),
            'line_items' => $line_items,
            'shipping_lines' => $shipping_items,
            'customer_note' => $order->get_customer_note(),
        );
    }

    /**
     * Log order creation
     *
     * @param WC_Order $order Order object
     */
    private function log_order_creation($order) {
        if (function_exists('wc_get_logger')) {
            $logger = wc_get_logger();
            $logger->info(
                sprintf(
                    'GPT Actions: Order #%s created for %s (%s)',
                    $order->get_order_number(),
                    $order->get_billing_email(),
                    $order->get_total() . ' ' . $order->get_currency()
                ),
                array('source' => 'wc-gpt-actions')
            );
        }
    }
}
