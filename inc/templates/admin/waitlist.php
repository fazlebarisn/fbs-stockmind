<?php
/**
 * Admin back-in-stock waitlist page.
 *
 * @package fbs-stockmind
 * @since 1.4.0
 * @author Fazle Bari <fazle@fbsfusion.com>
 *
 * @var array  $summary
 * @var array  $recent
 * @var int    $total
 * @var bool   $enabled
 * @var string $notice
 */

defined('ABSPATH') or die('Nice Try!');

$fbs_stockmind_label_for = function ($product_id, $variation_id) {
    $target = wc_get_product($variation_id ? $variation_id : $product_id);
    if (!$target) {
        /* translators: %d: product ID */
        return [sprintf(__('Deleted product #%d', 'fbs-stockmind'), $variation_id ? $variation_id : $product_id), null];
    }
    return [$target->get_name(), $target];
};
?>
<div class="fbs-stockmind-dashboard fbs-stockmind-waitlist">
    <div class="fbs-dashboard-header">
        <div class="fbs-header-content">
            <h1 class="fbs-dashboard-title">
                <span class="fbs-title-icon">🔔</span>
                <?php esc_html_e('Back-in-Stock Waitlist', 'fbs-stockmind'); ?>
            </h1>
            <p class="fbs-dashboard-subtitle">
                <?php esc_html_e('Shoppers who asked to be emailed when an out-of-stock product returns. Emails go out automatically when stock comes back.', 'fbs-stockmind'); ?>
            </p>
        </div>
        <div class="fbs-header-actions">
            <a href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-settings&tab=alerts')); ?>" class="fbs-btn fbs-btn-secondary">
                <span class="fbs-btn-icon">⚙️</span>
                <?php esc_html_e('Waitlist Settings', 'fbs-stockmind'); ?>
            </a>
        </div>
    </div>

    <?php if (!$enabled) : ?>
        <div class="notice notice-warning inline"><p><?php esc_html_e('The waitlist form is turned off. Enable it in Settings → Inventory Alerts to start collecting sign-ups.', 'fbs-stockmind'); ?></p></div>
    <?php endif; ?>

    <?php if ('deleted' === $notice) : ?>
        <div class="notice notice-success is-dismissible inline"><p><?php esc_html_e('Subscriber removed.', 'fbs-stockmind'); ?></p></div>
    <?php elseif (0 === strpos($notice, 'sent-')) : ?>
        <div class="notice notice-success is-dismissible inline"><p>
            <?php
            $fbs_stockmind_sent = absint(substr($notice, 5));
            printf(
                /* translators: %s: number of emails */
                esc_html(_n('%s back-in-stock email sent.', '%s back-in-stock emails sent.', $fbs_stockmind_sent, 'fbs-stockmind')),
                esc_html(number_format_i18n($fbs_stockmind_sent))
            );
            ?>
        </p></div>
    <?php endif; ?>

    <div class="fbs-stats-grid">
        <div class="fbs-stat-card fbs-stat-info">
            <div class="fbs-stat-icon">⏳</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo esc_html(number_format_i18n($total)); ?></h3>
                <p class="fbs-stat-label"><?php esc_html_e('Shoppers waiting', 'fbs-stockmind'); ?></p>
            </div>
        </div>
        <div class="fbs-stat-card fbs-stat-warning">
            <div class="fbs-stat-icon">📦</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo esc_html(number_format_i18n(count(array_filter($summary, function ($row) { return (int) $row['waiting'] > 0; })))); ?></h3>
                <p class="fbs-stat-label"><?php esc_html_e('Products with demand', 'fbs-stockmind'); ?></p>
            </div>
        </div>
        <div class="fbs-stat-card fbs-stat-success">
            <div class="fbs-stat-icon">✉️</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo esc_html(number_format_i18n(array_sum(wp_list_pluck($summary, 'notified')))); ?></h3>
                <p class="fbs-stat-label"><?php esc_html_e('Back-in-stock emails sent', 'fbs-stockmind'); ?></p>
            </div>
        </div>
    </div>

    <div class="fbs-dashboard-card fbs-health-card">
        <div class="fbs-card-header">
            <h2 class="fbs-card-title"><span class="fbs-card-icon">📊</span><?php esc_html_e('Demand by Product', 'fbs-stockmind'); ?></h2>
        </div>
        <div class="fbs-card-content">
            <?php if (empty($summary)) : ?>
                <div class="fbs-empty-state">
                    <div class="fbs-empty-icon">📭</div>
                    <p class="fbs-empty-text"><?php esc_html_e('No sign-ups yet. The "Notify me" form appears automatically on out-of-stock product pages. You can also use the [fbs_stockmind_waitlist] shortcode.', 'fbs-stockmind'); ?></p>
                </div>
            <?php else : ?>
                <table class="widefat striped fbs-health-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Product', 'fbs-stockmind'); ?></th>
                            <th><?php esc_html_e('Stock Status', 'fbs-stockmind'); ?></th>
                            <th class="num"><?php esc_html_e('Waiting', 'fbs-stockmind'); ?></th>
                            <th class="num"><?php esc_html_e('Notified', 'fbs-stockmind'); ?></th>
                            <th><?php esc_html_e('Last Sign-up', 'fbs-stockmind'); ?></th>
                            <th><?php esc_html_e('Action', 'fbs-stockmind'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summary as $fbs_stockmind_row) :
                            list($fbs_stockmind_name, $fbs_stockmind_target) = $fbs_stockmind_label_for((int) $fbs_stockmind_row['product_id'], (int) $fbs_stockmind_row['variation_id']);
                            $fbs_stockmind_in_stock = $fbs_stockmind_target && $fbs_stockmind_target->is_in_stock();
                            ?>
                            <tr>
                                <td>
                                    <a href="<?php echo esc_url(get_edit_post_link((int) $fbs_stockmind_row['product_id'])); ?>"><strong><?php echo esc_html($fbs_stockmind_name); ?></strong></a>
                                </td>
                                <td>
                                    <span class="fbs-cover-badge <?php echo esc_attr($fbs_stockmind_in_stock ? 'fbs-cover-green' : 'fbs-cover-red'); ?>">
                                        <?php echo $fbs_stockmind_in_stock ? esc_html__('In stock', 'fbs-stockmind') : esc_html__('Out of stock', 'fbs-stockmind'); ?>
                                    </span>
                                </td>
                                <td class="num"><strong><?php echo esc_html(number_format_i18n((int) $fbs_stockmind_row['waiting'])); ?></strong></td>
                                <td class="num"><?php echo esc_html(number_format_i18n((int) $fbs_stockmind_row['notified'])); ?></td>
                                <td><?php echo esc_html(mysql2date(get_option('date_format'), $fbs_stockmind_row['last_signup'])); ?></td>
                                <td>
                                    <?php if ($fbs_stockmind_in_stock && (int) $fbs_stockmind_row['waiting'] > 0) : ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                            <?php wp_nonce_field('fbs_stockmind_waitlist_action'); ?>
                                            <input type="hidden" name="action" value="fbs_stockmind_waitlist_action" />
                                            <input type="hidden" name="task" value="send" />
                                            <input type="hidden" name="id" value="<?php echo esc_attr($fbs_stockmind_target->get_id()); ?>" />
                                            <button type="submit" class="button button-small button-primary"><?php esc_html_e('Send emails now', 'fbs-stockmind'); ?></button>
                                        </form>
                                    <?php else : ?>
                                        <span class="description">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($recent)) : ?>
        <div class="fbs-dashboard-card fbs-health-card">
            <div class="fbs-card-header">
                <h2 class="fbs-card-title"><span class="fbs-card-icon">🕒</span><?php esc_html_e('Recent Sign-ups', 'fbs-stockmind'); ?></h2>
            </div>
            <div class="fbs-card-content">
                <table class="widefat striped fbs-health-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Email', 'fbs-stockmind'); ?></th>
                            <th><?php esc_html_e('Product', 'fbs-stockmind'); ?></th>
                            <th><?php esc_html_e('Signed Up', 'fbs-stockmind'); ?></th>
                            <th><?php esc_html_e('Status', 'fbs-stockmind'); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $fbs_stockmind_sub) :
                            list($fbs_stockmind_name) = $fbs_stockmind_label_for((int) $fbs_stockmind_sub['product_id'], (int) $fbs_stockmind_sub['variation_id']);
                            ?>
                            <tr>
                                <td><?php echo esc_html($fbs_stockmind_sub['email']); ?></td>
                                <td><?php echo esc_html($fbs_stockmind_name); ?></td>
                                <td><?php echo esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $fbs_stockmind_sub['created_at'])); ?></td>
                                <td>
                                    <?php
                                    if (!empty($fbs_stockmind_sub['notified_at'])) {
                                        echo '<span class="fbs-cover-badge fbs-cover-green">' . esc_html__('Notified', 'fbs-stockmind') . '</span>';
                                    } elseif ((int) $fbs_stockmind_sub['is_active'] === 1) {
                                        echo '<span class="fbs-cover-badge fbs-cover-amber">' . esc_html__('Waiting', 'fbs-stockmind') . '</span>';
                                    } else {
                                        echo '<span class="fbs-cover-badge fbs-cover-none">' . esc_html__('Inactive', 'fbs-stockmind') . '</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <?php wp_nonce_field('fbs_stockmind_waitlist_action'); ?>
                                        <input type="hidden" name="action" value="fbs_stockmind_waitlist_action" />
                                        <input type="hidden" name="task" value="delete" />
                                        <input type="hidden" name="id" value="<?php echo esc_attr($fbs_stockmind_sub['id']); ?>" />
                                        <button type="submit" class="button-link button-link-delete"><?php esc_html_e('Remove', 'fbs-stockmind'); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
