<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function boot(): void
    {
        // Page creation needs WordPress rewrite globals, which are not ready yet
        // when the plugin is booted on the plugins_loaded hook.
        add_action('init', array(Activator::class, 'maybe_upgrade'), 0);
        $auth = new Auth_Service();
        add_filter('determine_current_user', array($auth, 'determine_user'), 20);
        add_action('rest_api_init', array(new Rest_Controller(new Organization_Service(), new Billing_Service()), 'register_routes'));
        add_action('rest_api_init', array(new Inventory_REST_Controller(new Catalog_Service(), new Inventory_Service()), 'register_routes'));
        add_action('rest_api_init', array(new Auth_REST_Controller($auth, new Registration_Service(new Organization_Service()), new Email_Verification_Service()), 'register_routes'));
        add_action('admin_notices', array($this, 'schema_notice'));
        (new Mailer())->boot();
        (new Admin_App())->boot();
        (new Frontend_App())->boot();
        (new Marketing_Site())->boot();
    }

    public function schema_notice(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }
        $installed = (string) get_option('stoqenta_schema_version', '');
        if (Database::SCHEMA_VERSION !== $installed) {
            echo '<div class="notice notice-error"><p>'
                . esc_html__('Stoqenta database schema is not current. Deactivate and reactivate the plugin after taking a backup.', 'stoqenta')
                . '</p></div>';
        }
    }
}
