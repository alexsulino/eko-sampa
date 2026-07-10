<?php
/**
 * WooCommerce single product: Personalizar button + fullscreen modal shell.
 *
 * @package Eko_Sampa
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Storefront UX only; session logic lives in {@see Eko_Sampa_Customizer_Service}.
 */
final class Eko_Sampa_Wc_Storefront_Personalizer {

    public function register_hooks(): void {
        add_action('woocommerce_single_product_summary', [$this, 'render_personalize_button'], 25);
        add_action('wp_footer', [$this, 'render_modal_shell']);
        add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_assets'], 25);
    }

    public function render_personalize_button(): void {
        if (! $this->current_product_supports_personalization()) {
            return;
        }

        echo '<div class="eko-wc-personalizer-entry">';
        echo '<button type="button" class="button alt eko-wc-personalize-btn" data-eko-wc-personalize="1">';
        echo esc_html__('Personalizar', 'eko-sampa');
        echo '</button>';
        echo '</div>';
    }

    public function render_modal_shell(): void {
        if (! $this->current_product_supports_personalization()) {
            return;
        }

        $path = EKO_SAMPA_PLUGIN_DIR . 'views/woocommerce/wc-personalizer-modal.php';
        if (is_readable($path)) {
            require $path;
        }
    }

    public function maybe_enqueue_assets(): void {
        if (! $this->current_product_supports_personalization()) {
            return;
        }

        Eko_Sampa_Plugin::instance()->assets()->enqueue_wc_personalizer($this->current_product_id());
    }

    public function current_product_supports_personalization(): bool {
        $product_id = $this->current_product_id();

        return $product_id > 0 && ( new Eko_Sampa_Template_Product() )->get_templates_by_product($product_id) !== [];
    }

    public function current_product_id(): int {
        if (! function_exists('is_product') || ! is_product()) {
            return 0;
        }

        $product = function_exists('wc_get_product') ? wc_get_product(get_the_ID()) : false;
        if (! $product instanceof \WC_Product) {
            return 0;
        }

        return Eko_Sampa_Template_Product::resolve_catalog_product_id((int) $product->get_id());
    }
}
