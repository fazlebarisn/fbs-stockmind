<?php
/**
 * Inventory insights: stock value, days of cover, dead stock & overstock.
 *
 * Builds a lightweight, cached snapshot of every stock-managed product using
 * two aggregate SQL queries (stock + sales), so it stays fast on large catalogs.
 *
 * @package fbs-stockmind
 * @since 1.4.0
 * @author Fazle Bari <fazle@fbsfusion.com>
 */

namespace FBS_StockMind\Inc\Features;

use FBS_StockMind\Inc\Traits\Singleton;

defined('ABSPATH') or die('Nice Try!');

class Inventory_Insights
{
    use Singleton;

    /**
     * Transient key for the cached snapshot.
     */
    const CACHE_KEY = 'fbs_stockmind_inventory_insights';

    /**
     * Velocity window in days.
     */
    const VELOCITY_DAYS = 30;

    /**
     * Post meta key storing days of cover (used for sortable product column).
     */
    const DAYS_META = '_fbs_stockmind_days_left';

    /**
     * Constructor
     */
    protected function __construct()
    {
        add_action('fbs_stockmind_daily_predictions', [$this, 'refresh_days_left_meta'], 20);
        add_action('fbs_stockmind_refresh_days_left', [$this, 'refresh_days_left_meta']);
        add_action('admin_init', [$this, 'maybe_handle_refresh_request']);

        // Keep stock value & days-of-cover fresh after manual stock edits.
        add_action('woocommerce_product_set_stock', [__CLASS__, 'flush_cache']);
        add_action('woocommerce_variation_set_stock', [__CLASS__, 'flush_cache']);
    }

    /**
     * Flush cache when the merchant clicks "Refresh" on the Inventory Health page.
     *
     * @return void
     */
    public function maybe_handle_refresh_request()
    {
        if (!isset($_GET['fbs_sm_refresh_insights'], $_GET['_wpnonce'])) {
            return;
        }
        if (!fbs_stockmind_can_manage()) {
            return;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'fbs_sm_refresh_insights')) {
            return;
        }

        self::flush_cache();
        $this->refresh_days_left_meta();

        wp_safe_redirect(admin_url('admin.php?page=fbs-stockmind-inventory-health'));
        exit;
    }

    /**
     * Delete the cached snapshot.
     *
     * @return void
     */
    public static function flush_cache()
    {
        delete_transient(self::CACHE_KEY);
    }

    /**
     * Get the per-product inventory snapshot (top-level product IDs).
     *
     * Each row: id, stock, value, sold_30, velocity, days_left (float|null), last_sale (Y-m-d|''), created (Y-m-d).
     *
     * @param bool $force Bypass cache.
     * @return array<int, array>
     */
    public function get_product_rows($force = false)
    {
        if (!$force) {
            $cached = get_transient(self::CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
        }

        global $wpdb;

        // 1) Stock rows for every stock-managed product & variation.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate inventory snapshot, cached in a transient below
        $stock_rows = $wpdb->get_results(
            "SELECT p.ID AS id,
                    IF(p.post_type = 'product_variation', p.post_parent, p.ID) AS top_id,
                    IF(p.post_type = 'product_variation', pp.post_date, p.post_date) AS created,
                    CAST(s.meta_value AS DECIMAL(20,4)) AS stock,
                    CAST(pr.meta_value AS DECIMAL(20,4)) AS price
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_manage_stock' AND m.meta_value = 'yes'
             INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_stock'
             LEFT JOIN {$wpdb->postmeta} pr ON pr.post_id = p.ID AND pr.meta_key = '_price'
             LEFT JOIN {$wpdb->posts} pp ON pp.ID = p.post_parent
             WHERE (p.post_type = 'product' AND p.post_status IN ('publish','private'))
                OR (p.post_type = 'product_variation' AND p.post_status = 'publish' AND pp.post_status IN ('publish','private'))",
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        // 2) Sales aggregated to top-level product IDs.
        $sales_table = fbs_stockmind_get_table_name('daily_sales');
        $since       = gmdate('Y-m-d', strtotime('-' . self::VELOCITY_DAYS . ' days'));

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name from trusted prefix, cached in a transient below
        $sales_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT IF(p.post_type = 'product_variation', p.post_parent, ds.product_id) AS top_id,
                    SUM(CASE WHEN ds.date >= %s THEN ds.units_sold - ds.refund_quantity ELSE 0 END) AS sold_30,
                    MAX(CASE WHEN ds.units_sold > 0 THEN ds.date ELSE NULL END) AS last_sale
             FROM {$sales_table} ds
             LEFT JOIN {$wpdb->posts} p ON p.ID = ds.product_id
             GROUP BY top_id",
            $since
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        $sales = [];
        foreach ((array) $sales_rows as $row) {
            $sales[(int) $row['top_id']] = [
                'sold_30'   => max(0, (float) $row['sold_30']),
                'last_sale' => $row['last_sale'] ? (string) $row['last_sale'] : '',
            ];
        }

        $products = [];
        foreach ((array) $stock_rows as $row) {
            $top_id = (int) $row['top_id'];
            if ($top_id <= 0) {
                continue;
            }
            $stock = (float) $row['stock'];
            $price = (float) apply_filters('fbs_stockmind_inventory_unit_value', (float) $row['price'], (int) $row['id']);

            if (!isset($products[$top_id])) {
                $products[$top_id] = [
                    'id'      => $top_id,
                    'stock'   => 0.0,
                    'value'   => 0.0,
                    'created' => substr((string) $row['created'], 0, 10),
                ];
            }
            $products[$top_id]['stock'] += $stock;
            if ($stock > 0) {
                $products[$top_id]['value'] += $stock * max(0, $price);
            }
        }

        foreach ($products as $top_id => $data) {
            $sold_30   = isset($sales[$top_id]) ? $sales[$top_id]['sold_30'] : 0.0;
            $velocity  = $sold_30 / self::VELOCITY_DAYS;
            $days_left = null;
            if ($data['stock'] <= 0) {
                $days_left = 0.0;
            } elseif ($velocity > 0) {
                $days_left = round($data['stock'] / $velocity, 1);
            }

            $products[$top_id]['sold_30']   = $sold_30;
            $products[$top_id]['velocity']  = $velocity;
            $products[$top_id]['days_left'] = $days_left;
            $products[$top_id]['last_sale'] = isset($sales[$top_id]) ? $sales[$top_id]['last_sale'] : '';
        }

        set_transient(self::CACHE_KEY, $products, HOUR_IN_SECONDS);

        return $products;
    }

    /**
     * Get a single product's insight row.
     *
     * @param int $product_id Top-level product ID.
     * @return array|null
     */
    public function get_product_row($product_id)
    {
        $rows = $this->get_product_rows();
        $product_id = absint($product_id);

        return isset($rows[$product_id]) ? $rows[$product_id] : null;
    }

    /**
     * Headline inventory KPIs.
     *
     * @return array{value: float, units: float, skus: int, dead_value: float, dead_count: int, over_value: float, over_count: int}
     */
    public function get_summary()
    {
        $rows    = $this->get_product_rows();
        $summary = [
            'value'      => 0.0,
            'units'      => 0.0,
            'skus'       => 0,
            'dead_value' => 0.0,
            'dead_count' => 0,
            'over_value' => 0.0,
            'over_count' => 0,
        ];

        foreach ($rows as $row) {
            if ($row['stock'] <= 0) {
                continue;
            }
            $summary['value'] += $row['value'];
            $summary['units'] += $row['stock'];
            $summary['skus']++;
        }

        foreach ($this->get_dead_stock() as $row) {
            $summary['dead_value'] += $row['value'];
            $summary['dead_count']++;
        }
        foreach ($this->get_overstock() as $row) {
            $summary['over_value'] += $row['value'];
            $summary['over_count']++;
        }

        return $summary;
    }

    /**
     * Products with stock on hand but no sales in N days.
     *
     * @param int $limit Max rows (0 = all).
     * @return array
     */
    public function get_dead_stock($limit = 0)
    {
        $days   = max(14, absint(fbs_stockmind_get_option('dead_stock_days', 90)));
        $cutoff = gmdate('Y-m-d', strtotime('-' . $days . ' days'));
        $dead   = [];

        foreach ($this->get_product_rows() as $row) {
            if ($row['stock'] <= 0) {
                continue;
            }
            $reference = '' !== $row['last_sale'] ? $row['last_sale'] : $row['created'];
            if ('' !== $reference && $reference < $cutoff) {
                $row['idle_days'] = (int) floor((time() - strtotime($reference)) / DAY_IN_SECONDS);
                $dead[] = $row;
            }
        }

        usort($dead, [$this, 'sort_by_value_desc']);

        return $limit > 0 ? array_slice($dead, 0, $limit) : $dead;
    }

    /**
     * Products that are selling, but with more days of cover than the overstock threshold.
     *
     * @param int $limit Max rows (0 = all).
     * @return array
     */
    public function get_overstock($limit = 0)
    {
        $threshold = max(30, absint(fbs_stockmind_get_option('overstock_days', 180)));
        $over      = [];

        foreach ($this->get_product_rows() as $row) {
            if ($row['stock'] > 0 && null !== $row['days_left'] && $row['days_left'] > $threshold) {
                $over[] = $row;
            }
        }

        usort($over, [$this, 'sort_by_value_desc']);

        return $limit > 0 ? array_slice($over, 0, $limit) : $over;
    }

    /**
     * Sort helper.
     *
     * @param array $a Row A.
     * @param array $b Row B.
     * @return int
     */
    public function sort_by_value_desc($a, $b)
    {
        return $b['value'] <=> $a['value'];
    }

    /**
     * Net units sold per day over the last N days (zero-filled), oldest first.
     *
     * @param int $days Number of days.
     * @return array<string, float> date => units
     */
    public function get_velocity_series($days = 30)
    {
        $days      = max(7, min(90, absint($days)));
        $cache_key = 'fbs_stockmind_velocity_' . $days;
        $cached    = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        global $wpdb;
        $sales_table = fbs_stockmind_get_table_name('daily_sales');
        $since       = gmdate('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name from trusted prefix, cached in a transient below
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT date, SUM(units_sold - refund_quantity) AS units FROM {$sales_table} WHERE date >= %s GROUP BY date",
            $since
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        $by_date = [];
        foreach ((array) $rows as $row) {
            $by_date[(string) $row['date']] = max(0, (float) $row['units']);
        }

        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date          = gmdate('Y-m-d', strtotime('-' . $i . ' days'));
            $series[$date] = isset($by_date[$date]) ? $by_date[$date] : 0.0;
        }

        set_transient($cache_key, $series, HOUR_IN_SECONDS);

        return $series;
    }

    /**
     * Render a tiny, dependency-free bar chart for a velocity series.
     *
     * @param array $series date => units.
     * @return string Escaped HTML.
     */
    public function render_velocity_strip($series)
    {
        $max = max(1, max(array_values($series) ?: [0]));
        $html = '<div class="fbs-velocity-strip" role="img" aria-label="' . esc_attr__('Units sold per day, last 30 days', 'fbs-stockmind') . '">';
        foreach ($series as $date => $units) {
            $height = max(4, (int) round(($units / $max) * 100));
            $label  = sprintf(
                /* translators: 1: date, 2: units sold */
                __('%1$s: %2$s units', 'fbs-stockmind'),
                date_i18n(get_option('date_format'), strtotime($date)),
                number_format_i18n($units)
            );
            $html .= '<span class="fbs-velocity-bar' . ($units <= 0 ? ' is-empty' : '') . '" style="height:' . esc_attr($height) . '%" title="' . esc_attr($label) . '"></span>';
        }
        $html .= '</div>';

        return $html;
    }

    /**
     * Classify days of cover into a traffic-light status.
     *
     * @param float|null $days_left Days of cover.
     * @param int        $lead_time Supplier lead time.
     * @return string red|amber|green|none
     */
    public static function get_cover_status($days_left, $lead_time = 0)
    {
        if (null === $days_left) {
            return 'none';
        }
        $lead_time    = $lead_time > 0 ? $lead_time : absint(fbs_stockmind_get_option('default_lead_time', 7));
        $alert_window = absint(fbs_stockmind_get_option('alert_window', 14));

        if ($days_left <= max($lead_time, 7)) {
            return 'red';
        }
        if ($days_left <= $lead_time + $alert_window) {
            return 'amber';
        }

        return 'green';
    }

    /**
     * Persist days-of-cover to post meta so the products list can sort by it.
     *
     * @return void
     */
    public function refresh_days_left_meta()
    {
        $rows = $this->get_product_rows(true);

        foreach ($rows as $product_id => $row) {
            // No sales => sort to the bottom with a large sentinel value.
            $value = null === $row['days_left'] ? 99999 : (float) $row['days_left'];
            update_post_meta($product_id, self::DAYS_META, $value);
        }

        update_option('fbs_stockmind_days_left_refreshed', time(), false);
    }

    /**
     * Admin "Inventory Health" page.
     *
     * @return void
     */
    public function render_admin_page()
    {
        if (!fbs_stockmind_can_manage()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'fbs-stockmind'));
        }

        $summary      = $this->get_summary();
        $dead_stock   = $this->get_dead_stock(50);
        $overstock    = $this->get_overstock(50);
        $series       = $this->get_velocity_series(30);
        $dead_days    = max(14, absint(fbs_stockmind_get_option('dead_stock_days', 90)));
        $over_days    = max(30, absint(fbs_stockmind_get_option('overstock_days', 180)));
        $refresh_url  = wp_nonce_url(admin_url('admin.php?page=fbs-stockmind-inventory-health&fbs_sm_refresh_insights=1'), 'fbs_sm_refresh_insights');
        $insights     = $this;

        include FBS_STOCKMIND_DIR_PATH . '/inc/templates/admin/inventory-health.php';
    }
}
