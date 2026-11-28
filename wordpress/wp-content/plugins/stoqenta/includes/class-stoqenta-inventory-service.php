<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;
use Throwable;

final class Inventory_Service
{
    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function record(int $organization_id, array $input, int $user_id, string $idempotency_key): array
    {
        global $wpdb;
        $t = Database::tables();
        $store_id = absint($input['store_id'] ?? 0);
        $product_id = absint($input['product_id'] ?? 0);
        $variant_id = absint($input['variant_id'] ?? 0);
        $type = sanitize_key((string) ($input['movement_type'] ?? ''));
        $quantity = $this->decimal($input['quantity'] ?? null);
        $delta = $this->signed_delta($type, $quantity);
        if ('' === $idempotency_key || strlen($idempotency_key) > 100) {
            throw new RuntimeException('idempotency_key_required');
        }
        if (! Access::store_belongs_to_organization($store_id, $organization_id)) {
            throw new RuntimeException('store_not_found');
        }
        $product_exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$t['products']} WHERE id=%d AND organization_id=%d AND status='active' LIMIT 1",
            $product_id,
            $organization_id
        ));
        if ('1' !== (string) $product_exists) {
            throw new RuntimeException('product_not_found');
        }
        if ($variant_id && '1' !== (string) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$t['product_variants']} WHERE id=%d AND product_id=%d AND organization_id=%d AND status='active' LIMIT 1",
            $variant_id,
            $product_id,
            $organization_id
        ))) {
            throw new RuntimeException('variant_not_found');
        }

        $request_hash = hash('sha256', wp_json_encode(array(
            'organization_id' => $organization_id, 'store_id' => $store_id, 'product_id' => $product_id,
            'variant_id' => $variant_id, 'movement_type' => $type, 'quantity' => $quantity,
            'reason' => (string) ($input['reason'] ?? ''),
            'allow_shortage' => ! empty($input['allow_shortage']),
            'reference_type' => (string) ($input['reference_type'] ?? ''),
            'reference_id' => (string) ($input['reference_id'] ?? ''),
        )) ?: '');
        $now = current_time('mysql', true);
        $wpdb->query('START TRANSACTION');
        try {
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT request_hash,status,response_body FROM {$t['idempotency_keys']}
                 WHERE organization_id=%d AND idempotency_key=%s FOR UPDATE",
                $organization_id,
                $idempotency_key
            ), ARRAY_A);
            if (is_array($existing)) {
                if (! hash_equals((string) $existing['request_hash'], $request_hash)) {
                    throw new RuntimeException('idempotency_key_reused');
                }
                if ('completed' === $existing['status']) {
                    $wpdb->query('COMMIT');
                    return (array) json_decode((string) $existing['response_body'], true);
                }
                throw new RuntimeException('request_already_processing');
            }
            if (false === $wpdb->insert($t['idempotency_keys'], array(
                'organization_id' => $organization_id, 'user_id' => $user_id,
                'idempotency_key' => $idempotency_key, 'request_hash' => $request_hash,
                'status' => 'processing', 'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
                'created_at' => $now, 'updated_at' => $now,
            ))) {
                throw new RuntimeException('idempotency_insert_failed');
            }

            $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$t['inventory']} (organization_id,store_id,product_id,variant_id,quantity,version,updated_at)
                 VALUES (%d,%d,%d,%d,0,0,%s)",
                $organization_id, $store_id, $product_id, $variant_id, $now
            ));
            $balance = $wpdb->get_row($wpdb->prepare(
                "SELECT id,quantity,version FROM {$t['inventory']}
                 WHERE organization_id=%d AND store_id=%d AND product_id=%d AND variant_id=%d FOR UPDATE",
                $organization_id, $store_id, $product_id, $variant_id
            ), ARRAY_A);
            if (! is_array($balance)) {
                throw new RuntimeException('inventory_lock_failed');
            }
            $before = (float) $balance['quantity'];
            $after = $before + (float) $delta;
            $is_counter_sale = in_array($type, array('stock_out', 'sale'), true);
            $shortage_override = $is_counter_sale && ! empty($input['allow_shortage']);
            $allow_negative = $shortage_override || (bool) get_option('stoqenta_allow_negative_inventory', false);
            if (! $allow_negative && $after < 0) {
                throw new RuntimeException('insufficient_stock');
            }
            $reason = sanitize_text_field((string) ($input['reason'] ?? ''));
            if ($after < 0 && $shortage_override) {
                $shortage_note = sprintf('Shortage approved: available %s, requested %s, shortage %s.', $this->format($before), $this->format($quantity), $this->format(abs($after)));
                $reason = trim($reason ? $reason . ' ' . $shortage_note : $shortage_note);
            }
            $movement_uuid = wp_generate_uuid4();
            if (false === $wpdb->insert($t['stock_movements'], array(
                'movement_uuid' => $movement_uuid, 'organization_id' => $organization_id,
                'store_id' => $store_id, 'product_id' => $product_id, 'variant_id' => $variant_id,
                'movement_type' => $type, 'quantity_delta' => $delta,
                'quantity_before' => $this->format($before), 'quantity_after' => $this->format($after),
                'reason' => $reason,
                'reference_type' => sanitize_key((string) ($input['reference_type'] ?? '')),
                'reference_id' => sanitize_text_field((string) ($input['reference_id'] ?? '')),
                'created_by' => $user_id, 'movement_date' => $now, 'created_at' => $now,
            ))) {
                throw new RuntimeException('movement_insert_failed');
            }
            if (false === $wpdb->update($t['inventory'], array(
                'quantity' => $this->format($after), 'version' => ((int) $balance['version']) + 1, 'updated_at' => $now,
            ), array('id' => (int) $balance['id']))) {
                throw new RuntimeException('inventory_update_failed');
            }
            if (false === $wpdb->insert($t['audit_logs'], array(
                'organization_id' => $organization_id, 'store_id' => $store_id, 'user_id' => $user_id,
                'action' => 'inventory.movement_recorded', 'entity_type' => 'stock_movement', 'entity_id' => $movement_uuid,
                'before_data' => wp_json_encode(array('quantity' => $this->format($before))),
                'after_data' => wp_json_encode(array('quantity' => $this->format($after), 'delta' => $delta, 'type' => $type, 'shortage_override' => $after < 0 && $shortage_override, 'shortage_units' => $after < 0 ? $this->format(abs($after)) : '0.0000')),
                'ip_address' => sanitize_text_field((string) ($_SERVER['REMOTE_ADDR'] ?? '')),
                'user_agent' => substr(sanitize_text_field((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 500),
                'created_at' => $now,
            ))) {
                throw new RuntimeException('audit_insert_failed');
            }
            $result = array(
                'movement_uuid' => $movement_uuid, 'organization_id' => $organization_id,
                'store_id' => $store_id, 'product_id' => $product_id, 'variant_id' => $variant_id,
                'movement_type' => $type, 'quantity_delta' => $delta,
                'quantity_before' => $this->format($before), 'quantity_after' => $this->format($after),
                'stock_discrepancy' => $after < 0,
                'discrepancy_units' => $after < 0 ? $this->format(abs($after)) : '0.0000',
                'shortage_override' => $after < 0 && $shortage_override,
            );
            $body = wp_json_encode($result);
            if (false === $body || false === $wpdb->update($t['idempotency_keys'], array(
                'status' => 'completed', 'response_code' => 201, 'response_body' => $body, 'updated_at' => $now,
            ), array('organization_id' => $organization_id, 'idempotency_key' => $idempotency_key))) {
                throw new RuntimeException('idempotency_completion_failed');
            }
            $wpdb->query('COMMIT');
            return $result;
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            throw $error;
        }
    }

    private function signed_delta(string $type, string $quantity): string
    {
        $positive = array('stock_in', 'return');
        $negative = array('stock_out', 'sale', 'damaged', 'lost');
        if ((in_array($type, $positive, true) || in_array($type, $negative, true)) && (float) $quantity < 0) {
            throw new RuntimeException('quantity_must_be_positive');
        }
        if (in_array($type, $positive, true)) {
            return $quantity;
        }
        if (in_array($type, $negative, true)) {
            return $this->format(-1 * (float) $quantity);
        }
        if ('adjustment' === $type) {
            return $quantity;
        }
        throw new RuntimeException('invalid_movement_type');
    }

    private function decimal(mixed $value): string
    {
        if (! is_numeric($value) || 0.0 === (float) $value) {
            throw new RuntimeException('nonzero_quantity_required');
        }
        return $this->format((float) $value);
    }

    private function format(float $value): string
    {
        return number_format($value, 4, '.', '');
    }
}
