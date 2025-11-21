<?php
/**
 * Products handler for GPT Actions API
 *
 * @package WooCommerce_GPT_Actions
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Products API class
 */
class WC_GPT_Actions_Products {

    /**
     * Get products list
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function get_products($request) {
        $page = $request->get_param('page');
        $per_page = min($request->get_param('per_page'), 100);
        $category = $request->get_param('category');
        $search = $request->get_param('search');
        $orderby = $request->get_param('orderby');
        $order = $request->get_param('order');

        $args = array(
            'status' => 'publish',
            'limit' => $per_page,
            'page' => $page,
            'orderby' => $orderby,
            'order' => strtoupper($order),
        );

        // Add search
        if (!empty($search)) {
            $args['s'] = sanitize_text_field($search);
        }

        // Add category filter
        if (!empty($category)) {
            if (is_numeric($category)) {
                $args['category'] = array(absint($category));
            } else {
                $term = get_term_by('slug', sanitize_title($category), 'product_cat');
                if ($term) {
                    $args['category'] = array($term->term_id);
                }
            }
        }

        $products = wc_get_products($args);
        $total = $this->get_products_count($args);

        $data = array();
        foreach ($products as $product) {
            $data[] = $this->format_product($product);
        }

        $response = rest_ensure_response(array(
            'products' => $data,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => ceil($total / $per_page),
        ));

        return $response;
    }

    /**
     * Get single product
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function get_product($request) {
        $product_id = $request->get_param('id');
        $product = wc_get_product($product_id);

        if (!$product || $product->get_status() !== 'publish') {
            return new WP_Error(
                'product_not_found',
                __('Product not found.', 'wc-gpt-actions'),
                array('status' => 404)
            );
        }

        return rest_ensure_response($this->format_product($product, true));
    }

    /**
     * Search products
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error
     */
    public function search_products($request) {
        $query = sanitize_text_field($request->get_param('query'));
        $limit = min($request->get_param('limit'), 50);

        if (empty($query)) {
            return new WP_Error(
                'empty_query',
                __('Search query is required.', 'wc-gpt-actions'),
                array('status' => 400)
            );
        }

        $args = array(
            'status' => 'publish',
            'limit' => $limit,
            's' => $query,
        );

        $products = wc_get_products($args);

        $data = array();
        foreach ($products as $product) {
            $data[] = $this->format_product($product);
        }

        return rest_ensure_response(array(
            'query' => $query,
            'results' => $data,
            'count' => count($data),
        ));
    }

    /**
     * Get product categories
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response
     */
    public function get_categories($request) {
        $terms = get_terms(array(
            'taxonomy' => 'product_cat',
            'hide_empty' => true,
        ));

        $categories = array();
        foreach ($terms as $term) {
            $categories[] = array(
                'id' => $term->term_id,
                'name' => $term->name,
                'slug' => $term->slug,
                'description' => $term->description,
                'count' => $term->count,
                'parent' => $term->parent,
            );
        }

        return rest_ensure_response(array(
            'categories' => $categories,
            'count' => count($categories),
        ));
    }

    /**
     * Format product data for API response
     *
     * @param WC_Product $product Product object
     * @param bool $full Include full details
     * @return array
     */
    private function format_product($product, $full = false) {
        $data = array(
            'id' => $product->get_id(),
            'name' => $product->get_name(),
            'slug' => $product->get_slug(),
            'sku' => $product->get_sku(),
            'price' => $product->get_price(),
            'regular_price' => $product->get_regular_price(),
            'sale_price' => $product->get_sale_price(),
            'price_html' => strip_tags($product->get_price_html()),
            'on_sale' => $product->is_on_sale(),
            'stock_status' => $product->get_stock_status(),
            'in_stock' => $product->is_in_stock(),
            'stock_quantity' => $product->get_stock_quantity(),
            'short_description' => wp_strip_all_tags($product->get_short_description()),
            'type' => $product->get_type(),
        );

        // Add main image
        $image_id = $product->get_image_id();
        if ($image_id) {
            $data['image'] = wp_get_attachment_url($image_id);
        }

        // Add categories
        $category_ids = $product->get_category_ids();
        $categories = array();
        foreach ($category_ids as $cat_id) {
            $term = get_term($cat_id, 'product_cat');
            if ($term) {
                $categories[] = array(
                    'id' => $term->term_id,
                    'name' => $term->name,
                    'slug' => $term->slug,
                );
            }
        }
        $data['categories'] = $categories;

        // Full details
        if ($full) {
            $data['description'] = wp_strip_all_tags($product->get_description());
            $data['permalink'] = $product->get_permalink();
            $data['weight'] = $product->get_weight();
            $data['dimensions'] = array(
                'length' => $product->get_length(),
                'width' => $product->get_width(),
                'height' => $product->get_height(),
            );

            // Gallery images
            $gallery_ids = $product->get_gallery_image_ids();
            $gallery = array();
            foreach ($gallery_ids as $img_id) {
                $gallery[] = wp_get_attachment_url($img_id);
            }
            $data['gallery'] = $gallery;

            // Attributes
            $attributes = $product->get_attributes();
            $data['attributes'] = array();
            foreach ($attributes as $attr) {
                if (is_a($attr, 'WC_Product_Attribute')) {
                    $data['attributes'][] = array(
                        'name' => wc_attribute_label($attr->get_name()),
                        'options' => $attr->get_options(),
                        'visible' => $attr->get_visible(),
                        'variation' => $attr->get_variation(),
                    );
                }
            }

            // Variations for variable products
            if ($product->is_type('variable')) {
                $variations = $product->get_available_variations();
                $data['variations'] = array();
                foreach ($variations as $var) {
                    $variation_product = wc_get_product($var['variation_id']);
                    if ($variation_product) {
                        $data['variations'][] = array(
                            'id' => $var['variation_id'],
                            'sku' => $variation_product->get_sku(),
                            'price' => $variation_product->get_price(),
                            'regular_price' => $variation_product->get_regular_price(),
                            'sale_price' => $variation_product->get_sale_price(),
                            'in_stock' => $variation_product->is_in_stock(),
                            'stock_quantity' => $variation_product->get_stock_quantity(),
                            'attributes' => $var['attributes'],
                            'image' => isset($var['image']['url']) ? $var['image']['url'] : '',
                        );
                    }
                }
            }

            // Tags
            $tag_ids = $product->get_tag_ids();
            $tags = array();
            foreach ($tag_ids as $tag_id) {
                $term = get_term($tag_id, 'product_tag');
                if ($term) {
                    $tags[] = array(
                        'id' => $term->term_id,
                        'name' => $term->name,
                        'slug' => $term->slug,
                    );
                }
            }
            $data['tags'] = $tags;
        }

        return $data;
    }

    /**
     * Get total products count for pagination
     *
     * @param array $args Query arguments
     * @return int
     */
    private function get_products_count($args) {
        $args['limit'] = -1;
        $args['return'] = 'ids';
        $args['paginate'] = false;

        $products = wc_get_products($args);
        return count($products);
    }
}
