<?php
/**
 * Product ↔ template junction (wp_eko_sampa_template_products).
 *
 * @package Eko_Sampa
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * N:N links between WooCommerce products and Eko templates (official source for storefront).
 */
final class Eko_Sampa_Template_Product {

    /**
     * Storefront catalog product: variation URLs resolve to the parent variable product.
     */
    public static function resolve_catalog_product_id(int $product_id): int {
        $product_id = absint($product_id);
        if ($product_id <= 0 || ! function_exists('wc_get_product')) {
            return 0;
        }

        $product = wc_get_product($product_id);
        if (! $product instanceof \WC_Product) {
            return 0;
        }

        if ($product->is_type('variation')) {
            $parent = (int) $product->get_parent_id();

            return $parent > 0 ? $parent : $product_id;
        }

        return $product_id;
    }

    private function table(): string {
        global $wpdb;

        return $wpdb->prefix . 'eko_sampa_template_products';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_for_product(int $product_id): array {
        $product_id = self::resolve_catalog_product_id($product_id);
        if ($product_id <= 0 || ! $this->table_exists()) {
            return [];
        }

        global $wpdb;
        $links = $this->table();
        $tpl   = $wpdb->prefix . 'eko_sampa_templates';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $sql = "SELECT tp.id AS link_id, tp.template_id, tp.product_id, tp.priority, tp.is_default, tp.created_at,
                t.nome, t.categoria, t.template_type, t.allow_personalization
            FROM `{$links}` tp
            INNER JOIN `{$tpl}` t ON t.id = tp.template_id
            WHERE tp.product_id = %d
            ORDER BY tp.priority ASC, tp.id ASC";

        $rows = $wpdb->get_results($wpdb->prepare($sql, $product_id), ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Storefront entry point: linked templates for a WooCommerce product.
     *
     * @return array<int, array<string, mixed>>
     */
    public function get_templates_by_product(int $product_id): array {
        $product_id = self::resolve_catalog_product_id($product_id);
        if ($product_id <= 0) {
            return [];
        }

        $links = $this->get_for_product($product_id);
        $out   = [];
        foreach ($links as $row) {
            if (! is_array($row) || ! $this->is_linkable_template_row($row)) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Templates eligible for linking in admin (master/user, personalization allowed).
     *
     * @return array<int, array<string, mixed>>
     */
    public function list_linkable_templates(): array {
        $tpl  = new Eko_Sampa_Template();
        $rows = $tpl->list(
            [
                'limit'   => 500,
                'orderby' => 'nome',
                'order'   => 'ASC',
            ]
        );

        $out = [];
        foreach ($rows as $row) {
            if ($this->is_linkable_template_row($row)) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * Replace all links for a product (idempotent sync).
     *
     * @param array<int, array{template_id: int, priority?: int, is_default?: bool}> $links
     *
     * @return true|\WP_Error
     */
    public function sync_for_product(int $product_id, array $links): bool|\WP_Error {
        $product_id = absint($product_id);
        if ($product_id <= 0) {
            return new \WP_Error('eko_sampa_invalid_product', __('Invalid product.', 'eko-sampa'));
        }
        if (! $this->table_exists()) {
            return new \WP_Error('eko_sampa_schema', __('Template product links table is missing.', 'eko-sampa'));
        }

        $normalized = [];
        foreach ($links as $link) {
            if (! is_array($link)) {
                continue;
            }
            $tid = absint((int) ( $link['template_id'] ?? 0 ));
            if ($tid <= 0) {
                continue;
            }
            if (isset($normalized[ $tid ])) {
                return new \WP_Error(
                    'eko_sampa_duplicate_template',
                    __('Each template can only be linked once per product.', 'eko-sampa')
                );
            }
            if (! $this->template_exists_and_linkable($tid)) {
                return new \WP_Error(
                    'eko_sampa_invalid_template',
                    sprintf(
                        /* translators: %d: template ID. */
                        __('Template #%d is not available for linking.', 'eko-sampa'),
                        $tid
                    )
                );
            }
            $normalized[ $tid ] = [
                'template_id' => $tid,
                'priority'    => max(0, (int) ( $link['priority'] ?? 0 )),
                'is_default'  => ! empty($link['is_default']),
            ];
        }

        $default_id = 0;
        foreach ($normalized as $tid => $item) {
            if (! empty($item['is_default'])) {
                $default_id = $tid;
                break;
            }
        }
        if ($default_id === 0 && $normalized !== []) {
            $first        = reset($normalized);
            $default_id   = (int) ( $first['template_id'] ?? 0 );
        }
        foreach (array_keys($normalized) as $tid) {
            $normalized[ $tid ]['is_default'] = ( $tid === $default_id ) ? 1 : 0;
        }

        global $wpdb;
        $table = $this->table();
        $keep  = array_keys($normalized);

        if ($keep === []) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query($wpdb->prepare("DELETE FROM `{$table}` WHERE product_id = %d", $product_id));

            return true;
        }

        $placeholders = implode(',', array_fill(0, count($keep), '%d'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPlaceholder
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM `{$table}` WHERE product_id = %d AND template_id NOT IN ({$placeholders})",
                array_merge([$product_id], $keep)
            )
        );

        foreach ($normalized as $item) {
            $tid = (int) $item['template_id'];
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $existing = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM `{$table}` WHERE product_id = %d AND template_id = %d LIMIT 1",
                    $product_id,
                    $tid
                )
            );

            $row = [
                'product_id'  => $product_id,
                'template_id' => $tid,
                'priority'    => (int) $item['priority'],
                'is_default'  => (int) $item['is_default'],
            ];
            $fmt = ['%d', '%d', '%d', '%d'];

            if ($existing > 0) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update($table, $row, ['id' => $existing], $fmt, ['%d']);
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->insert($table, $row, $fmt);
            }
        }

        return true;
    }

    public function is_template_linked_to_product(int $product_id, int $template_id): bool {
        $product_id  = self::resolve_catalog_product_id($product_id);
        $template_id = absint($template_id);
        if ($product_id <= 0 || $template_id <= 0) {
            return false;
        }

        foreach ($this->get_for_product($product_id) as $row) {
            if (! is_array($row)) {
                continue;
            }
            if ((int) ( $row['template_id'] ?? 0 ) === $template_id && $this->is_linkable_template_row($row)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return true|\WP_Error
     */
    public function set_default(int $product_id, int $template_id): bool|\WP_Error {
        $product_id  = absint($product_id);
        $template_id = absint($template_id);
        if ($product_id <= 0 || $template_id <= 0 || ! $this->table_exists()) {
            return new \WP_Error('eko_sampa_invalid', __('Invalid product or template.', 'eko-sampa'));
        }

        global $wpdb;
        $table = $this->table();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $link_id = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM `{$table}` WHERE product_id = %d AND template_id = %d LIMIT 1",
                $product_id,
                $template_id
            )
        );
        if ($link_id <= 0) {
            return new \WP_Error('eko_sampa_not_linked', __('Template is not linked to this product.', 'eko-sampa'));
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare("UPDATE `{$table}` SET is_default = 0 WHERE product_id = %d", $product_id));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update($table, ['is_default' => 1], ['id' => $link_id], ['%d'], ['%d']);

        return true;
    }

    /**
     * @return true|\WP_Error
     */
    public function remove_link(int $product_id, int $template_id): bool|\WP_Error {
        $product_id  = absint($product_id);
        $template_id = absint($template_id);
        if ($product_id <= 0 || $template_id <= 0 || ! $this->table_exists()) {
            return new \WP_Error('eko_sampa_invalid', __('Invalid product or template.', 'eko-sampa'));
        }

        global $wpdb;
        $table = $this->table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $deleted = $wpdb->delete(
            $table,
            [
                'product_id'  => $product_id,
                'template_id' => $template_id,
            ],
            ['%d', '%d']
        );

        if ($deleted === false) {
            return new \WP_Error('eko_sampa_delete_failed', __('Could not remove template link.', 'eko-sampa'));
        }

        if ($deleted > 0) {
            $remaining = $this->get_for_product($product_id);
            if ($remaining !== [] && ! $this->product_has_default($product_id)) {
                $first = $remaining[0];
                $this->set_default($product_id, (int) ( $first['template_id'] ?? 0 ));
            }
        }

        return true;
    }

    private function product_has_default(int $product_id): bool {
        global $wpdb;
        $table = $this->table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $n = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table}` WHERE product_id = %d AND is_default = 1",
                $product_id
            )
        );

        return $n > 0;
    }

    private function table_exists(): bool {
        return ( new Eko_Sampa_Database() )->table_exists_for_suffix('eko_sampa_template_products');
    }

    private function template_exists_and_linkable(int $template_id): bool {
        $row = ( new Eko_Sampa_Template() )->get_row_by_id($template_id);

        return $this->is_linkable_template_row($row);
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private function is_linkable_template_row(?array $row): bool {
        if (! is_array($row)) {
            return false;
        }

        $type = strtolower(trim((string) ( $row['template_type'] ?? Eko_Sampa_Template_Derivation::TYPE_USER )));
        if ($type === Eko_Sampa_Template_Derivation::TYPE_SESSION) {
            return false;
        }
        if (! in_array(
            $type,
            [Eko_Sampa_Template_Derivation::TYPE_MASTER, Eko_Sampa_Template_Derivation::TYPE_USER],
            true
        )) {
            return false;
        }

        if (array_key_exists('allow_personalization', $row) && (int) ( $row['allow_personalization'] ?? 0 ) !== 1) {
            return false;
        }

        return true;
    }
}
