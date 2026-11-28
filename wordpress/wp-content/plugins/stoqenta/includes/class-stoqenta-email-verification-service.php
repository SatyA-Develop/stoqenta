<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;

final class Email_Verification_Service
{
    /** @return array<string,mixed> */
    public function request(string $raw_email): array
    {
        $email = sanitize_email($raw_email);
        // An email can already belong to a WordPress administrator or an
        // existing Stoqenta user.  Verification proves control of the inbox;
        // the registration service subsequently verifies the existing account
        // password before it can attach a new business to that user.
        if (! is_email($email)) throw new RuntimeException('email_unavailable');
        $rate_key = 'stoqenta_otp_rate_' . hash('sha256', strtolower($email) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        $count = (int) get_transient($rate_key);
        if ($count >= 5) throw new RuntimeException('otp_rate_limited');
        set_transient($rate_key, $count + 1, HOUR_IN_SECONDS);

        $code = (string) random_int(100000, 999999);
        set_transient($this->otp_key($email), array(
            'hash' => hash_hmac('sha256', $code, wp_salt('auth')),
            'attempts' => 5,
            'expires_at' => time() + 10 * MINUTE_IN_SECONDS,
        ), 10 * MINUTE_IN_SECONDS);
        $sent = wp_mail($email, 'Your Stoqenta verification code', "Your Stoqenta code is $code. It expires in 10 minutes.");
        if (! $sent) throw new RuntimeException('email_delivery_failed');
        $response = array('sent' => true, 'expires_in' => 600, 'resend_after' => 30);
        if ('local' === wp_get_environment_type() && defined('WP_DEBUG') && WP_DEBUG) $response['development_code'] = $code;
        return $response;
    }

    public function verify(string $raw_email, string $code): string
    {
        $email = sanitize_email($raw_email);
        $record = get_transient($this->otp_key($email));
        if (! is_array($record) || time() > (int) ($record['expires_at'] ?? 0)) throw new RuntimeException('otp_expired');
        $attempts = (int) ($record['attempts'] ?? 0);
        if ($attempts <= 0) throw new RuntimeException('otp_attempts_exceeded');
        if (! hash_equals((string) $record['hash'], hash_hmac('sha256', trim($code), wp_salt('auth')))) {
            $record['attempts'] = $attempts - 1;
            set_transient($this->otp_key($email), $record, max(1, (int) $record['expires_at'] - time()));
            throw new RuntimeException('otp_invalid');
        }
        delete_transient($this->otp_key($email));
        $token = bin2hex(random_bytes(32));
        set_transient($this->token_key($token), strtolower($email), 15 * MINUTE_IN_SECONDS);
        return $token;
    }

    public function consume(string $raw_email, string $token): void
    {
        $key = $this->token_key($token);
        $verified_email = get_transient($key);
        if (! is_string($verified_email) || ! hash_equals($verified_email, strtolower(sanitize_email($raw_email)))) throw new RuntimeException('email_verification_required');
        delete_transient($key);
    }

    private function otp_key(string $email): string { return 'stoqenta_otp_' . hash('sha256', strtolower($email)); }
    private function token_key(string $token): string { return 'stoqenta_verified_' . hash('sha256', $token); }
}
