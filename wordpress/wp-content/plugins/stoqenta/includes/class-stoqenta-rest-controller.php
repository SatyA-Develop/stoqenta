<?php

declare(strict_types=1);

namespace Stoqenta\Core;

use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class Rest_Controller
{
    private const NAMESPACE = 'stoqenta/v1';

    public function __construct(private readonly Organization_Service $organizations, private readonly Billing_Service $billing)
    {
    }

    public function register_routes(): void
    {
        register_rest_route(self::NAMESPACE, '/health', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'health'),
            'permission_callback' => '__return_true',
        ));
        register_rest_route(self::NAMESPACE, '/releases', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'releases'),
            'permission_callback' => '__return_true',
        ));
        register_rest_route(self::NAMESPACE, '/me', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'me'),
            'permission_callback' => array($this, 'authenticated'),
        ));
        register_rest_route(self::NAMESPACE, '/me/contact', array(
            'methods' => WP_REST_Server::EDITABLE,
            'callback' => array($this, 'update_contact'),
            'permission_callback' => array($this, 'authenticated'),
        ));
        register_rest_route(self::NAMESPACE, '/business-categories', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'categories'),
            'permission_callback' => '__return_true',
        ));
        register_rest_route(self::NAMESPACE, '/business-categories/(?P<id>\d+)', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'category'),
            'permission_callback' => '__return_true',
            'args' => array('id' => array('sanitize_callback' => 'absint')),
        ));
        register_rest_route(self::NAMESPACE, '/organizations', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'list_organizations'),
                'permission_callback' => array($this, 'authenticated'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'create_organization'),
                'permission_callback' => static fn (): bool => current_user_can('stoqenta_create_organization'),
            ),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/stores', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'stores'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->can_for_organization($request, 'stores.read'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'create_store'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->can_for_organization($request, 'stores.manage'),
            ),
            'args' => array('organization_id' => array('sanitize_callback' => 'absint')),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/members', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'members'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->can_for_organization($request, 'members.read'),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'create_member'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->is_owner($request),
            ),
            'args' => array('organization_id' => array('sanitize_callback' => 'absint')),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/members/(?P<user_id>\d+)/status', array(
            'methods' => WP_REST_Server::EDITABLE,
            'callback' => array($this, 'set_member_status'),
            'permission_callback' => fn (WP_REST_Request $request): bool => $this->is_owner($request),
            'args' => array('organization_id' => array('sanitize_callback' => 'absint'), 'user_id' => array('sanitize_callback' => 'absint')),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/staff-payments', array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array($this, 'staff_payments'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->staff_payments_can_read($request),
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'record_staff_payment'),
                'permission_callback' => fn (WP_REST_Request $request): bool => $this->staff_payments_can_write($request),
            ),
            'args' => array('organization_id' => array('sanitize_callback' => 'absint')),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/subscription', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => fn (WP_REST_Request $request): WP_REST_Response => new WP_REST_Response($this->billing->summary(absint($request['organization_id']))),
            'permission_callback' => fn (WP_REST_Request $request): bool => $this->can_for_organization($request, 'stores.read'),
        ));
        register_rest_route(self::NAMESPACE, '/organizations/(?P<organization_id>\d+)/subscription/checkout', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'subscription_checkout'),
            'permission_callback' => fn (WP_REST_Request $request): bool => $this->can_for_organization($request, 'stores.read'),
        ));
        register_rest_route(self::NAMESPACE, '/billing/razorpay/webhook', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'razorpay_webhook'),
            'permission_callback' => '__return_true',
        ));
    }

    public function authenticated(): bool
    {
        return is_user_logged_in();
    }

    public function health(): WP_REST_Response
    {
        $current = Database::SCHEMA_VERSION === (string) get_option('stoqenta_schema_version', '');
        return new WP_REST_Response(array(
            'status' => $current ? 'ok' : 'degraded',
            'version' => STOQENTA_VERSION,
            'schema_current' => $current,
        ), $current ? 200 : 503);
    }

    public function releases(): WP_REST_Response
    {
        return new WP_REST_Response(array(
            'checked_at' => gmdate('c'),
            'android' => array(
                'version' => '0.5.25',
                'build' => 39,
                'available' => true,
                'required' => false,
                'url' => plugins_url('downloads/Stoqenta-0.5.25.apk', STOQENTA_PLUGIN_FILE),
                'notes' => 'Stock-out shortage protection and safer sync errors, plus dealer-credit and staff workflow improvements.',
            ),
            'ios' => array('version' => '0.5.8', 'build' => 22, 'available' => false, 'required' => false, 'url' => '', 'notes' => 'App Store/TestFlight release pending Apple signing.'),
            'windows' => array(
                'version' => '0.4.3',
                'build' => 6,
                'available' => true,
                'required' => false,
                'url' => plugins_url('downloads/Stoqenta-Setup-0.4.3.exe', STOQENTA_PLUGIN_FILE),
                'notes' => 'Latest Stoqenta desktop workspace with the current live web experience.',
            ),
            'macos' => array('version' => '0.4.0', 'build' => 4, 'available' => false, 'required' => false, 'url' => '', 'notes' => 'macOS release pending Apple signing and notarization.'),
            'web' => array('version' => STOQENTA_VERSION, 'available' => true, 'url' => home_url('/app/'), 'notes' => 'The web application always opens the latest deployed version.'),
        ));
    }

    public function me(): WP_REST_Response
    {
        global $wpdb;
        $user = wp_get_current_user();
        $t = Database::tables();
        $memberships = $wpdb->get_results($wpdb->prepare(
            "SELECT o.id,o.name,o.slug,o.status,ou.default_store_id,r.role_key,r.name AS role_name
             FROM {$t['organization_users']} ou
             INNER JOIN {$t['organizations']} o ON o.id=ou.organization_id
             INNER JOIN {$t['roles']} r ON r.id=ou.role_id AND r.organization_id=o.id
             WHERE ou.user_id=%d AND ou.status='active' ORDER BY o.name ASC",
            $user->ID
        ), ARRAY_A);
        return new WP_REST_Response(array(
            'id' => $user->ID,
            'name' => $user->display_name,
            'email' => $user->user_email,
            'mobile' => (string) get_user_meta((int) $user->ID, 'stoqenta_mobile', true),
            'organizations' => $memberships ?: array(),
        ));
    }

    public function update_contact(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $mobile = sanitize_text_field((string) (((array) $request->get_json_params())['mobile'] ?? ''));
        $digits = preg_replace('/\D+/', '', $mobile);
        if (! is_string($digits) || strlen($digits) < 10 || strlen($digits) > 15) {
            return new WP_Error('stoqenta_mobile_invalid', __('Enter a valid shop-owner mobile number.', 'stoqenta'), array('status' => 400));
        }
        update_user_meta(get_current_user_id(), 'stoqenta_mobile', $mobile);
        return new WP_REST_Response(array('mobile' => $mobile));
    }

    public function categories(): WP_REST_Response
    {
        global $wpdb;
        $table = Database::tables()['business_categories'];
        $rows = $wpdb->get_results("SELECT id,name,slug,description,sort_order FROM $table WHERE is_enabled=1 ORDER BY sort_order ASC,name ASC", ARRAY_A);
        return new WP_REST_Response(array('items' => $rows ?: array()));
    }

    public function category(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $t = Database::tables();
        $id = absint($request['id']);
        $category = $wpdb->get_row($wpdb->prepare(
            "SELECT id,name,slug,description FROM {$t['business_categories']} WHERE id=%d AND is_enabled=1 LIMIT 1",
            $id
        ), ARRAY_A);
        if (! is_array($category)) {
            return new WP_Error('stoqenta_category_not_found', __('Business category not found.', 'stoqenta'), array('status' => 404));
        }
        $category['subcategories'] = $wpdb->get_results($wpdb->prepare(
            "SELECT id,name,slug,sort_order FROM {$t['business_subcategories']} WHERE category_id=%d AND is_enabled=1 ORDER BY sort_order,name",
            $id
        ), ARRAY_A) ?: array();
        $category['fields'] = $wpdb->get_results($wpdb->prepare(
            "SELECT field_key,label,field_type,is_required,is_repeatable,sort_order,validation,ui_config
             FROM {$t['category_fields']} WHERE category_id=%d AND is_enabled=1 ORDER BY sort_order,label",
            $id
        ), ARRAY_A) ?: array();
        $category['features'] = $wpdb->get_results($wpdb->prepare(
            "SELECT feature_key,is_enabled,config FROM {$t['category_features']} WHERE category_id=%d ORDER BY feature_key",
            $id
        ), ARRAY_A) ?: array();
        $category['images'] = $wpdb->get_results($wpdb->prepare(
            "SELECT purpose,asset_url,alt_text,locale,sort_order FROM {$t['category_images']} WHERE category_id=%d ORDER BY purpose,sort_order",
            $id
        ), ARRAY_A) ?: array();
        $category['settings'] = $wpdb->get_results($wpdb->prepare(
            "SELECT setting_key,value_type,setting_value FROM {$t['category_settings']} WHERE category_id=%d ORDER BY setting_key",
            $id
        ), ARRAY_A) ?: array();
        return new WP_REST_Response($category);
    }

    public function list_organizations(): WP_REST_Response
    {
        global $wpdb;
        $t = Database::tables();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT o.id,o.name,o.slug,o.business_category_id,o.country_code,o.currency_code,o.timezone,o.locale,o.status,ou.default_store_id
             FROM {$t['organization_users']} ou INNER JOIN {$t['organizations']} o ON o.id=ou.organization_id
             WHERE ou.user_id=%d AND ou.status='active' ORDER BY o.name ASC",
            get_current_user_id()
        ), ARRAY_A);
        return new WP_REST_Response(array('items' => $rows ?: array()));
    }

    public function create_organization(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $created = $this->organizations->create((array) $request->get_json_params(), get_current_user_id());
            return new WP_REST_Response($created, 201);
        } catch (RuntimeException $error) {
            return $this->service_error($error);
        }
    }

    public function stores(WP_REST_Request $request): WP_REST_Response
    {
        global $wpdb;
        $table = Database::tables()['stores'];
        $organization_id = absint($request['organization_id']);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id,organization_id,name,code,country_code,state_region,city,timezone,status
             FROM $table WHERE organization_id=%d ORDER BY name ASC",
            $organization_id
        ), ARRAY_A);
        return new WP_REST_Response(array('items' => $rows ?: array()));
    }

    public function create_store(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $created = $this->organizations->create_store(
                absint($request['organization_id']),
                (array) $request->get_json_params(),
                get_current_user_id()
            );
            return new WP_REST_Response($created, 201);
        } catch (RuntimeException $error) {
            return $this->service_error($error);
        }
    }

    public function members(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(array('items' => $this->organizations->members(absint($request['organization_id']))));
    }

    public function create_member(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            return new WP_REST_Response($this->organizations->create_member(absint($request['organization_id']), (array) $request->get_json_params(), get_current_user_id()), 201);
        } catch (RuntimeException $error) {
            return $this->service_error($error);
        }
    }

    public function set_member_status(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $data = (array) $request->get_json_params();
            $status = 'inactive' === sanitize_key((string) ($data['status'] ?? 'inactive')) ? 'inactive' : 'active';
            $this->organizations->set_member_status(absint($request['organization_id']), absint($request['user_id']), $status, get_current_user_id());
            return new WP_REST_Response(array('user_id' => absint($request['user_id']), 'status' => $status));
        } catch (RuntimeException $error) {
            return $this->service_error($error);
        }
    }

    public function staff_payments(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            return new WP_REST_Response(array('items' => $this->organizations->staff_payments(absint($request['organization_id']), get_current_user_id(), sanitize_text_field((string) $request->get_param('month')))));
        } catch (RuntimeException $error) {
            return $this->service_error($error);
        }
    }

    public function record_staff_payment(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            return new WP_REST_Response($this->organizations->record_staff_payment(absint($request['organization_id']), (array) $request->get_json_params(), get_current_user_id()), 201);
        } catch (RuntimeException $error) {
            return $this->service_error($error);
        }
    }

    public function subscription_checkout(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $billing_cycle = sanitize_key((string) ($request->get_param('billing_cycle') ?: 'monthly'));
            return new WP_REST_Response($this->billing->create_checkout(absint($request['organization_id']), get_current_user_id(), $billing_cycle), 201);
        } catch (RuntimeException $error) {
            return $this->service_error($error);
        }
    }

    public function razorpay_webhook(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $result = $this->billing->handle_webhook($request->get_body(), (string) $request->get_header('x-razorpay-signature'), (string) $request->get_header('x-razorpay-event-id'));
        return is_wp_error($result) ? $result : new WP_REST_Response(array('received' => true));
    }

    private function can_for_organization(WP_REST_Request $request, string $permission): bool
    {
        return is_user_logged_in() && Access::can(get_current_user_id(), absint($request['organization_id']), $permission);
    }

    private function is_owner(WP_REST_Request $request): bool
    {
        $organization_id = absint($request['organization_id']);
        $membership = Access::membership(get_current_user_id(), $organization_id);
        return is_user_logged_in() && is_array($membership) && 'owner' === (string) $membership['role_key'] && Access::can(get_current_user_id(), $organization_id, 'members.manage');
    }

    private function staff_payments_can_read(WP_REST_Request $request): bool
    {
        return is_user_logged_in() && null !== Access::membership(get_current_user_id(), absint($request['organization_id']));
    }

    private function staff_payments_can_write(WP_REST_Request $request): bool
    {
        return is_user_logged_in() && Access::can(get_current_user_id(), absint($request['organization_id']), 'inventory.manage');
    }

    private function service_error(RuntimeException $error): WP_Error
    {
        $code = sanitize_key($error->getMessage());
        $conflict = str_contains($code, 'insert_failed') || str_contains($code, 'unavailable');
        $messages = array(
            'staff_username_taken' => __('This User ID is already taken. Choose another unique ID.', 'stoqenta'),
        );
        return new WP_Error('stoqenta_' . $code, $messages[$code] ?? __('The request could not be completed.', 'stoqenta'), array('status' => $conflict ? 409 : 400));
    }
}
