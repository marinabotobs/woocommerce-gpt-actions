<?php
/**
 * Plugin Name: WooCommerce GPT Actions
 * Plugin URI: https://github.com/sattip/woocommerce-gpt-actions
 * Description: REST API integration for ChatGPT custom GPT to allow ordering through chat
 * Version: 1.0.0
 * Author: Sattip
 * Author URI: https://sattip.com
 * Text Domain: wc-gpt-actions
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 *
 * @package WooCommerce_GPT_Actions
 */

if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('WC_GPT_ACTIONS_VERSION', '1.0.0');
define('WC_GPT_ACTIONS_PATH', plugin_dir_path(__FILE__));
define('WC_GPT_ACTIONS_URL', plugin_dir_url(__FILE__));
define('WC_GPT_ACTIONS_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 */
class WC_GPT_Actions {

    /**
     * Single instance of the class
     *
     * @var WC_GPT_Actions
     */
    protected static $_instance = null;

    /**
     * Main Instance
     *
     * @return WC_GPT_Actions
     */
    public static function instance() {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    /**
     * Constructor
     */
    public function __construct() {
        $this->includes();
        $this->init_hooks();
    }

    /**
     * Include required files
     */
    private function includes() {
        require_once WC_GPT_ACTIONS_PATH . 'includes/class-gpt-actions-auth.php';
        require_once WC_GPT_ACTIONS_PATH . 'includes/class-gpt-actions-api.php';
        require_once WC_GPT_ACTIONS_PATH . 'includes/class-gpt-actions-products.php';
        require_once WC_GPT_ACTIONS_PATH . 'includes/class-gpt-actions-orders.php';
        require_once WC_GPT_ACTIONS_PATH . 'includes/class-gpt-actions-cart.php';
        require_once WC_GPT_ACTIONS_PATH . 'includes/class-gpt-actions-admin.php';
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('before_woocommerce_init', array($this, 'declare_hpos_compatibility'));
        add_action('init', array($this, 'load_textdomain'));
        add_action('rest_api_init', array($this, 'register_rest_routes'));

        // Initialize admin
        if (is_admin()) {
            new WC_GPT_Actions_Admin();
        }
    }

    /**
     * Declare HPOS compatibility
     */
    public function declare_hpos_compatibility() {
        if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }

    /**
     * Load plugin text domain
     */
    public function load_textdomain() {
        load_plugin_textdomain('wc-gpt-actions', false, dirname(WC_GPT_ACTIONS_BASENAME) . '/languages');
    }

    /**
     * Register REST API routes
     */
    public function register_rest_routes() {
        $api = new WC_GPT_Actions_API();
        $api->register_routes();
    }

    /**
     * Activation hook
     */
    public static function activate() {
        // Generate default API credentials if not exist
        if (!get_option('wc_gpt_client_id')) {
            update_option('wc_gpt_client_id', wp_generate_uuid4());
            update_option('wc_gpt_client_secret', wp_generate_password(64, false));
        }

        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Deactivation hook
     */
    public static function deactivate() {
        flush_rewrite_rules();
    }
}

/**
 * Check if WooCommerce is active
 */
function wc_gpt_actions_check_woocommerce() {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function() {
            ?>
            <div class="notice notice-error">
                <p><?php _e('WooCommerce GPT Actions requires WooCommerce to be installed and active.', 'wc-gpt-actions'); ?></p>
            </div>
            <?php
        });
        return false;
    }
    return true;
}

/**
 * Initialize the plugin
 */
function wc_gpt_actions_init() {
    if (wc_gpt_actions_check_woocommerce()) {
        WC_GPT_Actions::instance();
    }
}
add_action('plugins_loaded', 'wc_gpt_actions_init');

// Activation/Deactivation hooks
register_activation_hook(__FILE__, array('WC_GPT_Actions', 'activate'));
register_deactivation_hook(__FILE__, array('WC_GPT_Actions', 'deactivate'));
