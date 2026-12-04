<?php
/**
 * Back-in-stock email template (inline styles for email client compatibility).
 *
 * @package fbs-stockmind
 * @since 1.4.0
 * @author Fazle Bari <fazle@fbsfusion.com>
 *
 * @var string $subject
 * @var string $product_name
 * @var string $product_url
 * @var string $product_image
 * @var string $product_price
 */

defined('ABSPATH') or die('Nice Try!');
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($subject); ?></title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif; line-height: 1.6; color: #1e293b; max-width: 600px; margin: 0 auto; padding: 24px 16px; background-color: #f1f5f9;">
    <div style="background-color: #ffffff; border-radius: 14px; border: 1px solid #e2e8f0; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06); overflow: hidden;">
        <div style="background: linear-gradient(135deg, #064e3b 0%, #047857 60%, #10b981 100%); color: #ffffff; padding: 30px 28px; text-align: center;">
            <h1 style="margin: 0; font-size: 24px; font-weight: 800; color: #ffffff; letter-spacing: -0.02em;">
                🎉 <?php esc_html_e('It\'s back in stock!', 'fbs-stockmind'); ?>
            </h1>
            <p style="margin: 8px 0 0 0; font-size: 14px; color: #d1fae5;">
                <?php
                printf(
                    /* translators: %s: store name */
                    esc_html__('The item you asked about is available again at %s.', 'fbs-stockmind'),
                    esc_html(get_bloginfo('name'))
                );
                ?>
            </p>
        </div>

        <div style="padding: 30px 28px;">
            <p style="margin: 0 0 22px 0; font-size: 15px; color: #334155;">
                <?php esc_html_e('Good news! The product you were waiting for has just been restocked. Stock can sell out fast, so grab yours while it lasts.', 'fbs-stockmind'); ?>
            </p>

            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #e2e8f0; border-radius: 12px; background-color: #f8fafc; margin: 0 0 24px 0;">
                <tr>
                    <?php if (!empty($product_image)) : ?>
                        <td width="96" style="padding: 18px 0 18px 18px; vertical-align: middle;">
                            <img src="<?php echo esc_url($product_image); ?>" alt="<?php echo esc_attr($product_name); ?>" width="80" height="80" style="display: block; width: 80px; height: 80px; border-radius: 10px; object-fit: cover; border: 1px solid #e2e8f0;" />
                        </td>
                    <?php endif; ?>
                    <td style="padding: 18px; vertical-align: middle;">
                        <h3 style="margin: 0 0 6px 0; font-size: 17px; font-weight: 700; color: #0f172a;">
                            <?php echo esc_html($product_name); ?>
                        </h3>
                        <?php if (!empty($product_price)) : ?>
                            <p style="margin: 0; font-size: 14px; color: #047857; font-weight: 700;">
                                <?php echo wp_kses_post($product_price); ?>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <div style="text-align: center; margin: 26px 0;">
                <a href="<?php echo esc_url($product_url); ?>" style="display: inline-block; background: #047857; color: #ffffff; text-decoration: none; padding: 13px 28px; border-radius: 9px; font-size: 15px; font-weight: 700;">
                    <?php esc_html_e('Shop Now', 'fbs-stockmind'); ?> &rarr;
                </a>
            </div>

            <p style="margin: 0; font-size: 14px; color: #0f172a; font-weight: 600;">
                <?php echo esc_html(get_bloginfo('name')); ?>
            </p>
        </div>

        <div style="background-color: #f8fafc; border-top: 1px solid #e2e8f0; padding: 18px 28px; text-align: center; color: #64748b; font-size: 12.5px;">
            <p style="margin: 0;">
                <?php esc_html_e('You received this one-time email because you joined the waitlist for this product. You will not receive further emails about it.', 'fbs-stockmind'); ?>
            </p>
        </div>
    </div>
</body>
</html>
