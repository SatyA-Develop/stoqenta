<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Database
{
    public const SCHEMA_VERSION = '2026082303';

    /** @return array<string,string> */
    public static function tables(): array
    {
        global $wpdb;
        $base = $wpdb->prefix . 'stoqenta_';

        return array(
            'organizations'          => $base . 'organizations',
            'stores'                 => $base . 'stores',
            'business_categories'    => $base . 'business_categories',
            'business_subcategories' => $base . 'business_subcategories',
            'category_fields'        => $base . 'category_fields',
            'category_features'      => $base . 'category_features',
            'category_images'        => $base . 'category_images',
            'category_settings'      => $base . 'category_settings',
            'roles'                  => $base . 'roles',
            'permissions'            => $base . 'permissions',
            'role_permissions'       => $base . 'role_permissions',
            'organization_users'     => $base . 'organization_users',
            'audit_logs'             => $base . 'audit_logs',
            'products'               => $base . 'products',
            'product_variants'       => $base . 'product_variants',
            'product_barcodes'       => $base . 'product_barcodes',
            'product_category_data'  => $base . 'product_category_data',
            'inventory'              => $base . 'inventory',
            'stock_movements'        => $base . 'stock_movements',
            'idempotency_keys'       => $base . 'idempotency_keys',
            'auth_sessions'          => $base . 'auth_sessions',
            'schema_migrations'      => $base . 'schema_migrations',
        );
    }

    /** @return list<string> */
    public static function schema_sql(): array
    {
        global $wpdb;
        $t = self::tables();
        $charset = $wpdb->get_charset_collate();

        return array(
            "CREATE TABLE {$t['organizations']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                name varchar(190) NOT NULL,
                slug varchar(190) NOT NULL,
                business_category_id bigint unsigned NOT NULL,
                country_code char(2) NOT NULL DEFAULT 'IN',
                currency_code char(3) NOT NULL DEFAULT 'INR',
                timezone varchar(64) NOT NULL DEFAULT 'Asia/Kolkata',
                locale varchar(20) NOT NULL DEFAULT 'en_IN',
                status varchar(32) NOT NULL DEFAULT 'active',
                settings longtext NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY slug (slug),
                KEY category_status (business_category_id,status)
            ) $charset;",
            "CREATE TABLE {$t['stores']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NOT NULL,
                name varchar(190) NOT NULL,
                code varchar(64) NOT NULL,
                country_code char(2) NOT NULL DEFAULT 'IN',
                state_region varchar(120) NULL,
                city varchar(120) NULL,
                timezone varchar(64) NOT NULL DEFAULT 'Asia/Kolkata',
                status varchar(32) NOT NULL DEFAULT 'active',
                settings longtext NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY organization_code (organization_id,code),
                KEY organization_status (organization_id,status)
            ) $charset;",
            "CREATE TABLE {$t['business_categories']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                name varchar(190) NOT NULL,
                slug varchar(190) NOT NULL,
                description text NULL,
                is_enabled tinyint(1) NOT NULL DEFAULT 1,
                sort_order int unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY slug (slug),
                KEY enabled_order (is_enabled,sort_order)
            ) $charset;",
            "CREATE TABLE {$t['business_subcategories']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                category_id bigint unsigned NOT NULL,
                name varchar(190) NOT NULL,
                slug varchar(190) NOT NULL,
                is_enabled tinyint(1) NOT NULL DEFAULT 1,
                sort_order int unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY category_slug (category_id,slug),
                KEY category_enabled (category_id,is_enabled,sort_order)
            ) $charset;",
            "CREATE TABLE {$t['category_fields']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                category_id bigint unsigned NOT NULL,
                field_key varchar(100) NOT NULL,
                label varchar(190) NOT NULL,
                field_type varchar(32) NOT NULL,
                is_required tinyint(1) NOT NULL DEFAULT 0,
                is_repeatable tinyint(1) NOT NULL DEFAULT 0,
                is_enabled tinyint(1) NOT NULL DEFAULT 1,
                sort_order int unsigned NOT NULL DEFAULT 0,
                validation longtext NULL,
                ui_config longtext NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY category_field (category_id,field_key),
                KEY category_enabled (category_id,is_enabled,sort_order)
            ) $charset;",
            "CREATE TABLE {$t['category_features']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                category_id bigint unsigned NOT NULL,
                feature_key varchar(100) NOT NULL,
                is_enabled tinyint(1) NOT NULL DEFAULT 1,
                config longtext NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY category_feature (category_id,feature_key)
            ) $charset;",
            "CREATE TABLE {$t['category_images']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                category_id bigint unsigned NOT NULL,
                purpose varchar(64) NOT NULL,
                asset_url text NOT NULL,
                alt_text varchar(255) NOT NULL,
                locale varchar(20) NULL,
                sort_order int unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY category_purpose (category_id,purpose,sort_order)
            ) $charset;",
            "CREATE TABLE {$t['category_settings']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                category_id bigint unsigned NOT NULL,
                setting_key varchar(100) NOT NULL,
                value_type varchar(32) NOT NULL DEFAULT 'string',
                setting_value longtext NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY category_setting (category_id,setting_key)
            ) $charset;",
            "CREATE TABLE {$t['roles']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NOT NULL,
                role_key varchar(64) NOT NULL,
                name varchar(120) NOT NULL,
                is_system tinyint(1) NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY organization_role (organization_id,role_key)
            ) $charset;",
            "CREATE TABLE {$t['permissions']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                permission_key varchar(100) NOT NULL,
                description varchar(255) NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY permission_key (permission_key)
            ) $charset;",
            "CREATE TABLE {$t['role_permissions']} (
                role_id bigint unsigned NOT NULL,
                permission_id bigint unsigned NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (role_id,permission_id),
                KEY permission_id (permission_id)
            ) $charset;",
            "CREATE TABLE {$t['organization_users']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NOT NULL,
                user_id bigint unsigned NOT NULL,
                role_id bigint unsigned NOT NULL,
                default_store_id bigint unsigned NULL,
                status varchar(32) NOT NULL DEFAULT 'active',
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY organization_user (organization_id,user_id),
                KEY user_status (user_id,status),
                KEY role_id (role_id),
                KEY default_store_id (default_store_id)
            ) $charset;",
            "CREATE TABLE {$t['audit_logs']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NULL,
                store_id bigint unsigned NULL,
                user_id bigint unsigned NULL,
                action varchar(100) NOT NULL,
                entity_type varchar(100) NOT NULL,
                entity_id varchar(100) NULL,
                before_data longtext NULL,
                after_data longtext NULL,
                ip_address varchar(45) NULL,
                user_agent varchar(500) NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY organization_created (organization_id,created_at),
                KEY user_created (user_id,created_at),
                KEY entity_lookup (entity_type,entity_id)
            ) $charset;",
            "CREATE TABLE {$t['products']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NOT NULL,
                name varchar(190) NOT NULL,
                sku varchar(100) NULL,
                brand varchar(190) NULL,
                description text NULL,
                unit varchar(64) NOT NULL DEFAULT 'unit',
                purchase_price decimal(19,4) NULL,
                selling_price decimal(19,4) NULL,
                mrp decimal(19,4) NULL,
                minimum_stock decimal(19,4) NOT NULL DEFAULT 0,
                reorder_level decimal(19,4) NOT NULL DEFAULT 0,
                reorder_quantity decimal(19,4) NOT NULL DEFAULT 0,
                image_url text NULL,
                status varchar(32) NOT NULL DEFAULT 'active',
                created_by bigint unsigned NOT NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY organization_sku (organization_id,sku),
                KEY organization_status_name (organization_id,status,name),
                KEY organization_created (organization_id,created_at)
            ) $charset;",
            "CREATE TABLE {$t['product_variants']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NOT NULL,
                product_id bigint unsigned NOT NULL,
                name varchar(190) NOT NULL,
                sku varchar(100) NULL,
                attributes longtext NULL,
                purchase_price decimal(19,4) NULL,
                selling_price decimal(19,4) NULL,
                mrp decimal(19,4) NULL,
                status varchar(32) NOT NULL DEFAULT 'active',
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY organization_sku (organization_id,sku),
                KEY organization_product (organization_id,product_id)
            ) $charset;",
            "CREATE TABLE {$t['product_barcodes']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NOT NULL,
                product_id bigint unsigned NOT NULL,
                variant_id bigint unsigned NULL,
                barcode varchar(190) NOT NULL,
                barcode_type varchar(32) NULL,
                is_primary tinyint(1) NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY organization_barcode (organization_id,barcode),
                KEY organization_product (organization_id,product_id),
                KEY variant_id (variant_id)
            ) $charset;",
            "CREATE TABLE {$t['product_category_data']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NOT NULL,
                product_id bigint unsigned NOT NULL,
                field_key varchar(100) NOT NULL,
                field_value longtext NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY product_field (organization_id,product_id,field_key),
                KEY organization_field (organization_id,field_key)
            ) $charset;",
            "CREATE TABLE {$t['inventory']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NOT NULL,
                store_id bigint unsigned NOT NULL,
                product_id bigint unsigned NOT NULL,
                variant_id bigint unsigned NOT NULL DEFAULT 0,
                quantity decimal(19,4) NOT NULL DEFAULT 0,
                version bigint unsigned NOT NULL DEFAULT 0,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY store_product_variant (organization_id,store_id,product_id,variant_id),
                KEY organization_store (organization_id,store_id),
                KEY organization_product (organization_id,product_id)
            ) $charset;",
            "CREATE TABLE {$t['stock_movements']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                movement_uuid char(36) NOT NULL,
                organization_id bigint unsigned NOT NULL,
                store_id bigint unsigned NOT NULL,
                product_id bigint unsigned NOT NULL,
                variant_id bigint unsigned NOT NULL DEFAULT 0,
                movement_type varchar(32) NOT NULL,
                quantity_delta decimal(19,4) NOT NULL,
                quantity_before decimal(19,4) NOT NULL,
                quantity_after decimal(19,4) NOT NULL,
                reason varchar(255) NULL,
                reference_type varchar(64) NULL,
                reference_id varchar(100) NULL,
                created_by bigint unsigned NOT NULL,
                movement_date datetime NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY movement_uuid (movement_uuid),
                KEY store_product_date (organization_id,store_id,product_id,movement_date),
                KEY organization_created (organization_id,created_at),
                KEY reference_lookup (organization_id,reference_type,reference_id)
            ) $charset;",
            "CREATE TABLE {$t['idempotency_keys']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                organization_id bigint unsigned NOT NULL,
                user_id bigint unsigned NOT NULL,
                idempotency_key varchar(100) NOT NULL,
                request_hash char(64) NOT NULL,
                response_code smallint unsigned NULL,
                response_body longtext NULL,
                status varchar(20) NOT NULL DEFAULT 'processing',
                expires_at datetime NOT NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY organization_key (organization_id,idempotency_key),
                KEY expires_at (expires_at)
            ) $charset;",
            "CREATE TABLE {$t['auth_sessions']} (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint unsigned NOT NULL,
                access_token_hash char(64) NOT NULL,
                refresh_token_hash char(64) NOT NULL,
                device_id varchar(190) NOT NULL,
                device_name varchar(190) NULL,
                access_expires_at datetime NOT NULL,
                refresh_expires_at datetime NOT NULL,
                last_used_at datetime NOT NULL,
                revoked_at datetime NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY access_token_hash (access_token_hash),
                UNIQUE KEY refresh_token_hash (refresh_token_hash),
                KEY user_active (user_id,revoked_at),
                KEY refresh_expiry (refresh_expires_at)
            ) $charset;",
            "CREATE TABLE {$t['schema_migrations']} (
                version varchar(32) NOT NULL,
                applied_at datetime NOT NULL,
                PRIMARY KEY  (version)
            ) $charset;",
        );
    }
}
