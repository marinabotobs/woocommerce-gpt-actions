<?php
/**
 * Authentication handler for GPT Actions API
 *
 * @package WooCommerce_GPT_Actions
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * OAuth 2.0 Authentication class
 */
class WC_GPT_Actions_Auth {

    /**
     * Token expiration time in seconds (1 hour)
     */
    const TOKEN_EXPIRY = 3600;

    /**
     * Generate OAuth 2.0 token
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function generate_token($request) {
        $grant_type = $request->get_param('grant_type');
        $client_id = $request->get_param('client_id');
        $client_secret = $request->get_param('client_secret');

        // Validate grant type
        if ($grant_type !== 'client_credentials') {
            return new WP_Error(
                'invalid_grant',
                __('Unsupported grant type. Use client_credentials.', 'wc-gpt-actions'),
                array('status' => 400)
            );
        }

        // Validate credentials
        if (!$this->validate_credentials($client_id, $client_secret)) {
            return new WP_Error(
                'invalid_client',
                __('Invalid client credentials.', 'wc-gpt-actions'),
                array('status' => 401)
            );
        }

        // Generate token
        $token_data = $this->create_token($client_id);

        // Log the authentication
        $this->log_auth_event($client_id, 'token_generated');

        return rest_ensure_response(array(
            'access_token' => $token_data['token'],
            'token_type' => 'Bearer',
            'expires_in' => self::TOKEN_EXPIRY,
            'scope' => 'read write'
        ));
    }

    /**
     * Validate client credentials
     *
     * @param string $client_id Client ID
     * @param string $client_secret Client secret
     * @return bool
     */
    private function validate_credentials($client_id, $client_secret) {
        $stored_id = get_option('wc_gpt_client_id');
        $stored_secret = get_option('wc_gpt_client_secret');

        if (empty($stored_id) || empty($stored_secret)) {
            return false;
        }

        return hash_equals($stored_id, $client_id) && hash_equals($stored_secret, $client_secret);
    }

    /**
     * Create access token
     *
     * @param string $client_id Client ID
     * @return array Token data
     */
    private function create_token($client_id) {
        $token = bin2hex(random_bytes(32));
        $expiry = time() + self::TOKEN_EXPIRY;

        // Store token
        $tokens = get_option('wc_gpt_tokens', array());
        $tokens[$token] = array(
            'client_id' => $client_id,
            'expiry' => $expiry,
            'created' => time()
        );

        // Clean expired tokens
        $tokens = array_filter($tokens, function($data) {
            return $data['expiry'] > time();
        });

        update_option('wc_gpt_tokens', $tokens);

        return array(
            'token' => $token,
            'expiry' => $expiry
        );
    }

    /**
     * Verify access token from request
     *
     * @param WP_REST_Request $request Request object
     * @return bool|WP_Error
     */
    public static function verify_token($request) {
        $auth_header = $request->get_header('Authorization');

        if (empty($auth_header)) {
            return new WP_Error(
                'missing_token',
                __('Authorization header is required.', 'wc-gpt-actions'),
                array('status' => 401)
            );
        }

        // Extract Bearer token
        if (!preg_match('/^Bearer\s+(.+)$/i', $auth_header, $matches)) {
            return new WP_Error(
                'invalid_token_format',
                __('Invalid authorization header format. Use: Bearer {token}', 'wc-gpt-actions'),
                array('status' => 401)
            );
        }

        $token = $matches[1];
        $tokens = get_option('wc_gpt_tokens', array());

        // Check if token exists and is valid
        if (!isset($tokens[$token])) {
            return new WP_Error(
                'invalid_token',
                __('Invalid or expired access token.', 'wc-gpt-actions'),
                array('status' => 401)
            );
        }

        $token_data = $tokens[$token];

        // Check expiry
        if ($token_data['expiry'] < time()) {
            // Remove expired token
            unset($tokens[$token]);
            update_option('wc_gpt_tokens', $tokens);

            return new WP_Error(
                'token_expired',
                __('Access token has expired.', 'wc-gpt-actions'),
                array('status' => 401)
            );
        }

        // Check rate limiting
        $rate_limit_check = self::check_rate_limit($token);
        if (is_wp_error($rate_limit_check)) {
            return $rate_limit_check;
        }

        return true;
    }

    /**
     * Check rate limiting for token
     *
     * @param string $token Access token
     * @return bool|WP_Error
     */
    private static function check_rate_limit($token) {
        $rate_limit = get_option('wc_gpt_rate_limit', 100); // requests per minute
        $cache_key = 'wc_gpt_rate_' . md5($token);

        $requests = get_transient($cache_key);

        if ($requests === false) {
            $requests = 1;
        } else {
            $requests++;
        }

        if ($requests > $rate_limit) {
            return new WP_Error(
                'rate_limit_exceeded',
                __('Rate limit exceeded. Please try again later.', 'wc-gpt-actions'),
                array('status' => 429)
            );
        }

        set_transient($cache_key, $requests, 60);

        return true;
    }

    /**
     * Verify token endpoint
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function verify_token_endpoint($request) {
        return rest_ensure_response(array(
            'valid' => true,
            'message' => __('Token is valid.', 'wc-gpt-actions')
        ));
    }

    /**
     * Log authentication events
     *
     * @param string $client_id Client ID
     * @param string $event Event type
     */
    private function log_auth_event($client_id, $event) {
        if (function_exists('wc_get_logger')) {
            $logger = wc_get_logger();
            $logger->info(
                sprintf('GPT Actions Auth: %s for client %s', $event, substr($client_id, 0, 8) . '...'),
                array('source' => 'wc-gpt-actions')
            );
        }
    }

    /**
     * Revoke all tokens for a client
     *
     * @param string $client_id Client ID
     */
    public static function revoke_tokens($client_id = null) {
        if ($client_id) {
            $tokens = get_option('wc_gpt_tokens', array());
            $tokens = array_filter($tokens, function($data) use ($client_id) {
                return $data['client_id'] !== $client_id;
            });
            update_option('wc_gpt_tokens', $tokens);
        } else {
            delete_option('wc_gpt_tokens');
        }
    }

    /**
     * Regenerate client credentials
     *
     * @return array New credentials
     */
    public static function regenerate_credentials() {
        $client_id = wp_generate_uuid4();
        $client_secret = wp_generate_password(64, false);

        update_option('wc_gpt_client_id', $client_id);
        update_option('wc_gpt_client_secret', $client_secret);

        // Revoke all existing tokens
        self::revoke_tokens();

        return array(
            'client_id' => $client_id,
            'client_secret' => $client_secret
        );
    }
}
