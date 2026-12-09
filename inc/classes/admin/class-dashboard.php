<?php
/**
 * Admin dashboard class for FBS StockMind
 *
 * @package fbs-stockmind
 * @since 1.0.0
 * @author Fazle Bari <fazlebarisn@gmail.com>
 */

namespace FBS_StockMind\Inc\Admin;

use FBS_StockMind\Inc\Traits\Singleton;

defined('ABSPATH') or die('Nice Try!');

class Dashboard
{
    use Singleton;

    /**
     * Constructor
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    protected function __construct()
    {
        add_action('wp_dashboard_setup', [$this, 'register_dashboard_widget']);
    }

    /**
     * Render the dashboard page
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function render()
    {
        // Get dashboard data
        $stats = $this->get_dashboard_stats();
        $recent_predictions = $this->get_recent_predictions();
        $upcoming_replenishments = $this->get_upcoming_replenishments();
        
        include FBS_STOCKMIND_DIR_PATH . '/inc/templates/admin/dashboard.php';
    }

    /**
     * Get dashboard statistics
     *
     * @return array
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    private function get_dashboard_stats()
    {
        global $wpdb;
        
        $predictions_table = fbs_stockmind_get_table_name('predictions');
        $reminders_table = fbs_stockmind_get_table_name('reminders');
        $suppliers_table = fbs_stockmind_get_table_name('suppliers');
        
        // Get total products needing attention
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is from trusted source, dashboard stats need real-time data
        $products_needing_attention = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT product_id) FROM $predictions_table 
             WHERE is_dismissed = 0 AND predicted_runout_date <= DATE_ADD(CURDATE(), INTERVAL %d DAY)",
            fbs_stockmind_get_option('alert_window', 14)
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        // Get total active reminders
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is from trusted source, dashboard stats need real-time data
        $active_reminders = $wpdb->get_var(
            "SELECT COUNT(*) FROM $reminders_table WHERE is_active = 1"
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        // Get total suppliers
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is from trusted source, dashboard stats need real-time data
        $total_suppliers = $wpdb->get_var(
            "SELECT COUNT(*) FROM $suppliers_table WHERE is_active = 1"
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        // Get products with low stock
        $low_stock_products = $this->get_low_stock_products_count();

        // 1.4.0: inventory value, dead stock & waitlist demand
        $insights = \FBS_StockMind\Inc\Features\Inventory_Insights::get_instance();
        $summary  = $insights->get_summary();
        
        return [
            'products_needing_attention' => (int) $products_needing_attention,
            'active_reminders' => (int) $active_reminders,
            'total_suppliers' => (int) $total_suppliers,
            'low_stock_products' => (int) $low_stock_products,
            'inventory_value' => (float) $summary['value'],
            'inventory_units' => (float) $summary['units'],
            'inventory_skus' => (int) $summary['skus'],
            'dead_stock_value' => (float) $summary['dead_value'],
            'dead_stock_count' => (int) $summary['dead_count'],
            'overstock_value' => (float) $summary['over_value'],
            'overstock_count' => (int) $summary['over_count'],
            'waitlist_waiting' => \FBS_StockMind\Inc\Features\Waitlist::get_instance()->get_total_waiting(),
            'velocity_series' => $insights->get_velocity_series(30),
        ];
    }

    /**
     * Get recent predictions
     *
     * @param int $limit Number of predictions to retrieve
     * @return array
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function get_recent_predictions($limit = 5)
    {
        global $wpdb;
        
        $predictions_table = fbs_stockmind_get_table_name('predictions');
        
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is from trusted source, dashboard stats need real-time data
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT p.*, pr.post_title as product_name, pr.post_status
             FROM $predictions_table p
             LEFT JOIN {$wpdb->posts} pr ON p.product_id = pr.ID
             WHERE p.is_dismissed = 0 
             AND pr.post_status = 'publish'
             AND pr.post_type = 'product'
             ORDER BY p.predicted_runout_date ASC
             LIMIT %d",
            $limit
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        $predictions = [];
        $predictor = \FBS_StockMind\Inc\Features\Predictor::get_instance();
        
        foreach ($results as $result) {
            $product = wc_get_product($result->product_id);
            if (!$product) {
                continue;
            }
            
            // Skip products that don't have stock tracking enabled
            if (!fbs_stockmind_is_product_stock_tracked($product)) {
                continue;
            }
            
            $predictions[] = [
                'id' => $result->id,
                'product_id' => $result->product_id,
                'product_name' => $result->product_name,
                'product_image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail'),
                'current_stock' => fbs_stockmind_get_product_stock($result->product_id),
                'predicted_runout_date' => $result->predicted_runout_date,
                'days_until_runout' => isset($result->days_until_runout) ? (float) $result->days_until_runout : $this->calculate_days_until_runout($result->predicted_runout_date),
                'calculated_at' => $result->calculated_at,
            ];
        }
        
        return $predictions;
    }

    /**
     * Get upcoming replenishments
     *
     * @param int $limit Number of replenishments to retrieve
     * @return array
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    private function get_upcoming_replenishments($limit = 5)
    {
        global $wpdb;
        
        $reminders_table = fbs_stockmind_get_table_name('reminders');
        
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is from trusted source, dashboard stats need real-time data
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT r.*, pr.post_title as product_name
             FROM $reminders_table r
             LEFT JOIN {$wpdb->posts} pr ON r.product_id = pr.ID
             WHERE r.is_active = 1
             AND pr.post_status = 'publish'
             AND pr.post_type = 'product'
             ORDER BY r.created_at DESC
             LIMIT %d",
            $limit
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        $replenishments = [];
        foreach ($results as $result) {
            $product = wc_get_product($result->product_id);
            if (!$product) {
                continue;
            }
            
            $replenishments[] = [
                'id' => $result->id,
                'customer_email' => $result->customer_email,
                'product_id' => $result->product_id,
                'product_name' => $result->product_name,
                'product_image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail'),
                'order_id' => $result->order_id,
                'created_at' => $result->created_at,
                'last_reminder_sent' => $result->last_reminder_sent,
                'reminder_count' => $result->reminder_count,
            ];
        }
        
        return $replenishments;
    }

    /**
     * Get count of products with low stock
     *
     * @return int
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    private function get_low_stock_products_count()
    {
        global $wpdb;

        // Respect WooCommerce's "Low stock threshold" (store-wide) and per-product overrides.
        $global_threshold = absint(get_option('woocommerce_notify_low_stock_amount', 2));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate low-stock count honoring per-product thresholds; no WP API exposes this
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT IF(p.post_type = 'product_variation', p.post_parent, p.ID))
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_manage_stock' AND m.meta_value = 'yes'
             INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_stock'
             LEFT JOIN {$wpdb->postmeta} l ON l.post_id = p.ID AND l.meta_key = '_low_stock_amount'
             LEFT JOIN {$wpdb->postmeta} pl ON pl.post_id = p.post_parent AND p.post_parent > 0 AND pl.meta_key = '_low_stock_amount'
             LEFT JOIN {$wpdb->posts} pp ON pp.ID = p.post_parent
             WHERE ((p.post_type = 'product' AND p.post_status = 'publish')
                 OR (p.post_type = 'product_variation' AND p.post_status = 'publish' AND pp.post_status = 'publish'))
               AND CAST(s.meta_value AS DECIMAL(20,4)) > 0
               AND CAST(s.meta_value AS DECIMAL(20,4)) <= CAST(COALESCE(NULLIF(l.meta_value, ''), NULLIF(pl.meta_value, ''), %d) AS DECIMAL(20,4))",
            $global_threshold
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return (int) $count;
    }

    /**
     * Calculate days until runout using date-to-date difference (no time-of-day drift)
     *
     * @param string $runout_date The predicted runout date
     * @return int
     * @since 1.0.0
     * @author Fazle Bari <fazle@fbsfusion.com>
     */
    private function calculate_days_until_runout($runout_date)
    {
        $target_ts = strtotime($runout_date . ' 00:00:00 UTC');
        $today_ts  = strtotime(gmdate('Y-m-d') . ' 00:00:00 UTC');
        if (!$target_ts || !$today_ts) {
            return 0;
        }
        return max(0, (int) round(($target_ts - $today_ts) / DAY_IN_SECONDS));
    }

    /**
     * Register WP Dashboard widget
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function register_dashboard_widget()
    {
        if (fbs_stockmind_can_manage()) {
            wp_add_dashboard_widget(
                'fbs_stockmind_dashboard_widget',
                __('StockMind Alerts', 'fbs-stockmind'),
                [$this, 'render_dashboard_widget']
            );
        }
    }

    /**
     * Render WP Dashboard widget
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function render_dashboard_widget()
    {
        $predictions = $this->get_recent_predictions(3);
        
        if (empty($predictions)) {
            echo '<p>' . esc_html__('No critical stock alerts right now. You are fully stocked!', 'fbs-stockmind') . '</p>';
        } else {
            echo '<ul style="margin: 0; padding: 0; list-style: none;">';
            foreach ($predictions as $prediction) {
                echo '<li style="margin-bottom: 10px; padding-bottom: 10px; border-bottom: 1px solid #eee;">';
                echo '<strong><a href="' . esc_url(get_edit_post_link($prediction['product_id'])) . '" target="_blank" style="text-decoration: none; color: inherit;">' . esc_html($prediction['product_name']) . '</a></strong><br>';
                /* translators: %d: number of days */
                echo '<span style="color: #d63638;">' . esc_html(sprintf(__('Runs out in %d days', 'fbs-stockmind'), max(0, ceil($prediction['days_until_runout'])))) . '</span>';
                echo '</li>';
            }
            echo '</ul>';
        }
        
        echo '<a href="' . esc_url(admin_url('admin.php?page=fbs-stockmind')) . '" class="button">' . esc_html__('View Full Dashboard', 'fbs-stockmind') . '</a>';
    }
}
