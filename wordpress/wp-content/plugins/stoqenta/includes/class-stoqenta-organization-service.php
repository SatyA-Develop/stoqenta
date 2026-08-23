<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;
use Throwable;

final class Organization_Service
{
    /** @param array<string,mixed> $input @return array<string,int|string> */
    public function create(array $input, int $owner_user_id): array
    {
        global $wpdb;
        $t = Database::tables();
        $category_id = absint($input['business_category_id'] ?? 0);
        $category_exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$t['business_categories']} WHERE id=%d AND is_enabled=1 LIMIT 1",
            $category_id
        ));
        if ('1' !== (string) $category_exists) {
            throw new RuntimeException('invalid_business_category');
        }

        $name = sanitize_text_field((string) ($input['name'] ?? ''));
        if ('' === $name) {
            throw new RuntimeException('organization_name_required');
        }

        $store_name = sanitize_text_field((string) ($input['store_name'] ?? $name));
        $country = strtoupper(sanitize_text_field((string) ($input['country_code'] ?? 'IN')));
        $currency = strtoupper(sanitize_text_field((string) ($input['currency_code'] ?? 'INR')));
        $timezone = sanitize_text_field((string) ($input['timezone'] ?? 'Asia/Kolkata'));
        $locale = sanitize_text_field((string) ($input['locale'] ?? 'en_IN'));
        $now = current_time('mysql', true);

        $wpdb->query('START TRANSACTION');
        try {
            $slug = $this->unique_slug(sanitize_title($name));
            $ok = $wpdb->insert($t['organizations'], array(
                'name' => $name, 'slug' => $slug, 'business_category_id' => $category_id,
                'country_code' => $country, 'currency_code' => $currency, 'timezone' => $timezone,
                'locale' => $locale, 'status' => 'active',
                'settings' => wp_json_encode((array) ($input['settings'] ?? array())),
                'created_at' => $now, 'updated_at' => $now,
            ), array('%s','%s','%d','%s','%s','%s','%s','%s','%s','%s','%s'));
            if (false === $ok) {
                throw new RuntimeException('organization_insert_failed');
            }
            $organization_id = (int) $wpdb->insert_id;

            $ok = $wpdb->insert($t['stores'], array(
                'organization_id' => $organization_id, 'name' => $store_name, 'code' => 'MAIN',
                'country_code' => $country, 'timezone' => $timezone, 'status' => 'active',
                'created_at' => $now, 'updated_at' => $now,
            ), array('%d','%s','%s','%s','%s','%s','%s','%s'));
            if (false === $ok) {
                throw new RuntimeException('store_insert_failed');
            }
            $store_id = (int) $wpdb->insert_id;

            $ok = $wpdb->insert($t['roles'], array(
                'organization_id' => $organization_id, 'role_key' => 'owner', 'name' => 'Owner',
                'is_system' => 1, 'created_at' => $now, 'updated_at' => $now,
            ), array('%d','%s','%s','%d','%s','%s'));
            if (false === $ok) {
                throw new RuntimeException('role_insert_failed');
            }
            $role_id = (int) $wpdb->insert_id;

            $permission_result = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$t['role_permissions']} (role_id,permission_id,created_at)
                 SELECT %d,id,%s FROM {$t['permissions']}",
                $role_id,
                $now
            ));
            if (false === $permission_result) {
                throw new RuntimeException('role_permissions_insert_failed');
            }

            $ok = $wpdb->insert($t['organization_users'], array(
                'organization_id' => $organization_id, 'user_id' => $owner_user_id, 'role_id' => $role_id,
                'default_store_id' => $store_id, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ), array('%d','%d','%d','%d','%s','%s','%s'));
            if (false === $ok) {
                throw new RuntimeException('membership_insert_failed');
            }

            $this->audit($organization_id, $store_id, $owner_user_id, 'organization.created', 'organization', (string) $organization_id, array('name' => $name));
            $wpdb->query('COMMIT');
            return array('id' => $organization_id, 'name' => $name, 'slug' => $slug, 'default_store_id' => $store_id);
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            throw $error;
        }
    }

    /** @param array<string,mixed> $input @return array<string,int|string> */
    public function create_store(int $organization_id, array $input, int $actor_user_id): array
    {
        global $wpdb;
        $t = Database::tables();
        $name = sanitize_text_field((string) ($input['name'] ?? ''));
        $code = strtoupper(sanitize_key((string) ($input['code'] ?? '')));
        if ('' === $name || '' === $code) {
            throw new RuntimeException('store_name_and_code_required');
        }
        $organization = $wpdb->get_row($wpdb->prepare(
            "SELECT country_code,timezone FROM {$t['organizations']} WHERE id=%d AND status='active' LIMIT 1",
            $organization_id
        ), ARRAY_A);
        if (! is_array($organization)) {
            throw new RuntimeException('organization_not_found');
        }
        $now = current_time('mysql', true);
        $wpdb->query('START TRANSACTION');
        try {
            $ok = $wpdb->insert($t['stores'], array(
                'organization_id' => $organization_id, 'name' => $name, 'code' => $code,
                'country_code' => $organization['country_code'],
                'state_region' => sanitize_text_field((string) ($input['state_region'] ?? '')),
                'city' => sanitize_text_field((string) ($input['city'] ?? '')),
                'timezone' => sanitize_text_field((string) ($input['timezone'] ?? $organization['timezone'])),
                'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ), array('%d','%s','%s','%s','%s','%s','%s','%s','%s','%s'));
            if (false === $ok) {
                throw new RuntimeException('store_insert_failed');
            }
            $store_id = (int) $wpdb->insert_id;
            $this->audit($organization_id, $store_id, $actor_user_id, 'store.created', 'store', (string) $store_id, array('name' => $name, 'code' => $code));
            $wpdb->query('COMMIT');
            return array('id' => $store_id, 'organization_id' => $organization_id, 'name' => $name, 'code' => $code);
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            throw $error;
        }
    }

    private function unique_slug(string $base): string
    {
        global $wpdb;
        $table = Database::tables()['organizations'];
        $base = '' !== $base ? $base : 'organization';
        for ($suffix = 0; $suffix < 1000; $suffix++) {
            $candidate = 0 === $suffix ? $base : $base . '-' . ($suffix + 1);
            $exists = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $table WHERE slug=%s LIMIT 1", $candidate));
            if (! $exists) {
                return $candidate;
            }
        }
        throw new RuntimeException('organization_slug_unavailable');
    }

    /** @param array<string,mixed> $after */
    private function audit(int $organization_id, int $store_id, int $user_id, string $action, string $entity_type, string $entity_id, array $after): void
    {
        global $wpdb;
        $result = $wpdb->insert(Database::tables()['audit_logs'], array(
            'organization_id' => $organization_id, 'store_id' => $store_id, 'user_id' => $user_id,
            'action' => $action, 'entity_type' => $entity_type, 'entity_id' => $entity_id,
            'after_data' => wp_json_encode($after),
            'ip_address' => sanitize_text_field((string) ($_SERVER['REMOTE_ADDR'] ?? '')),
            'user_agent' => substr(sanitize_text_field((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 500),
            'created_at' => current_time('mysql', true),
        ), array('%d','%d','%d','%s','%s','%s','%s','%s','%s','%s'));
        if (false === $result) {
            throw new RuntimeException('audit_insert_failed');
        }
    }
}
