<?php
/**
 * REST API handler for GPT Actions
 *
 * @package WooCommerce_GPT_Actions
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * REST API class
 */
class WC_GPT_Actions_API {

    /**
     * API namespace
     */
    const NAMESPACE = 'wc-gpt/v1';

    /**
     * Auth handler
     *
     * @var WC_GPT_Actions_Auth
     */
    private $auth;

    /**
     * Products handler
     *
     * @var WC_GPT_Actions_Products
     */
    private $products;

    /**
     * Orders handler
     *
     * @var WC_GPT_Actions_Orders
     */
    private $orders;

    /**
     * Cart handler
     *
     * @var WC_GPT_Actions_Cart
     */
    private $cart;

    /**
     * Constructor
     */
    public function __construct() {
        $this->auth = new WC_GPT_Actions_Auth();
        $this->products = new WC_GPT_Actions_Products();
        $this->orders = new WC_GPT_Actions_Orders();
        $this->cart = new WC_GPT_Actions_Cart();
    }

    /**
     * Register all REST routes
     */
    public function register_routes() {
        // Authentication routes (no auth required)
        register_rest_route(self::NAMESPACE, '/auth/token', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this->auth, 'generate_token'),
            'permission_callback' => '__return_true',
            'args' => array(
                'grant_type' => array(
                    'required' => true,
                    'type' => 'string',
                    'description' => __('OAuth 2.0 grant type (client_credentials)', 'wc-gpt-actions'),
                ),
                'client_id' => array(
                    'required' => true,
                    'type' => 'string',
                    'description' => __('Client ID', 'wc-gpt-actions'),
                ),
                'client_secret' => array(
                    'required' => true,
                    'type' => 'string',
                    'description' => __('Client Secret', 'wc-gpt-actions'),
                ),
            ),
        ));

        register_rest_route(self::NAMESPACE, '/auth/verify', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this->auth, 'verify_token_endpoint'),
            'permission_callback' => array($this, 'check_permission'),
        ));

        // Product routes
        register_rest_route(self::NAMESPACE, '/products', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this->products, 'get_products'),
            'permission_callback' => array($this, 'check_permission'),
            'args' => $this->get_products_args(),
        ));

        register_rest_route(self::NAMESPACE, '/products/(?P<id>\d+)', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this->products, 'get_product'),
            'permission_callback' => array($this, 'check_permission'),
            'args' => array(
                'id' => array(
                    'required' => true,
                    'type' => 'integer',
                    'description' => __('Product ID', 'wc-gpt-actions'),
                ),
            ),
        ));

        register_rest_route(self::NAMESPACE, '/products/search', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this->products, 'search_products'),
            'permission_callback' => array($this, 'check_permission'),
            'args' => array(
                'query' => array(
                    'required' => true,
                    'type' => 'string',
                    'description' => __('Search query', 'wc-gpt-actions'),
                ),
                'limit' => array(
                    'required' => false,
                    'type' => 'integer',
                    'default' => 10,
                    'description' => __('Number of results', 'wc-gpt-actions'),
                ),
            ),
        ));

        register_rest_route(self::NAMESPACE, '/products/categories', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this->products, 'get_categories'),
            'permission_callback' => array($this, 'check_permission'),
        ));

        // Order routes
        register_rest_route(self::NAMESPACE, '/orders', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this->orders, 'create_order'),
            'permission_callback' => array($this, 'check_permission'),
            'args' => $this->get_create_order_args(),
        ));

        register_rest_route(self::NAMESPACE, '/orders/(?P<id>\d+)', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this->orders, 'get_order'),
            'permission_callback' => array($this, 'check_permission'),
            'args' => array(
                'id' => array(
                    'required' => true,
                    'type' => 'integer',
                    'description' => __('Order ID', 'wc-gpt-actions'),
                ),
            ),
        ));

        register_rest_route(self::NAMESPACE, '/orders/(?P<id>\d+)/status', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this->orders, 'get_order_status'),
            'permission_callback' => array($this, 'check_permission'),
            'args' => array(
                'id' => array(
                    'required' => true,
                    'type' => 'integer',
                    'description' => __('Order ID', 'wc-gpt-actions'),
                ),
            ),
        ));

        // Shipping routes
        register_rest_route(self::NAMESPACE, '/shipping/methods', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this->cart, 'get_shipping_methods'),
            'permission_callback' => array($this, 'check_permission'),
        ));

        register_rest_route(self::NAMESPACE, '/shipping/calculate', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this->cart, 'calculate_shipping'),
            'permission_callback' => array($this, 'check_permission'),
            'args' => $this->get_shipping_calculate_args(),
        ));

        // OpenAPI schema route (no auth required for easy setup)
        register_rest_route(self::NAMESPACE, '/openapi.json', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'get_openapi_schema'),
            'permission_callback' => '__return_true',
        ));
    }

    /**
     * Check permission callback
     *
     * @param WP_REST_Request $request Request object
     * @return bool|WP_Error
     */
    public function check_permission($request) {
        return WC_GPT_Actions_Auth::verify_token($request);
    }

    /**
     * Get products endpoint arguments
     *
     * @return array
     */
    private function get_products_args() {
        return array(
            'page' => array(
                'required' => false,
                'type' => 'integer',
                'default' => 1,
                'description' => __('Page number', 'wc-gpt-actions'),
            ),
            'per_page' => array(
                'required' => false,
                'type' => 'integer',
                'default' => 10,
                'maximum' => 100,
                'description' => __('Products per page', 'wc-gpt-actions'),
            ),
            'category' => array(
                'required' => false,
                'type' => 'string',
                'description' => __('Category slug or ID', 'wc-gpt-actions'),
            ),
            'search' => array(
                'required' => false,
                'type' => 'string',
                'description' => __('Search term', 'wc-gpt-actions'),
            ),
            'orderby' => array(
                'required' => false,
                'type' => 'string',
                'default' => 'date',
                'enum' => array('date', 'price', 'title', 'popularity'),
                'description' => __('Sort by field', 'wc-gpt-actions'),
            ),
            'order' => array(
                'required' => false,
                'type' => 'string',
                'default' => 'desc',
                'enum' => array('asc', 'desc'),
                'description' => __('Sort order', 'wc-gpt-actions'),
            ),
        );
    }

    /**
     * Get create order endpoint arguments
     *
     * @return array
     */
    private function get_create_order_args() {
        return array(
            'items' => array(
                'required' => true,
                'type' => 'array',
                'description' => __('Order items', 'wc-gpt-actions'),
                'items' => array(
                    'type' => 'object',
                    'properties' => array(
                        'product_id' => array(
                            'type' => 'integer',
                            'required' => true,
                        ),
                        'quantity' => array(
                            'type' => 'integer',
                            'required' => true,
                            'minimum' => 1,
                        ),
                        'variation_id' => array(
                            'type' => 'integer',
                            'required' => false,
                        ),
                    ),
                ),
            ),
            'customer' => array(
                'required' => true,
                'type' => 'object',
                'description' => __('Customer information', 'wc-gpt-actions'),
                'properties' => array(
                    'first_name' => array(
                        'type' => 'string',
                        'required' => true,
                    ),
                    'last_name' => array(
                        'type' => 'string',
                        'required' => true,
                    ),
                    'email' => array(
                        'type' => 'string',
                        'format' => 'email',
                        'required' => true,
                    ),
                    'phone' => array(
                        'type' => 'string',
                        'required' => true,
                    ),
                ),
            ),
            'billing' => array(
                'required' => true,
                'type' => 'object',
                'description' => __('Billing address', 'wc-gpt-actions'),
            ),
            'shipping' => array(
                'required' => false,
                'type' => 'object',
                'description' => __('Shipping address (defaults to billing if not provided)', 'wc-gpt-actions'),
            ),
            'shipping_method' => array(
                'required' => false,
                'type' => 'string',
                'description' => __('Shipping method ID', 'wc-gpt-actions'),
            ),
            'customer_note' => array(
                'required' => false,
                'type' => 'string',
                'description' => __('Order notes from customer', 'wc-gpt-actions'),
            ),
        );
    }

    /**
     * Get shipping calculate endpoint arguments
     *
     * @return array
     */
    private function get_shipping_calculate_args() {
        return array(
            'items' => array(
                'required' => true,
                'type' => 'array',
                'description' => __('Cart items', 'wc-gpt-actions'),
            ),
            'destination' => array(
                'required' => true,
                'type' => 'object',
                'description' => __('Shipping destination', 'wc-gpt-actions'),
                'properties' => array(
                    'country' => array(
                        'type' => 'string',
                        'required' => true,
                    ),
                    'state' => array(
                        'type' => 'string',
                        'required' => false,
                    ),
                    'postcode' => array(
                        'type' => 'string',
                        'required' => true,
                    ),
                    'city' => array(
                        'type' => 'string',
                        'required' => false,
                    ),
                ),
            ),
        );
    }

    /**
     * Get OpenAPI schema
     *
     * @return WP_REST_Response
     */
    public function get_openapi_schema() {
        $site_url = get_site_url();
        $schema_file = WC_GPT_ACTIONS_PATH . 'openapi-schema.json';

        if (file_exists($schema_file)) {
            $schema = json_decode(file_get_contents($schema_file), true);
            // Update server URL dynamically
            $schema['servers'][0]['url'] = $site_url . '/wp-json/' . self::NAMESPACE;
        } else {
            // Generate basic schema if file doesn't exist
            $schema = $this->generate_openapi_schema();
        }

        return rest_ensure_response($schema);
    }

    /**
     * Generate OpenAPI schema dynamically
     *
     * @return array
     */
    private function generate_openapi_schema() {
        $site_url = get_site_url();
        $site_name = get_bloginfo('name');

        return array(
            'openapi' => '3.1.0',
            'info' => array(
                'title' => $site_name . ' - WooCommerce GPT Actions API',
                'description' => 'API for placing orders through ChatGPT',
                'version' => WC_GPT_ACTIONS_VERSION,
            ),
            'servers' => array(
                array(
                    'url' => $site_url . '/wp-json/' . self::NAMESPACE,
                ),
            ),
            'paths' => array(
                '/products' => array(
                    'get' => array(
                        'operationId' => 'getProducts',
                        'summary' => 'Get list of products',
                        'parameters' => array(
                            array('name' => 'search', 'in' => 'query', 'schema' => array('type' => 'string')),
                            array('name' => 'category', 'in' => 'query', 'schema' => array('type' => 'string')),
                            array('name' => 'per_page', 'in' => 'query', 'schema' => array('type' => 'integer', 'default' => 10)),
                        ),
                    ),
                ),
                '/products/search' => array(
                    'get' => array(
                        'operationId' => 'searchProducts',
                        'summary' => 'Search for products',
                        'parameters' => array(
                            array('name' => 'query', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'string')),
                        ),
                    ),
                ),
                '/products/{id}' => array(
                    'get' => array(
                        'operationId' => 'getProduct',
                        'summary' => 'Get product details',
                        'parameters' => array(
                            array('name' => 'id', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'integer')),
                        ),
                    ),
                ),
                '/orders' => array(
                    'post' => array(
                        'operationId' => 'createOrder',
                        'summary' => 'Create a new order',
                        'requestBody' => array(
                            'required' => true,
                            'content' => array(
                                'application/json' => array(
                                    'schema' => array('$ref' => '#/components/schemas/CreateOrder'),
                                ),
                            ),
                        ),
                    ),
                ),
                '/orders/{id}' => array(
                    'get' => array(
                        'operationId' => 'getOrder',
                        'summary' => 'Get order details',
                        'parameters' => array(
                            array('name' => 'id', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'integer')),
                        ),
                    ),
                ),
                '/shipping/calculate' => array(
                    'post' => array(
                        'operationId' => 'calculateShipping',
                        'summary' => 'Calculate shipping costs',
                    ),
                ),
            ),
            'components' => array(
                'securitySchemes' => array(
                    'BearerAuth' => array(
                        'type' => 'http',
                        'scheme' => 'bearer',
                    ),
                ),
                'schemas' => array(
                    'CreateOrder' => array(
                        'type' => 'object',
                        'required' => array('items', 'customer', 'billing'),
                        'properties' => array(
                            'items' => array(
                                'type' => 'array',
                                'items' => array(
                                    'type' => 'object',
                                    'properties' => array(
                                        'product_id' => array('type' => 'integer'),
                                        'quantity' => array('type' => 'integer'),
                                    ),
                                ),
                            ),
                            'customer' => array(
                                'type' => 'object',
                                'properties' => array(
                                    'first_name' => array('type' => 'string'),
                                    'last_name' => array('type' => 'string'),
                                    'email' => array('type' => 'string'),
                                    'phone' => array('type' => 'string'),
                                ),
                            ),
                            'billing' => array(
                                'type' => 'object',
                                'properties' => array(
                                    'address_1' => array('type' => 'string'),
                                    'city' => array('type' => 'string'),
                                    'postcode' => array('type' => 'string'),
                                    'country' => array('type' => 'string'),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
            'security' => array(
                array('BearerAuth' => array()),
            ),
        );
    }
}
