<?php
/**
 * Admin dashboard template
 *
 * @package fbs-stockmind
 * @since 1.0.0
 * @author Fazle Bari <fazlebarisn@gmail.com>
 */

defined('ABSPATH') or die('Nice Try!');
?>

<div class="fbs-stockmind-dashboard">
    <!-- Header -->
    <div class="fbs-dashboard-header">
        <div class="fbs-header-content">
            <h1 class="fbs-dashboard-title">
                <span class="fbs-title-icon">🧠</span>
                <?php esc_html_e('StockMind Dashboard', 'fbs-stockmind'); ?>
            </h1>
            <p class="fbs-dashboard-subtitle">
                <?php esc_html_e('Predictive inventory management and smart replenishment alerts', 'fbs-stockmind'); ?>
            </p>
        </div>
        <div class="fbs-header-actions">
            <button type="button" class="fbs-btn fbs-btn-primary" id="fbs-refresh-predictions">
                <span class="fbs-btn-icon">🔄</span>
                <?php esc_html_e('Refresh Predictions', 'fbs-stockmind'); ?>
            </button>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="fbs-stats-grid">
        <div class="fbs-stat-card fbs-stat-warning">
            <div class="fbs-stat-icon">⚠️</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo esc_html($stats['products_needing_attention']); ?></h3>
                <p class="fbs-stat-label"><?php esc_html_e('Products Needing Attention', 'fbs-stockmind'); ?></p>
            </div>
        </div>
        
        <div class="fbs-stat-card fbs-stat-info">
            <div class="fbs-stat-icon">📧</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo esc_html($stats['active_reminders']); ?></h3>
                <p class="fbs-stat-label"><?php esc_html_e('Active Customer Reminders', 'fbs-stockmind'); ?></p>
            </div>
        </div>
        
        <div class="fbs-stat-card fbs-stat-success">
            <div class="fbs-stat-icon">🏢</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo esc_html($stats['total_suppliers']); ?></h3>
                <p class="fbs-stat-label"><?php esc_html_e('Active Suppliers', 'fbs-stockmind'); ?></p>
            </div>
        </div>
        
        <div class="fbs-stat-card fbs-stat-danger">
            <div class="fbs-stat-icon">📦</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number"><?php echo esc_html($stats['low_stock_products']); ?></h3>
                <p class="fbs-stat-label"><?php esc_html_e('Low Stock Products', 'fbs-stockmind'); ?></p>
            </div>
        </div>

        <div class="fbs-stat-card fbs-stat-success">
            <div class="fbs-stat-icon">💰</div>
            <div class="fbs-stat-content">
                <h3 class="fbs-stat-number fbs-stat-number--money"><?php echo wp_kses_post(wc_price($stats['inventory_value'])); ?></h3>
                <p class="fbs-stat-label">
                    <?php
                    printf(
                        /* translators: %s: units in stock */
                        esc_html__('Inventory Value · %s units', 'fbs-stockmind'),
                        esc_html(number_format_i18n($stats['inventory_units']))
                    );
                    ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="fbs-dashboard-grid">
        <!-- Recent Predictions -->
        <div class="fbs-dashboard-card">
            <div class="fbs-card-header">
                <h2 class="fbs-card-title">
                    <span class="fbs-card-icon">🔮</span>
                    <?php esc_html_e('Recent Predictions', 'fbs-stockmind'); ?>
                </h2>
                <a href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-predictions')); ?>" class="fbs-card-link">
                    <?php esc_html_e('View All', 'fbs-stockmind'); ?>
                </a>
            </div>
            <div class="fbs-card-content">
                <?php if (empty($recent_predictions)): ?>
                    <div class="fbs-empty-state">
                        <div class="fbs-empty-icon">✅</div>
                        <p class="fbs-empty-text"><?php esc_html_e('No products need immediate attention', 'fbs-stockmind'); ?></p>
                    </div>
                <?php else: ?>
                    <div class="fbs-predictions-list">
                        <?php foreach ($recent_predictions as $fbs_stockmind_prediction): ?>
                            <div class="fbs-prediction-item" data-product-id="<?php echo esc_attr($fbs_stockmind_prediction['product_id']); ?>">
                                <div class="fbs-prediction-image">
                                    <?php if ($fbs_stockmind_prediction['product_image']): ?>
                                        <img src="<?php echo esc_url($fbs_stockmind_prediction['product_image']); ?>" alt="<?php echo esc_attr($fbs_stockmind_prediction['product_name']); ?>" />
                                    <?php else: ?>
                                        <div class="fbs-no-image">📦</div>
                                    <?php endif; ?>
                                </div>
                                <div class="fbs-prediction-details">
                                    <h4 class="fbs-prediction-name">
                                        <a href="<?php echo esc_url(get_edit_post_link($fbs_stockmind_prediction['product_id'])); ?>" style="text-decoration: none; color: inherit;">
                                            <?php echo esc_html($fbs_stockmind_prediction['product_name']); ?>
                                        </a>
                                    </h4>
                                    <div class="fbs-prediction-meta">
                                        <span class="fbs-stock-info">
                                            <strong><?php echo esc_html($fbs_stockmind_prediction['current_stock']); ?></strong> <?php esc_html_e('in stock', 'fbs-stockmind'); ?>
                                        </span>
                                        <span class="fbs-runout-info fbs-runout-<?php echo esc_attr($fbs_stockmind_prediction['days_until_runout'] <= 7 ? 'urgent' : ($fbs_stockmind_prediction['days_until_runout'] <= 14 ? 'warning' : 'normal')); ?>">
                                            <?php 
                                            if ($fbs_stockmind_prediction['days_until_runout'] <= 0) {
                                                esc_html_e('Out of stock predicted', 'fbs-stockmind');
                                            } else {
                                                printf(
                                                    /* translators: %d: Number of days */
                                                    esc_html(_n('%d day until runout', '%d days until runout', absint($fbs_stockmind_prediction['days_until_runout']), 'fbs-stockmind')),
                                                    absint($fbs_stockmind_prediction['days_until_runout'])
                                                );
                                            }
                                            ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="fbs-prediction-actions">
                                    <button type="button" class="fbs-btn fbs-btn-sm fbs-btn-secondary fbs-dismiss-prediction" data-prediction-id="<?php echo esc_attr($fbs_stockmind_prediction['id']); ?>">
                                        <?php esc_html_e('Dismiss', 'fbs-stockmind'); ?>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Upcoming Replenishments -->
        <div class="fbs-dashboard-card">
            <div class="fbs-card-header">
                <h2 class="fbs-card-title">
                    <span class="fbs-card-icon">🔄</span>
                    <?php esc_html_e('Upcoming Replenishments', 'fbs-stockmind'); ?>
                </h2>
                <a href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-reminders')); ?>" class="fbs-card-link">
                    <?php esc_html_e('View All', 'fbs-stockmind'); ?>
                </a>
            </div>
            <div class="fbs-card-content">
                <?php if (empty($upcoming_replenishments)): ?>
                    <div class="fbs-empty-state">
                        <div class="fbs-empty-icon">📭</div>
                        <p class="fbs-empty-text"><?php esc_html_e('No customer reminders set', 'fbs-stockmind'); ?></p>
                    </div>
                <?php else: ?>
                    <div class="fbs-replenishments-list">
                        <?php foreach ($upcoming_replenishments as $fbs_stockmind_replenishment): ?>
                            <div class="fbs-replenishment-item">
                                <div class="fbs-replenishment-image">
                                    <?php if ($fbs_stockmind_replenishment['product_image']): ?>
                                        <img src="<?php echo esc_url($fbs_stockmind_replenishment['product_image']); ?>" alt="<?php echo esc_attr($fbs_stockmind_replenishment['product_name']); ?>" />
                                    <?php else: ?>
                                        <div class="fbs-no-image">📦</div>
                                    <?php endif; ?>
                                </div>
                                <div class="fbs-replenishment-details">
                                    <h4 class="fbs-replenishment-name">
                                        <a href="<?php echo esc_url(get_edit_post_link($fbs_stockmind_replenishment['product_id'])); ?>" style="text-decoration: none; color: inherit;">
                                            <?php echo esc_html($fbs_stockmind_replenishment['product_name']); ?>
                                        </a>
                                    </h4>
                                    <div class="fbs-replenishment-meta">
                                        <span class="fbs-customer-info">
                                            <?php echo esc_html($fbs_stockmind_replenishment['customer_email']); ?>
                                        </span>
                                        <span class="fbs-reminder-info">
                                            <?php 
                                            if ($fbs_stockmind_replenishment['reminder_count'] > 0) {
                                                printf(
                                                    /* translators: %d: Number of reminders */
                                                    esc_html(_n('%d reminder sent', '%d reminders sent', absint($fbs_stockmind_replenishment['reminder_count']), 'fbs-stockmind')),
                                                    absint($fbs_stockmind_replenishment['reminder_count'])
                                                );
                                            } else {
                                                esc_html_e('No reminders sent yet', 'fbs-stockmind');
                                            }
                                            ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="fbs-replenishment-actions">
                                    <?php if (!empty($fbs_stockmind_replenishment['order_id'])) : ?>
                                        <a href="<?php echo esc_url(fbs_stockmind_get_order_edit_url($fbs_stockmind_replenishment['order_id'])); ?>" class="fbs-btn fbs-btn-sm fbs-btn-secondary">
                                            <?php esc_html_e('View Order', 'fbs-stockmind'); ?>
                                        </a>
                                    <?php else : ?>
                                        <span class="fbs-status-badge fbs-status-active"><?php esc_html_e('Product Signup', 'fbs-stockmind'); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Inventory Health (1.4.0) -->
    <div class="fbs-dashboard-card fbs-health-card">
        <div class="fbs-card-header">
            <h2 class="fbs-card-title">
                <span class="fbs-card-icon">🩺</span>
                <?php esc_html_e('Inventory Health', 'fbs-stockmind'); ?>
            </h2>
            <a href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-inventory-health')); ?>" class="fbs-card-link">
                <?php esc_html_e('View Details', 'fbs-stockmind'); ?>
            </a>
        </div>
        <div class="fbs-card-content">
            <div class="fbs-health-summary">
                <a class="fbs-health-summary__item" href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-inventory-health')); ?>">
                    <span class="fbs-health-summary__value"><?php echo wp_kses_post(wc_price($stats['dead_stock_value'])); ?></span>
                    <span class="fbs-health-summary__label">
                        <?php
                        printf(
                            /* translators: %s: number of products */
                            esc_html(_n('Dead stock · %s product', 'Dead stock · %s products', $stats['dead_stock_count'], 'fbs-stockmind')),
                            esc_html(number_format_i18n($stats['dead_stock_count']))
                        );
                        ?>
                    </span>
                </a>
                <a class="fbs-health-summary__item" href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-inventory-health')); ?>">
                    <span class="fbs-health-summary__value"><?php echo wp_kses_post(wc_price($stats['overstock_value'])); ?></span>
                    <span class="fbs-health-summary__label">
                        <?php
                        printf(
                            /* translators: %s: number of products */
                            esc_html(_n('Overstock · %s product', 'Overstock · %s products', $stats['overstock_count'], 'fbs-stockmind')),
                            esc_html(number_format_i18n($stats['overstock_count']))
                        );
                        ?>
                    </span>
                </a>
                <a class="fbs-health-summary__item" href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-waitlist')); ?>">
                    <span class="fbs-health-summary__value">🔔 <?php echo esc_html(number_format_i18n($stats['waitlist_waiting'])); ?></span>
                    <span class="fbs-health-summary__label"><?php esc_html_e('Shoppers waiting for restock', 'fbs-stockmind'); ?></span>
                </a>
                <div class="fbs-health-summary__item">
                    <span class="fbs-health-summary__value"><?php echo esc_html(number_format_i18n(array_sum($stats['velocity_series']))); ?></span>
                    <span class="fbs-health-summary__label"><?php esc_html_e('Units sold, last 30 days', 'fbs-stockmind'); ?></span>
                    <?php echo wp_kses_post(\FBS_StockMind\Inc\Features\Inventory_Insights::get_instance()->render_velocity_strip($stats['velocity_series'])); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="fbs-quick-actions">
        <h2 class="fbs-section-title"><?php esc_html_e('Quick Actions', 'fbs-stockmind'); ?></h2>
        <div class="fbs-actions-grid">
            <a href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-ai-assistant')); ?>" class="fbs-action-card">
                <div class="fbs-action-icon">🤖</div>
                <h3 class="fbs-action-title"><?php esc_html_e('AI Inventory Assistant', 'fbs-stockmind'); ?></h3>
                <p class="fbs-action-description"><?php esc_html_e('Chat with your live catalog, stockout forecasts, and suppliers', 'fbs-stockmind'); ?></p>
            </a>

            <a href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-suppliers')); ?>" class="fbs-action-card">
                <div class="fbs-action-icon">🏢</div>
                <h3 class="fbs-action-title"><?php esc_html_e('Manage Suppliers', 'fbs-stockmind'); ?></h3>
                <p class="fbs-action-description"><?php esc_html_e('Add and configure supplier lead times and contacts', 'fbs-stockmind'); ?></p>
            </a>
            
            <a href="<?php echo esc_url(admin_url('admin.php?page=fbs-stockmind-settings')); ?>" class="fbs-action-card">
                <div class="fbs-action-icon">⚙️</div>
                <h3 class="fbs-action-title"><?php esc_html_e('Plugin Settings', 'fbs-stockmind'); ?></h3>
                <p class="fbs-action-description"><?php esc_html_e('Configure AI connectors, predictions, and email reminders', 'fbs-stockmind'); ?></p>
            </a>
            
            <a href="<?php echo esc_url(admin_url('edit.php?post_type=product')); ?>" class="fbs-action-card">
                <div class="fbs-action-icon">📦</div>
                <h3 class="fbs-action-title"><?php esc_html_e('Manage Products', 'fbs-stockmind'); ?></h3>
                <p class="fbs-action-description"><?php esc_html_e('Configure replenishable products and assigned suppliers', 'fbs-stockmind'); ?></p>
            </a>
        </div>
    </div>

    <!-- Quiet FBS Fusion Engineering Footer Banner -->
    <div class="fbs-studio-footer-card">
        <div class="fbs-studio-footer-card__copy">
            <strong><?php esc_html_e('Built by FBS Fusion Engineering', 'fbs-stockmind'); ?></strong>
            <span><?php esc_html_e('Need sub-second WooCommerce Core Web Vitals, 502 Bad Gateway rescue, malware cleanup, or custom ERP/AI integrations?', 'fbs-stockmind'); ?></span>
        </div>
        <div class="fbs-studio-footer-card__links">
            <a href="<?php echo esc_url('https://demo.fbsfusion.com/stockmind-demo/'); ?>" target="_blank" rel="noopener noreferrer" class="fbs-studio-pill">
                🎮 <?php esc_html_e('Try Live Demo ↗', 'fbs-stockmind'); ?>
            </a>
            <a href="<?php echo esc_url(fbs_stockmind_utm_url('plugins/', 'pro-upgrade', 'dashboard-footer-pro', 'fbs-stockmind')); ?>" target="_blank" rel="noopener noreferrer" class="fbs-studio-pill fbs-studio-pill--emerald">
                🚀 <?php esc_html_e('Explore StockMind Pro ↗', 'fbs-stockmind'); ?>
            </a>
            <a href="<?php echo esc_url(fbs_stockmind_utm_url('speed-security/', 'agency-services', 'dashboard-footer-audit')); ?>" target="_blank" rel="noopener noreferrer" class="fbs-studio-pill">
                ⚡ <?php esc_html_e('Free Store Speed Audit ↗', 'fbs-stockmind'); ?>
            </a>
        </div>
    </div>
</div>

<!-- Toast Notification Container -->
<div id="fbs-toast-container" class="fbs-toast-container"></div>
