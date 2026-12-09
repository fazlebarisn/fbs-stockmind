<?php
/**
 * Admin "Inventory Health" template: dead stock, overstock & stock value.
 *
 * @package fbs-stockmind
 * @since 1.4.0
 * @author Fazle Bari <fazle@fbsfusion.com>
 *
 * @var array  $summary
 * @var array  $dead_stock
 * @var array  $overstock
 * @var array  $series
 * @var int    $dead_days
 * @var int    $over_days
 * @var string $refresh_url
 * @var \FBS_StockMind\Inc\Features\Inventory_Insights $insights
 */

defined('ABSPATH') or die('Nice Try!');

$fbs_stockmind_render_table = function ($rows, $mode) {
    if (empty($rows)) {
        ?>
        <div class="fbs-empty-state">
            <div class="fbs-empty-icon">✅</div>
            <p class="fbs-empty-text">
                <?php
                echo 'dead' === $mode
                    ? esc_html__('Great news: no dead stock found. Every product with stock has sold recently.', 'fbs-stockmind')
                    : esc_html__('No overstocked products. Your stock levels match demand.', 'fbs-stockmind');
                ?>
            </p>
        </div>
        <?php
        return;
    }
    ?>
    <table class="widefat striped fbs-health-table">
        <thead>
            <tr>
                <th><?php esc_html_e('Product', 'fbs-stockmind'); ?></th>
                <th><?php esc_html_e('SKU', 'fbs-stockmind'); ?></th>
                <th class="num"><?php esc_html_e('Stock', 'fbs-stockmind'); ?></th>
                <th class="num"><?php esc_html_e('Capital Tied Up', 'fbs-stockmind'); ?></th>
                <?php if ('dead' === $mode) : ?>
                    <th><?php esc_html_e('Last Sale', 'fbs-stockmind'); ?></th>
                    <th class="num"><?php esc_html_e('Days Idle', 'fbs-stockmind'); ?></th>
                <?php else : ?>
                    <th class="num"><?php esc_html_e('Sold (30d)', 'fbs-stockmind'); ?></th>
                    <th class="num"><?php esc_html_e('Days of Cover', 'fbs-stockmind'); ?></th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $fbs_stockmind_row) :
                $fbs_stockmind_product = wc_get_product($fbs_stockmind_row['id']);
                if (!$fbs_stockmind_product) {
                    continue;
                }
                ?>
                <tr>
                    <td>
                        <a href="<?php echo esc_url(get_edit_post_link($fbs_stockmind_row['id'])); ?>">
                            <strong><?php echo esc_html($fbs_stockmind_product->get_name()); ?></strong>
                        </a>
                    </td>
                    <td><?php echo esc_html($fbs_stockmind_product->get_sku() ? $fbs_stockmind_product->get_sku() : '—'); ?></td>
                    <td class="num"><?php echo esc_html(number_format_i18n($fbs_stockmind_row['stock'])); ?></td>
                    <td class="num"><?php echo wp_kses_post(wc_price($fbs_stockmind_row['value'])); ?></td>
                    <?php if ('dead' === $mode) : ?>
                        <td>
                            <?php
                            echo '' !== $fbs_stockmind_row['last_sale']
                                ? esc_html(date_i18n(get_option('date_format'), strtotime($fbs_stockmind_row['last_sale'])))
                                : esc_html__('Never', 'fbs-stockmind');
                            ?>
                        </td>
                        <td class="num"><?php echo esc_html(number_format_i18n($fbs_stockmind_row['idle_days'])); ?></td>
                    <?php else : ?>
                        <td class="num"><?php echo esc_html(number_format_i18n($fbs_stockmind_row['sold_30'])); ?></td>
                        <td class="num"><span class="fbs-cover-badge fbs-cover-green"><?php echo esc_html(number_format_i18n($fbs_stockmind_row['days_left'])); ?></span></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php
};
?>

<div class="fbs-stockmind-dashboard fbs-stockmind-health">
    <div class="fbs-dashboard-header">
        <div class="fbs-header-content">
            <h1 class="fbs-dashboard-title">
                <span class="fbs-title-icon">🩺</span>
                <?php esc_html_e('Inventory Health', 'fbs-stockmind'); ?>
            </h1>
            <p class="fbs-dashboard-subtitle">
                <?php esc_html_e('Find dead stock and overstock, and see how much cash is sitting on your shelves.', 'fbs-stockmind'); ?>
            </p>
        </div>
        <div class="fbs-header-actions">
            <a href="<?php echo esc_url($refresh_url); ?>" class="fbs-btn fbs-btn-primary">
                <span class="fbs-btn-icon">🔄</span>
                <?php esc_html_e('Refresh Data', 'fbs-stockmind'); ?>
            </a>
        </div>
    </div>

    <div class="fbs-stats-grid">
        <div class="fbs-stat-card fbs-stat-success">
            <div class="fbs-stat-icon">💰</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo wp_kses_post(wc_price($summary['value'])); ?></h3>
                <p class="fbs-stat-label">
                    <?php
                    printf(
                        /* translators: 1: units in stock, 2: number of products */
                        esc_html__('Inventory value · %1$s units in %2$s products', 'fbs-stockmind'),
                        esc_html(number_format_i18n($summary['units'])),
                        esc_html(number_format_i18n($summary['skus']))
                    );
                    ?>
                </p>
            </div>
        </div>
        <div class="fbs-stat-card fbs-stat-danger">
            <div class="fbs-stat-icon">🐢</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo wp_kses_post(wc_price($summary['dead_value'])); ?></h3>
                <p class="fbs-stat-label">
                    <?php
                    printf(
                        /* translators: 1: number of products, 2: days */
                        esc_html__('Dead stock · %1$s products, no sale in %2$s days', 'fbs-stockmind'),
                        esc_html(number_format_i18n($summary['dead_count'])),
                        esc_html(number_format_i18n($dead_days))
                    );
                    ?>
                </p>
            </div>
        </div>
        <div class="fbs-stat-card fbs-stat-warning">
            <div class="fbs-stat-icon">📦</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo wp_kses_post(wc_price($summary['over_value'])); ?></h3>
                <p class="fbs-stat-label">
                    <?php
                    printf(
                        /* translators: 1: number of products, 2: days */
                        esc_html__('Overstock · %1$s products with %2$s+ days of cover', 'fbs-stockmind'),
                        esc_html(number_format_i18n($summary['over_count'])),
                        esc_html(number_format_i18n($over_days))
                    );
                    ?>
                </p>
            </div>
        </div>
        <div class="fbs-stat-card fbs-stat-info">
            <div class="fbs-stat-icon">📈</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo esc_html(number_format_i18n(array_sum($series))); ?></h3>
                <p class="fbs-stat-label"><?php esc_html_e('Units sold in the last 30 days', 'fbs-stockmind'); ?></p>
                <?php echo wp_kses_post($insights->render_velocity_strip($series)); ?>
            </div>
        </div>
    </div>

    <div class="fbs-dashboard-card fbs-health-card">
        <div class="fbs-card-header">
            <h2 class="fbs-card-title">
                <span class="fbs-card-icon">🐢</span>
                <?php
                printf(
                    /* translators: %s: number of days */
                    esc_html__('Dead Stock (no sales in %s days)', 'fbs-stockmind'),
                    esc_html(number_format_i18n($dead_days))
                );
                ?>
            </h2>
            <a href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-settings&tab=alerts')); ?>" class="fbs-card-link"><?php esc_html_e('Change thresholds', 'fbs-stockmind'); ?></a>
        </div>
        <div class="fbs-card-content">
            <p class="description"><?php esc_html_e('Try a discount, a bundle or a clearance sale to turn this stock back into cash.', 'fbs-stockmind'); ?></p>
            <?php $fbs_stockmind_render_table($dead_stock, 'dead'); ?>
        </div>
    </div>

    <div class="fbs-dashboard-card fbs-health-card">
        <div class="fbs-card-header">
            <h2 class="fbs-card-title">
                <span class="fbs-card-icon">📦</span>
                <?php
                printf(
                    /* translators: %s: number of days */
                    esc_html__('Overstock (more than %s days of cover)', 'fbs-stockmind'),
                    esc_html(number_format_i18n($over_days))
                );
                ?>
            </h2>
        </div>
        <div class="fbs-card-content">
            <p class="description"><?php esc_html_e('These products sell, but you hold far more stock than you need. Pause reorders until stock comes down.', 'fbs-stockmind'); ?></p>
            <?php $fbs_stockmind_render_table($overstock, 'over'); ?>
        </div>
    </div>

    <p class="description">
        <?php esc_html_e('Inventory value uses each product\'s current selling price. Data refreshes every hour.', 'fbs-stockmind'); ?>
    </p>
</div>
