<?php
/**
 * Fullscreen personalization modal (storefront).
 *
 * @package Eko_Sampa
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

?>
<div id="eko-wc-personalizer" class="eko-wc-personalizer" hidden aria-hidden="true">
    <div class="eko-wc-personalizer__backdrop" data-eko-wc-close></div>
    <div class="eko-wc-personalizer__panel" role="dialog" aria-modal="true" aria-labelledby="eko-wc-personalizer-title">
        <header class="eko-wc-personalizer__header">
            <h2 id="eko-wc-personalizer-title" class="eko-wc-personalizer__title">
                <?php echo esc_html__('Personalizar', 'eko-sampa'); ?>
            </h2>
            <div class="eko-wc-personalizer__actions">
                <button type="button" class="button eko-wc-personalizer__done" data-eko-wc-done hidden>
                    <?php echo esc_html__('Salvar personalização', 'eko-sampa'); ?>
                </button>
                <button type="button" class="eko-wc-personalizer__close" data-eko-wc-close aria-label="<?php echo esc_attr__('Fechar', 'eko-sampa'); ?>">
                    &times;
                </button>
            </div>
        </header>
        <div class="eko-wc-personalizer__body">
            <div class="eko-wc-personalizer__picker" data-eko-wc-picker>
                <p class="eko-wc-personalizer__hint"><?php echo esc_html__('Escolha um modelo para começar.', 'eko-sampa'); ?></p>
                <div class="eko-wc-personalizer__templates" data-eko-wc-templates></div>
            </div>
            <div class="eko-wc-personalizer__loading" data-eko-wc-loading hidden>
                <span><?php echo esc_html__('Preparando editor…', 'eko-sampa'); ?></span>
            </div>
            <div class="eko-wc-personalizer__error" data-eko-wc-error hidden role="alert"></div>
            <div class="eko-wc-personalizer__status" data-eko-wc-status hidden role="status" aria-live="polite"></div>
            <iframe
                class="eko-wc-personalizer__iframe"
                data-eko-wc-iframe
                title="<?php echo esc_attr__('Editor Eko Sampa', 'eko-sampa'); ?>"
                hidden
            ></iframe>
        </div>
    </div>
</div>
