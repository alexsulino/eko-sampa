<?php
/**
 * WC modal iframe: minimal chrome around the existing editor canvas.
 *
 * @package Eko_Sampa
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

$product_id = Eko_Sampa_Customizer_Service::embed_query_product_id();

?>
<div class="eko-wc-editor-embed flex min-h-screen flex-col bg-slate-100">
    <div class="eko-wc-editor-embed__bar flex shrink-0 items-center justify-between border-b border-slate-200 bg-white px-4 py-2 text-sm text-slate-600">
        <span><?php echo esc_html__('Personalização do produto', 'eko-sampa'); ?></span>
        <?php if ($product_id > 0) : ?>
            <span class="text-xs text-slate-400">#<?php echo esc_html((string) $product_id); ?></span>
        <?php endif; ?>
    </div>
    <div class="flex min-h-0 flex-1 flex-col">
        <?php
        $GLOBALS['eko_sampa_editor_embedded'] = true;
        require EKO_SAMPA_PLUGIN_DIR . 'views/editor-canvas.php';
        unset($GLOBALS['eko_sampa_editor_embedded']);
        ?>
    </div>
</div>
<?php
$bridge_rel = 'assets/js/wc-editor-sync-bridge.js';
$bridge_abs = EKO_SAMPA_PLUGIN_DIR . $bridge_rel;
if (is_readable($bridge_abs)) {
    $bridge_url = EKO_SAMPA_PLUGIN_URL . $bridge_rel;
    $ver        = defined('EKO_SAMPA_VERSION') ? EKO_SAMPA_VERSION : '1';
    echo '<script src="' . esc_url($bridge_url) . '?ver=' . esc_attr($ver) . '"></script>';
}
?>
