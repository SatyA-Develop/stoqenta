<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;
use WP_Error;

final class Billing_Service
{
    public const INTRO_PRICE_PAISE = 100;
    public const MONTHLY_PRICE_PAISE = 49900;
    public const YEARLY_PRICE_PAISE = 499900;
    public const TRIAL_DAYS = 21;
    public const GRACE_DAYS = 7;

    /** @return array<string,mixed> */
    public function summary(int $organization_id): array
    {
        $organization = $this->organization($organization_id);
        $settings = $this->settings($organization);
        $created = strtotime((string) $organization['created_at']) ?: time();
        $intro_paid = 'paid' === sanitize_key((string) ($settings['intro_payment_status'] ?? 'pending'));
        // Businesses created before the ₹1 intro gate was enforced may already
        // have real inventory/credit history but no intro-payment flag. They
        // must move to the normal subscription plan, never start a second intro.
        if (! $intro_paid && $this->has_legacy_business_history($organization_id)) {
            $intro_paid = true;
        }
        // The 21-day clock begins only once the ₹1 intro payment is confirmed.
        // Registration alone must never create usable inventory access.
        $trial_start = strtotime((string) ($settings['trial_started_at'] ?? '')) ?: $created;
        $trial_end = strtotime((string) ($settings['trial_ends_at'] ?? '')) ?: ($trial_start + self::TRIAL_DAYS * DAY_IN_SECONDS);
        $now = time();
        $gateway_status = sanitize_key((string) ($settings['subscription_status'] ?? ''));
        $period_end = strtotime((string) ($settings['subscription_current_period_end'] ?? '')) ?: 0;
        $paid_status = in_array($gateway_status, array('authenticated', 'active'), true);
        $entitlement_end = max($trial_end, $period_end);
        $grace_end = $entitlement_end + self::GRACE_DAYS * DAY_IN_SECONDS;

        if (! $intro_paid) {
            $status = 'intro_payment_required';
        } elseif ($paid_status && (0 === $period_end || $period_end > $now)) {
            $status = 'active';
        } elseif ($trial_end > $now) {
            $status = 'trialing';
        } elseif ($grace_end > $now) {
            $status = 'grace_period';
        } else {
            $status = 'payment_required';
        }

        $access_allowed = in_array($status, array('trialing', 'active', 'grace_period'), true);
        $notice = '';
        if ('intro_payment_required' === $status) {
            $notice = 'Pay ₹1 to activate your complete 21-day Stoqenta intro. Your business records cannot be created until payment is confirmed.';
        } elseif ('grace_period' === $status) {
            $notice = sprintf('Payment is due. Inventory updates remain available for %d more day(s).', max(0, (int) ceil(($grace_end - $now) / DAY_IN_SECONDS)));
        } elseif ('payment_required' === $status) {
            $notice = 'The 7-day payment notice period has ended. Subscribe to resume inventory updates.';
        } elseif ('trialing' === $status) {
            $notice = sprintf('Your ₹1 intro access has %d day(s) remaining; we will inform you before ₹499/month or ₹4,999/year becomes due.', max(0, (int) ceil(($trial_end - $now) / DAY_IN_SECONDS)));
        }

        return array(
            'plan_name' => 'Stoqenta',
            'status' => $status,
            'trial_started_at' => gmdate('c', $trial_start),
            'trial_ends_at' => gmdate('c', $trial_end),
            'trial_days_remaining' => max(0, (int) ceil(($trial_end - time()) / DAY_IN_SECONDS)),
            'grace_days' => self::GRACE_DAYS,
            'grace_ends_at' => gmdate('c', $grace_end),
            'grace_days_remaining' => 'grace_period' === $status ? max(0, (int) ceil(($grace_end - $now) / DAY_IN_SECONDS)) : 0,
            'access_allowed' => $access_allowed,
            'payment_due' => in_array($status, array('grace_period', 'payment_required'), true),
            'intro_price' => array('amount' => self::INTRO_PRICE_PAISE, 'currency' => 'INR', 'formatted' => '₹1', 'interval' => 'first_21_days'),
            'intro_payment_status' => sanitize_key((string) ($settings['intro_payment_status'] ?? 'pending')),
            'intro_payment_paid' => $intro_paid,
            'notice' => $notice,
            'price' => array('amount' => self::MONTHLY_PRICE_PAISE, 'currency' => 'INR', 'formatted' => '₹499', 'interval' => 'month'),
            'plans' => array(
                'monthly' => array('amount' => self::MONTHLY_PRICE_PAISE, 'currency' => 'INR', 'formatted' => '₹499', 'interval' => 'month', 'label' => 'Monthly', 'saving' => ''),
                'yearly' => array('amount' => self::YEARLY_PRICE_PAISE, 'currency' => 'INR', 'formatted' => '₹4,999', 'effective_monthly' => '₹417', 'interval' => 'year', 'label' => 'Yearly', 'saving' => 'Save ₹989 every year'),
            ),
            'gateway' => 'razorpay',
            'gateway_configured' => $this->configured(),
            'razorpay_subscription_id' => (string) ($settings['razorpay_subscription_id'] ?? ''),
            'will_auto_renew' => 'active' === $status,
        );
    }

    public function can_manage(int $organization_id): bool
    {
        return (bool) ($this->summary($organization_id)['access_allowed'] ?? false);
    }

    private function has_legacy_business_history(int $organization_id): bool
    {
        global $wpdb;
        $tables = Database::tables();
        foreach (array('stock_movements', 'purchases', 'udhari_entries') as $key) {
            $table = $tables[$key] ?? '';
            if ($table && $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $table WHERE organization_id=%d LIMIT 1", $organization_id))) {
                return true;
            }
        }
        return false;
    }

    /** @return array<string,mixed> */
    public function create_checkout(int $organization_id, int $user_id, string $billing_cycle = 'monthly'): array
    {
        $billing_cycle = 'yearly' === sanitize_key($billing_cycle) ? 'yearly' : 'monthly';
        if (! $this->configured($billing_cycle)) {
            throw new RuntimeException('razorpay_not_configured');
        }
        $organization = $this->organization($organization_id);
        $settings = $this->settings($organization);
        $summary = $this->summary($organization_id);
        if (! $summary['intro_payment_paid']) {
            return $this->create_intro_checkout($organization_id, $user_id);
        }
        // A stale or cancelled subscription must never trap an expired intro
        // account on an old Razorpay link. Reuse a checkout only while it is
        // still genuinely actionable; otherwise create a fresh paid plan.
        $existing_status = sanitize_key((string) ($settings['subscription_status'] ?? ''));
        $existing_url = esc_url_raw((string) ($settings['razorpay_checkout_url'] ?? ''));
        if (! empty($settings['razorpay_subscription_id'])
            && '' !== $existing_url
            && in_array($existing_status, array('created', 'pending', 'authenticated', 'active'), true)
            && 'payment_required' !== $summary['status']) {
            return array_merge($summary, array('checkout_url' => $existing_url));
        }
        if (! empty($settings['razorpay_subscription_id'])) {
            unset($settings['razorpay_subscription_id'], $settings['razorpay_checkout_url'], $settings['subscription_status'], $settings['subscription_current_period_end']);
            $this->save_settings($organization_id, $settings);
        }
        $start_at = max(time() + 300, strtotime((string) $summary['trial_ends_at']) ?: time() + 300);
        $response = wp_remote_post('https://api.razorpay.com/v1/subscriptions', array(
            'timeout' => 25,
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode($this->key_id() . ':' . $this->key_secret()),
                'Content-Type' => 'application/json',
            ),
            'body' => wp_json_encode(array(
                'plan_id' => $this->plan_id($billing_cycle),
                'total_count' => max(1, (int) (getenv('STOQENTA_RAZORPAY_TOTAL_COUNT') ?: 120)),
                'quantity' => 1,
                'customer_notify' => true,
                'start_at' => $start_at,
                'notes' => array('organization_id' => (string) $organization_id, 'owner_user_id' => (string) $user_id, 'billing_cycle' => $billing_cycle),
            )),
        ));
        if (is_wp_error($response)) {
            throw new RuntimeException('razorpay_unavailable');
        }
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (wp_remote_retrieve_response_code($response) >= 300 || ! is_array($body) || empty($body['id'])) {
            throw new RuntimeException('razorpay_subscription_failed');
        }
        $settings['subscription_status'] = sanitize_key((string) ($body['status'] ?? 'created'));
        $settings['billing_cycle'] = $billing_cycle;
        $settings['razorpay_subscription_id'] = sanitize_text_field((string) $body['id']);
        $settings['razorpay_checkout_url'] = esc_url_raw((string) ($body['short_url'] ?? ''));
        $this->save_settings($organization_id, $settings);
        return array_merge($this->summary($organization_id), array('checkout_url' => $settings['razorpay_checkout_url']));
    }

    /** @return array<string,mixed> */
    private function create_intro_checkout(int $organization_id, int $user_id): array
    {
        if ('' === $this->key_id() || '' === $this->key_secret()) {
            throw new RuntimeException('razorpay_not_configured');
        }
        $organization = $this->organization($organization_id);
        $settings = $this->settings($organization);
        if ('paid' === sanitize_key((string) ($settings['intro_payment_status'] ?? ''))) {
            return array_merge($this->summary($organization_id), array('checkout_url' => (string) ($settings['intro_payment_checkout_url'] ?? '')));
        }
        if (! empty($settings['intro_payment_checkout_url'])) {
            return array_merge($this->summary($organization_id), array('checkout_url' => (string) $settings['intro_payment_checkout_url']));
        }
        $response = wp_remote_post('https://api.razorpay.com/v1/payment_links', array(
            'timeout' => 25,
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode($this->key_id() . ':' . $this->key_secret()),
                'Content-Type' => 'application/json',
            ),
            'body' => wp_json_encode(array(
                'amount' => self::INTRO_PRICE_PAISE,
                'currency' => 'INR',
                'accept_partial' => false,
                'description' => 'Stoqenta intro access - first 21 days',
                'reference_id' => 'stq_intro_' . $organization_id . '_' . time(),
                'callback_url' => esc_url_raw(home_url('/app/?stq_payment=intro')),
                'callback_method' => 'get',
                'notes' => array('organization_id' => (string) $organization_id, 'owner_user_id' => (string) $user_id, 'payment_type' => 'intro_21_days'),
            )),
        ));
        if (is_wp_error($response)) {
            throw new RuntimeException('razorpay_unavailable');
        }
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (wp_remote_retrieve_response_code($response) >= 300 || ! is_array($body) || empty($body['id']) || empty($body['short_url'])) {
            throw new RuntimeException('razorpay_intro_link_failed');
        }
        $settings['intro_payment_status'] = sanitize_key((string) ($body['status'] ?? 'created'));
        $settings['intro_payment_link_id'] = sanitize_text_field((string) $body['id']);
        $settings['intro_payment_checkout_url'] = esc_url_raw((string) $body['short_url']);
        $this->save_settings($organization_id, $settings);
        return array_merge($this->summary($organization_id), array('checkout_url' => $settings['intro_payment_checkout_url']));
    }

    public function handle_webhook(string $body, string $signature, string $event_id): bool|WP_Error
    {
        $secret = $this->credential('STOQENTA_RAZORPAY_WEBHOOK_SECRET', 'stoqenta_razorpay_webhook_secret');
        if ('' === $secret || '' === $signature || ! hash_equals(hash_hmac('sha256', $body, $secret), $signature)) {
            return new WP_Error('stoqenta_invalid_webhook_signature', 'Invalid webhook signature.', array('status' => 401));
        }
        if ('' !== $event_id && get_transient('stoqenta_rzp_' . md5($event_id))) {
            return true;
        }
        $payload = json_decode($body, true);
        $payment_link = $payload['payload']['payment_link']['entity'] ?? null;
        if (is_array($payment_link)) {
            $organization_id = absint($payment_link['notes']['organization_id'] ?? 0);
            if ($organization_id) {
                $organization = $this->organization($organization_id);
                $settings = $this->settings($organization);
                $settings['intro_payment_link_id'] = sanitize_text_field((string) ($payment_link['id'] ?? ''));
                $settings['intro_payment_status'] = sanitize_key((string) ($payment_link['status'] ?? 'created'));
                if ('paid' === $settings['intro_payment_status']) {
                    $settings['trial_started_at'] = gmdate('c');
                    $settings['trial_ends_at'] = gmdate('c', time() + self::TRIAL_DAYS * DAY_IN_SECONDS);
                }
                $settings['intro_payment_checkout_url'] = esc_url_raw((string) ($payment_link['short_url'] ?? ($settings['intro_payment_checkout_url'] ?? '')));
                $this->save_settings($organization_id, $settings);
            }
            if ('' !== $event_id) set_transient('stoqenta_rzp_' . md5($event_id), 1, 7 * DAY_IN_SECONDS);
            return true;
        }
        $subscription = $payload['payload']['subscription']['entity'] ?? null;
        $organization_id = absint($subscription['notes']['organization_id'] ?? 0);
        if (! is_array($subscription) || ! $organization_id) {
            return true;
        }
        $organization = $this->organization($organization_id);
        $settings = $this->settings($organization);
        $settings['razorpay_subscription_id'] = sanitize_text_field((string) ($subscription['id'] ?? ''));
        $settings['subscription_status'] = sanitize_key((string) ($subscription['status'] ?? 'created'));
        $period_end = (int) ($subscription['current_end'] ?? $subscription['charge_at'] ?? 0);
        if ($period_end > 0) $settings['subscription_current_period_end'] = gmdate('c', $period_end);
        $this->save_settings($organization_id, $settings);
        if ('' !== $event_id) set_transient('stoqenta_rzp_' . md5($event_id), 1, 7 * DAY_IN_SECONDS);
        return true;
    }

    public function configured(string $billing_cycle = 'monthly'): bool
    {
        return '' !== $this->key_id() && '' !== $this->key_secret() && '' !== $this->plan_id($billing_cycle);
    }

    public function key_mode(): string
    {
        $key = $this->key_id();
        if (str_starts_with($key, 'rzp_live_')) {
            return 'live';
        }
        if (str_starts_with($key, 'rzp_test_')) {
            return 'test';
        }
        return '' === $key ? 'missing' : 'unknown';
    }

    public function masked_key_id(): string
    {
        $key = $this->key_id();
        if ('' === $key) {
            return 'Not saved';
        }
        return substr($key, 0, 9) . '••••' . substr($key, -4);
    }

    private function key_id(): string { return $this->credential('STOQENTA_RAZORPAY_KEY_ID', 'stoqenta_razorpay_key_id'); }
    private function key_secret(): string { return $this->credential('STOQENTA_RAZORPAY_KEY_SECRET', 'stoqenta_razorpay_key_secret'); }
    private function plan_id(string $billing_cycle = 'monthly'): string
    {
        return 'yearly' === sanitize_key($billing_cycle)
            ? $this->credential('STOQENTA_RAZORPAY_YEARLY_PLAN_ID', 'stoqenta_razorpay_yearly_plan_id')
            : $this->credential('STOQENTA_RAZORPAY_PLAN_ID', 'stoqenta_razorpay_plan_id');
    }

    private function credential(string $environment_key, string $option_key): string
    {
        $environment_value = trim((string) getenv($environment_key));
        return '' !== $environment_value ? $environment_value : trim((string) get_option($option_key, ''));
    }

    /** @return array<string,mixed> */
    private function organization(int $organization_id): array
    {
        global $wpdb;
        $table = Database::tables()['organizations'];
        $row = $wpdb->get_row($wpdb->prepare("SELECT id,settings,created_at FROM $table WHERE id=%d LIMIT 1", $organization_id), ARRAY_A);
        if (! is_array($row)) throw new RuntimeException('organization_not_found');
        return $row;
    }

    /** @param array<string,mixed> $organization @return array<string,mixed> */
    private function settings(array $organization): array
    {
        $settings = json_decode((string) ($organization['settings'] ?? ''), true);
        return is_array($settings) ? $settings : array();
    }

    /** @param array<string,mixed> $settings */
    private function save_settings(int $organization_id, array $settings): void
    {
        global $wpdb;
        $wpdb->update(Database::tables()['organizations'], array('settings' => wp_json_encode($settings), 'updated_at' => current_time('mysql', true)), array('id' => $organization_id), array('%s', '%s'), array('%d'));
    }
}
