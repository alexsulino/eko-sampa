<?php
/**
 * WooCommerce product tab: link Eko templates to a product.
 *
 * @package Eko_Sampa
 *
 * @var int   $eko_sampa_wc_product_id
 * @var array $eko_sampa_wc_linked
 * @var array $eko_sampa_wc_available
 * @var bool  $eko_sampa_wc_can_save
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

$product_id = isset($eko_sampa_wc_product_id) ? (int) $eko_sampa_wc_product_id : 0;
$linked     = isset($eko_sampa_wc_linked) && is_array($eko_sampa_wc_linked) ? $eko_sampa_wc_linked : [];
$available  = isset($eko_sampa_wc_available) && is_array($eko_sampa_wc_available) ? $eko_sampa_wc_available : [];
$can_save   = ! empty($eko_sampa_wc_can_save);
$disabled   = $can_save ? '' : ' disabled="disabled"';

?>
<div id="eko_sampa_product_templates_panel" class="panel woocommerce_options_panel hidden eko-sampa-wc-product-templates">
    <div class="eko-sampa-wc-product-templates__intro" style="padding:12px 16px 0;">
        <p class="description">
            <?php echo esc_html__(
                'Link reusable Eko Sampa templates to this product. Customers will choose from linked templates when personalizing (storefront in a future phase).',
                'eko-sampa'
            ); ?>
        </p>
        <?php if (! $can_save) : ?>
            <p class="description" style="color:#b45309;">
                <?php echo esc_html__(
                    'You can view links here. Saving changes requires Eko Sampa template administration capability.',
                    'eko-sampa'
                ); ?>
            </p>
        <?php endif; ?>
    </div>

    <?php if ($linked !== []) : ?>
        <div class="eko-sampa-wc-product-templates__section" style="padding:8px 16px;">
            <h4 style="margin:12px 0 8px;"><?php echo esc_html__('Linked templates', 'eko-sampa'); ?></h4>
            <table class="widefat striped eko-sampa-wc-templates-table" style="max-width:720px;">
                <thead>
                    <tr>
                        <th scope="col" style="width:2.5rem;"><?php echo esc_html__('Link', 'eko-sampa'); ?></th>
                        <th scope="col"><?php echo esc_html__('Template', 'eko-sampa'); ?></th>
                        <th scope="col" style="width:7rem;"><?php echo esc_html__('Priority', 'eko-sampa'); ?></th>
                        <th scope="col" style="width:7rem;"><?php echo esc_html__('Default', 'eko-sampa'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($linked as $row) :
                        if (! is_array($row)) {
                            continue;
                        }
                        $tid      = (int) ( $row['template_id'] ?? 0 );
                        $nome     = (string) ( $row['nome'] ?? '' );
                        $priority = (int) ( $row['priority'] ?? 0 );
                        $is_def   = (int) ( $row['is_default'] ?? 0 ) === 1;
                        if ($tid <= 0) {
                            continue;
                        }
                        ?>
                        <tr>
                            <td>
                                <input
                                    type="checkbox"
                                    name="eko_sampa_tpl_link[<?php echo esc_attr((string) $tid); ?>]"
                                    value="1"
                                    checked="checked"
                                    <?php echo $disabled; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                />
                            </td>
                            <td>
                                <strong><?php echo esc_html($nome !== '' ? $nome : sprintf(__('Template #%d', 'eko-sampa'), $tid)); ?></strong>
                                <span class="description">#<?php echo esc_html((string) $tid); ?></span>
                            </td>
                            <td>
                                <input
                                    type="number"
                                    class="small-text"
                                    name="eko_sampa_tpl_priority[<?php echo esc_attr((string) $tid); ?>]"
                                    value="<?php echo esc_attr((string) $priority); ?>"
                                    min="0"
                                    step="1"
                                    <?php echo $disabled; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                />
                            </td>
                            <td>
                                <label>
                                    <input
                                        type="radio"
                                        name="eko_sampa_tpl_default"
                                        value="<?php echo esc_attr((string) $tid); ?>"
                                        <?php checked($is_def); ?>
                                        <?php echo $disabled; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    />
                                    <?php echo esc_html__('Default', 'eko-sampa'); ?>
                                </label>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else : ?>
        <p style="padding:8px 16px;" class="description">
            <?php echo esc_html__('No templates linked yet. Select templates below and update the product.', 'eko-sampa'); ?>
        </p>
    <?php endif; ?>

    <?php if ($available !== []) : ?>
        <div class="eko-sampa-wc-product-templates__section" style="padding:8px 16px 16px;">
            <h4 style="margin:12px 0 8px;"><?php echo esc_html__('Available templates', 'eko-sampa'); ?></h4>
            <table class="widefat striped eko-sampa-wc-templates-table" style="max-width:720px;">
                <thead>
                    <tr>
                        <th scope="col" style="width:2.5rem;"><?php echo esc_html__('Link', 'eko-sampa'); ?></th>
                        <th scope="col"><?php echo esc_html__('Template', 'eko-sampa'); ?></th>
                        <th scope="col" style="width:7rem;"><?php echo esc_html__('Priority', 'eko-sampa'); ?></th>
                        <th scope="col" style="width:7rem;"><?php echo esc_html__('Default', 'eko-sampa'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($available as $row) :
                        if (! is_array($row)) {
                            continue;
                        }
                        $tid  = (int) ( $row['id'] ?? 0 );
                        $nome = (string) ( $row['nome'] ?? '' );
                        if ($tid <= 0) {
                            continue;
                        }
                        ?>
                        <tr>
                            <td>
                                <input
                                    type="checkbox"
                                    name="eko_sampa_tpl_link[<?php echo esc_attr((string) $tid); ?>]"
                                    value="1"
                                    <?php echo $disabled; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                />
                            </td>
                            <td>
                                <strong><?php echo esc_html($nome !== '' ? $nome : sprintf(__('Template #%d', 'eko-sampa'), $tid)); ?></strong>
                                <span class="description">#<?php echo esc_html((string) $tid); ?></span>
                            </td>
                            <td>
                                <input
                                    type="number"
                                    class="small-text"
                                    name="eko_sampa_tpl_priority[<?php echo esc_attr((string) $tid); ?>]"
                                    value="0"
                                    min="0"
                                    step="1"
                                    <?php echo $disabled; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                />
                            </td>
                            <td>
                                <label>
                                    <input
                                        type="radio"
                                        name="eko_sampa_tpl_default"
                                        value="<?php echo esc_attr((string) $tid); ?>"
                                        <?php echo $disabled; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    />
                                    <?php echo esc_html__('Default', 'eko-sampa'); ?>
                                </label>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($linked === []) : ?>
        <p style="padding:8px 16px;" class="description">
            <?php echo esc_html__('No linkable templates found (master/user with personalization enabled).', 'eko-sampa'); ?>
        </p>
    <?php endif; ?>
</div>
