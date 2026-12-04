<?php
/**
 * Main FBS StockMind plugin class
 *
 * @package fbs-stockmind
 * @since 1.0.0
 * @author Fazle Bari <fazlebarisn@gmail.com>
 */

namespace FBS_StockMind\Inc;

use FBS_StockMind\Inc\Traits\Singleton;

defined('ABSPATH') or die('Nice Try!');

class FBS_StockMind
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
        $this->setup_hooks();
        $this->load_classes();
    }

    /**
     * Setup WordPress hooks
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    protected function setup_hooks()
    {
        add_action('init', [$this, 'load_textdomain']);
        add_action('admin_init', [$this, 'maybe_upgrade_database']);
        add_action('wp_ajax_fbs_stockmind_ajax', [$this, 'handle_ajax_request']);
        add_action('wp_ajax_nopriv_fbs_stockmind_ajax', [$this, 'handle_ajax_request']);
        
        // WooCommerce thank-you page reminder widget (frontend only)
        add_action('woocommerce_thankyou', [$this, 'show_replenishment_reminder'], 10, 1);
        
        // Cron jobs
        add_action('fbs_stockmind_daily_predictions', [$this, 'run_daily_predictions']);
        add_action('fbs_stockmind_daily_reminders', [$this, 'run_daily_reminders']);
        
        // Schedule cron jobs if not already scheduled
        if (!wp_next_scheduled('fbs_stockmind_daily_predictions')) {
            wp_schedule_event(time(), 'daily', 'fbs_stockmind_daily_predictions');
        }
        
        if (!wp_next_scheduled('fbs_stockmind_daily_reminders')) {
            wp_schedule_event(time(), 'daily', 'fbs_stockmind_daily_reminders');
        }
    }

    /**
     * Run seamless database & option upgrades when updating the plugin.
     *
     * @since 1.3.0
     * @return void
     */
    public function maybe_upgrade_database()
    {
        Activate::ensure_database_ready();
    }

    /**
     * Load required classes
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    protected function load_classes()
    {
        // Manually include required classes to avoid autoloader issues
        $required_files = [
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/admin/class-menu.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/admin/class-dashboard.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/admin/class-settings.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/admin/class-assets.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-predictor.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-supplier-manager.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-customer-reminders.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-notification-system.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-event-listener.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-background-processor.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-data-migrator.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-ai-tools.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-ai-assistant.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-inventory-insights.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-waitlist.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/features/class-admin-digest.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/admin/class-product-columns.php',
            FBS_STOCKMIND_DIR_PATH . '/inc/classes/ajax/class-ajax-handler.php',
        ];
        
        foreach ($required_files as $file) {
            if (file_exists($file)) {
                require_once $file;
            }
        }
        
        // Load core classes
        Admin\Menu::get_instance();
        Admin\Dashboard::get_instance();
        Admin\Settings::get_instance();
        Admin\Assets::get_instance();
        
        // Load feature classes
        Features\Predictor::get_instance();
        Features\Supplier_Manager::get_instance();
        Features\Customer_Reminders::get_instance();
        Features\Notification_System::get_instance();
        Features\Event_Listener::get_instance();
        Features\Background_Processor::get_instance();
        Features\Data_Migrator::get_instance();
        Features\AI_Tools::get_instance();
        Features\AI_Assistant::get_instance();
        Features\Inventory_Insights::get_instance();
        Features\Waitlist::get_instance();
        Features\Admin_Digest::get_instance();

        if (is_admin()) {
            Admin\Product_Columns::get_instance();
        }
        
        // Load AJAX handlers
        Ajax\Ajax_Handler::get_instance();
    }

    /**
     * Load plugin text domain
     * 
     * Note: load_plugin_textdomain() is no longer needed for WordPress.org plugins
     * as WordPress automatically loads translations since version 4.6.
     * This method is kept for backward compatibility but does nothing.
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function load_textdomain()
    {
        // WordPress automatically loads plugin translations since 4.6
        // No action needed for WordPress.org hosted plugins
    }

    /**
     * Enqueue admin assets
     *
     * @param string $hook The current admin page hook
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function enqueue_admin_assets($hook)
    {
        // Only load on StockMind admin pages
        if (strpos($hook, 'fbs-stockmind') === false) {
            return;
        }

        // Enqueue CSS
        wp_enqueue_style(
            'fbs-stockmind-admin',
            FBS_STOCKMIND_URL . '/assets/css/admin.css',
            [],
            FBS_STOCKMIND_VERSION
        );

        // Enqueue JavaScript
        wp_enqueue_script(
            'fbs-stockmind-admin',
            FBS_STOCKMIND_URL . '/assets/js/admin.js',
            ['jquery'],
            FBS_STOCKMIND_VERSION,
            true
        );

        // Localize script for AJAX
        wp_localize_script('fbs-stockmind-admin', 'fbsStockMind', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('fbs_stockmind_nonce'),
            'strings' => [
                'loading' => __('Loading...', 'fbs-stockmind'),
                'error' => __('An error occurred. Please try again.', 'fbs-stockmind'),
                'success' => __('Operation completed successfully.', 'fbs-stockmind'),
                'confirm' => __('Are you sure?', 'fbs-stockmind'),
            ],
        ]);
    }

    /**
     * Handle AJAX requests
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function handle_ajax_request()
    {
        // Verify nonce
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce is verified, not sanitized
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'fbs_stockmind_nonce')) {
            wp_die(esc_html__('Security check failed.', 'fbs-stockmind'));
        }

        $action = isset($_POST['action_type']) ? sanitize_text_field(wp_unslash($_POST['action_type'])) : '';
        
        // Route to appropriate handler
        switch ($action) {
            case 'set_reminder':
                Features\Customer_Reminders::get_instance()->handle_set_reminder();
                break;
            case 'dismiss_prediction':
                Features\Predictor::get_instance()->handle_dismiss_prediction();
                break;
            case 'create_purchase_draft':
                Features\Predictor::get_instance()->handle_create_purchase_draft();
                break;
            case 'save_settings':
                Admin\Settings::get_instance()->handle_save_settings();
                break;
            case 'join_waitlist':
                Features\Waitlist::get_instance()->handle_join();
                break;
            case 'send_test_digest':
                Features\Admin_Digest::get_instance()->handle_send_test();
                break;
            default:
                wp_send_json_error(__('Invalid action.', 'fbs-stockmind'));
        }
    }

    /**
     * Show replenishment reminder on thank you page
     *
     * @param int $order_id The order ID
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function show_replenishment_reminder($order_id)
    {
        if (!$order_id) {
            return;
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $replenishable_products = [];
        
        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();
            if ($product_id && fbs_stockmind_is_product_replenishable($product_id)) {
                $replenishable_products[] = [
                    'id' => $product_id,
                    'name' => $item->get_name(),
                    'quantity' => $item->get_quantity(),
                ];
            }
        }

        if (!empty($replenishable_products)) {
            Features\Customer_Reminders::get_instance()->display_reminder_form($replenishable_products, $order_id);
        }
    }

    /**
     * Run daily predictions cron job
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function run_daily_predictions()
    {
        Features\Predictor::get_instance()->calculate_all_predictions();
    }

    /**
     * Run daily reminders cron job
     *
     * @since 1.0.0
     * @author Fazle Bari <fazlebarisn@gmail.com>
     */
    public function run_daily_reminders()
    {
        Features\Customer_Reminders::get_instance()->process_reminders();
    }
}
