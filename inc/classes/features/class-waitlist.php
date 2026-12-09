<?php
/**
 * Back-in-stock waitlist: "Notify me when available" for out-of-stock products.
 *
 * @package fbs-stockmind
 * @since 1.4.0
 * @author Fazle Bari <fazle@fbsfusion.com>
 */

namespace FBS_StockMind\Inc\Features;

use FBS_StockMind\Inc\Traits\Singleton;

defined('ABSPATH') or die('Nice Try!');

class Waitlist
{
    use Singleton;

    /**
     * Cron / Action Scheduler hook that sends notifications for one product.
     */
    const NOTIFY_HOOK = 'fbs_stockmind_waitlist_notify';

    /**
     * Emails sent per batch.
     */
    const BATCH_SIZE = 50;

    /**
     * Per-request cache of waiting counts keyed by product ID.
     *
     * @var array<int,int>|null
     */
    private $waiting_counts = null;

    /**
     * Constructor
     */
    protected function __construct()
    {
        // Notification delivery always runs so queued emails still go out after a toggle change.
        add_action(self::NOTIFY_HOOK, [$this, 'send_notifications'], 10, 1);
        add_action('admin_post_fbs_stockmind_waitlist_action', [$this, 'handle_admin_action']);

        if (!self::is_enabled()) {
            return;
        }

        // Priority 31: directly below WooCommerce's add-to-cart / out-of-stock notice (30) and above SKU/meta (40).
        add_action('woocommerce_single_product_summary', [$this, 'render_product_form'], 31);
        add_shortcode('fbs_stockmind_waitlist', [$this, 'render_shortcode']);

        add_action('woocommerce_product_set_stock_status', [$this, 'on_stock_status_change'], 10, 2);
        add_action('woocommerce_variation_set_stock_status', [$this, 'on_stock_status_change'], 10, 2);
    }

    /**
     * Is the waitlist feature enabled?
     *
     * @return bool
     */
    public static function is_enabled()
    {
        return (bool) fbs_stockmind_get_option('enable_waitlist', true);
    }

    /**
     * Table name helper.
     *
     * @return string
     */
    private function table()
    {
        return fbs_stockmind_get_table_name('waitlist');
    }

    /* -----------------------------------------------------------------
     * Frontend
     * -------------------------------------------------------------- */

    /**
     * Render the form on single product pages.
     *
     * @return void
     */
    public function render_product_form()
    {
        global $product;

        if (!$product instanceof \WC_Product) {
            return;
        }

        echo $this->get_form_html($product); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template output is escaped inside get_form_html()
    }

    /**
     * [fbs_stockmind_waitlist product_id="123"] shortcode.
     *
     * @param array $atts Shortcode attributes.
     * @return string
     */
    public function render_shortcode($atts)
    {
        $atts = shortcode_atts(['product_id' => 0], $atts, 'fbs_stockmind_waitlist');

        $product_id = absint($atts['product_id']);
        if (!$product_id) {
            global $product;
            $product_id = $product instanceof \WC_Product ? $product->get_id() : get_the_ID();
        }

        $product = $product_id ? wc_get_product($product_id) : null;
        if (!$product) {
            return '';
        }

        return $this->get_form_html($product, true);
    }

    /**
     * Check whether a product (or any variation of a variable product) is effectively in stock.
     *
     * @param \WC_Product $product Product object.
     * @return bool
     */
    private function is_effectively_in_stock($product)
    {
        $in_stock = $product->is_in_stock();

        if ($product->is_type('variable') && $in_stock && method_exists($product, 'get_available_variations')) {
            $available = $product->get_available_variations();
            foreach ($available as $var) {
                if (!empty($var['is_in_stock'])) {
                    return true;
                }
            }
            return false;
        }

        return (bool) $in_stock;
    }

    /**
     * Build the form HTML.
     *
     * @param \WC_Product $product        Product object.
     * @param bool        $from_shortcode Whether called from a shortcode.
     * @return string
     */
    public function get_form_html($product, $from_shortcode = false)
    {
        $is_variable = $product->is_type('variable');
        $in_stock    = $this->is_effectively_in_stock($product);

        // Simple/other products that are in stock (or on backorder) don't need a waitlist.
        if ($in_stock && !$is_variable) {
            return '';
        }

        wp_enqueue_style('fbs-stockmind-frontend');
        wp_enqueue_script('fbs-stockmind-frontend');

        $user          = wp_get_current_user();
        $prefill_email = ($user && $user->exists()) ? $user->user_email : '';
        // Variable products that are in stock overall: form stays hidden until an out-of-stock variation is picked.
        $hidden        = $is_variable && $in_stock;
        $product_id    = $product->get_id();
        $waiting       = $this->get_waiting_count($product_id);

        ob_start();
        include FBS_STOCKMIND_DIR_PATH . '/inc/templates/frontend/waitlist-form.php';
        return (string) ob_get_clean();
    }

    /**
     * AJAX: join the waitlist (routed via fbs_stockmind_ajax, nonce already verified).
     *
     * @return void
     */
    public function handle_join()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in the main AJAX router before dispatch
        $product_id   = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
        $variation_id = isset($_POST['variation_id']) ? absint(wp_unslash($_POST['variation_id'])) : 0;
        $email        = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $honeypot     = isset($_POST['website']) ? sanitize_text_field(wp_unslash($_POST['website'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if (!self::is_enabled()) {
            wp_send_json_error(__('The waitlist is currently unavailable.', 'fbs-stockmind'));
        }

        // Bots fill hidden fields; pretend success.
        if ('' !== $honeypot) {
            wp_send_json_success(__('You\'re on the list! We\'ll email you when it\'s back.', 'fbs-stockmind'));
        }

        if (!is_email($email)) {
            wp_send_json_error(__('Please enter a valid email address.', 'fbs-stockmind'));
        }

        $product = wc_get_product($variation_id ? $variation_id : $product_id);
        if (!$product || ($variation_id && $product->get_parent_id() !== $product_id)) {
            wp_send_json_error(__('Product not found.', 'fbs-stockmind'));
        }
        if ($this->is_effectively_in_stock($product)) {
            wp_send_json_error(__('Good news: this product is already in stock!', 'fbs-stockmind'));
        }

        if ($this->is_rate_limited()) {
            wp_send_json_error(__('Too many requests. Please try again later.', 'fbs-stockmind'));
        }

        $result = $this->add_subscriber($product_id, $variation_id, $email);
        if ('exists' === $result) {
            wp_send_json_success(__('You\'re already on the list. We\'ll email you when it\'s back.', 'fbs-stockmind'));
        }
        if (!$result) {
            wp_send_json_error(__('Could not save your request. Please try again.', 'fbs-stockmind'));
        }

        do_action('fbs_stockmind_waitlist_joined', $product_id, $variation_id, $email);

        wp_send_json_success(__('You\'re on the list! We\'ll email you as soon as it\'s back in stock.', 'fbs-stockmind'));
    }

    /**
     * Basic IP rate limit: 10 sign-ups per hour.
     *
     * @return bool
     */
    private function is_rate_limited()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        if ('' === $ip) {
            return false;
        }
        $key   = 'fbs_sm_wl_' . md5($ip);
        $count = (int) get_transient($key);
        if ($count >= 10) {
            return true;
        }
        set_transient($key, $count + 1, HOUR_IN_SECONDS);

        return false;
    }

    /**
     * Insert or re-activate a subscriber.
     *
     * @param int    $product_id   Parent product ID.
     * @param int    $variation_id Variation ID or 0.
     * @param string $email        Email.
     * @return bool|string true on insert, 'exists' if already waiting, false on failure.
     */
    public function add_subscriber($product_id, $variation_id, $email)
    {
        global $wpdb;
        $table = $this->table();
        $email = strtolower(trim($email));

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name from trusted prefix, real-time duplicate check
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, is_active, notified_at FROM {$table} WHERE product_id = %d AND variation_id = %d AND email = %s",
            $product_id,
            $variation_id,
            $email
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ($existing) {
            if ((int) $existing->is_active === 1 && empty($existing->notified_at)) {
                return 'exists';
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Re-activating a custom table row
            $updated = $wpdb->update(
                $table,
                ['is_active' => 1, 'notified_at' => null, 'created_at' => current_time('mysql')],
                ['id' => (int) $existing->id],
                ['%d', null, '%s'],
                ['%d']
            );
            return false !== $updated;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserting into a custom table
        $inserted = $wpdb->insert(
            $table,
            [
                'product_id'   => $product_id,
                'variation_id' => $variation_id,
                'email'        => $email,
                'user_id'      => get_current_user_id(),
                'is_active'    => 1,
                'created_at'   => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%d', '%d', '%s']
        );

        return (bool) $inserted;
    }

    /* -----------------------------------------------------------------
     * Notifications
     * -------------------------------------------------------------- */

    /**
     * Queue notifications when a product or variation comes back in stock.
     *
     * @param int    $product_id   Product or variation ID.
     * @param string $stock_status New stock status.
     * @return void
     */
    public function on_stock_status_change($product_id, $stock_status)
    {
        if ('instock' !== $stock_status) {
            return;
        }
        $this->queue_notifications((int) $product_id);
    }

    /**
     * Queue a background send for a product.
     *
     * @param int $product_id Product or variation ID.
     * @param int $delay      Delay in seconds.
     * @return void
     */
    public function queue_notifications($product_id, $delay = 0)
    {
        if ($product_id <= 0 || !$this->has_waiting_subscribers($product_id)) {
            return;
        }

        $args = [(int) $product_id];

        if (function_exists('as_enqueue_async_action') && function_exists('as_has_scheduled_action')) {
            if (!as_has_scheduled_action(self::NOTIFY_HOOK, $args, 'fbs-stockmind')) {
                if ($delay > 0 && function_exists('as_schedule_single_action')) {
                    as_schedule_single_action(time() + $delay, self::NOTIFY_HOOK, $args, 'fbs-stockmind');
                } else {
                    as_enqueue_async_action(self::NOTIFY_HOOK, $args, 'fbs-stockmind');
                }
            }
            return;
        }

        if (!wp_next_scheduled(self::NOTIFY_HOOK, $args)) {
            wp_schedule_single_event(time() + max(5, $delay), self::NOTIFY_HOOK, $args);
        }
    }

    /**
     * Resolve (parent_id, variation_id) pair for a product/variation ID.
     *
     * @param \WC_Product $product Product.
     * @return array{0:int,1:int}
     */
    private function get_keys($product)
    {
        if ($product->is_type('variation')) {
            return [(int) $product->get_parent_id(), (int) $product->get_id()];
        }

        return [(int) $product->get_id(), 0];
    }

    /**
     * Does a product/variation have waiting subscribers?
     *
     * @param int $product_id Product or variation ID.
     * @return bool
     */
    private function has_waiting_subscribers($product_id)
    {
        $product = wc_get_product($product_id);
        if (!$product) {
            return false;
        }
        list($parent_id, $variation_id) = $this->get_keys($product);

        global $wpdb;
        $table = $this->table();
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name from trusted prefix
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE product_id = %d AND variation_id = %d AND is_active = 1 AND notified_at IS NULL",
            $parent_id,
            $variation_id
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $count > 0;
    }

    /**
     * Send one batch of back-in-stock emails for a product/variation.
     *
     * @param int $product_id Product or variation ID.
     * @return int Number of emails sent.
     */
    public function send_notifications($product_id)
    {
        $product = wc_get_product(absint($product_id));
        if (!$product || !$product->is_in_stock()) {
            return 0;
        }
        list($parent_id, $variation_id) = $this->get_keys($product);

        global $wpdb;
        $table = $this->table();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name from trusted prefix, batch processing
        $subscribers = $wpdb->get_results($wpdb->prepare(
            "SELECT id, email FROM {$table} WHERE product_id = %d AND variation_id = %d AND is_active = 1 AND notified_at IS NULL ORDER BY id ASC LIMIT %d",
            $parent_id,
            $variation_id,
            self::BATCH_SIZE
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        if (empty($subscribers)) {
            return 0;
        }

        $sent = 0;
        foreach ($subscribers as $subscriber) {
            if ($this->send_email($subscriber->email, $product)) {
                $sent++;
            }
            // Mark processed either way to avoid retry storms on broken addresses.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Updating custom table row
            $wpdb->update(
                $table,
                ['notified_at' => current_time('mysql'), 'is_active' => 0],
                ['id' => (int) $subscriber->id],
                ['%s', '%d'],
                ['%d']
            );
        }

        do_action('fbs_stockmind_waitlist_notified', $product->get_id(), $sent);

        // More subscribers waiting? Queue the next batch.
        if (count($subscribers) >= self::BATCH_SIZE) {
            $this->queue_notifications($product->get_id(), 60);
        }

        return $sent;
    }

    /**
     * Send a single back-in-stock email.
     *
     * @param string      $email   Recipient.
     * @param \WC_Product $product Product or variation.
     * @return bool
     */
    private function send_email($email, $product)
    {
        if (!is_email($email)) {
            return false;
        }

        $product_name  = wp_strip_all_tags($product->get_name());
        $product_url   = $product->get_permalink();
        $image_id      = $product->get_image_id();
        $product_image = $image_id ? wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : '';
        $product_price = $product->get_price_html();

        /* translators: %s: product name */
        $subject = sprintf(__('Back in stock: %s', 'fbs-stockmind'), $product_name);
        $subject = apply_filters('fbs_stockmind_waitlist_email_subject', $subject, $product);

        ob_start();
        include FBS_STOCKMIND_DIR_PATH . '/inc/templates/email/back-in-stock.php';
        $message = (string) ob_get_clean();

        $raw_name  = (string) fbs_stockmind_get_option('email_from_name', get_bloginfo('name'));
        $from_name = trim(preg_replace('/[\r\n<>"]+/', '', wp_strip_all_tags($raw_name)));
        if ('' === $from_name) {
            $from_name = trim(preg_replace('/[\r\n<>"]+/', '', wp_strip_all_tags(get_bloginfo('name'))));
        }
        $raw_email  = sanitize_email((string) fbs_stockmind_get_option('email_from_address', get_option('admin_email')));
        $from_email = is_email($raw_email) ? $raw_email : sanitize_email((string) get_option('admin_email'));

        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $from_name . ' <' . $from_email . '>',
        ];

        return wp_mail($email, $subject, $message, $headers);
    }

    /* -----------------------------------------------------------------
     * Stats & admin
     * -------------------------------------------------------------- */

    /**
     * Waiting subscriber count for a parent product (all variations).
     *
     * @param int $product_id Parent product ID.
     * @return int
     */
    public function get_waiting_count($product_id)
    {
        if (null === $this->waiting_counts) {
            $this->waiting_counts = [];
            foreach ($this->get_product_summary() as $row) {
                $pid = (int) $row['product_id'];
                if (!isset($this->waiting_counts[$pid])) {
                    $this->waiting_counts[$pid] = 0;
                }
                $this->waiting_counts[$pid] += (int) $row['waiting'];
            }
        }

        return isset($this->waiting_counts[$product_id]) ? $this->waiting_counts[$product_id] : 0;
    }

    /**
     * Total waiting subscribers across the store.
     *
     * @return int
     */
    public function get_total_waiting()
    {
        $total = 0;
        foreach ($this->get_product_summary() as $row) {
            $total += (int) $row['waiting'];
        }

        return $total;
    }

    /**
     * Per product/variation summary rows.
     *
     * @return array
     */
    public function get_product_summary()
    {
        static $cache = null;
        if (null !== $cache) {
            return $cache;
        }

        global $wpdb;
        $table = $this->table();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name from trusted prefix, admin summary
        $rows = $wpdb->get_results(
            "SELECT product_id, variation_id,
                    SUM(CASE WHEN is_active = 1 AND notified_at IS NULL THEN 1 ELSE 0 END) AS waiting,
                    SUM(CASE WHEN notified_at IS NOT NULL THEN 1 ELSE 0 END) AS notified,
                    MAX(created_at) AS last_signup
             FROM {$table}
             GROUP BY product_id, variation_id
             ORDER BY waiting DESC, last_signup DESC
             LIMIT 500",
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        $cache = is_array($rows) ? $rows : [];

        return $cache;
    }

    /**
     * Most recent sign-ups.
     *
     * @param int $limit Rows.
     * @return array
     */
    public function get_recent_signups($limit = 50)
    {
        global $wpdb;
        $table = $this->table();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name from trusted prefix, admin list
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d",
            absint($limit)
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        return is_array($rows) ? $rows : [];
    }

    /**
     * Handle admin actions (delete subscriber / send now).
     *
     * @return void
     */
    public function handle_admin_action()
    {
        if (!fbs_stockmind_can_manage()) {
            wp_die(esc_html__('You do not have permission to do this.', 'fbs-stockmind'));
        }
        check_admin_referer('fbs_stockmind_waitlist_action');

        $task  = isset($_POST['task']) ? sanitize_key(wp_unslash($_POST['task'])) : '';
        $id    = isset($_POST['id']) ? absint(wp_unslash($_POST['id'])) : 0;
        $notice = '';

        if ('delete' === $task && $id) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Deleting custom table row
            $wpdb->delete($this->table(), ['id' => $id], ['%d']);
            $notice = 'deleted';
        } elseif ('send' === $task && $id) {
            $sent   = $this->send_notifications($id);
            $notice = 'sent-' . $sent;
        }

        wp_safe_redirect(add_query_arg(['page' => 'fbs-stockmind-waitlist', 'fbs_notice' => $notice], admin_url('admin.php')));
        exit;
    }

    /**
     * Admin waitlist page.
     *
     * @return void
     */
    public function render_admin_page()
    {
        if (!fbs_stockmind_can_manage()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'fbs-stockmind'));
        }

        $summary   = $this->get_product_summary();
        $recent    = $this->get_recent_signups(50);
        $total     = $this->get_total_waiting();
        $enabled   = self::is_enabled();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice after a nonce-verified redirect
        $notice    = isset($_GET['fbs_notice']) ? sanitize_text_field(wp_unslash($_GET['fbs_notice'])) : '';

        include FBS_STOCKMIND_DIR_PATH . '/inc/templates/admin/waitlist.php';
    }
}
