<?php
/**
 * WooCommerce storefront personalization: session fork + snapshot persistence.
 *
 * @package Eko_Sampa
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * WC-specific session lifecycle (does not alter public catalog fork rules).
 */
final class Eko_Sampa_Customizer_Service {

    private const TRANSIENT_WC_SESSION_META_PREFIX = 'eko_sampa_wc_sess_meta_';

    private const TRANSIENT_FORK_DEBOUNCE_PREFIX = 'eko_sampa_wc_fork_';

    private const TRANSIENT_FORK_HOUR_PREFIX = 'eko_sampa_wc_fork_h_';

    private const TRANSIENT_WC_TPL_LIST_PREFIX = 'eko_sampa_wc_tpl_list_';

    private const WC_TPL_LIST_MAX_PER_MINUTE = 30;

    private const CUSTOMIZATION_SCHEMA_VERSION = 1;

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list_templates_for_product(int $product_id): array {
        $product_id = Eko_Sampa_Template_Product::resolve_catalog_product_id($product_id);
        if (! $this->wc_product_visible($product_id)) {
            return [];
        }

        $links = ( new Eko_Sampa_Template_Product() )->get_templates_by_product($product_id);
        $out   = [];
        foreach ($links as $row) {
            if (! is_array($row)) {
                continue;
            }
            $tid = (int) ( $row['template_id'] ?? 0 );
            if ($tid <= 0) {
                continue;
            }
            $thumb = Eko_Sampa_Template_Thumbnail::exists($tid)
                ? Eko_Sampa_Template_Thumbnail::public_url($tid, Eko_Sampa_Template_Thumbnail::file_version($tid))
                : '';
            $out[] = [
                'template_id'            => $tid,
                'nome'                   => (string) ( $row['nome'] ?? '' ),
                'categoria'              => (string) ( $row['categoria'] ?? '' ),
                'template_type'          => (string) ( $row['template_type'] ?? '' ),
                'allow_personalization'  => (int) ( $row['allow_personalization'] ?? 1 ),
                'priority'               => (int) ( $row['priority'] ?? 0 ),
                'is_default'             => ! empty($row['is_default']),
                'thumbnail_url'          => $thumb !== '' ? $thumb : null,
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function start_product_session(int $product_id, array $body = []) {
        $product_id = Eko_Sampa_Template_Product::resolve_catalog_product_id($product_id);
        if (! $this->wc_product_visible($product_id)) {
            return new \WP_Error('eko_sampa_not_found', __('Product not found.', 'eko-sampa'), ['status' => 404]);
        }

        if (! empty($body['finalize'])) {
            return $this->finalize_product_session($product_id, $body);
        }

        $source_id = isset($body['template_id']) ? absint((int) $body['template_id']) : 0;
        if ($source_id <= 0) {
            return new \WP_Error('eko_sampa_invalid', __('template_id is required.', 'eko-sampa'), ['status' => 400]);
        }

        if (! ( new Eko_Sampa_Template_Product() )->is_template_linked_to_product($product_id, $source_id)) {
            return new \WP_Error(
                'eko_sampa_template_unlinked',
                __('Template is not linked to this product.', 'eko-sampa'),
                ['status' => 403]
            );
        }

        $tpl = new Eko_Sampa_Template();
        $src = $tpl->get_row_by_id($source_id);
        if (! $this->can_fork_wc_source($src)) {
            return new \WP_Error(
                'eko_sampa_session_fork_failed',
                __('Could not start a personalization session for this template.', 'eko-sampa'),
                ['status' => 403, 'failure_reason' => 'fork_not_allowed']
            );
        }

        $reuse = isset($body['reuse']) && is_array($body['reuse']) ? $body['reuse'] : [];
        $reuse_tid = isset($reuse['session_template_id']) ? absint((int) $reuse['session_template_id']) : 0;
        $reuse_tok = isset($reuse['session_token']) ? preg_replace('/[^a-f0-9]/i', '', (string) $reuse['session_token']) : '';
        if ($reuse_tid > 0 && $reuse_tok !== '') {
            $reuse_row = $this->try_reuse_wc_session($product_id, $source_id, $reuse_tid, $reuse_tok);
            if (is_array($reuse_row)) {
                return $this->session_start_response($product_id, $source_id, $reuse_row, true);
            }
        }

        $guard = $this->guard_wc_session_fork($product_id, $source_id);
        if ($guard instanceof \WP_Error) {
            return $guard;
        }

        $try = $this->fork_session_from_source($source_id, $product_id);
        if (empty($try['success'])) {
            $reason = (string) ( $try['failure_reason'] ?? '' );
            $status = $reason === 'fork_not_allowed' ? 403 : 400;

            return new \WP_Error(
                'eko_sampa_session_fork_failed',
                __('Could not start a personalization session for this template.', 'eko-sampa'),
                ['status' => $status, 'failure_reason' => $reason]
            );
        }

        $new_id = (int) ( $try['id'] ?? 0 );
        $row    = $tpl->get_row_by_id($new_id);
        if (! is_array($row)) {
            return new \WP_Error(
                'eko_sampa_session_reload_failed',
                __('Session was created but could not be reloaded.', 'eko-sampa'),
                ['status' => 500]
            );
        }

        $this->record_fork_hour_usage();

        return $this->session_start_response($product_id, $source_id, $row, false);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return \WP_REST_Response|\WP_Error
     */
    private function finalize_product_session(int $product_id, array $body) {
        $product_id = Eko_Sampa_Template_Product::resolve_catalog_product_id($product_id);
        $session_id = isset($body['session_template_id']) ? absint((int) $body['session_template_id']) : 0;
        $token      = isset($body['session_token']) ? preg_replace('/[^a-f0-9]/i', '', (string) $body['session_token']) : '';
        if ($session_id <= 0 || $token === '') {
            return new \WP_Error(
                'eko_sampa_session_invalid',
                __('session_template_id and session_token are required.', 'eko-sampa'),
                ['status' => 400]
            );
        }

        $valid = $this->validate_session_for_finalize($product_id, $session_id, $token);
        if ($valid instanceof \WP_Error) {
            return $valid;
        }

        $snap = $this->persist_session_snapshot($product_id, $session_id, $token);
        if ($snap instanceof \WP_Error) {
            return $snap;
        }

        return new \WP_REST_Response($snap, 200);
    }

    /**
     * Persist customization state to uploads/eko-sampa/sessions/{token}/ and WC session reference.
     *
     * @return array<string, mixed>|\WP_Error
     */
    public function persist_session_snapshot(int $product_id, int $session_template_id, string $session_token) {
        $product_id          = Eko_Sampa_Template_Product::resolve_catalog_product_id($product_id);
        $session_template_id = absint($session_template_id);
        $session_token       = Eko_Sampa_Storage_Manager::sanitize_session_token($session_token);
        if ($product_id <= 0 || $session_template_id <= 0 || $session_token === '') {
            return new \WP_Error('eko_sampa_session_invalid', __('Invalid session.', 'eko-sampa'), ['status' => 400]);
        }

        $valid = $this->validate_session_for_finalize($product_id, $session_template_id, $session_token);
        if ($valid instanceof \WP_Error) {
            return $valid;
        }

        $tpl = new Eko_Sampa_Template();
        $row = $tpl->get_row_by_id($session_template_id);
        if (! is_array($row)) {
            return new \WP_Error('eko_sampa_session_invalid', __('Not found.', 'eko-sampa'), ['status' => 404]);
        }

        $source_id = (int) ( $row['parent_template_id'] ?? 0 );

        $json_data = $row['json_data'] ?? null;
        if (is_string($json_data)) {
            $decoded = json_decode($json_data, true);
            $json_data = is_array($decoded) ? $decoded : null;
        }

        if (! Eko_Sampa_Storage_Manager::ensure_session_dir($session_token)) {
            return new \WP_Error('eko_sampa_storage', __('Could not prepare session storage.', 'eko-sampa'), ['status' => 500]);
        }

        $payload = [
            'schema_version'       => self::CUSTOMIZATION_SCHEMA_VERSION,
            'source_template_id' => $source_id,
            'wc_product_id'      => $product_id,
            'session_template_id'=> $session_template_id,
            'session_token'      => $session_token,
            'persisted_at_gmt'   => gmdate('Y-m-d H:i:s'),
            'json_data'          => $json_data,
        ];

        $dest = Eko_Sampa_Storage_Manager::session_customization_json_abs($session_token);
        if ($dest === '' || true !== Eko_Sampa_Storage_Manager::safe_path_guard($dest, 'write', true)) {
            return new \WP_Error('eko_sampa_storage', __('Session path rejected.', 'eko-sampa'), ['status' => 500]);
        }

        $encoded = wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (! is_string($encoded)) {
            return new \WP_Error('eko_sampa_encode', __('Could not encode customization.', 'eko-sampa'), ['status' => 500]);
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        if (false === file_put_contents($dest, $encoded)) {
            return new \WP_Error('eko_sampa_storage', __('Could not write customization snapshot.', 'eko-sampa'), ['status' => 500]);
        }

        $ref = [
            'source_template_id'  => $source_id,
            'wc_product_id'       => $product_id,
            'session_template_id' => $session_template_id,
            'session_token'       => $session_token,
            'persisted_at_gmt'    => $payload['persisted_at_gmt'],
        ];

        if (function_exists('WC') && WC()->session) {
            WC()->session->set('eko_sampa_personalization_' . $product_id, $ref);
        }

        /**
         * Fires after a WC storefront personalization snapshot is persisted (pre-cart).
         *
         * @param array<string, mixed> $ref Snapshot reference.
         */
        do_action('eko_sampa_wc_personalization_persisted', $ref);

        return [
            'ok'                  => true,
            'wc_product_id'       => $product_id,
            'source_template_id'  => $source_id,
            'session_template_id' => $session_template_id,
            'session_token'       => $session_token,
            'storage_relative'    => Eko_Sampa_Storage_Manager::relative_from_abs($dest),
        ];
    }

    /**
     * @param array<string, mixed>|null $row
     */
    public function can_fork_wc_source(?array $row): bool {
        if (! is_array($row)) {
            return false;
        }
        if (Eko_Sampa_Template_Derivation::normalize_type($row) === Eko_Sampa_Template_Derivation::TYPE_SESSION) {
            return false;
        }

        $type = Eko_Sampa_Template_Derivation::normalize_type($row);
        if (! in_array($type, [Eko_Sampa_Template_Derivation::TYPE_MASTER, Eko_Sampa_Template_Derivation::TYPE_USER], true)) {
            return false;
        }

        return (int) ( $row['allow_personalization'] ?? 0 ) === 1;
    }

    public static function embed_requested(): bool {
        if (! isset($_GET['eko_wc_embed'])) {
            return false;
        }

        return in_array((string) wp_unslash((string) $_GET['eko_wc_embed']), ['1', 'true', 'yes'], true);
    }

    public static function embed_query_product_id(): int {
        if (! self::embed_requested() || ! isset($_GET['product_id'])) {
            return 0;
        }

        return Eko_Sampa_Template_Product::resolve_catalog_product_id(absint((int) $_GET['product_id']));
    }

    public static function embed_session_row_valid(): bool {
        if (! self::embed_requested()) {
            return false;
        }
        $tid = isset($_GET['template_id']) ? absint((int) $_GET['template_id']) : 0;
        $tok = isset($_GET['session_token'])
            ? preg_replace('/[^a-f0-9]/i', '', sanitize_text_field(wp_unslash((string) $_GET['session_token'])))
            : '';
        if ($tid <= 0 || $tok === '') {
            return false;
        }

        $row = ( new Eko_Sampa_Template() )->get_row_by_id($tid);
        if (! Eko_Sampa_Template_Derivation::request_can_use_session_row($row, $tok)) {
            return false;
        }

        if (! self::instance()->session_row_matches_catalog_product($row, self::embed_query_product_id())) {
            return false;
        }

        return true;
    }

    public static function embed_session_stale(): bool {
        if (! self::embed_requested()) {
            return false;
        }
        $tid = isset($_GET['template_id']) ? absint((int) $_GET['template_id']) : 0;
        $tok = isset($_GET['session_token'])
            ? preg_replace('/[^a-f0-9]/i', '', sanitize_text_field(wp_unslash((string) $_GET['session_token'])))
            : '';
        if ($tid <= 0 || $tok === '') {
            return false;
        }
        if (self::embed_session_row_valid()) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function try_reuse_wc_session(int $product_id, int $source_id, int $session_id, string $token): ?array {
        $product_id = Eko_Sampa_Template_Product::resolve_catalog_product_id($product_id);
        $tpl = new Eko_Sampa_Template();
        $row = $tpl->get_row_by_id($session_id);
        if (! Eko_Sampa_Template_Derivation::request_can_use_session_row($row, $token)) {
            return null;
        }
        if (! is_array($row) || (int) ( $row['parent_template_id'] ?? 0 ) !== $source_id) {
            return null;
        }

        if (! $this->session_row_matches_catalog_product($row, $product_id)) {
            return null;
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row Session template row.
     */
    private function session_start_response(int $product_id, int $source_id, array $row, bool $reused): \WP_REST_Response {
        $session_id = (int) ( $row['id'] ?? 0 );
        $token      = (string) ( $row['session_token'] ?? '' );
        $out        = Eko_Sampa_Template_Thumbnail::enrich_row_for_public_catalog($row);
        unset($out['json_data']);
        $out['session_token'] = $token;
        $out['reused']        = $reused;
        $out['wc_product_id'] = $product_id;
        $out['derivation']    = [
            'parent_template_id' => $source_id,
            'editor_query'       => [
                'template_id'   => $session_id,
                'session_token' => $token,
                'eko_wc_embed'  => '1',
                'product_id'    => $product_id,
            ],
        ];

        return new \WP_REST_Response($out, $reused ? 200 : 201);
    }

    /**
     * @return array<string, mixed> Same shape as {@see Eko_Sampa_Template::try_create()}.
     */
    private function fork_session_from_source(int $source_id, int $wc_product_id): array {
        $wc_product_id = Eko_Sampa_Template_Product::resolve_catalog_product_id($wc_product_id);
        $tpl = new Eko_Sampa_Template();
        $src = $tpl->get_row_by_id($source_id);
        if (! $this->can_fork_wc_source($src)) {
            return [
                'success'        => false,
                'failure_reason' => 'fork_not_allowed',
            ];
        }

        $bounds = Eko_Sampa_Template_Derivation::expires_bounds_for_new_session();
        if (! is_array($bounds)) {
            return [
                'success'        => false,
                'failure_reason' => 'session_bounds_failed',
            ];
        }

        $nome_base = (string) ( $src['nome'] ?? '' );
        $suffix    = ' — ' . __('Working session', 'eko-sampa');
        $nome      = $nome_base . $suffix;
        $max       = Eko_Sampa_Template::NOME_MAX_CHARS;
        $len       = function_exists('mb_strlen')
            ? mb_strlen($nome, 'UTF-8')
            : strlen($nome);
        if ($len > $max) {
            $suffix_len = function_exists('mb_strlen')
                ? mb_strlen($suffix, 'UTF-8')
                : strlen($suffix);
            $cut = $max - $suffix_len;
            if ($cut < 1) {
                $cut = 1;
            }
            $nome = ( function_exists('mb_substr')
                ? mb_substr($nome_base, 0, $cut, 'UTF-8')
                : substr($nome_base, 0, $cut) ) . $suffix;
        }

        $sess_tok = Eko_Sampa_Template_Derivation::new_session_token();

        $payload = [
            '_eko_internal_session_insert' => true,
            'user_id'                      => 0,
            'nome'                         => $nome,
            'categoria'                    => (string) ( $src['categoria'] ?? '' ),
            'descricao'                    => (string) ( $src['descricao'] ?? '' ),
            'client_id'                    => 0,
            // WC personalization session context only.
            // Does not represent product-template relation.
            // Source of truth remains wp_eko_sampa_template_products.
            'product_id'                   => $wc_product_id,
            'service_id'                   => (int) ( $src['service_id'] ?? 0 ),
            'width_mm'                     => (int) ( $src['width_mm'] ?? 0 ),
            'height_mm'                    => (int) ( $src['height_mm'] ?? 0 ),
            'preview_image'                => '',
            'json_data'                    => $src['json_data'] ?? null,
            'template_type'                => Eko_Sampa_Template_Derivation::TYPE_SESSION,
            'parent_template_id'           => $source_id,
            'session_token'                => $sess_tok,
            'session_fingerprint'          => Eko_Sampa_Template_Derivation::compute_session_fingerprint($sess_tok),
            'session_lifecycle'            => Eko_Sampa_Template_Derivation::LIFECYCLE_ACTIVE,
            'expires_at'                   => (string) ( $bounds['expires_gmt'] ?? '' ),
            'last_activity_at'             => (string) ( $bounds['created_mysql'] ?? '' ),
            'saved_from_session_id'        => 0,
            'allow_personalization'        => 1,
            'is_public'                    => 0,
            'is_public_catalog'            => 0,
            'is_user_shareable'            => 0,
            'is_marketplace_item'          => 0,
        ];

        $try = $tpl->try_create($payload, false);
        if (empty($try['success'])) {
            return $try;
        }

        $new_id = (int) ( $try['id'] ?? 0 );
        if ($new_id > 0) {
            Eko_Sampa_Template_Thumbnail::copy($source_id, $new_id);
            $this->remember_wc_session_meta($new_id, $wc_product_id, $source_id, $sess_tok);
        }

        return $try;
    }

    /**
     * @return true|\WP_Error
     */
    private function guard_wc_session_fork(int $product_id, int $source_template_id): bool|\WP_Error {
        unset($product_id, $source_template_id);

        $client = $this->request_client_key();
        $key    = self::TRANSIENT_FORK_DEBOUNCE_PREFIX . $client;
        if (get_transient($key)) {
            return new \WP_Error(
                'eko_sampa_rate_limited',
                __('Please wait a moment before starting another session.', 'eko-sampa'),
                ['status' => 429]
            );
        }

        $debounce = max(5, min(120, (int) get_option(Eko_Sampa_Public_Experience::OPT_FORK_DEBOUNCE_SEC, 25)));
        set_transient($key, '1', $debounce);

        $hour_key = self::TRANSIENT_FORK_HOUR_PREFIX . $client;
        $n        = (int) get_transient($hour_key);
        $max_hour = max(3, min(120, (int) get_option(Eko_Sampa_Public_Experience::OPT_FORK_MAX_PER_HOUR, 15)));
        if ($n >= $max_hour) {
            return new \WP_Error(
                'eko_sampa_guest_quota',
                __('Too many sessions started from this network. Try again later.', 'eko-sampa'),
                ['status' => 429]
            );
        }

        return true;
    }

    private function record_fork_hour_usage(): void {
        $hour_key = self::TRANSIENT_FORK_HOUR_PREFIX . $this->request_client_key();
        $n        = (int) get_transient($hour_key);
        set_transient($hour_key, (string) ( $n + 1 ), HOUR_IN_SECONDS);
    }

    private function request_client_key(): string {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '0';
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr(sha1((string) wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 12) : 'na';

        return substr(sha1($ip . '|' . $ua), 0, 32);
    }

    private function wc_product_visible(int $product_id): bool {
        $product_id = Eko_Sampa_Template_Product::resolve_catalog_product_id($product_id);
        if ($product_id <= 0 || ! function_exists('wc_get_product')) {
            return false;
        }
        $product = wc_get_product($product_id);
        if (! $product instanceof \WC_Product) {
            return false;
        }

        if (! $product->exists() || ! $product->is_visible()) {
            return false;
        }

        $post = get_post($product_id);

        return $post instanceof \WP_Post && $post->post_status === 'publish';
    }

    /**
     * Published + visible WooCommerce product (storefront catalog resolution applied).
     */
    public function is_storefront_product_available(int $product_id): bool {
        return $this->wc_product_visible($product_id);
    }

    /**
     * Light rate limit for public GET /wc/products/{id}/templates.
     *
     * @return true|\WP_Error
     */
    public function guard_wc_templates_list_request() {
        $key = self::TRANSIENT_WC_TPL_LIST_PREFIX . $this->request_client_key();
        $n   = (int) get_transient($key);
        if ($n >= self::WC_TPL_LIST_MAX_PER_MINUTE) {
            return new \WP_Error(
                'eko_sampa_rate_limited',
                __('Too many requests. Try again in a moment.', 'eko-sampa'),
                ['status' => 429]
            );
        }

        set_transient($key, (string) ( $n + 1 ), MINUTE_IN_SECONDS);

        return true;
    }

    /**
     * @return true|\WP_Error
     */
    public function validate_session_for_finalize(int $product_id, int $session_template_id, string $session_token) {
        $product_id          = Eko_Sampa_Template_Product::resolve_catalog_product_id($product_id);
        $session_template_id = absint($session_template_id);
        $session_token       = Eko_Sampa_Storage_Manager::sanitize_session_token($session_token);

        if ($product_id <= 0 || $session_template_id <= 0 || $session_token === '') {
            return new \WP_Error(
                'eko_sampa_session_invalid',
                __('Invalid session.', 'eko-sampa'),
                ['status' => 400]
            );
        }

        if (! $this->wc_product_visible($product_id)) {
            return new \WP_Error('eko_sampa_not_found', __('Product not found.', 'eko-sampa'), ['status' => 404]);
        }

        $tpl = new Eko_Sampa_Template();
        $row = $tpl->get_row_by_id($session_template_id);
        if (! is_array($row)) {
            return new \WP_Error(
                'eko_sampa_session_invalid',
                __('Session not found.', 'eko-sampa'),
                ['status' => 404]
            );
        }

        if (! Eko_Sampa_Template_Derivation::is_session_row($row)) {
            return new \WP_Error(
                'eko_sampa_session_invalid',
                __('Invalid session type.', 'eko-sampa'),
                ['status' => 403]
            );
        }

        if (! Eko_Sampa_Template_Derivation::session_is_usable($row)) {
            return new \WP_Error(
                'eko_sampa_session_expired',
                __('This personalization session has expired.', 'eko-sampa'),
                ['status' => 410]
            );
        }

        if (! Eko_Sampa_Template_Derivation::session_lifecycle_allows_api($row)) {
            return new \WP_Error(
                'eko_sampa_session_expired',
                __('This personalization session is no longer active.', 'eko-sampa'),
                ['status' => 410]
            );
        }

        if (! Eko_Sampa_Template_Derivation::session_token_matches($row, $session_token)) {
            return new \WP_Error(
                'eko_sampa_session_invalid',
                __('Invalid session token.', 'eko-sampa'),
                ['status' => 403]
            );
        }

        if (! Eko_Sampa_Template_Derivation::session_fingerprint_matches($row)) {
            return new \WP_Error(
                'eko_sampa_session_invalid',
                __('Session cannot be used from this browser.', 'eko-sampa'),
                ['status' => 403]
            );
        }

        if (! $this->session_row_matches_catalog_product($row, $product_id)) {
            return new \WP_Error(
                'eko_sampa_session_ownership',
                __('Session does not belong to this product.', 'eko-sampa'),
                ['status' => 403]
            );
        }

        $source_id = (int) ( $row['parent_template_id'] ?? 0 );
        if ($source_id <= 0 || ! ( new Eko_Sampa_Template_Product() )->is_template_linked_to_product($product_id, $source_id)) {
            return new \WP_Error(
                'eko_sampa_template_unlinked',
                __('Template is no longer linked to this product.', 'eko-sampa'),
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private function session_row_matches_catalog_product(?array $row, int $catalog_product_id): bool {
        $catalog_product_id = Eko_Sampa_Template_Product::resolve_catalog_product_id($catalog_product_id);
        if ($catalog_product_id <= 0 || ! is_array($row)) {
            return false;
        }

        $row_product_id = (int) ( $row['product_id'] ?? 0 );
        if ($row_product_id > 0) {
            return $row_product_id === $catalog_product_id;
        }

        $session_id = (int) ( $row['id'] ?? 0 );
        if ($session_id <= 0) {
            return false;
        }

        $meta = $this->get_wc_session_meta($session_id);
        if (is_array($meta) && (int) ( $meta['wc_product_id'] ?? 0 ) === $catalog_product_id) {
            return true;
        }

        return false;
    }

    private function remember_wc_session_meta(int $session_template_id, int $wc_product_id, int $source_template_id, string $session_token): void {
        $wc_product_id = Eko_Sampa_Template_Product::resolve_catalog_product_id($wc_product_id);
        $ttl = Eko_Sampa_Template_Derivation::session_ttl_hours() * HOUR_IN_SECONDS;
        set_transient(
            self::TRANSIENT_WC_SESSION_META_PREFIX . $session_template_id,
            [
                'wc_product_id'       => $wc_product_id,
                'source_template_id'  => $source_template_id,
                'session_token'       => Eko_Sampa_Storage_Manager::sanitize_session_token($session_token),
            ],
            $ttl
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function get_wc_session_meta(int $session_template_id): ?array {
        $session_template_id = absint($session_template_id);
        if ($session_template_id <= 0) {
            return null;
        }
        $meta = get_transient(self::TRANSIENT_WC_SESSION_META_PREFIX . $session_template_id);

        return is_array($meta) ? $meta : null;
    }
}
