<?php
/**
 * Cart and shipping handler for GPT Actions API
 *
 * @package WooCommerce_GPT_Actions
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Cart and Shipping API class
 */
class WC_GPT_Actions_Cart {

    /**
     * Get available shipping methods
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_shipping_methods($request) {
        $methods = array();

        // Get all shipping zones
        $shipping_zones = WC_Shipping_Zones::get_zones();

        foreach ($shipping_zones as $zone_data) {
            $zone = new WC_Shipping_Zone($zone_data['id']);
            $zone_methods = array();

            foreach ($zone->get_shipping_methods(true) as $method) {
                $zone_methods[] = array(
                    'id' => $method->id,
                    'instance_id' => $method->get_instance_id(),
                    'rate_id' => $method->get_rate_id(),
                    'title' => $method->get_title(),
                    'method_title' => $method->get_method_title(),
                    'enabled' => $method->is_enabled(),
                    'cost' => $this->get_method_cost($method),
                );
            }

            $methods[] = array(
                'zone_id' => $zone->get_id(),
                'zone_name' => $zone->get_zone_name(),
                'zone_order' => $zone->get_zone_order(),
                'methods' => $zone_methods,
            );
        }

        // Add default zone (rest of world)
        $default_zone = new WC_Shipping_Zone(0);
        $default_methods = array();

        foreach ($default_zone->get_shipping_methods(true) as $method) {
            $default_methods[] = array(
                'id' => $method->id,
                'instance_id' => $method->get_instance_id(),
                'rate_id' => $method->get_rate_id(),
                'title' => $method->get_title(),
                'method_title' => $method->get_method_title(),
                'enabled' => $method->is_enabled(),
                'cost' => $this->get_method_cost($method),
            );
        }

        if (!empty($default_methods)) {
            $methods[] = array(
                'zone_id' => 0,
                'zone_name' => __('Rest of the World', 'wc-gpt-actions'),
                'zone_order' => 999,
                'methods' => $default_methods,
            );
        }

        return rest_ensure_response(array(
            'shipping_zones' => $methods,
        ));
    }

    /**
     * Calculate shipping for cart
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function calculate_shipping($request) {
        $items = $request->get_param('items');
        $destination = $request->get_param('destination');

        if (empty($items) || !is_array($items)) {
            return new WP_Error(
                'invalid_items',
                __('Cart items are required.', 'wc-gpt-actions'),
                array('status' => 400)
            );
        }

        if (empty($destination['country']) || empty($destination['postcode'])) {
            return new WP_Error(
                'invalid_destination',
                __('Destination country and postcode are required.', 'wc-gpt-actions'),
                array('status' => 400)
            );
        }

        // Initialize WooCommerce session and cart
        if (!WC()->session) {
            WC()->session = new WC_Session_Handler();
            WC()->session->init();
        }

        if (!WC()->cart) {
            WC()->cart = new WC_Cart();
        }

        // Clear cart
        WC()->cart->empty_cart();

        // Add items to cart
        $cart_total = 0;
        $cart_items = array();

        foreach ($items as $item) {
            $product_id = absint($item['product_id']);
            $quantity = absint($item['quantity']);
            $variation_id = isset($item['variation_id']) ? absint($item['variation_id']) : 0;

            $product = wc_get_product($variation_id ? $variation_id : $product_id);

            if (!$product) {
                return new WP_Error(
                    'product_not_found',
                    sprintf(__('Product ID %d not found.', 'wc-gpt-actions'), $product_id),
                    array('status' => 400)
                );
            }

            WC()->cart->add_to_cart($product_id, $quantity, $variation_id);

            $item_total = floatval($product->get_price()) * $quantity;
            $cart_total += $item_total;

            $cart_items[] = array(
                'product_id' => $product_id,
                'name' => $product->get_name(),
                'quantity' => $quantity,
                'price' => $product->get_price(),
                'total' => $item_total,
            );
        }

        // Set shipping destination
        WC()->customer->set_shipping_country(sanitize_text_field($destination['country']));
        WC()->customer->set_shipping_postcode(sanitize_text_field($destination['postcode']));

        if (!empty($destination['state'])) {
            WC()->customer->set_shipping_state(sanitize_text_field($destination['state']));
        }

        if (!empty($destination['city'])) {
            WC()->customer->set_shipping_city(sanitize_text_field($destination['city']));
        }

        // Calculate shipping
        WC()->cart->calculate_shipping();
        WC()->cart->calculate_totals();

        // Get shipping packages
        $packages = WC()->shipping->get_packages();
        $shipping_rates = array();

        foreach ($packages as $package_key => $package) {
            if (!empty($package['rates'])) {
                foreach ($package['rates'] as $rate_id => $rate) {
                    $shipping_rates[] = array(
                        'rate_id' => $rate_id,
                        'method_id' => $rate->get_method_id(),
                        'instance_id' => $rate->get_instance_id(),
                        'label' => $rate->get_label(),
                        'cost' => $rate->get_cost(),
                        'taxes' => $rate->get_taxes(),
                        'shipping_tax' => array_sum($rate->get_taxes()),
                    );
                }
            }
        }

        // Clean up
        WC()->cart->empty_cart();

        if (empty($shipping_rates)) {
            return rest_ensure_response(array(
                'cart_total' => $cart_total,
                'cart_items' => $cart_items,
                'destination' => $destination,
                'shipping_rates' => array(),
                'message' => __('No shipping methods available for this destination.', 'wc-gpt-actions'),
            ));
        }

        return rest_ensure_response(array(
            'cart_total' => $cart_total,
            'cart_items' => $cart_items,
            'destination' => $destination,
            'shipping_rates' => $shipping_rates,
            'currency' => get_woocommerce_currency(),
        ));
    }

    /**
     * Get shipping method cost
     *
     * @param WC_Shipping_Method $method Shipping method
     * @return string|null
     */
    private function get_method_cost($method) {
        if (method_exists($method, 'get_option')) {
            $cost = $method->get_option('cost');
            if (!empty($cost)) {
                return $cost;
            }
        }

        return null;
    }
}
