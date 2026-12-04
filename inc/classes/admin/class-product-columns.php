<?php
/**
 * "Days of Stock" column on Products → All Products.
 *
 * @package fbs-stockmind
 * @since 1.4.0
 * @author Fazle Bari <fazle@fbsfusion.com>
 */

namespace FBS_StockMind\Inc\Admin;

use FBS_StockMind\Inc\Traits\Singleton;
use FBS_StockMind\Inc\Features\Inventory_Insights;
use FBS_StockMind\Inc\Features\Waitlist;

defined('ABSPATH') or die('Nice Try!');

class Product_Columns
{
    use Singleton;

    /**
     * Column key.
     */
    const COLUMN = 'fbs_days_left';

    /**
     * Constructor
     */
    protected function __construct()
    {
        add_filter('manage_edit-product_columns', [$this, 'add_column'], 20);
        add_action('manage_product_posts_custom_column', [$this, 'render_column'], 10, 2);
        add_filter('manage_edit-product_sortable_columns', [$this, 'sortable_column']);
        add_action('pre_get_posts', [$this, 'handle_sorting']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Add the column after the stock column.
     *
     * @param array $columns Columns.
     * @return array
     */
    public function add_column($columns)
    {
        if (!current_user_can('manage_woocommerce')) {
            return $columns;
        }

        $label  = __('Days of Stock', 'fbs-stockmind');
        $result = [];
        $added  = false;
        foreach ($columns as $key => $title) {
            $result[$key] = $title;
            if ('is_in_stock' === $key) {
                $result[self::COLUMN] = $label;
                $added = true;
            }
        }
        if (!$added) {
            $result[self::COLUMN] = $label;
        }

        return $result;
    }

    /**
     * Render the column.
     *
     * @param string $column  Column key.
     * @param int    $post_id Product ID.
     * @return void
     */
    public function render_column($column, $post_id)
    {
        if (self::COLUMN !== $column) {
            return;
        }

        $row = Inventory_Insights::get_instance()->get_product_row($post_id);

        if (null === $row) {
            echo '<span class="fbs-cover-badge fbs-cover-none" title="' . esc_attr__('Stock management is off for this product.', 'fbs-stockmind') . '">—</span>';
        } elseif ($row['stock'] <= 0) {
            echo '<span class="fbs-cover-badge fbs-cover-red">' . esc_html__('Out of stock', 'fbs-stockmind') . '</span>';
        } elseif (null === $row['days_left']) {
            echo '<span class="fbs-cover-badge fbs-cover-none" title="' . esc_attr__('No sales in the last 30 days.', 'fbs-stockmind') . '">' . esc_html__('No sales', 'fbs-stockmind') . '</span>';
        } else {
            $status = Inventory_Insights::get_cover_status($row['days_left']);
            $days   = (int) round($row['days_left']);
            $title  = sprintf(
                /* translators: 1: units sold, 2: stock quantity */
                __('%1$s units sold in the last 30 days. %2$s in stock.', 'fbs-stockmind'),
                number_format_i18n($row['sold_30']),
                number_format_i18n($row['stock'])
            );
            echo '<span class="fbs-cover-badge fbs-cover-' . esc_attr($status) . '" title="' . esc_attr($title) . '">'
                . esc_html(sprintf(
                    /* translators: %s: number of days */
                    _n('%s day', '%s days', $days, 'fbs-stockmind'),
                    $days > 999 ? '999+' : number_format_i18n($days)
                ))
                . '</span>';
        }

        if (Waitlist::is_enabled()) {
            $waiting = Waitlist::get_instance()->get_waiting_count($post_id);
            if ($waiting > 0) {
                echo '<br /><a class="fbs-waitlist-count" href="' . esc_url(admin_url('admin.php?page=fbs-stockmind-waitlist')) . '">🔔 '
                    . esc_html(sprintf(
                        /* translators: %s: number of shoppers */
                        _n('%s waiting', '%s waiting', $waiting, 'fbs-stockmind'),
                        number_format_i18n($waiting)
                    ))
                    . '</a>';
            }
        }
    }

    /**
     * Make the column sortable.
     *
     * @param array $columns Sortable columns.
     * @return array
     */
    public function sortable_column($columns)
    {
        $columns[self::COLUMN] = self::COLUMN;

        return $columns;
    }

    /**
     * Sort by the stored days-of-cover meta (products without the meta are kept, at the end).
     *
     * @param \WP_Query $query Query.
     * @return void
     */
    public function handle_sorting($query)
    {
        if (!is_admin() || !$query->is_main_query() || 'product' !== $query->get('post_type')) {
            return;
        }
        if (self::COLUMN !== $query->get('orderby')) {
            return;
        }

        $query->set('meta_query', [
            'relation' => 'OR',
            'fbs_days' => [
                'key'  => Inventory_Insights::DAYS_META,
                'type' => 'DECIMAL(10,1)',
            ],
            [
                'key'     => Inventory_Insights::DAYS_META,
                'compare' => 'NOT EXISTS',
            ],
        ]);
        $query->set('orderby', 'fbs_days');
    }

    /**
     * Load column styles on the products list and refresh sort data when stale.
     *
     * @param string $hook Admin page hook.
     * @return void
     */
    public function enqueue_assets($hook)
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ('edit.php' !== $hook || !$screen || 'edit-product' !== $screen->id) {
            return;
        }

        wp_enqueue_style(
            'fbs-stockmind-product-columns',
            FBS_STOCKMIND_URL . '/assets/css/product-columns.css',
            [],
            FBS_STOCKMIND_VERSION
        );

        $last = (int) get_option('fbs_stockmind_days_left_refreshed', 0);
        if ((time() - $last) > DAY_IN_SECONDS && !wp_next_scheduled('fbs_stockmind_refresh_days_left')) {
            wp_schedule_single_event(time() + 5, 'fbs_stockmind_refresh_days_left');
        }
    }
}
