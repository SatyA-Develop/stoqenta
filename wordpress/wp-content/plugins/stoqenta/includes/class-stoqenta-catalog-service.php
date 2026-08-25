<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;
use Throwable;

final class Catalog_Service
{
    /** @return array<string,mixed> */
    public function add_barcode(int $organization_id, int $product_id, string $raw_barcode, ?string $barcode_type, int $user_id): array
    {
        global $wpdb;
        $t = Database::tables();
        $barcode = sanitize_text_field($raw_barcode);
        if ('' === $barcode) throw new RuntimeException('barcode_required');
        $product = $wpdb->get_row($wpdb->prepare("SELECT id,name FROM {$t['products']} WHERE id=%d AND organization_id=%d AND status='active'", $product_id, $organization_id), ARRAY_A);
        if (! is_array($product)) throw new RuntimeException('product_not_found');
        $existing = $wpdb->get_row($wpdb->prepare("SELECT product_id FROM {$t['product_barcodes']} WHERE organization_id=%d AND barcode=%s", $organization_id, $barcode), ARRAY_A);
        if (is_array($existing)) {
            if ((int) $existing['product_id'] !== $product_id) throw new RuntimeException('barcode_already_assigned');
            return array('product_id'=>$product_id,'name'=>$product['name'],'barcode'=>$barcode,'already_linked'=>true);
        }
        if (false === $wpdb->insert($t['product_barcodes'], array('organization_id'=>$organization_id,'product_id'=>$product_id,'variant_id'=>null,'barcode'=>$barcode,'barcode_type'=>$this->nullable_text($barcode_type),'is_primary'=>0,'created_at'=>current_time('mysql',true)))) throw new RuntimeException('barcode_insert_failed');
        $wpdb->insert($t['audit_logs'], array('organization_id'=>$organization_id,'user_id'=>$user_id,'action'=>'product.barcode_added','entity_type'=>'product','entity_id'=>(string)$product_id,'after_data'=>wp_json_encode(array('barcode'=>$barcode)),'created_at'=>current_time('mysql',true)));
        return array('product_id'=>$product_id,'name'=>$product['name'],'barcode'=>$barcode,'already_linked'=>false);
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function create_product(int $organization_id, array $input, int $user_id): array
    {
        global $wpdb;
        $t = Database::tables();
        $name = sanitize_text_field((string) ($input['name'] ?? ''));
        if ('' === $name) {
            throw new RuntimeException('product_name_required');
        }
        $sku = $this->nullable_text($input['sku'] ?? null);
        $barcode = $this->nullable_text($input['barcode'] ?? null);
        $now = current_time('mysql', true);

        $wpdb->query('START TRANSACTION');
        try {
            $ok = $wpdb->insert($t['products'], array(
                'organization_id' => $organization_id,
                'name' => $name,
                'sku' => $sku,
                'brand' => $this->nullable_text($input['brand'] ?? null),
                'description' => sanitize_textarea_field((string) ($input['description'] ?? '')),
                'unit' => sanitize_text_field((string) ($input['unit'] ?? 'unit')),
                'purchase_price' => $this->nullable_decimal($input['purchase_price'] ?? null),
                'selling_price' => $this->nullable_decimal($input['selling_price'] ?? null),
                'mrp' => $this->nullable_decimal($input['mrp'] ?? null),
                'minimum_stock' => $this->nonnegative_decimal($input['minimum_stock'] ?? 0),
                'reorder_level' => $this->nonnegative_decimal($input['reorder_level'] ?? 0),
                'reorder_quantity' => $this->nonnegative_decimal($input['reorder_quantity'] ?? 0),
                'image_url' => esc_url_raw((string) ($input['image_url'] ?? '')),
                'status' => 'active', 'created_by' => $user_id, 'created_at' => $now, 'updated_at' => $now,
            ));
            if (false === $ok) {
                throw new RuntimeException('product_insert_failed');
            }
            $product_id = (int) $wpdb->insert_id;
            if ($barcode) {
                $ok = $wpdb->insert($t['product_barcodes'], array(
                    'organization_id' => $organization_id, 'product_id' => $product_id,
                    'variant_id' => null, 'barcode' => $barcode,
                    'barcode_type' => $this->nullable_text($input['barcode_type'] ?? null),
                    'is_primary' => 1, 'created_at' => $now,
                ));
                if (false === $ok) {
                    throw new RuntimeException('barcode_insert_failed');
                }
            }
            $this->save_category_data($organization_id, $product_id, (array) ($input['category_data'] ?? array()), $now);
            if (false === $wpdb->insert($t['audit_logs'], array(
                'organization_id' => $organization_id, 'user_id' => $user_id,
                'action' => 'product.created', 'entity_type' => 'product', 'entity_id' => (string) $product_id,
                'after_data' => wp_json_encode(array('name' => $name, 'sku' => $sku, 'barcode' => $barcode)),
                'ip_address' => sanitize_text_field((string) ($_SERVER['REMOTE_ADDR'] ?? '')),
                'user_agent' => substr(sanitize_text_field((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 500),
                'created_at' => $now,
            ))) {
                throw new RuntimeException('audit_insert_failed');
            }
            $wpdb->query('COMMIT');
            return array('id' => $product_id, 'organization_id' => $organization_id, 'name' => $name, 'sku' => $sku, 'barcode' => $barcode);
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            throw $error;
        }
    }

    /** @param array<string,mixed> $data */
    private function save_category_data(int $organization_id, int $product_id, array $data, string $now): void
    {
        global $wpdb;
        if (! $data) {
            return;
        }
        $t = Database::tables();
        $allowed = $wpdb->get_col($wpdb->prepare(
            "SELECT cf.field_key FROM {$t['organizations']} o
             INNER JOIN {$t['category_fields']} cf ON cf.category_id=o.business_category_id AND cf.is_enabled=1
             WHERE o.id=%d",
            $organization_id
        ));
        $allowed = array_fill_keys(array_map('strval', $allowed), true);
        foreach ($data as $key => $value) {
            $field_key = sanitize_key((string) $key);
            if (! isset($allowed[$field_key])) {
                throw new RuntimeException('invalid_category_field');
            }
            $encoded = wp_json_encode($value);
            if (false === $encoded || false === $wpdb->insert($t['product_category_data'], array(
                'organization_id' => $organization_id, 'product_id' => $product_id,
                'field_key' => $field_key, 'field_value' => $encoded, 'updated_at' => $now,
            ))) {
                throw new RuntimeException('category_data_insert_failed');
            }
        }
    }

    private function nullable_text(mixed $value): ?string
    {
        $clean = sanitize_text_field((string) ($value ?? ''));
        return '' === $clean ? null : $clean;
    }

    private function nullable_decimal(mixed $value): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }
        return $this->decimal($value);
    }

    private function nonnegative_decimal(mixed $value): string
    {
        $decimal = $this->decimal($value);
        if ((float) $decimal < 0) {
            throw new RuntimeException('negative_value_not_allowed');
        }
        return $decimal;
    }

    private function decimal(mixed $value): string
    {
        if (! is_numeric($value)) {
            throw new RuntimeException('invalid_decimal');
        }
        return number_format((float) $value, 4, '.', '');
    }
}
