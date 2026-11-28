<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;

final class Auth_Service
{
    public function determine_user($user_id): int
    {
        if ($user_id) return (int) $user_id;
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if (! preg_match('/^Bearer\s+([A-Za-z0-9_-]+)$/i', $header, $matches)) return 0;
        global $wpdb;
        $table = Database::tables()['auth_sessions'];
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT user_id FROM $table WHERE access_token_hash=%s AND revoked_at IS NULL AND access_expires_at>%s LIMIT 1",
            hash('sha256', $matches[1]), current_time('mysql', true)
        ));
        if ($found) {
            $wpdb->query($wpdb->prepare("UPDATE $table SET last_used_at=%s WHERE access_token_hash=%s", current_time('mysql', true), hash('sha256', $matches[1])));
        }
        return (int) $found;
    }

    /** @return array<string,mixed> */
    public function login(string $identity, string $password, string $device_id, string $device_name): array
    {
        $user = wp_authenticate($identity, $password);
        if (is_wp_error($user)) throw new RuntimeException('invalid_credentials');
        return $this->create_session_for_user((int) $user->ID, $device_id, $device_name);
    }

    /** @return array<string,mixed> */
    public function create_session_for_user(int $user_id, string $device_id, string $device_name): array
    {
        if ($user_id <= 0 || ! get_user_by('id', $user_id)) throw new RuntimeException('invalid_user');
        if ('' === $device_id || strlen($device_id) > 190) throw new RuntimeException('device_id_required');
        return $this->create_session($user_id, $device_id, $device_name);
    }

    /** @return array<string,mixed> */
    public function refresh(string $refresh_token): array
    {
        global $wpdb;
        $table = Database::tables()['auth_sessions'];
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id,user_id,device_id,device_name FROM $table WHERE refresh_token_hash=%s AND revoked_at IS NULL AND refresh_expires_at>%s LIMIT 1",
            hash('sha256', $refresh_token), current_time('mysql', true)
        ), ARRAY_A);
        if (! is_array($row)) throw new RuntimeException('invalid_refresh_token');
        $wpdb->update($table, array('revoked_at' => current_time('mysql', true)), array('id' => (int) $row['id']));
        return $this->create_session((int) $row['user_id'], (string) $row['device_id'], (string) $row['device_name']);
    }

    public function logout(string $access_token): void
    {
        global $wpdb;
        $wpdb->update(Database::tables()['auth_sessions'], array('revoked_at' => current_time('mysql', true)), array('access_token_hash' => hash('sha256', $access_token)));
    }

    /** @return array<string,mixed> */
    private function create_session(int $user_id, string $device_id, string $device_name): array
    {
        global $wpdb;
        $access = $this->token(); $refresh = $this->token(); $now = time(); $mysql_now = gmdate('Y-m-d H:i:s', $now);
        $ok = $wpdb->insert(Database::tables()['auth_sessions'], array(
            'user_id' => $user_id, 'access_token_hash' => hash('sha256', $access),
            'refresh_token_hash' => hash('sha256', $refresh), 'device_id' => sanitize_text_field($device_id),
            'device_name' => sanitize_text_field($device_name), 'access_expires_at' => gmdate('Y-m-d H:i:s', $now + HOUR_IN_SECONDS),
            'refresh_expires_at' => gmdate('Y-m-d H:i:s', $now + 30 * DAY_IN_SECONDS),
            'last_used_at' => $mysql_now, 'created_at' => $mysql_now,
        ));
        if (false === $ok) throw new RuntimeException('session_create_failed');
        return array('access_token'=>$access,'refresh_token'=>$refresh,'token_type'=>'Bearer','expires_in'=>HOUR_IN_SECONDS,'user_id'=>$user_id);
    }

    private function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
