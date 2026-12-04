<?php
/**
 * Admin stockout email digest: daily or weekly "reorder by" summary.
 *
 * @package fbs-stockmind
 * @since 1.4.0
 * @author Fazle Bari <fazle@fbsfusion.com>
 */

namespace FBS_StockMind\Inc\Features;

use FBS_StockMind\Inc\Traits\Singleton;

defined('ABSPATH') or die('Nice Try!');

class Admin_Digest
{
    use Singleton;

    /**
     * Cron hook.
     */
    const CRON_HOOK = 'fbs_stockmind_admin_digest';

    /**
     * Constructor
     */
    protected function __construct()
    {
        add_action(self::CRON_HOOK, [$this, 'run']);
        add_action('init', [$this, 'maybe_schedule']);
    }

    /**
     * Keep the cron event in sync with the setting.
     *
     * @return void
     */
    public function maybe_schedule()
    {
        $scheduled = wp_next_scheduled(self::CRON_HOOK);

        if (self::is_enabled()) {
            if (!$scheduled) {
                // First run tomorrow at ~08:00 site time.
                $first = (new \DateTime('tomorrow 08:00', wp_timezone()))->getTimestamp();
                wp_schedule_event($first > time() ? $first : time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
            }
        } elseif ($scheduled) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
        }
    }

    /**
     * Is the digest enabled?
     *
     * @return bool
     */
    public static function is_enabled()
    {
        return (bool) fbs_stockmind_get_option('enable_admin_digest', true);
    }

    /**
     * Cron callback.
     *
     * @return void
     */
    public function run()
    {
        if (!self::is_enabled()) {
            return;
        }

        $frequency = (string) fbs_stockmind_get_option('admin_digest_frequency', 'weekly');
        $last_sent = (int) get_option('fbs_stockmind_admin_digest_last', 0);
        $min_gap   = 'daily' === $frequency ? 20 * HOUR_IN_SECONDS : 6 * DAY_IN_SECONDS + 12 * HOUR_IN_SECONDS;

        if ($last_sent && (time() - $last_sent) < $min_gap) {
            return;
        }

        $this->send(false);
    }

    /**
     * Build and send the digest.
     *
     * @param bool $force Send even if there is nothing to report (test mode).
     * @return bool
     */
    public function send($force = false)
    {
        $data = $this->collect();

        if (!$force && empty($data['at_risk']) && empty($data['waitlist']) && 0 === $data['dead_count']) {
            update_option('fbs_stockmind_admin_digest_last', time(), false);
            return false;
        }

        $count = count($data['at_risk']);
        if ($count > 0) {
            /* translators: %d: number of products */
            $subject = sprintf(_n('StockMind: %d product to reorder soon', 'StockMind: %d products to reorder soon', $count, 'fbs-stockmind'), $count);
        } else {
            $subject = __('StockMind: your inventory digest', 'fbs-stockmind');
        }
        $subject = apply_filters('fbs_stockmind_admin_digest_subject', $subject, $data);

        $html = $this->render($data);
        $to   = (string) fbs_stockmind_get_option('admin_digest_email', '');

        $sent = Notification_System::get_instance()->send_admin_notification($subject, $html, $count > 0 ? 'warning' : 'info', $to);

        if ($sent) {
            update_option('fbs_stockmind_admin_digest_last', time(), false);
        }

        return (bool) $sent;
    }

    /**
     * Collect digest data.
     *
     * @return array
     */
    private function collect()
    {
        $at_risk = [];
        foreach (Predictor::get_instance()->get_active_predictions(25) as $prediction) {
            $at_risk[] = $prediction;
        }
        usort($at_risk, function ($a, $b) {
            return strcmp((string) $a['predicted_runout_date'], (string) $b['predicted_runout_date']);
        });

        $waitlist = [];
        if (Waitlist::is_enabled()) {
            foreach (Waitlist::get_instance()->get_product_summary() as $row) {
                if ((int) $row['waiting'] > 0) {
                    $waitlist[] = $row;
                }
                if (count($waitlist) >= 5) {
                    break;
                }
            }
        }

        $insights = Inventory_Insights::get_instance();
        $summary  = $insights->get_summary();

        return [
            'at_risk'    => $at_risk,
            'waitlist'   => $waitlist,
            'dead_count' => (int) $summary['dead_count'],
            'dead_value' => (float) $summary['dead_value'],
            'stock_value'=> (float) $summary['value'],
            'dead_top'   => $insights->get_dead_stock(5),
        ];
    }

    /**
     * Render the digest body (inline styles; wrapped by Notification_System template).
     *
     * @param array $data Collected data.
     * @return string
     */
    private function render($data)
    {
        $th = 'text-align:left;padding:8px 10px;border-bottom:2px solid #e2e8f0;font-size:12px;color:#64748b;text-transform:uppercase;';
        $td = 'padding:8px 10px;border-bottom:1px solid #f1f5f9;font-size:14px;color:#1e293b;';
        $h3 = 'margin:26px 0 10px;font-size:16px;color:#0f172a;';
        $date_format = get_option('date_format');

        $html = '<p style="margin:0 0 6px;font-size:14px;color:#475569;">'
            . sprintf(
                /* translators: 1: inventory value */
                esc_html__('Total inventory value: %1$s', 'fbs-stockmind'),
                '<strong>' . wp_kses_post(wc_price($data['stock_value'])) . '</strong>'
            )
            . '</p>';

        // Reorder list.
        $html .= '<h3 style="' . esc_attr($h3) . '">⏰ ' . esc_html__('Reorder soon', 'fbs-stockmind') . '</h3>';
        if (empty($data['at_risk'])) {
            $html .= '<p style="color:#047857;">' . esc_html__('All clear: no products will run out within your alert window.', 'fbs-stockmind') . '</p>';
        } else {
            $html .= '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">';
            $html .= '<tr><th style="' . esc_attr($th) . '">' . esc_html__('Product', 'fbs-stockmind') . '</th>'
                . '<th style="' . esc_attr($th) . '">' . esc_html__('Stock', 'fbs-stockmind') . '</th>'
                . '<th style="' . esc_attr($th) . '">' . esc_html__('Reorder by', 'fbs-stockmind') . '</th></tr>';
            foreach ($data['at_risk'] as $row) {
                $days  = (int) $row['days_until_runout'];
                $color = $days <= 3 ? '#b91c1c' : ($days <= 7 ? '#b45309' : '#1e293b');
                $when  = $days <= 0
                    ? esc_html__('Out of stock', 'fbs-stockmind')
                    : esc_html(date_i18n($date_format, strtotime($row['predicted_runout_date'])));
                $html .= '<tr>'
                    . '<td style="' . esc_attr($td) . '"><a href="' . esc_url(get_edit_post_link((int) $row['product_id'], 'raw')) . '" style="color:#0284c7;text-decoration:none;">' . esc_html($row['product_name']) . '</a></td>'
                    . '<td style="' . esc_attr($td) . '">' . esc_html(number_format_i18n((float) $row['current_stock'])) . '</td>'
                    . '<td style="' . esc_attr($td . 'font-weight:700;color:' . $color . ';') . '">' . $when . '</td>'
                    . '</tr>';
            }
            $html .= '</table>';
        }

        // Waitlist demand.
        if (!empty($data['waitlist'])) {
            $html .= '<h3 style="' . esc_attr($h3) . '">🔔 ' . esc_html__('Shoppers waiting for restock', 'fbs-stockmind') . '</h3><ul style="padding-left:18px;margin:0;">';
            foreach ($data['waitlist'] as $row) {
                $target = wc_get_product((int) $row['variation_id'] ? (int) $row['variation_id'] : (int) $row['product_id']);
                if (!$target) {
                    continue;
                }
                $html .= '<li style="margin:4px 0;">' . esc_html($target->get_name()) . ': <strong>'
                    . esc_html(sprintf(
                        /* translators: %s: number of shoppers */
                        _n('%s waiting', '%s waiting', (int) $row['waiting'], 'fbs-stockmind'),
                        number_format_i18n((int) $row['waiting'])
                    )) . '</strong></li>';
            }
            $html .= '</ul>';
        }

        // Dead stock.
        if ($data['dead_count'] > 0) {
            $html .= '<h3 style="' . esc_attr($h3) . '">🐢 ' . esc_html__('Dead stock', 'fbs-stockmind') . '</h3>';
            $html .= '<p style="margin:0 0 8px;">' . sprintf(
                /* translators: 1: number of products, 2: money value */
                esc_html__('%1$s products have not sold recently, tying up %2$s.', 'fbs-stockmind'),
                '<strong>' . esc_html(number_format_i18n($data['dead_count'])) . '</strong>',
                '<strong>' . wp_kses_post(wc_price($data['dead_value'])) . '</strong>'
            ) . '</p>';
        }

        $html .= '<p style="margin:26px 0 0;text-align:center;"><a href="' . esc_url(admin_url('admin.php?page=fbs-stockmind')) . '" style="display:inline-block;background:#0284c7;color:#ffffff;text-decoration:none;padding:11px 22px;border-radius:8px;font-weight:700;">'
            . esc_html__('Open StockMind Dashboard', 'fbs-stockmind') . '</a></p>';

        $html .= '<p style="margin:18px 0 0;font-size:12px;color:#94a3b8;text-align:center;">'
            . esc_html__('Change how often you get this email in StockMind → Settings → Inventory Alerts.', 'fbs-stockmind') . '</p>';

        return $html;
    }

    /**
     * AJAX: send a test digest (routed via fbs_stockmind_ajax, nonce already verified).
     *
     * @return void
     */
    public function handle_send_test()
    {
        if (!fbs_stockmind_can_manage()) {
            wp_send_json_error(__('Insufficient permissions.', 'fbs-stockmind'));
        }

        if ($this->send(true)) {
            wp_send_json_success(__('Test digest sent. Check your inbox.', 'fbs-stockmind'));
        }

        wp_send_json_error(__('The email could not be sent. Check your site\'s mail configuration (an SMTP plugin is recommended).', 'fbs-stockmind'));
    }
}
