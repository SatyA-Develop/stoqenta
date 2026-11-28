<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Frontend_App
{
    public function boot(): void
    {
        add_shortcode('stoqenta_app', array($this, 'shortcode'));
        add_action('template_redirect', array($this, 'protect_app'));
        add_action('wp_enqueue_scripts', array($this, 'assets'));
        add_action('admin_init', array($this, 'keep_business_users_out_of_admin'));
        add_filter('show_admin_bar', array($this, 'admin_bar'));
        add_filter('login_redirect', array($this, 'login_redirect'), 10, 3);
    }

    public function protect_app(): void
    {
        if ($this->is_app() && ! is_user_logged_in()) {
            wp_safe_redirect(add_query_arg('redirect_to', home_url('/app/'), home_url('/login/')));
            exit;
        }
    }

    public function assets(): void
    {
        if (! $this->is_app() || ! is_user_logged_in()) {
            return;
        }
        wp_enqueue_style('stoqenta-frontend', plugins_url('assets/frontend-app.css', STOQENTA_PLUGIN_FILE), array(), STOQENTA_VERSION);
        wp_enqueue_style('stoqenta-app', plugins_url('assets/admin-app.css', STOQENTA_PLUGIN_FILE), array('stoqenta-frontend'), STOQENTA_VERSION);
        wp_enqueue_style('stoqenta-responsive-fixes', plugins_url('assets/responsive-fixes.css', STOQENTA_PLUGIN_FILE), array('stoqenta-app'), STOQENTA_VERSION);
        wp_enqueue_script('stoqenta-language', plugins_url('assets/language.js', STOQENTA_PLUGIN_FILE), array(), STOQENTA_VERSION, true);
        wp_enqueue_script('stoqenta-app', plugins_url('assets/admin-app.js', STOQENTA_PLUGIN_FILE), array('stoqenta-language'), STOQENTA_VERSION, true);
        wp_localize_script('stoqenta-app', 'stoqentaLocal', array(
            'apiBase' => esc_url_raw(rest_url('stoqenta/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
        ));
    }

    public function shortcode(): string
    {
        if (! is_user_logged_in()) {
            return '';
        }
        ob_start();
        (new Admin_App())->render();
        return (string) ob_get_clean();
    }

    public function keep_business_users_out_of_admin(): void
    {
        if (! is_user_logged_in() || current_user_can('stoqenta_platform_admin') || wp_doing_ajax()) {
            return;
        }
        global $pagenow;
        if ('admin-post.php' !== $pagenow) {
            wp_safe_redirect(home_url('/app/'));
            exit;
        }
    }

    public function admin_bar(bool $show): bool
    {
        if ($this->is_app()) {
            return false;
        }
        return current_user_can('stoqenta_platform_admin') ? $show : false;
    }

    public function login_redirect(string $redirect_to, string $requested, $user): string
    {
        if ($user instanceof \WP_User && ! user_can($user, 'stoqenta_platform_admin')) {
            return home_url('/app/');
        }
        return $redirect_to;
    }

    private function is_app(): bool
    {
        $page_id = (int) get_option('stoqenta_app_page_id', 0);
        return ($page_id && is_page($page_id)) || is_page('app');
    }
}
