<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;
use Throwable;

final class Registration_Service
{
    public function __construct(private readonly Organization_Service $organizations) {}

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function register(array $input): array
    {
        $this->rate_limit();
        $email = sanitize_email((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $owner_name = sanitize_text_field((string) ($input['owner_name'] ?? ''));
        $mobile = sanitize_text_field((string) ($input['mobile'] ?? ''));
        if (! is_email($email)) throw new RuntimeException('email_unavailable');
        if (strlen($password) < 10 || ! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password)) throw new RuntimeException('weak_password');
        if ('' === $owner_name) throw new RuntimeException('owner_name_required');
        if (strlen((string) preg_replace('/\D+/', '', $mobile)) < 10) throw new RuntimeException('mobile_required');
        $existing_user = get_user_by('email', $email);
        $created_user = false;
        if ($existing_user instanceof \WP_User) {
            // A site administrator may use the same verified email to create
            // their first Stoqenta business.  Do not alter their role or
            // password; require their current password to prove ownership.
            if (! wp_check_password($password, (string) $existing_user->user_pass, (int) $existing_user->ID)) {
                throw new RuntimeException('existing_account_password_invalid');
            }
            $user_id = (int) $existing_user->ID;
        } else {
            $base = sanitize_user(strstr($email, '@', true) ?: 'owner', true) ?: 'owner';
            $login = $base; $suffix = 1;
            while (username_exists($login)) $login = $base . ++$suffix;
            $user_id = wp_insert_user(array('user_login'=>$login,'user_email'=>$email,'user_pass'=>$password,'display_name'=>$owner_name,'role'=>'stoqenta_business_owner'));
            if (is_wp_error($user_id)) throw new RuntimeException('user_create_failed');
            $created_user = true;
        }
        try {
            $organization = $this->organizations->create(array(
                'name' => $input['business_name'] ?? '', 'store_name' => $input['store_name'] ?? ($input['business_name'] ?? ''),
                'business_category_id' => $input['business_category_id'] ?? 0, 'country_code' => $input['country_code'] ?? 'IN',
                'currency_code' => $input['currency_code'] ?? 'INR', 'timezone' => $input['timezone'] ?? 'Asia/Kolkata', 'locale' => $input['locale'] ?? 'en_IN',
                'settings' => array('intro_payment_status'=>'pending','onboarding_status'=>'pending','business_category_other'=>sanitize_text_field((string) ($input['business_category_other'] ?? ''))),
            ), (int) $user_id);
            update_user_meta((int) $user_id, 'stoqenta_mobile', $mobile);
            return array('user_id'=>(int)$user_id,'email'=>$email,'organization'=>$organization,'login_url'=>home_url('/login/'));
        } catch (Throwable $error) {
            if ($created_user) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user((int) $user_id);
            }
            throw $error;
        }
    }

    private function rate_limit(): void
    {
        $ip = sanitize_text_field((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $key = 'stoqenta_register_' . hash('sha256', $ip);
        $count = (int) get_transient($key);
        if ($count >= 5) throw new RuntimeException('registration_rate_limited');
        set_transient($key, $count + 1, HOUR_IN_SECONDS);
    }
}
