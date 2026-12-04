<?php
/**
 * Frontend back-in-stock waitlist form.
 *
 * @package fbs-stockmind
 * @since 1.4.0
 * @author Fazle Bari <fazle@fbsfusion.com>
 *
 * @var \WC_Product $product
 * @var int         $product_id
 * @var bool        $is_variable
 * @var bool        $hidden
 * @var string      $prefill_email
 * @var int         $waiting
 */

defined('ABSPATH') or die('Nice Try!');

$fbs_stockmind_form_id = 'fbs-waitlist-' . absint($product_id) . '-' . wp_rand(100, 999);
?>
<div class="fbs-waitlist<?php echo $is_variable ? ' fbs-waitlist--variable' : ''; ?>"
     data-product-id="<?php echo esc_attr($product_id); ?>"
     <?php echo $hidden ? 'hidden' : ''; ?>>
    <p class="fbs-waitlist__title">
        <span class="fbs-waitlist__icon" aria-hidden="true">🔔</span>
        <?php esc_html_e('Out of stock? Get notified when it\'s back.', 'fbs-stockmind'); ?>
    </p>
    <form class="fbs-waitlist__form" novalidate>
        <label class="screen-reader-text" for="<?php echo esc_attr($fbs_stockmind_form_id); ?>"><?php esc_html_e('Email address', 'fbs-stockmind'); ?></label>
        <input type="email"
               id="<?php echo esc_attr($fbs_stockmind_form_id); ?>"
               class="fbs-waitlist__email"
               name="email"
               value="<?php echo esc_attr($prefill_email); ?>"
               placeholder="<?php esc_attr_e('Your email address', 'fbs-stockmind'); ?>"
               autocomplete="email"
               required />
        <input type="text" name="website" class="fbs-waitlist__hp" tabindex="-1" autocomplete="off" aria-hidden="true" />
        <input type="hidden" name="variation_id" value="0" />
        <button type="submit" class="fbs-waitlist__button button alt">
            <?php esc_html_e('Notify me', 'fbs-stockmind'); ?>
        </button>
    </form>
    <p class="fbs-waitlist__note">
        <?php
        if ($waiting > 0) {
            printf(
                /* translators: %s: number of shoppers */
                esc_html(_n('%s shopper is already waiting.', '%s shoppers are already waiting.', $waiting, 'fbs-stockmind')),
                esc_html(number_format_i18n($waiting))
            );
            echo ' ';
        }
        esc_html_e('We\'ll send you one email when it\'s back. No spam.', 'fbs-stockmind');
        ?>
    </p>
    <p class="fbs-waitlist__message" role="status" aria-live="polite"></p>
</div>
