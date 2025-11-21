<?php
/**
 * Admin settings handler for GPT Actions
 *
 * @package WooCommerce_GPT_Actions
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin class
 */
class WC_GPT_Actions_Admin {

    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'add_menu'));
        add_action('admin_init', array($this, 'handle_actions'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
    }

    /**
     * Add admin menu
     */
    public function add_menu() {
        add_submenu_page(
            'woocommerce',
            __('GPT Actions API', 'wc-gpt-actions'),
            __('GPT Actions', 'wc-gpt-actions'),
            'manage_woocommerce',
            'wc-gpt-actions',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Handle admin actions
     */
    public function handle_actions() {
        if (!isset($_POST['wc_gpt_action'])) {
            return;
        }

        if (!wp_verify_nonce($_POST['_wpnonce'], 'wc_gpt_actions_nonce')) {
            wp_die(__('Security check failed.', 'wc-gpt-actions'));
        }

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('You do not have permission to perform this action.', 'wc-gpt-actions'));
        }

        $action = sanitize_text_field($_POST['wc_gpt_action']);

        switch ($action) {
            case 'regenerate_credentials':
                WC_GPT_Actions_Auth::regenerate_credentials();
                add_action('admin_notices', function() {
                    ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php _e('API credentials regenerated successfully. All existing tokens have been revoked.', 'wc-gpt-actions'); ?></p>
                    </div>
                    <?php
                });
                break;

            case 'revoke_tokens':
                WC_GPT_Actions_Auth::revoke_tokens();
                add_action('admin_notices', function() {
                    ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php _e('All access tokens have been revoked.', 'wc-gpt-actions'); ?></p>
                    </div>
                    <?php
                });
                break;

            case 'save_settings':
                $rate_limit = isset($_POST['rate_limit']) ? absint($_POST['rate_limit']) : 100;
                update_option('wc_gpt_rate_limit', $rate_limit);

                add_action('admin_notices', function() {
                    ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php _e('Settings saved successfully.', 'wc-gpt-actions'); ?></p>
                    </div>
                    <?php
                });
                break;
        }
    }

    /**
     * Enqueue admin scripts
     *
     * @param string $hook Current page hook
     */
    public function enqueue_scripts($hook) {
        if ($hook !== 'woocommerce_page_wc-gpt-actions') {
            return;
        }

        wp_enqueue_style(
            'wc-gpt-actions-admin',
            WC_GPT_ACTIONS_URL . 'assets/admin.css',
            array(),
            WC_GPT_ACTIONS_VERSION
        );
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        $client_id = get_option('wc_gpt_client_id', '');
        $client_secret = get_option('wc_gpt_client_secret', '');
        $rate_limit = get_option('wc_gpt_rate_limit', 100);
        $api_url = get_rest_url(null, 'wc-gpt/v1');
        $token_url = $api_url . '/auth/token';
        $openapi_url = $api_url . '/openapi.json';
        ?>
        <div class="wrap wc-gpt-actions-admin">
            <h1><?php _e('WooCommerce GPT Actions API', 'wc-gpt-actions'); ?></h1>

            <div class="wc-gpt-section">
                <h2><?php _e('API Credentials', 'wc-gpt-actions'); ?></h2>
                <p><?php _e('Use these credentials to authenticate your ChatGPT custom GPT with your WooCommerce store.', 'wc-gpt-actions'); ?></p>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Client ID', 'wc-gpt-actions'); ?></th>
                        <td>
                            <input type="text" class="regular-text code" value="<?php echo esc_attr($client_id); ?>" readonly onclick="this.select();" />
                            <button type="button" class="button button-secondary copy-btn" data-copy="<?php echo esc_attr($client_id); ?>">
                                <?php _e('Copy', 'wc-gpt-actions'); ?>
                            </button>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Client Secret', 'wc-gpt-actions'); ?></th>
                        <td>
                            <input type="password" class="regular-text code" value="<?php echo esc_attr($client_secret); ?>" readonly onclick="this.select(); this.type='text';" />
                            <button type="button" class="button button-secondary copy-btn" data-copy="<?php echo esc_attr($client_secret); ?>">
                                <?php _e('Copy', 'wc-gpt-actions'); ?>
                            </button>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Token URL', 'wc-gpt-actions'); ?></th>
                        <td>
                            <input type="text" class="large-text code" value="<?php echo esc_url($token_url); ?>" readonly onclick="this.select();" />
                            <button type="button" class="button button-secondary copy-btn" data-copy="<?php echo esc_url($token_url); ?>">
                                <?php _e('Copy', 'wc-gpt-actions'); ?>
                            </button>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('OpenAPI Schema URL', 'wc-gpt-actions'); ?></th>
                        <td>
                            <input type="text" class="large-text code" value="<?php echo esc_url($openapi_url); ?>" readonly onclick="this.select();" />
                            <button type="button" class="button button-secondary copy-btn" data-copy="<?php echo esc_url($openapi_url); ?>">
                                <?php _e('Copy', 'wc-gpt-actions'); ?>
                            </button>
                            <p class="description">
                                <?php _e('Import this URL in your ChatGPT custom GPT Actions configuration.', 'wc-gpt-actions'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <form method="post">
                    <?php wp_nonce_field('wc_gpt_actions_nonce'); ?>
                    <input type="hidden" name="wc_gpt_action" value="regenerate_credentials" />
                    <p>
                        <button type="submit" class="button button-secondary" onclick="return confirm('<?php esc_attr_e('Are you sure? This will invalidate all existing tokens.', 'wc-gpt-actions'); ?>');">
                            <?php _e('Regenerate Credentials', 'wc-gpt-actions'); ?>
                        </button>
                    </p>
                </form>
            </div>

            <div class="wc-gpt-section">
                <h2><?php _e('API Settings', 'wc-gpt-actions'); ?></h2>

                <form method="post">
                    <?php wp_nonce_field('wc_gpt_actions_nonce'); ?>
                    <input type="hidden" name="wc_gpt_action" value="save_settings" />

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="rate_limit"><?php _e('Rate Limit', 'wc-gpt-actions'); ?></label>
                            </th>
                            <td>
                                <input type="number" id="rate_limit" name="rate_limit" value="<?php echo esc_attr($rate_limit); ?>" min="1" max="1000" />
                                <p class="description"><?php _e('Maximum API requests per minute per token.', 'wc-gpt-actions'); ?></p>
                            </td>
                        </tr>
                    </table>

                    <p>
                        <button type="submit" class="button button-primary"><?php _e('Save Settings', 'wc-gpt-actions'); ?></button>
                    </p>
                </form>
            </div>

            <div class="wc-gpt-section">
                <h2><?php _e('Token Management', 'wc-gpt-actions'); ?></h2>

                <?php
                $tokens = get_option('wc_gpt_tokens', array());
                $active_tokens = array_filter($tokens, function($data) {
                    return $data['expiry'] > time();
                });
                ?>

                <p>
                    <?php printf(__('Active tokens: %d', 'wc-gpt-actions'), count($active_tokens)); ?>
                </p>

                <form method="post">
                    <?php wp_nonce_field('wc_gpt_actions_nonce'); ?>
                    <input type="hidden" name="wc_gpt_action" value="revoke_tokens" />
                    <p>
                        <button type="submit" class="button button-secondary" onclick="return confirm('<?php esc_attr_e('Are you sure? This will invalidate all active tokens.', 'wc-gpt-actions'); ?>');">
                            <?php _e('Revoke All Tokens', 'wc-gpt-actions'); ?>
                        </button>
                    </p>
                </form>
            </div>

            <div class="wc-gpt-section">
                <h2><?php _e('Setup Instructions', 'wc-gpt-actions'); ?></h2>

                <ol>
                    <li><?php _e('Go to ChatGPT and create a new custom GPT', 'wc-gpt-actions'); ?></li>
                    <li><?php _e('In the "Configure" tab, scroll down to "Actions"', 'wc-gpt-actions'); ?></li>
                    <li><?php _e('Click "Create new action"', 'wc-gpt-actions'); ?></li>
                    <li><?php printf(__('Import schema from URL: %s', 'wc-gpt-actions'), '<code>' . esc_html($openapi_url) . '</code>'); ?></li>
                    <li><?php _e('Set Authentication to "OAuth" with:', 'wc-gpt-actions'); ?>
                        <ul>
                            <li><?php _e('Client ID: (from above)', 'wc-gpt-actions'); ?></li>
                            <li><?php _e('Client Secret: (from above)', 'wc-gpt-actions'); ?></li>
                            <li><?php printf(__('Token URL: %s', 'wc-gpt-actions'), '<code>' . esc_html($token_url) . '</code>'); ?></li>
                            <li><?php _e('Token Exchange Method: Default (POST request)', 'wc-gpt-actions'); ?></li>
                        </ul>
                    </li>
                    <li><?php _e('Save and test your GPT', 'wc-gpt-actions'); ?></li>
                </ol>
            </div>

            <div class="wc-gpt-section">
                <h2><?php _e('API Endpoints', 'wc-gpt-actions'); ?></h2>

                <table class="widefat">
                    <thead>
                        <tr>
                            <th><?php _e('Method', 'wc-gpt-actions'); ?></th>
                            <th><?php _e('Endpoint', 'wc-gpt-actions'); ?></th>
                            <th><?php _e('Description', 'wc-gpt-actions'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><code>POST</code></td>
                            <td><code>/auth/token</code></td>
                            <td><?php _e('Get OAuth 2.0 access token', 'wc-gpt-actions'); ?></td>
                        </tr>
                        <tr>
                            <td><code>GET</code></td>
                            <td><code>/products</code></td>
                            <td><?php _e('List products with filters', 'wc-gpt-actions'); ?></td>
                        </tr>
                        <tr>
                            <td><code>GET</code></td>
                            <td><code>/products/search</code></td>
                            <td><?php _e('Search products by query', 'wc-gpt-actions'); ?></td>
                        </tr>
                        <tr>
                            <td><code>GET</code></td>
                            <td><code>/products/{id}</code></td>
                            <td><?php _e('Get product details', 'wc-gpt-actions'); ?></td>
                        </tr>
                        <tr>
                            <td><code>GET</code></td>
                            <td><code>/products/categories</code></td>
                            <td><?php _e('List product categories', 'wc-gpt-actions'); ?></td>
                        </tr>
                        <tr>
                            <td><code>POST</code></td>
                            <td><code>/orders</code></td>
                            <td><?php _e('Create order and get payment link', 'wc-gpt-actions'); ?></td>
                        </tr>
                        <tr>
                            <td><code>GET</code></td>
                            <td><code>/orders/{id}</code></td>
                            <td><?php _e('Get order details', 'wc-gpt-actions'); ?></td>
                        </tr>
                        <tr>
                            <td><code>GET</code></td>
                            <td><code>/orders/{id}/status</code></td>
                            <td><?php _e('Get order status', 'wc-gpt-actions'); ?></td>
                        </tr>
                        <tr>
                            <td><code>GET</code></td>
                            <td><code>/shipping/methods</code></td>
                            <td><?php _e('Get shipping methods', 'wc-gpt-actions'); ?></td>
                        </tr>
                        <tr>
                            <td><code>POST</code></td>
                            <td><code>/shipping/calculate</code></td>
                            <td><?php _e('Calculate shipping costs', 'wc-gpt-actions'); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <script>
        document.querySelectorAll('.copy-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var text = this.getAttribute('data-copy');
                navigator.clipboard.writeText(text).then(function() {
                    btn.textContent = '<?php _e('Copied!', 'wc-gpt-actions'); ?>';
                    setTimeout(function() {
                        btn.textContent = '<?php _e('Copy', 'wc-gpt-actions'); ?>';
                    }, 2000);
                });
            });
        });
        </script>
        <?php
    }
}
