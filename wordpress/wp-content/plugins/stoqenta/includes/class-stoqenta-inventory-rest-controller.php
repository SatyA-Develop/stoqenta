<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class Inventory_REST_Controller
{
    private const NAMESPACE = 'stoqenta/v1';

    public function __construct(
        private readonly Catalog_Service $catalog,
        private readonly Inventory_Service $inventory
    ) {
    }

    public function register_routes(): void
    {
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/products', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'products'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'products.read'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'create_product'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'products.manage'),
            ),
            'args' => array('organization_id' => array('sanitize_callback' => 'absint')),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/products/barcode/(?P<barcode>[^/]+)', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'barcode'),
            'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'products.read'),
            'args' => array(
                'organization_id' => array('sanitize_callback' => 'absint'),
                'barcode' => array('sanitize_callback' => 'sanitize_text_field'),
            ),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/products/(?P<product_id>\d+)/barcodes', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'add_barcode'),
            'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'products.manage'),
            'args' => array('organization_id'=>array('sanitize_callback'=>'absint'),'product_id'=>array('sanitize_callback'=>'absint')),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/inventory', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'balances'),
            'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'inventory.read'),
            'args' => array('organization_id' => array('sanitize_callback' => 'absint')),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/stock-movements', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'movements'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'inventory.read'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'record_movement'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'inventory.manage'),
            ),
            'args' => array('organization_id' => array('sanitize_callback' => 'absint')),
        ));
    }

    public function products(WP_REST_Request $request): WP_REST_Response
    {
        global $wpdb;
        $t = Database::tables();
        $organization_id = absint($request['organization_id']);
        $search = sanitize_text_field((string) $request->get_param('search'));
        $limit = min(100, max(1, absint($request->get_param('per_page') ?: 25)));
        $offset = (max(1, absint($request->get_param('page') ?: 1)) - 1) * $limit;
        $like = '%' . $wpdb->esc_like($search) . '%';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.id,p.name,p.sku,p.brand,p.unit,p.purchase_price,p.selling_price,p.mrp,p.minimum_stock,p.reorder_level,p.reorder_quantity,p.status,
                    (SELECT pb.barcode FROM {$t['product_barcodes']} pb WHERE pb.organization_id=p.organization_id AND pb.product_id=p.id ORDER BY pb.is_primary DESC,pb.id ASC LIMIT 1) AS barcode
             FROM {$t['products']} p WHERE p.organization_id=%d AND (%s='' OR p.name LIKE %s OR p.sku LIKE %s)
             ORDER BY p.name ASC,p.id ASC LIMIT %d OFFSET %d",
            $organization_id, $search, $like, $like, $limit, $offset
        ), ARRAY_A);
        return new WP_REST_Response(array('items' => $rows ?: array(), 'page' => intdiv($offset, $limit) + 1, 'per_page' => $limit));
    }

    public function create_product(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            return new WP_REST_Response($this->catalog->create_product(
                absint($request['organization_id']), (array) $request->get_json_params(), get_current_user_id()
            ), 201);
        } catch (RuntimeException $error) {
            return $this->error($error);
        }
    }

    public function barcode(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $t = Database::tables();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT p.id,p.name,p.sku,p.brand,p.unit,p.status,pb.barcode,pb.variant_id
             FROM {$t['product_barcodes']} pb INNER JOIN {$t['products']} p ON p.id=pb.product_id AND p.organization_id=pb.organization_id
             WHERE pb.organization_id=%d AND pb.barcode=%s AND p.status='active' LIMIT 1",
            absint($request['organization_id']), (string) $request['barcode']
        ), ARRAY_A);
        return is_array($row)
            ? new WP_REST_Response($row)
            : new WP_Error('stoqenta_product_not_found', __('Product not found.', 'stoqenta'), array('status' => 404));
    }

    public function add_barcode(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $data=(array)$request->get_json_params();
        try { return new WP_REST_Response($this->catalog->add_barcode(absint($request['organization_id']),absint($request['product_id']),(string)($data['barcode']??''),isset($data['barcode_type'])?(string)$data['barcode_type']:null,get_current_user_id()),201); }
        catch (RuntimeException $error) { return $this->error($error); }
    }

    public function balances(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $t = Database::tables();
        $organization_id = absint($request['organization_id']);
        $store_id = absint($request->get_param('store_id'));
        if (! $store_id || ! Access::store_belongs_to_organization($store_id, $organization_id)) {
            return new WP_Error('stoqenta_store_not_found', __('Store not found.', 'stoqenta'), array('status' => 404));
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT i.store_id,i.product_id,i.variant_id,i.quantity,i.version,i.updated_at,p.name,p.sku
             FROM {$t['inventory']} i INNER JOIN {$t['products']} p ON p.id=i.product_id AND p.organization_id=i.organization_id
             WHERE i.organization_id=%d AND i.store_id=%d ORDER BY p.name ASC",
            $organization_id, $store_id
        ), ARRAY_A);
        return new WP_REST_Response(array('items' => $rows ?: array()));
    }

    public function movements(WP_REST_Request $request): WP_REST_Response
    {
        global $wpdb;
        $table = Database::tables()['stock_movements'];
        $products_table = Database::tables()['products'];
        $organization_id = absint($request['organization_id']);
        $store_id = absint($request->get_param('store_id'));
        $limit = min(100, max(1, absint($request->get_param('per_page') ?: 50)));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.movement_uuid,m.store_id,m.product_id,m.variant_id,m.movement_type,m.quantity_delta,m.quantity_before,m.quantity_after,m.reason,m.created_by,m.movement_date,p.name AS product_name
             FROM $table m LEFT JOIN $products_table p ON p.id=m.product_id AND p.organization_id=m.organization_id
             WHERE m.organization_id=%d AND (%d=0 OR m.store_id=%d) ORDER BY m.movement_date DESC,m.id DESC LIMIT %d",
            $organization_id, $store_id, $store_id, $limit
        ), ARRAY_A);
        return new WP_REST_Response(array('items' => $rows ?: array()));
    }

    public function record_movement(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $key = sanitize_text_field((string) $request->get_header('Idempotency-Key'));
            return new WP_REST_Response($this->inventory->record(
                absint($request['organization_id']), (array) $request->get_json_params(), get_current_user_id(), $key
            ), 201);
        } catch (RuntimeException $error) {
            return $this->error($error);
        }
    }

    private function can(WP_REST_Request $request, string $permission): bool
    {
        return is_user_logged_in() && Access::can(get_current_user_id(), absint($request['organization_id']), $permission);
    }

    private function error(RuntimeException $error): WP_Error
    {
        $code = sanitize_key($error->getMessage());
        $status = in_array($code, array('insufficient_stock','idempotency_key_reused','request_already_processing'), true) ? 409 : 400;
        return new WP_Error('stoqenta_' . $code, __('The request could not be completed.', 'stoqenta'), array('status' => $status));
    }
}
