<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Access
{
    /** @return array<string,mixed>|null */
    public static function membership(int $user_id, int $organization_id): ?array
    {
        global $wpdb;
        $t = Database::tables();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT ou.id,ou.organization_id,ou.user_id,ou.role_id,ou.default_store_id,ou.status,r.role_key,r.name AS role_name
             FROM {$t['organization_users']} ou
             INNER JOIN {$t['roles']} r ON r.id=ou.role_id AND r.organization_id=ou.organization_id
             WHERE ou.user_id=%d AND ou.organization_id=%d AND ou.status='active' LIMIT 1",
            $user_id,
            $organization_id
        ), ARRAY_A);

        return is_array($row) ? $row : null;
    }

    public static function can(int $user_id, int $organization_id, string $permission): bool
    {
        if (user_can($user_id, 'stoqenta_platform_admin')) {
            return true;
        }

        global $wpdb;
        $t = Database::tables();
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$t['organization_users']} ou
             INNER JOIN {$t['role_permissions']} rp ON rp.role_id=ou.role_id
             INNER JOIN {$t['permissions']} p ON p.id=rp.permission_id
             WHERE ou.user_id=%d AND ou.organization_id=%d AND ou.status='active' AND p.permission_key=%s LIMIT 1",
            $user_id,
            $organization_id,
            $permission
        ));

        if ('1' !== (string) $found) {
            return false;
        }

        if (str_ends_with($permission, '.manage')) {
            try {
                return (new Billing_Service())->can_manage($organization_id);
            } catch (\RuntimeException) {
                return false;
            }
        }

        return true;
    }

    public static function store_belongs_to_organization(int $store_id, int $organization_id): bool
    {
        global $wpdb;
        $table = Database::tables()['stores'];
        return '1' === (string) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM $table WHERE id=%d AND organization_id=%d LIMIT 1",
            $store_id,
            $organization_id
        ));
    }
}
