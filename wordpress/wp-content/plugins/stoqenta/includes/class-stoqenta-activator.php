<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Activator
{
    public static function maybe_upgrade(): void
    {
        if (Database::SCHEMA_VERSION === (string)get_option('stoqenta_schema_version','')) return;
        if (get_transient('stoqenta_migration_lock')) return;
        set_transient('stoqenta_migration_lock','1',MINUTE_IN_SECONDS);
        try { self::activate(); } finally { delete_transient('stoqenta_migration_lock'); }
    }

    public static function activate(): void
    {
        if (version_compare(PHP_VERSION, '8.1', '<')) {
            deactivate_plugins(plugin_basename(STOQENTA_PLUGIN_FILE));
            wp_die(esc_html__('Stoqenta requires PHP 8.1 or newer.', 'stoqenta'));
        }

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        foreach (Database::schema_sql() as $sql) {
            dbDelta($sql);
        }

        self::seed_categories();
        self::seed_permissions();
        self::record_migration();
        self::grant_platform_capabilities();
        self::ensure_frontend_page();
        self::ensure_marketing_page();
        self::ensure_auth_pages();
        self::ensure_public_pages();
        update_option('stoqenta_schema_version', Database::SCHEMA_VERSION, false);
    }

    private static function seed_categories(): void
    {
        global $wpdb;
        $table = Database::tables()['business_categories'];
        $names = array(
            'Medical Store / Pharmacy', 'Alcohol / Liquor Store', 'Clothing / Apparel Store',
            'Footwear / Shoe Store', 'Grocery / Supermarket', 'Cosmetics / Beauty Store',
            'Electronics Store', 'Mobile Phone & Accessories', 'Computer & IT Accessories',
            'Hardware Store', 'Electrical Store', 'Stationery / Book Store', 'Gift Shop',
            'Jewellery / Accessories', 'Furniture Store', 'Home & Kitchen Store', 'Sports Store',
            'Toy Store', 'Pet Supplies Store', 'Auto Parts Store', 'Automobile Accessories',
            'Building Materials', 'Agricultural / Farm Supplies', 'Optical Store',
            'Bakery / Food Retail', 'Restaurant / Cafe / Food Service', 'General Retail Store', 'Other',
        );
        $now = current_time('mysql', true);

        foreach ($names as $index => $name) {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO $table (name,slug,is_enabled,sort_order,created_at,updated_at)
                 VALUES (%s,%s,1,%d,%s,%s)
                 ON DUPLICATE KEY UPDATE name=VALUES(name), sort_order=VALUES(sort_order), updated_at=VALUES(updated_at)",
                $name,
                sanitize_title($name),
                $index + 1,
                $now,
                $now
            ));
        }
    }

    private static function seed_permissions(): void
    {
        global $wpdb;
        $table = Database::tables()['permissions'];
        $permissions = array(
            'organization.manage' => 'Manage organization settings',
            'stores.read'         => 'View stores',
            'stores.manage'       => 'Create and update stores',
            'members.read'        => 'View organization members',
            'members.manage'      => 'Manage organization members and roles',
            'categories.read'     => 'Read effective category configuration',
            'audit.read'          => 'View organization audit records',
            'products.read'       => 'View products and barcodes',
            'products.manage'     => 'Create and update products',
            'inventory.read'      => 'View inventory and movement history',
            'inventory.manage'    => 'Record inventory movements',
        );
        $now = current_time('mysql', true);
        foreach ($permissions as $key => $description) {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO $table (permission_key,description,created_at) VALUES (%s,%s,%s)
                 ON DUPLICATE KEY UPDATE description=VALUES(description)",
                $key,
                $description,
                $now
            ));
        }
    }

    private static function record_migration(): void
    {
        global $wpdb;
        $table = Database::tables()['schema_migrations'];
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO $table (version,applied_at) VALUES (%s,%s)",
            Database::SCHEMA_VERSION,
            current_time('mysql', true)
        ));
    }

    private static function grant_platform_capabilities(): void
    {
        $administrator = get_role('administrator');
        if ($administrator) {
            $administrator->add_cap('stoqenta_platform_admin');
            $administrator->add_cap('stoqenta_create_organization');
        }
        add_role('stoqenta_business_owner', __('Stoqenta Business Owner', 'stoqenta'), array(
            'read' => true,
            'stoqenta_create_organization' => true,
        ));
    }

    private static function ensure_frontend_page(): void
    {
        $existing = get_page_by_path('app', OBJECT, 'page');
        if ($existing instanceof \WP_Post) {
            wp_update_post(array(
                'ID' => $existing->ID,
                'post_title' => 'Stoqenta App',
                'post_content' => '[stoqenta_app]',
                'post_status' => 'publish',
            ));
            update_option('stoqenta_app_page_id', $existing->ID, false);
            return;
        }
        $page_id = wp_insert_post(array(
            'post_title' => 'Stoqenta',
            'post_name' => 'app',
            'post_content' => '[stoqenta_app]',
            'post_status' => 'publish',
            'post_type' => 'page',
            'comment_status' => 'closed',
        ), true);
        if (! is_wp_error($page_id)) {
            update_option('stoqenta_app_page_id', (int) $page_id, false);
        }
    }

    private static function ensure_marketing_page(): void
    {
        $existing = get_page_by_path('home', OBJECT, 'page');
        $page_id = $existing instanceof \WP_Post
            ? wp_update_post(array('ID'=>$existing->ID,'post_title'=>'Stoqenta','post_content'=>'[stoqenta_marketing]','post_status'=>'publish'), true)
            : wp_insert_post(array('post_title'=>'Stoqenta','post_name'=>'home','post_content'=>'[stoqenta_marketing]','post_status'=>'publish','post_type'=>'page','comment_status'=>'closed'), true);
        if (! is_wp_error($page_id)) {
            update_option('blogname', 'Stoqenta');
            update_option('blogdescription', 'Know what your store needs next.');
            update_option('show_on_front', 'page');
            update_option('page_on_front', (int) $page_id);
            update_option('stoqenta_marketing_page_id', (int) $page_id, false);
        }
    }

    private static function ensure_auth_pages(): void
    {
        foreach (array('register'=>'[stoqenta_register]','login'=>'[stoqenta_login]') as $slug=>$shortcode) {
            $existing=get_page_by_path($slug,OBJECT,'page');
            if ($existing instanceof \WP_Post) wp_update_post(array('ID'=>$existing->ID,'post_title'=>ucfirst($slug),'post_content'=>$shortcode,'post_status'=>'publish'));
            else wp_insert_post(array('post_title'=>ucfirst($slug),'post_name'=>$slug,'post_content'=>$shortcode,'post_status'=>'publish','post_type'=>'page','comment_status'=>'closed'));
        }
    }

    private static function ensure_public_pages(): void
    {
        $pages=array(
            'about'=>'About Stoqenta','features'=>'Features','industries'=>'Industries','pricing'=>'Pricing',
            'faq'=>'Frequently Asked Questions','contact'=>'Contact','privacy-policy'=>'Privacy Policy',
            'terms'=>'Terms and Conditions','refund-cancellation'=>'Refund and Cancellation Policy','shipping-delivery'=>'Shipping and Delivery Policy','account-data'=>'Account and Data Information',
        );
        foreach($pages as $slug=>$title){
            $existing=get_page_by_path($slug,OBJECT,'page');
            $page=array('post_title'=>$title,'post_name'=>$slug,'post_content'=>'[stoqenta_content_page type="'.$slug.'"]','post_status'=>'publish','post_type'=>'page','comment_status'=>'closed');
            if($existing instanceof \WP_Post){$page['ID']=$existing->ID;wp_update_post($page);}else wp_insert_post($page);
        }
    }
}
