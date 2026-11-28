<?php
/**
 * Plugin Name: Stoqenta Core
 * Description: Multi-tenant inventory intelligence foundation for Stoqenta.
 * Version: 0.8.29
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: Stoqenta
 * Text Domain: stoqenta
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('STOQENTA_VERSION', '0.8.29');
define('STOQENTA_PLUGIN_FILE', __FILE__);
define('STOQENTA_PLUGIN_DIR', plugin_dir_path(__FILE__));

require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-database.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-activator.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-access.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-organization-service.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-billing-service.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-catalog-service.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-inventory-service.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-rest-controller.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-inventory-rest-controller.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-admin-app.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-frontend-app.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-marketing-site.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-auth-service.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-google-oauth-service.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-email-verification-service.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-registration-service.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-auth-rest-controller.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-mailer.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-messaging-service.php';
require_once STOQENTA_PLUGIN_DIR . 'includes/class-stoqenta-plugin.php';

register_activation_hook(__FILE__, array(Stoqenta\Core\Activator::class, 'activate'));

add_action('plugins_loaded', static function (): void {
    Stoqenta\Core\Plugin::instance()->boot();
});
