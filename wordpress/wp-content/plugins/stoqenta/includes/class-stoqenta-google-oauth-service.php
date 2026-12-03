<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;

/**
 * Verifies Google-issued ID tokens on the server before issuing a Stoqenta
 * session. OAuth client IDs are public by design; no Google client secret is
 * ever stored in the mobile application.
 */
final class Google_OAuth_Service
{
    public const ANDROID_CLIENT_ID = '411924217898-kess832hj34lfib4e234126vdcgualg0.apps.googleusercontent.com';
    public const WEB_CLIENT_ID = '411924217898-89nf1v76uo09a90ufeo2pnagc1eg6sqq.apps.googleusercontent.com';

    public function __construct(private readonly Auth_Service $auth) {}

    /** @return array<string,mixed> */
    public function login(string $id_token, string $device_id, string $device_name): array
    {
        if ('' === $id_token || strlen($id_token) > 8192) throw new RuntimeException('google_token_invalid');

        $response = wp_remote_get(
            'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($id_token),
            array('timeout' => 12, 'redirection' => 0)
        );
        if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) {
            throw new RuntimeException('google_token_invalid');
        }
        $claims = json_decode((string) wp_remote_retrieve_body($response), true);
        if (! is_array($claims)
            || ! in_array((string) ($claims['aud'] ?? ''), array(self::ANDROID_CLIENT_ID, self::WEB_CLIENT_ID), true)
            || ! in_array((string) ($claims['iss'] ?? ''), array('accounts.google.com', 'https://accounts.google.com'), true)
            || 'true' !== strtolower((string) ($claims['email_verified'] ?? ''))
        ) {
            throw new RuntimeException('google_token_invalid');
        }

        $email = sanitize_email((string) ($claims['email'] ?? ''));
        $subject = sanitize_text_field((string) ($claims['sub'] ?? ''));
        $name = sanitize_text_field((string) ($claims['name'] ?? ''));
        if (! is_email($email) || '' === $subject) throw new RuntimeException('google_token_invalid');

        $user = get_user_by('email', $email);
        if (! $user instanceof \WP_User) {
            $base = sanitize_user((string) strstr($email, '@', true), true) ?: 'owner';
            $login = $base;
            $suffix = 1;
            while (username_exists($login)) $login = $base . ++$suffix;
            $user_id = wp_insert_user(array(
                'user_login' => $login,
                'user_email' => $email,
                'user_pass' => wp_generate_password(48, true, true),
                'display_name' => '' !== $name ? $name : $base,
                'role' => 'stoqenta_business_owner',
            ));
            if (is_wp_error($user_id)) throw new RuntimeException('google_account_create_failed');
            $user = get_user_by('id', (int) $user_id);
        }
        if (! $user instanceof \WP_User) throw new RuntimeException('google_account_create_failed');

        $linked_subject = (string) get_user_meta((int) $user->ID, 'stoqenta_google_subject', true);
        if ('' !== $linked_subject && ! hash_equals($linked_subject, $subject)) {
            throw new RuntimeException('google_account_mismatch');
        }
        if ('' === $linked_subject) update_user_meta((int) $user->ID, 'stoqenta_google_subject', $subject);
        update_user_meta((int) $user->ID, 'stoqenta_google_email', $email);

        return $this->auth->create_session_for_user((int) $user->ID, $device_id, $device_name);
    }
}
