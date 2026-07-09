<?php
/**
 * WooCommerce product admin: N:N template links (tab + save).
 *
 * @package Eko_Sampa
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Registers the "Eko Sampa" product data tab; does not handle orders.
 */
final class Eko_Sampa_Wc_Product_Templates {

    public const TAB_ID = 'eko_sampa_templates';

    public function register_hooks(): void {
        add_filter('woocommerce_product_data_tabs', [$this, 'filter_product_data_tabs']);
        add_action('woocommerce_product_data_panels', [$this, 'render_product_panel']);
        add_action('woocommerce_process_product_meta', [$this, 'save_product_meta'], 20, 2);
    }

    public static function can_view_tab(): bool {
        return current_user_can('edit_products');
    }

    /**
     * Save links: WooCommerce product edit + Eko administrative capability.
     */
    public static function can_save_links(): bool {
        if (! current_user_can('edit_products')) {
            return false;
        }

        return current_user_can('manage_options')
            || current_user_can(Eko_Sampa_Roles::CAP_MANAGE_TEMPLATES)
            || current_user_can(Eko_Sampa_Roles::CAP_MANAGE_EKO_PLATFORM);
    }

    /**
     * @param array<string, array<string, mixed>> $tabs
     *
     * @return array<string, array<string, mixed>>
     */
    public function filter_product_data_tabs(array $tabs): array {
        if (! self::can_view_tab()) {
            return $tabs;
        }

        $tabs[ self::TAB_ID ] = [
            'label'    => __('Eko Sampa', 'eko-sampa'),
            'target'   => 'eko_sampa_product_templates_panel',
            'class'    => ['show_if_simple', 'show_if_variable', 'show_if_grouped', 'show_if_external'],
            'priority' => 72,
        ];

        return $tabs;
    }

    public function render_product_panel(): void {
        if (! self::can_view_tab()) {
            return;
        }

        global $post;
        if (! $post instanceof \WP_Post || $post->post_type !== 'product') {
            return;
        }

        $product_id = (int) $post->ID;
        if ($product_id <= 0) {
            return;
        }

        if ($this->is_product_variation_child($product_id)) {
            echo '<div id="eko_sampa_product_templates_panel" class="panel woocommerce_options_panel hidden">';
            echo '<p class="form-field" style="padding:12px 16px;">';
            echo esc_html__(
                'Template links are configured on the parent variable product.',
                'eko-sampa'
            );
            echo '</p></div>';

            return;
        }

        $service = new Eko_Sampa_Template_Product();
        $linked  = $service->get_for_product($product_id);
        $linked_ids = [];
        foreach ($linked as $row) {
            if (is_array($row)) {
                $linked_ids[ (int) ( $row['template_id'] ?? 0 ) ] = true;
            }
        }

        $available = [];
        foreach ($service->list_linkable_templates() as $row) {
            if (! is_array($row)) {
                continue;
            }
            $tid = (int) ( $row['id'] ?? 0 );
            if ($tid > 0 && ! isset($linked_ids[ $tid ])) {
                $available[] = $row;
            }
        }

        $can_save = self::can_save_links();

        $view = EKO_SAMPA_PLUGIN_DIR . 'views/admin/wc-product-templates-panel.php';
        if (! is_readable($view)) {
            return;
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- template vars.
        $eko_sampa_wc_product_id = $product_id;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $eko_sampa_wc_linked     = $linked;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $eko_sampa_wc_available  = $available;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $eko_sampa_wc_can_save   = $can_save;

        require $view;
    }

    /**
     * @param int        $post_id Product ID.
     * @param \WP_Post|null $post  Post object (WC 8+).
     */
    public function save_product_meta(int $post_id, $post = null): void {
        unset($post);

        if (! self::can_save_links()) {
            return;
        }

        if (! isset($_POST['woocommerce_meta_nonce'])
            || ! wp_verify_nonce(
                sanitize_text_field(wp_unslash((string) $_POST['woocommerce_meta_nonce'])),
                'woocommerce_save_data'
            )) {
            return;
        }

        $product_id = absint($post_id);
        if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
            return;
        }

        if ($this->is_product_variation_child($product_id)) {
            return;
        }

        if (! current_user_can('edit_product', $product_id)) {
            return;
        }

        $links = $this->parse_links_from_post();
        if ($links instanceof \WP_Error) {
            return;
        }

        $result = ( new Eko_Sampa_Template_Product() )->sync_for_product($product_id, $links);
        if ($result instanceof \WP_Error) {
            /**
             * Fires when WC product template sync fails (optional logging).
             *
             * @param \WP_Error $result     Error object.
             * @param int       $product_id WooCommerce product ID.
             */
            do_action('eko_sampa_wc_product_templates_sync_failed', $result, $product_id);
        }
    }

    /**
     * @return array<int, array{template_id: int, priority: int, is_default: bool}>|\WP_Error
     */
    private function parse_links_from_post() {
        $linked_raw = isset($_POST['eko_sampa_tpl_link']) && is_array($_POST['eko_sampa_tpl_link'])
            ? wp_unslash($_POST['eko_sampa_tpl_link'])
            : [];
        $prio_raw   = isset($_POST['eko_sampa_tpl_priority']) && is_array($_POST['eko_sampa_tpl_priority'])
            ? wp_unslash($_POST['eko_sampa_tpl_priority'])
            : [];
        $default_id = isset($_POST['eko_sampa_tpl_default'])
            ? absint((int) wp_unslash((string) $_POST['eko_sampa_tpl_default']))
            : 0;

        $links = [];
        foreach ($linked_raw as $tid_key => $flag) {
            $tid = absint((int) $tid_key);
            if ($tid <= 0 || empty($flag)) {
                continue;
            }
            $priority = isset($prio_raw[ $tid ]) ? absint((int) $prio_raw[ $tid ]) : 0;
            $links[]  = [
                'template_id' => $tid,
                'priority'    => $priority,
                'is_default'  => ( $default_id === $tid ),
            ];
        }

        if ($default_id > 0) {
            $found_default = false;
            foreach ($links as $link) {
                if ((int) $link['template_id'] === $default_id) {
                    $found_default = true;
                    break;
                }
            }
            if (! $found_default) {
                return new \WP_Error(
                    'eko_sampa_default_not_linked',
                    __('Default template must be among linked templates.', 'eko-sampa')
                );
            }
        }

        return $links;
    }

    private function is_product_variation_child(int $product_id): bool {
        return get_post_type($product_id) === 'product_variation';
    }
}
