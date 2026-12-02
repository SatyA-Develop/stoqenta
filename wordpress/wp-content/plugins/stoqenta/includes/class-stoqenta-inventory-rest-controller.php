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
        foreach (array('customers','udhari','suppliers','purchases') as $resource) {
            register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/' . $resource, array(
                array(
                    'methods' => WP_REST_Server::READABLE,
                    'callback' => array($this, $resource),
                    'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'inventory.read'),
                ),
                array(
                    'methods' => WP_REST_Server::CREATABLE,
                    'callback' => array($this, 'create_' . $resource),
                    'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'inventory.manage'),
                ),
                'args' => array('organization_id' => array('sanitize_callback' => 'absint')),
            ));
        }
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/purchases/(?P<purchase_id>\d+)/payments', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'settle_purchase'),
            'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'inventory.manage'),
            'args' => array('organization_id' => array('sanitize_callback' => 'absint'), 'purchase_id' => array('sanitize_callback' => 'absint')),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/exports/(?P<kind>[a-z_-]+)', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'export_csv'),
            'permission_callback' => fn (WP_REST_Request $request): bool => $this->can($request, 'inventory.read'),
            'args' => array('organization_id' => array('sanitize_callback' => 'absint'), 'kind' => array('sanitize_callback' => 'sanitize_key')),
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
        } catch (\Throwable $error) {
            // A REST endpoint must never return WordPress's HTML critical-error
            // screen to a mobile client. Preserve the technical detail in the
            // server log while keeping the customer-facing response safe.
            error_log('Stoqenta stock movement failure: ' . $error->getMessage());
            return new WP_Error(
                'stoqenta_movement_server_error',
                __('We could not save this stock update. It remains safely queued on this device; please try Sync again.', 'stoqenta'),
                array('status' => 500)
            );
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
            "SELECT m.movement_uuid,m.store_id,m.product_id,m.variant_id,m.movement_type,m.quantity_delta,m.quantity_before,m.quantity_after,m.reason,m.created_by,m.movement_date,p.name AS product_name,u.display_name AS created_by_name
             FROM $table m LEFT JOIN $products_table p ON p.id=m.product_id AND p.organization_id=m.organization_id
             LEFT JOIN {$wpdb->users} u ON u.ID=m.created_by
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
        } catch (\Throwable $error) {
            // Never send WordPress's HTML critical-error screen to the mobile
            // offline queue.  The queued record remains intact and the real
            // error is retained in the server log for diagnosis.
            error_log('Stoqenta stock movement failure: ' . $error->getMessage());
            return new WP_Error(
                'stoqenta_movement_server_error',
                __('We could not save this stock update. It remains safely queued on this device; please try Sync again.', 'stoqenta'),
                array('status' => 500)
            );
        }
    }

    public function customers(WP_REST_Request $request): WP_REST_Response { return $this->simple_list($request, 'customers'); }
    public function suppliers(WP_REST_Request $request): WP_REST_Response { return $this->simple_list($request, 'suppliers'); }
    public function udhari(WP_REST_Request $request): WP_REST_Response { return $this->entry_list($request, 'udhari_entries'); }
    public function purchases(WP_REST_Request $request): WP_REST_Response { return $this->entry_list($request, 'purchases'); }

    public function create_customers(WP_REST_Request $request): WP_REST_Response|WP_Error { return $this->create_customer($request); }
    public function create_suppliers(WP_REST_Request $request): WP_REST_Response|WP_Error { return $this->create_supplier($request); }
    public function create_udhari(WP_REST_Request $request): WP_REST_Response|WP_Error { return $this->create_udhari_entry($request); }
    public function create_purchases(WP_REST_Request $request): WP_REST_Response|WP_Error { return $this->create_purchase($request); }

    private function simple_list(WP_REST_Request $request, string $table_key): WP_REST_Response
    {
        global $wpdb;
        $t = Database::tables();
        $organization_id = absint($request['organization_id']);
        $search = sanitize_text_field((string) $request->get_param('search'));
        if ('' !== $search) {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT r.*,u.display_name AS created_by_name FROM {$t[$table_key]} r LEFT JOIN {$wpdb->users} u ON u.ID=r.created_by WHERE r.organization_id=%d AND r.status='active' AND (r.name LIKE %s OR r.phone LIKE %s) ORDER BY r.name ASC,r.id DESC LIMIT 200",
                $organization_id, $like, $like
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT r.*,u.display_name AS created_by_name FROM {$t[$table_key]} r LEFT JOIN {$wpdb->users} u ON u.ID=r.created_by WHERE r.organization_id=%d AND r.status='active' ORDER BY r.name ASC,r.id DESC LIMIT 200",
                $organization_id
            ), ARRAY_A);
        }
        return new WP_REST_Response(array('items' => $rows ?: array(), 'search_applied' => '' !== $search));
    }

    private function entry_list(WP_REST_Request $request, string $table_key): WP_REST_Response
    {
        global $wpdb;
        $t = Database::tables();
        $organization_id = absint($request['organization_id']);
        $store_id = absint($request->get_param('store_id'));
        $table = $t[$table_key];
        if ('udhari_entries' === $table_key) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT e.*,c.name AS customer_name,c.phone AS customer_phone,u.display_name AS created_by_name,
                 (SELECT COALESCE(SUM(CASE WHEN b.entry_type='payment' THEN -b.amount ELSE b.amount END),0)
                  FROM $table b WHERE b.organization_id=e.organization_id AND b.store_id=e.store_id AND b.customer_id=e.customer_id) AS customer_balance
                 FROM $table e LEFT JOIN {$t['customers']} c ON c.id=e.customer_id AND c.organization_id=e.organization_id
                 LEFT JOIN {$wpdb->users} u ON u.ID=e.created_by
                 WHERE e.organization_id=%d AND (%d=0 OR e.store_id=%d) ORDER BY e.created_at DESC,e.id DESC LIMIT 200",
                $organization_id, $store_id, $store_id
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.*,s.name AS supplier_name,s.phone AS supplier_phone,u.display_name AS created_by_name,
                 GREATEST(p.paid_amount,(SELECT COALESCE(SUM(pp.amount),0) FROM {$t['purchase_payments']} pp WHERE pp.purchase_id=p.id)) AS settled_amount
                 FROM $table p LEFT JOIN {$t['suppliers']} s ON s.id=p.supplier_id LEFT JOIN {$wpdb->users} u ON u.ID=p.created_by
                 WHERE p.organization_id=%d AND (%d=0 OR p.store_id=%d) ORDER BY p.purchase_date DESC,p.id DESC LIMIT 200",
                $organization_id, $store_id, $store_id
            ), ARRAY_A);
        }
        return new WP_REST_Response(array('items' => $rows ?: array()));
    }

    private function create_customer(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb; $t = Database::tables(); $data = (array) $request->get_json_params(); $now = current_time('mysql', true);
        $name = sanitize_text_field((string)($data['name'] ?? '')); if ('' === $name) return new WP_Error('stoqenta_customer_name_required','Customer name required.',array('status'=>400));
        $wpdb->insert($t['customers'], array('organization_id'=>absint($request['organization_id']),'store_id'=>absint($data['store_id'] ?? 0) ?: null,'name'=>$name,'phone'=>sanitize_text_field((string)($data['phone'] ?? '')),'notes'=>sanitize_textarea_field((string)($data['notes'] ?? '')),'status'=>'active','created_by'=>get_current_user_id(),'created_at'=>$now,'updated_at'=>$now));
        return new WP_REST_Response(array('id'=>(int)$wpdb->insert_id,'name'=>$name),201);
    }

    private function create_supplier(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb; $t = Database::tables(); $data = (array) $request->get_json_params(); $now = current_time('mysql', true);
        $name = sanitize_text_field((string)($data['name'] ?? '')); if ('' === $name) return new WP_Error('stoqenta_supplier_name_required','Supplier name required.',array('status'=>400));
        $wpdb->insert($t['suppliers'], array('organization_id'=>absint($request['organization_id']),'name'=>$name,'phone'=>sanitize_text_field((string)($data['phone'] ?? '')),'gstin'=>sanitize_text_field((string)($data['gstin'] ?? '')),'notes'=>sanitize_textarea_field((string)($data['notes'] ?? '')),'status'=>'active','created_by'=>get_current_user_id(),'created_at'=>$now,'updated_at'=>$now));
        return new WP_REST_Response(array('id'=>(int)$wpdb->insert_id,'name'=>$name),201);
    }

    private function create_udhari_entry(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb; $t = Database::tables(); $data = (array) $request->get_json_params(); $now = current_time('mysql', true);
        $store_id = absint($data['store_id'] ?? 0); if (! $store_id || ! Access::store_belongs_to_organization($store_id, absint($request['organization_id']))) return new WP_Error('stoqenta_store_not_found','Store not found.',array('status'=>404));
        $amount = (float)($data['amount'] ?? 0); if ($amount <= 0) return new WP_Error('stoqenta_amount_required','Amount required.',array('status'=>400));
        $customer_id = absint($data['customer_id'] ?? 0);
        $customer_name = sanitize_text_field((string)($data['customer_name'] ?? ''));
        $customer_phone = sanitize_text_field((string)($data['customer_phone'] ?? ''));
        if ($customer_id) {
            // Never accept a customer from another business or a caller-supplied
            // phone number for an existing customer.
            $customer = $wpdb->get_row($wpdb->prepare("SELECT name,phone FROM {$t['customers']} WHERE id=%d AND organization_id=%d AND status='active'", $customer_id, absint($request['organization_id'])), ARRAY_A);
            if (! is_array($customer)) return new WP_Error('stoqenta_customer_not_found', 'Customer not found.', array('status'=>404));
            $customer_name = sanitize_text_field((string)($customer['name'] ?? ''));
            $customer_phone = sanitize_text_field((string)($customer['phone'] ?? ''));
        }
        if (! $customer_id && '' !== $customer_name) {
            $created = $wpdb->insert($t['customers'], array('organization_id'=>absint($request['organization_id']),'store_id'=>$store_id,'name'=>$customer_name,'phone'=>$customer_phone,'notes'=>'','status'=>'active','created_by'=>get_current_user_id(),'created_at'=>$now,'updated_at'=>$now));
            if (false === $created) return new WP_Error('stoqenta_customer_save_failed', 'Customer could not be saved.', array('status'=>500));
            $customer_id = (int) $wpdb->insert_id;
        }
        if (! $customer_id) return new WP_Error('stoqenta_customer_required','Customer required.',array('status'=>400));
        $type = sanitize_key((string)($data['entry_type'] ?? 'credit')); if (! in_array($type, array('credit','payment'), true)) $type = 'credit';
        $actor_user_id = get_current_user_id();
        $saved = $wpdb->insert($t['udhari_entries'], array('organization_id'=>absint($request['organization_id']),'store_id'=>$store_id,'customer_id'=>$customer_id,'entry_type'=>$type,'amount'=>number_format($amount,4,'.',''),'note'=>sanitize_textarea_field((string)($data['note'] ?? '')),'due_date'=>$this->date_or_null($data['due_date'] ?? null),'status'=>'open','created_by'=>$actor_user_id,'created_at'=>$now,'updated_at'=>$now));
        if (false === $saved) return new WP_Error('stoqenta_udhari_save_failed', 'Udhari could not be saved.', array('status'=>500));
        $entry_id = (int) $wpdb->insert_id;
        $customer_balance = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(CASE WHEN entry_type='payment' THEN -amount ELSE amount END), 0) FROM {$t['udhari_entries']} WHERE organization_id=%d AND store_id=%d AND customer_id=%d",
            absint($request['organization_id']), $store_id, $customer_id
        ));
        // Udhari reminders are deliberately manual: saving an entry never sends a message.
        return new WP_REST_Response(array(
            'id'=>$entry_id,
            'customer_id'=>$customer_id,
            'customer_name'=>$customer_name,
            'customer_phone'=>$customer_phone,
            'entry_type'=>$type,
            'amount'=>$amount,
            'customer_balance'=>$customer_balance,
        ),201);
    }

    private function send_udhari_notice(string $phone, string $customer_name, string $type, float $amount, ?string $due_date, int $organization_id, int $store_id, int $actor_user_id): void
    {
        if ('' === trim($phone)) {
            return;
        }

        $messaging = new Messaging_Service();
        $notices = $messaging->enabled_notices();
        if (empty($notices['udhari'])) {
            return;
        }

        $sender = $this->message_sender_context($organization_id, $store_id, $actor_user_id);
        $business_name = '' !== $sender['name'] ? $sender['name'] : 'Stoqenta';
        $contact_text = '' !== $sender['phone'] ? ' Contact: ' . $sender['phone'] . '.' : '';
        $name = '' !== trim($customer_name) ? trim($customer_name) : 'Customer';
        $amount_text = '₹' . number_format($amount, 2);
        $due_text = $due_date ? ' Due date: ' . $due_date . '.' : '';
        $message = 'payment' === $type
            ? "Hi {$name}, {$business_name} has recorded your udhari payment of {$amount_text} in Stoqenta. Thank you.{$contact_text}"
            : "Hi {$name}, {$business_name} has recorded udhari of {$amount_text} in Stoqenta.{$due_text}{$contact_text}";

        try {
            if ($messaging->configured('whatsapp')) {
                $messaging->send_whatsapp($phone, $message);
                return;
            }
            if ($messaging->configured('sms')) {
                $messaging->send_sms($phone, $message);
            }
        } catch (\Throwable $error) {
            error_log('Stoqenta udhari notice failed: ' . $error->getMessage());
        }
    }

    /**
     * WhatsApp/SMS providers only allow sending from an approved sender number.
     * We therefore place the shop owner's saved contact number in the message body.
     *
     * @return array{name:string,phone:string}
     */
    private function message_sender_context(int $organization_id, int $store_id, int $actor_user_id): array
    {
        global $wpdb;
        $t = Database::tables();

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COALESCE(NULLIF(s.name,''), o.name) AS sender_name
             FROM {$t['organizations']} o
             LEFT JOIN {$t['stores']} s ON s.id=%d AND s.organization_id=o.id
             WHERE o.id=%d
             LIMIT 1",
            $store_id,
            $organization_id
        ), ARRAY_A);

        $phone = '';
        if ($actor_user_id > 0) {
            $phone = sanitize_text_field((string) get_user_meta($actor_user_id, 'stoqenta_mobile', true));
        }

        return array(
            'name' => is_array($row) ? sanitize_text_field((string) ($row['sender_name'] ?? '')) : '',
            'phone' => $phone,
        );
    }

    private function create_purchase(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb; $t = Database::tables(); $data = (array) $request->get_json_params(); $now = current_time('mysql', true);
        $store_id = absint($data['store_id'] ?? 0); if (! $store_id || ! Access::store_belongs_to_organization($store_id, absint($request['organization_id']))) return new WP_Error('stoqenta_store_not_found','Store not found.',array('status'=>404));
        $amount = (float)($data['amount'] ?? 0); $paid = max(0, (float)($data['paid_amount'] ?? 0)); if ($amount <= 0) return new WP_Error('stoqenta_amount_required','Amount required.',array('status'=>400));
        $ok = $wpdb->insert($t['purchases'], array('organization_id'=>absint($request['organization_id']),'store_id'=>$store_id,'supplier_id'=>absint($data['supplier_id'] ?? 0) ?: null,'bill_number'=>sanitize_text_field((string)($data['bill_number'] ?? '')),'amount'=>number_format($amount,4,'.',''),'paid_amount'=>number_format($paid,4,'.',''),'purchase_date'=>$this->date_or_null($data['purchase_date'] ?? null) ?: gmdate('Y-m-d'),'due_date'=>$this->date_or_null($data['due_date'] ?? null),'note'=>sanitize_textarea_field((string)($data['note'] ?? '')),'status'=>$paid >= $amount ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),'created_by'=>get_current_user_id(),'created_at'=>$now,'updated_at'=>$now));
        if (false === $ok) return new WP_Error('stoqenta_purchase_save_failed', 'Purchase could not be saved.', array('status'=>500));
        $purchase_id = (int) $wpdb->insert_id;
        if ($paid > 0) $wpdb->insert($t['purchase_payments'], array('organization_id'=>absint($request['organization_id']),'store_id'=>$store_id,'purchase_id'=>$purchase_id,'supplier_id'=>absint($data['supplier_id'] ?? 0) ?: null,'amount'=>number_format($paid,4,'.',''),'payment_date'=>$this->date_or_null($data['purchase_date'] ?? null) ?: gmdate('Y-m-d'),'note'=>'Initial payment','created_by'=>get_current_user_id(),'created_at'=>$now));
        return new WP_REST_Response(array('id'=>$purchase_id,'amount'=>$amount,'paid_amount'=>$paid),201);
    }

    public function settle_purchase(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb; $t = Database::tables(); $data = (array) $request->get_json_params();
        $organization_id = absint($request['organization_id']); $purchase_id = absint($request['purchase_id']);
        $purchase = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['purchases']} WHERE id=%d AND organization_id=%d LIMIT 1", $purchase_id, $organization_id), ARRAY_A);
        if (!is_array($purchase)) return new WP_Error('stoqenta_purchase_not_found','Purchase not found.',array('status'=>404));
        $amount = (float)($data['amount'] ?? 0); if ($amount <= 0) return new WP_Error('stoqenta_amount_required','Settlement amount required.',array('status'=>400));
        // Older purchases predate the payment-ledger table.  Their paid_amount is
        // authoritative until a settlement entry is recorded, so never let a
        // later settlement overwrite or double-count that original payment.
        $recorded_settlements = (float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['purchase_payments']} WHERE purchase_id=%d", $purchase_id));
        $settled = max((float)$purchase['paid_amount'], $recorded_settlements);
        $remaining = max(0, (float)$purchase['amount'] - $settled);
        if ($amount > $remaining + 0.0001) return new WP_Error('stoqenta_settlement_exceeds_due','Settlement is greater than the outstanding dealer balance.',array('status'=>400));
        $now=current_time('mysql',true); $date=$this->date_or_null($data['payment_date'] ?? null) ?: wp_date('Y-m-d');
        $ok=$wpdb->insert($t['purchase_payments'],array('organization_id'=>$organization_id,'store_id'=>(int)$purchase['store_id'],'purchase_id'=>$purchase_id,'supplier_id'=>$purchase['supplier_id'] ? (int)$purchase['supplier_id'] : null,'amount'=>number_format($amount,4,'.',''),'payment_date'=>$date,'note'=>sanitize_textarea_field((string)($data['note'] ?? '')),'created_by'=>get_current_user_id(),'created_at'=>$now));
        if(false===$ok) return new WP_Error('stoqenta_settlement_save_failed','Payment could not be saved.',array('status'=>500));
        $new_paid=$settled+$amount; $wpdb->update($t['purchases'],array('paid_amount'=>number_format($new_paid,4,'.',''),'status'=>$new_paid >= (float)$purchase['amount'] ? 'paid' : 'partial','updated_at'=>$now),array('id'=>$purchase_id));
        return new WP_REST_Response(array('id'=>(int)$wpdb->insert_id,'purchase_id'=>$purchase_id,'amount'=>$amount,'payment_date'=>$date,'remaining'=>max(0,(float)$purchase['amount']-$new_paid)),201);
    }

    public function export_csv(WP_REST_Request $request): WP_REST_Response
    {
        $kind = sanitize_key((string)$request['kind']); $store_id = absint($request->get_param('store_id'));
        $map = array('products'=>$this->products($request)->get_data()['items'] ?? array(),'movements'=>$this->movements($request)->get_data()['items'] ?? array(),'udhari'=>$this->entry_list($request,'udhari_entries')->get_data()['items'] ?? array(),'purchases'=>$this->entry_list($request,'purchases')->get_data()['items'] ?? array());
        $items = $map[$kind] ?? array(); $headers = $items ? array_keys((array)$items[0]) : array('empty');
        $csv = implode(',', $headers) . "\n"; foreach ($items as $row) { $csv .= implode(',', array_map(fn($v) => '"' . str_replace('"','""',(string)$v) . '"', array_values((array)$row))) . "\n"; }
        return new WP_REST_Response(array('kind'=>$kind,'store_id'=>$store_id,'filename'=>'stoqenta-'.$kind.'-'.gmdate('Ymd').'.csv','content'=>$csv));
    }

    private function date_or_null(mixed $value): ?string
    {
        $value = sanitize_text_field((string)($value ?? ''));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    private function can(WP_REST_Request $request, string $permission): bool
    {
        return is_user_logged_in() && Access::can(get_current_user_id(), absint($request['organization_id']), $permission);
    }

    private function error(RuntimeException $error): WP_Error
    {
        $code = sanitize_key($error->getMessage());
        $status = in_array($code, array('insufficient_stock','idempotency_key_reused','request_already_processing'), true) ? 409 : 400;
        $messages = array(
            'insufficient_stock' => __('Not enough stock is available. Confirm the shortage before continuing.', 'stoqenta'),
        );
        return new WP_Error('stoqenta_' . $code, $messages[$code] ?? __('The request could not be completed.', 'stoqenta'), array('status' => $status));
    }
}
