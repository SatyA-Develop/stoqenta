<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Database
{
    public const SCHEMA_VERSION = '2026082301';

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
            "CREATE TABLE {$t['schema_migrations']} (
                version varchar(32) NOT NULL,
                applied_at datetime NOT NULL,
                PRIMARY KEY  (version)
            ) $charset;",
        );
    }
}
