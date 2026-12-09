/**
 * FBS StockMind Frontend JavaScript
 * Customer replenishment reminder functionality
 *
 * @package fbs-stockmind
 * @since   1.0.0
 * @author  Fazle Bari <fazle@fbsfusion.com>
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        FBSStockMindFrontend.init();
    });

    window.FBSStockMindFrontend = {

        /**
         * Initialize frontend functionality
         */
        init: function() {
            this.initReminderForm();
            this.initWaitlist();
        },

        /**
         * Back-in-stock waitlist form (since 1.4.0)
         */
        initWaitlist: function() {
            const strings = (typeof fbsStockMind !== 'undefined' && fbsStockMind.strings) ? fbsStockMind.strings : {};

            // Variable products: show the form only for out-of-stock variations.
            $(document).on('found_variation', 'form.variations_form', function(event, variation) {
                const $wrap = $('.fbs-waitlist--variable[data-product-id="' + $(this).data('product_id') + '"]');
                if (!$wrap.length) {
                    return;
                }
                if (variation && !variation.is_in_stock) {
                    $wrap.find('input[name="variation_id"]').val(variation.variation_id);
                    $wrap.find('.fbs-waitlist__message').text('').removeClass('is-error is-success');
                    $wrap.find('.fbs-waitlist__form').show();
                    $wrap.prop('hidden', false);
                } else {
                    $wrap.prop('hidden', true);
                }
            });
            $(document).on('reset_data hide_variation', 'form.variations_form', function() {
                const $wrap = $('.fbs-waitlist--variable[data-product-id="' + $(this).data('product_id') + '"]');
                // Keep the form visible when the whole product is out of stock (no variation needed).
                if ($wrap.length && $wrap.data('fbs-initially-hidden')) {
                    $wrap.prop('hidden', true);
                }
            });
            $('.fbs-waitlist--variable').each(function() {
                $(this).data('fbs-initially-hidden', $(this).prop('hidden'));
            });

            $(document).on('submit', '.fbs-waitlist__form', function(e) {
                e.preventDefault();
                const $form = $(this);
                const $wrap = $form.closest('.fbs-waitlist');
                const $btn = $form.find('.fbs-waitlist__button');
                const $msg = $wrap.find('.fbs-waitlist__message');
                const email = String($form.find('input[name="email"]').val() || '').trim();

                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                    $msg.text(strings.waitlistInvalidEmail || 'Please enter a valid email address.').removeClass('is-success').addClass('is-error');
                    $form.find('input[name="email"]').trigger('focus');
                    return;
                }

                $btn.prop('disabled', true).text(strings.waitlistJoining || 'Adding you...');

                $.post(fbsStockMind.ajaxUrl, {
                    action: 'fbs_stockmind_ajax',
                    action_type: 'join_waitlist',
                    nonce: fbsStockMind.nonce,
                    product_id: $wrap.data('product-id'),
                    variation_id: $form.find('input[name="variation_id"]').val() || 0,
                    email: email,
                    website: $form.find('input[name="website"]').val() || ''
                }).done(function(response) {
                    if (response && response.success) {
                        $msg.text(response.data).removeClass('is-error').addClass('is-success');
                        $form.hide();
                    } else {
                        $msg.text((response && response.data) ? response.data : (strings.error || 'An error occurred.')).removeClass('is-success').addClass('is-error');
                    }
                }).fail(function() {
                    $msg.text(strings.error || 'An error occurred. Please try again.').removeClass('is-success').addClass('is-error');
                }).always(function() {
                    $btn.prop('disabled', false).text(strings.waitlistNotify || 'Notify me');
                });
            });
        },

        /**
         * Initialize reminder form functionality
         */
        initReminderForm: function() {
            // Dismiss inline reminder card smoothly
            $(document).on('click', '.fbs-reminder-close, .fbs-reminder-overlay', function() {
                $('#fbs-reminder-form').slideUp(220);
            });

            // Set reminder handler
            $(document).on('click', '.fbs-set-reminder', function(e) {
                e.preventDefault();
                const $btn = $(this);
                if ($btn.prop('disabled') || $btn.hasClass('fbs-btn-success')) {
                    return false;
                }
                FBSStockMindFrontend.setReminder($btn);
            });
        },

        /**
         * Set reminder for a product
         */
        setReminder: function($button) {
            const productId = $button.data('product-id');
            const orderId = $button.data('order-id') || 0;
            let customerEmail = $button.data('customer-email');

            const $emailInput = $button.closest('.fbs-product-actions').find('.fbs-reminder-email-input');
            if ($emailInput.length > 0) {
                customerEmail = $emailInput.val().trim();
                if (!customerEmail) {
                    FBSStockMindFrontend.showToast('error', 'Please enter your email address.');
                    $emailInput.trigger('focus');
                    return;
                }
            }

            if (!productId || !customerEmail) {
                FBSStockMindFrontend.showToast('error', 'Missing required information.');
                return;
            }

            const strings = (typeof fbsStockMind !== 'undefined' && fbsStockMind.strings) ? fbsStockMind.strings : {};
            const ajaxUrl = (typeof fbsStockMind !== 'undefined' && fbsStockMind.ajaxUrl) ? fbsStockMind.ajaxUrl : '/wp-admin/admin-ajax.php';
            const nonce = (typeof fbsStockMind !== 'undefined' && fbsStockMind.nonce) ? fbsStockMind.nonce : '';

            $button.prop('disabled', true).html('<span class="fbs-btn-icon">⏳</span> ' + (strings.setting || 'Setting reminder...'));

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'fbs_stockmind_ajax',
                    action_type: 'set_reminder',
                    nonce: nonce,
                    customer_email: customerEmail,
                    product_id: productId,
                    order_id: orderId
                },
                success: function(response) {
                    if (response && response.success) {
                        $button.html('<span class="fbs-btn-icon">✅</span> ' + (strings.reminderSet || 'Reminder Set!'));
                        $button.removeClass('fbs-btn-primary').addClass('fbs-btn-success');
                        FBSStockMindFrontend.showToast('success', response.data);
                        FBSStockMindFrontend.trackReminderSet(productId, orderId, 'success');
                    } else {
                        const errText = (response && response.data) ? response.data : (strings.error || 'An error occurred.');
                        if (errText === strings.alreadyExists || errText === 'Reminder already exists.') {
                            $button.prop('disabled', true).html('<span class="fbs-btn-icon">✅</span> ' + (strings.alreadySet || 'Reminder Already Set'));
                            $button.removeClass('fbs-btn-primary').addClass('fbs-btn-success');
                        } else {
                            $button.prop('disabled', false).html('<span class="fbs-btn-icon">🔔</span> ' + (strings.enableReminder || 'Enable Reminder'));
                            FBSStockMindFrontend.showToast('error', errText);
                        }
                        FBSStockMindFrontend.trackReminderSet(productId, orderId, 'error', errText);
                    }
                },
                error: function(xhr, status, error) {
                    $button.prop('disabled', false).html('<span class="fbs-btn-icon">🔔</span> ' + (strings.enableReminder || 'Enable Reminder'));
                    FBSStockMindFrontend.showToast('error', strings.error || 'An error occurred. Please try again.');
                    FBSStockMindFrontend.trackReminderSet(productId, orderId, 'error', error);
                }
            });
        },

        /**
         * Track reminder set event via GA4 if present
         */
        trackReminderSet: function(productId, orderId, status, errorMessage) {
            if (typeof gtag !== 'undefined') {
                gtag('event', 'reminder_set', {
                    'product_id': productId,
                    'order_id': orderId,
                    'status': status,
                    'error_message': errorMessage || null
                });
            }
        },

        /**
         * Show toast notification (XSS-safe)
         */
        showToast: function(type, message) {
            const icons = {
                success: '✅',
                error: '❌',
                warning: '⚠️',
                info: 'ℹ️'
            };
            const safeType = Object.prototype.hasOwnProperty.call(icons, type) ? type : 'info';

            const toast = $('<div>')
                .addClass('fbs-toast fbs-toast-' + safeType)
                .append($('<span class="fbs-toast-icon">').text(icons[safeType]))
                .append($('<span class="fbs-toast-message">').text(message || ''))
                .append($('<button type="button" class="fbs-toast-close" aria-label="Close">&times;</button>'));

            if ($('#fbs-toast-container').length === 0) {
                $('body').append('<div id="fbs-toast-container" class="fbs-toast-container"></div>');
            }

            $('#fbs-toast-container').append(toast);

            setTimeout(function() {
                toast.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 5000);

            toast.find('.fbs-toast-close').on('click', function() {
                toast.fadeOut(300, function() {
                    $(this).remove();
                });
            });
        },

        closeReminderForm: function() {
            $('#fbs-reminder-form').slideUp(220);
        },

        showReminderForm: function() {
            $('#fbs-reminder-form').slideDown(220);
        }
    };

    window.fbsStockMind = window.fbsStockMind || {};
    window.fbsStockMind.showToast = FBSStockMindFrontend.showToast;
    window.fbsStockMind.closeReminderForm = FBSStockMindFrontend.closeReminderForm;
    window.fbsStockMind.showReminderForm = FBSStockMindFrontend.showReminderForm;

})(jQuery);
