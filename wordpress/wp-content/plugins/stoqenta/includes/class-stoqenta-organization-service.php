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
        $custom_category = sanitize_text_field((string) ($input['business_category_other'] ?? ''));
        if (! $category_id && '' !== $custom_category) {
            $base_slug = sanitize_title($custom_category);
            if ('' === $base_slug) throw new RuntimeException('invalid_business_category');
            $category_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['business_categories']} WHERE slug=%s LIMIT 1", $base_slug));
            if (! $category_id) {
                $now = current_time('mysql', true);
                $wpdb->insert($t['business_categories'], array('name'=>$custom_category,'slug'=>$base_slug,'description'=>'User-added shop type','is_enabled'=>1,'sort_order'=>999,'created_at'=>$now,'updated_at'=>$now));
                $category_id = (int) $wpdb->insert_id;
            }
        }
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
        $settings = (array) ($input['settings'] ?? array());
        if ('' !== $custom_category) {
            $settings['business_category_other'] = $custom_category;
        }
        $now = current_time('mysql', true);

        $wpdb->query('START TRANSACTION');
        try {
            $slug = $this->unique_slug(sanitize_title($name));
            $ok = $wpdb->insert($t['organizations'], array(
                'name' => $name, 'slug' => $slug, 'business_category_id' => $category_id,
                'country_code' => $country, 'currency_code' => $currency, 'timezone' => $timezone,
                'locale' => $locale, 'status' => 'active',
                'settings' => wp_json_encode($settings),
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

    /** @return list<array<string,mixed>> */
    public function members(int $organization_id): array
    {
        global $wpdb;
        $t = Database::tables();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ou.id,ou.user_id,ou.default_store_id,ou.status,ou.created_at,r.role_key,r.name AS role_name,
                    u.user_login,u.display_name,designation.meta_value AS designation
             FROM {$t['organization_users']} ou
             INNER JOIN {$t['roles']} r ON r.id=ou.role_id AND r.organization_id=ou.organization_id
             INNER JOIN {$wpdb->users} u ON u.ID=ou.user_id
             LEFT JOIN {$wpdb->usermeta} designation ON designation.user_id=u.ID AND designation.meta_key='stoqenta_staff_designation'
             WHERE ou.organization_id=%d
             ORDER BY CASE WHEN r.role_key='owner' THEN 0 ELSE 1 END,u.display_name ASC,u.user_login ASC",
            $organization_id
        ), ARRAY_A);
        return is_array($rows) ? $rows : array();
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function create_member(int $organization_id, array $input, int $actor_user_id): array
    {
        global $wpdb;
        $t = Database::tables();
        $this->require_owner($organization_id, $actor_user_id);

        $username = strtolower(sanitize_user((string) ($input['username'] ?? ''), true));
        $display_name = sanitize_text_field((string) ($input['display_name'] ?? $username));
        $password = (string) ($input['password'] ?? '');
        $role_key = sanitize_key((string) ($input['role_key'] ?? 'cashier'));
        $store_id = absint($input['default_store_id'] ?? 0);
        if ('' === $username || strlen($username) < 3) throw new RuntimeException('staff_username_required');
        if (! preg_match('/^[a-z0-9._-]+$/i', $username)) throw new RuntimeException('staff_username_invalid');
        if (strlen($password) < 8) throw new RuntimeException('staff_password_weak');
        if (! in_array($role_key, array('manager', 'cashier'), true)) throw new RuntimeException('staff_role_invalid');
        if ($store_id && ! Access::store_belongs_to_organization($store_id, $organization_id)) throw new RuntimeException('staff_store_invalid');
        // WordPress's helper is not a sufficiently explicit case-insensitive
        // global guarantee for a product-level User ID. Check the shared users
        // table directly so IDs cannot conflict across any Stoqenta business.
        $existing_username = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->users} WHERE LOWER(user_login)=LOWER(%s) LIMIT 1",
            $username
        ));
        if ($existing_username) throw new RuntimeException('staff_username_taken');

        $this->ensure_staff_roles($organization_id);
        $role_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$t['roles']} WHERE organization_id=%d AND role_key=%s LIMIT 1",
            $organization_id, $role_key
        ));
        if (! $role_id) throw new RuntimeException('staff_role_unavailable');

        $email = strtolower($username) . '+' . $organization_id . '@staff.stoqenta.local';
        $suffix = 1;
        while (email_exists($email)) {
            $suffix++;
            $email = strtolower($username) . '+' . $organization_id . '-' . $suffix . '@staff.stoqenta.local';
        }
        $user_id = wp_insert_user(array(
            'user_login' => $username,
            'user_pass' => $password,
            'user_email' => $email,
            'display_name' => '' !== $display_name ? $display_name : $username,
            'role' => 'subscriber',
        ));
        if (is_wp_error($user_id)) throw new RuntimeException('staff_user_create_failed');
        $designation = sanitize_text_field((string) ($input['designation'] ?? ''));
        if ('' !== $designation) update_user_meta((int) $user_id, 'stoqenta_staff_designation', $designation);

        $now = current_time('mysql', true);
        $saved = $wpdb->insert($t['organization_users'], array(
            'organization_id' => $organization_id,
            'user_id' => (int) $user_id,
            'role_id' => $role_id,
            'default_store_id' => $store_id ?: null,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ), array('%d','%d','%d','%d','%s','%s','%s'));
        if (false === $saved) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user((int) $user_id);
            throw new RuntimeException('staff_membership_create_failed');
        }
        $this->audit($organization_id, $store_id, $actor_user_id, 'member.created', 'member', (string) $user_id, array('username' => $username, 'role_key' => $role_key));
        return array('id' => (int) $wpdb->insert_id, 'user_id' => (int) $user_id, 'username' => $username, 'display_name' => '' !== $display_name ? $display_name : $username, 'designation' => $designation, 'role_key' => $role_key, 'default_store_id' => $store_id ?: null, 'status' => 'active');
    }

    public function set_member_status(int $organization_id, int $member_user_id, string $status, int $actor_user_id): void
    {
        global $wpdb;
        $t = Database::tables();
        $this->require_owner($organization_id, $actor_user_id);
        $status = 'inactive' === $status ? 'inactive' : 'active';
        $member = $wpdb->get_row($wpdb->prepare(
            "SELECT ou.id,r.role_key FROM {$t['organization_users']} ou INNER JOIN {$t['roles']} r ON r.id=ou.role_id WHERE ou.organization_id=%d AND ou.user_id=%d LIMIT 1",
            $organization_id, $member_user_id
        ), ARRAY_A);
        if (! is_array($member)) throw new RuntimeException('staff_member_not_found');
        if ('owner' === (string) $member['role_key']) throw new RuntimeException('staff_owner_protected');
        $wpdb->update($t['organization_users'], array('status' => $status, 'updated_at' => current_time('mysql', true)), array('id' => (int) $member['id']), array('%s','%s'), array('%d'));
        if ('inactive' === $status) $wpdb->query($wpdb->prepare("UPDATE {$t['auth_sessions']} SET revoked_at=%s WHERE user_id=%d AND revoked_at IS NULL", current_time('mysql', true), $member_user_id));
        $this->audit($organization_id, 0, $actor_user_id, 'member.status_changed', 'member', (string) $member_user_id, array('status' => $status));
    }

    /** @return list<array<string,mixed>> */
    public function staff_payments(int $organization_id, int $viewer_user_id, string $month = ''): array
    {
        global $wpdb;
        $t = Database::tables();
        $membership = Access::membership($viewer_user_id, $organization_id);
        if (! $membership) throw new RuntimeException('staff_payment_access_denied');
        $where = 'p.organization_id=%d';
        $values = array($organization_id);
        if ('owner' !== (string) $membership['role_key']) {
            $where .= ' AND p.staff_user_id=%d';
            $values[] = $viewer_user_id;
        }
        if (preg_match('/^\d{4}-\d{2}$/', $month)) {
            $where .= ' AND DATE_FORMAT(p.payment_date, %s)=%s';
            $values[] = '%Y-%m';
            $values[] = $month;
        }
        $sql = "SELECT p.*,u.display_name AS staff_name,u.user_login,creator.display_name AS recorded_by_name
                FROM {$t['staff_payments']} p
                INNER JOIN {$wpdb->users} u ON u.ID=p.staff_user_id
                LEFT JOIN {$wpdb->users} creator ON creator.ID=p.created_by
                WHERE {$where} ORDER BY p.payment_date DESC,p.id DESC LIMIT 300";
        $prepared = $wpdb->prepare($sql, ...$values);
        $rows = $wpdb->get_results($prepared, ARRAY_A);
        return is_array($rows) ? $rows : array();
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function record_staff_payment(int $organization_id, array $input, int $actor_user_id): array
    {
        global $wpdb;
        $t = Database::tables();
        $membership = Access::membership($actor_user_id, $organization_id);
        if (! $membership) throw new RuntimeException('staff_payment_access_denied');
        $is_owner = 'owner' === (string) $membership['role_key'];
        $staff_user_id = $is_owner ? absint($input['staff_user_id'] ?? $actor_user_id) : $actor_user_id;
        $staff = Access::membership($staff_user_id, $organization_id);
        if (! $staff || 'active' !== (string) $staff['status']) throw new RuntimeException('staff_member_not_found');
        $amount = (float) ($input['amount'] ?? 0);
        if ($amount <= 0) throw new RuntimeException('staff_payment_amount_required');
        $payment_type = sanitize_key((string) ($input['payment_type'] ?? 'advance'));
        if (! in_array($payment_type, array('advance', 'salary', 'other'), true)) $payment_type = 'advance';
        $payment_date = $this->valid_date($input['payment_date'] ?? null) ?: wp_date('Y-m-d');
        $store_id = absint($input['store_id'] ?? 0);
        if ($store_id && ! Access::store_belongs_to_organization($store_id, $organization_id)) throw new RuntimeException('staff_store_invalid');
        $now = current_time('mysql', true);
        $ok = $wpdb->insert($t['staff_payments'], array(
            'organization_id' => $organization_id,
            'store_id' => $store_id ?: null,
            'staff_user_id' => $staff_user_id,
            'payment_type' => $payment_type,
            'amount' => number_format($amount, 4, '.', ''),
            'payment_date' => $payment_date,
            'note' => sanitize_textarea_field((string) ($input['note'] ?? '')),
            'created_by' => $actor_user_id,
            'created_at' => $now,
            'updated_at' => $now,
        ), array('%d','%d','%d','%s','%s','%s','%s','%d','%s','%s'));
        if (false === $ok) throw new RuntimeException('staff_payment_save_failed');
        $id = (int) $wpdb->insert_id;
        $this->audit($organization_id, $store_id, $actor_user_id, 'staff_payment.recorded', 'staff_payment', (string) $id, array('staff_user_id' => $staff_user_id, 'payment_type' => $payment_type, 'amount' => $amount, 'payment_date' => $payment_date));
        return array('id' => $id, 'staff_user_id' => $staff_user_id, 'payment_type' => $payment_type, 'amount' => $amount, 'payment_date' => $payment_date);
    }

    private function valid_date(mixed $value): ?string
    {
        $value = sanitize_text_field((string) ($value ?? ''));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    private function require_owner(int $organization_id, int $user_id): void
    {
        $membership = Access::membership($user_id, $organization_id);
        if (! $membership || 'owner' !== (string) $membership['role_key']) throw new RuntimeException('owner_permission_required');
    }

    private function ensure_staff_roles(int $organization_id): void
    {
        global $wpdb;
        $t = Database::tables();
        $now = current_time('mysql', true);
        $roles = array(
            'manager' => array('Manager', array('stores.read','stores.manage','members.read','audit.read','products.read','products.manage','inventory.read','inventory.manage')),
            'cashier' => array('Cashier', array('stores.read','products.read','inventory.read','inventory.manage')),
        );
        foreach ($roles as $key => [$name, $permissions]) {
            $wpdb->query($wpdb->prepare("INSERT INTO {$t['roles']} (organization_id,role_key,name,is_system,created_at,updated_at) VALUES (%d,%s,%s,1,%s,%s) ON DUPLICATE KEY UPDATE name=VALUES(name),updated_at=VALUES(updated_at)", $organization_id, $key, $name, $now, $now));
            $role_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['roles']} WHERE organization_id=%d AND role_key=%s LIMIT 1", $organization_id, $key));
            foreach ($permissions as $permission) {
                $permission_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['permissions']} WHERE permission_key=%s LIMIT 1", $permission));
                if ($permission_id) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['role_permissions']} (role_id,permission_id,created_at) VALUES (%d,%d,%s)", $role_id, $permission_id, $now));
            }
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
