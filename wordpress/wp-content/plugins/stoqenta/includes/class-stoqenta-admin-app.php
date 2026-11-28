<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Admin_App
{
    public function boot(): void
    {
        add_action('admin_menu', array($this, 'menu'));
        add_action('admin_enqueue_scripts', array($this, 'assets'));
        add_action('admin_post_stoqenta_save_billing', array($this, 'save_billing'));
        add_action('admin_post_stoqenta_save_email', array($this, 'save_email'));
        add_action('admin_post_stoqenta_save_messaging', array($this, 'save_messaging'));
    }

    public function menu(): void
    {
        add_menu_page(
            __('Stoqenta', 'stoqenta'), __('Stoqenta', 'stoqenta'),
            'read', 'stoqenta-app', array($this, 'render'), 'dashicons-chart-area', 2
        );
        add_submenu_page('stoqenta-app', __('Payment settings', 'stoqenta'), __('Payment settings', 'stoqenta'), 'manage_options', 'stoqenta-billing-settings', array($this, 'render_billing_settings'));
        add_submenu_page('stoqenta-app', __('Email settings', 'stoqenta'), __('Email settings', 'stoqenta'), 'manage_options', 'stoqenta-email-settings', array($this, 'render_email_settings'));
        add_submenu_page('stoqenta-app', __('Messaging settings', 'stoqenta'), __('Messaging settings', 'stoqenta'), 'manage_options', 'stoqenta-messaging-settings', array($this, 'render_messaging_settings'));
    }

    public function save_billing(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to change payment settings.', 'stoqenta'));
        }
        check_admin_referer('stoqenta_save_billing');
        $fields = array(
            'key_id' => 'stoqenta_razorpay_key_id',
            'key_secret' => 'stoqenta_razorpay_key_secret',
            'plan_id' => 'stoqenta_razorpay_plan_id',
            'yearly_plan_id' => 'stoqenta_razorpay_yearly_plan_id',
            'webhook_secret' => 'stoqenta_razorpay_webhook_secret',
        );
        foreach ($fields as $field => $option) {
            $value = isset($_POST[$field]) ? trim(sanitize_text_field(wp_unslash((string) $_POST[$field]))) : '';
            if ('' !== $value) {
                update_option($option, $value, false);
            }
        }
        wp_safe_redirect(add_query_arg(array('page' => 'stoqenta-billing-settings', 'updated' => '1'), admin_url('admin.php')));
        exit;
    }

    public function save_email(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to change email settings.', 'stoqenta'));
        }
        check_admin_referer('stoqenta_save_email');

        $fields = array(
            'from_name' => 'stoqenta_smtp_from_name',
            'from_email' => 'stoqenta_smtp_from_email',
            'host' => 'stoqenta_smtp_host',
            'username' => 'stoqenta_smtp_username',
            'encryption' => 'stoqenta_smtp_encryption',
        );

        foreach ($fields as $field => $option) {
            $value = isset($_POST[$field]) ? trim(sanitize_text_field(wp_unslash((string) $_POST[$field]))) : '';
            if ('from_email' === $field || 'username' === $field) {
                $value = sanitize_email($value);
            }
            if ('encryption' === $field && ! in_array($value, array('ssl', 'tls'), true)) {
                $value = 'ssl';
            }
            update_option($option, $value, false);
        }

        $port = isset($_POST['port']) ? absint($_POST['port']) : 465;
        update_option('stoqenta_smtp_port', (string) ($port ?: 465), false);

        $password = isset($_POST['password']) ? trim((string) wp_unslash($_POST['password'])) : '';
        if ($password !== '') {
            update_option('stoqenta_smtp_password', $password, false);
        }

        if (isset($_POST['clear_password']) && '1' === (string) $_POST['clear_password']) {
            delete_option('stoqenta_smtp_password');
        }

        wp_safe_redirect(add_query_arg(array('page' => 'stoqenta-email-settings', 'updated' => '1'), admin_url('admin.php')));
        exit;
    }

    public function save_messaging(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to change messaging settings.', 'stoqenta'));
        }
        check_admin_referer('stoqenta_save_messaging');

        $mode = isset($_POST['mode']) ? sanitize_key((string) wp_unslash($_POST['mode'])) : 'disabled';
        update_option('stoqenta_twilio_mode', in_array($mode, array('disabled', 'sandbox', 'enabled'), true) ? $mode : 'disabled', false);

        $fields = array(
            'account_sid' => 'stoqenta_twilio_account_sid',
            'sms_from' => 'stoqenta_twilio_sms_from',
            'whatsapp_from' => 'stoqenta_twilio_whatsapp_from',
            'status_callback_url' => 'stoqenta_twilio_status_callback_url',
        );
        foreach ($fields as $field => $option) {
            $value = isset($_POST[$field]) ? trim(sanitize_text_field(wp_unslash((string) $_POST[$field]))) : '';
            update_option($option, $value, false);
        }

        $token = isset($_POST['auth_token']) ? trim((string) wp_unslash($_POST['auth_token'])) : '';
        if ('' !== $token) {
            update_option('stoqenta_twilio_auth_token', $token, false);
        }
        if (isset($_POST['clear_auth_token']) && '1' === (string) $_POST['clear_auth_token']) {
            delete_option('stoqenta_twilio_auth_token');
        }

        foreach (array('low_stock', 'daily_summary', 'udhari', 'payment') as $notice) {
            update_option('stoqenta_twilio_notice_' . $notice, isset($_POST['notice_' . $notice]) ? '1' : '0', false);
        }

        wp_safe_redirect(add_query_arg(array('page' => 'stoqenta-messaging-settings', 'updated' => '1'), admin_url('admin.php')));
        exit;
    }

    public function render_billing_settings(): void
    {
        if (! current_user_can('manage_options')) return;
        $billing = new Billing_Service();
        $configured = $billing->configured();
        $key_mode = $billing->key_mode();
        $mode_label = array('live' => 'Live mode', 'test' => 'Test mode', 'missing' => 'Missing key', 'unknown' => 'Unknown key type')[$key_mode] ?? 'Unknown key type';
        ?>
        <div class="wrap"><h1>Stoqenta payment settings</h1>
            <?php if (isset($_GET['updated'])) : ?><div class="notice notice-success is-dismissible"><p>Razorpay settings saved.</p></div><?php endif; ?>
            <p>Secure server-only configuration for Stoqenta monthly and yearly Razorpay plans. Secret values are never sent to the browser app.</p>
            <p><strong>Status:</strong> <?php echo $configured ? 'Configured' : 'Configuration required'; ?></p>
            <p><strong>Gateway mode:</strong> <?php echo esc_html($mode_label); ?> · <strong>Saved key:</strong> <?php echo esc_html($billing->masked_key_id()); ?></p>
            <?php if ('test' === $key_mode) : ?><div class="notice notice-warning"><p>Stoqenta is currently using a Razorpay test key. Replace it with a <code>rzp_live_...</code> key ID and live key secret before accepting real payments.</p></div><?php endif; ?>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="stoqenta_save_billing">
                <?php wp_nonce_field('stoqenta_save_billing'); ?>
                <table class="form-table"><tbody>
                    <tr><th><label for="stq-rzp-key">Razorpay Key ID</label></th><td><input id="stq-rzp-key" class="regular-text" name="key_id" autocomplete="off" placeholder="rzp_live_... for production"></td></tr>
                    <tr><th><label for="stq-rzp-secret">Razorpay Key Secret</label></th><td><input id="stq-rzp-secret" class="regular-text" name="key_secret" type="password" autocomplete="new-password" placeholder="Leave blank to keep the saved secret"></td></tr>
                    <tr><th><label for="stq-rzp-plan">Monthly Plan ID</label></th><td><input id="stq-rzp-plan" class="regular-text" name="plan_id" autocomplete="off" required><p class="description">₹499/month plan.</p></td></tr>
                    <tr><th><label for="stq-rzp-yearly-plan">Yearly Plan ID</label></th><td><input id="stq-rzp-yearly-plan" class="regular-text" name="yearly_plan_id" autocomplete="off"><p class="description">₹4,999/year plan, effectively ₹417/month. Leave blank until the Razorpay yearly plan is created.</p></td></tr>
                    <tr><th><label for="stq-rzp-webhook">Webhook Secret</label></th><td><input id="stq-rzp-webhook" class="regular-text" name="webhook_secret" type="password" autocomplete="new-password" placeholder="Leave blank to keep the saved secret"></td></tr>
                </tbody></table>
                <?php submit_button('Save Razorpay settings'); ?>
            </form>
        </div>
        <?php
    }

    public function render_email_settings(): void
    {
        if (! current_user_can('manage_options')) return;
        $mailer = new Mailer();
        $configured = $mailer->configured();
        ?>
        <div class="wrap"><h1>Stoqenta email settings</h1>
            <?php if (isset($_GET['updated'])) : ?><div class="notice notice-success is-dismissible"><p>Zoho SMTP email settings saved.</p></div><?php endif; ?>
            <p>Configure the sender used for registration OTP, support form, password, and other WordPress emails. Secret values are stored server-side and are not sent to the browser app.</p>
            <p><strong>Status:</strong> <?php echo $configured ? 'Configured' : 'SMTP password required'; ?></p>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="stoqenta_save_email">
                <?php wp_nonce_field('stoqenta_save_email'); ?>
                <table class="form-table"><tbody>
                    <tr><th><label for="stq-mail-from-name">From name</label></th><td><input id="stq-mail-from-name" class="regular-text" name="from_name" value="<?php echo esc_attr($mailer->setting('from_name', 'Stoqenta')); ?>" required></td></tr>
                    <tr><th><label for="stq-mail-from-email">From email</label></th><td><input id="stq-mail-from-email" class="regular-text" name="from_email" type="email" value="<?php echo esc_attr($mailer->setting('from_email', 'support@stoqenta.com')); ?>" required></td></tr>
                    <tr><th><label for="stq-mail-host">SMTP host</label></th><td><input id="stq-mail-host" class="regular-text" name="host" value="<?php echo esc_attr($mailer->setting('host', 'smtp.zoho.in')); ?>" required><p class="description">Zoho India usually uses smtp.zoho.in.</p></td></tr>
                    <tr><th><label for="stq-mail-port">Port</label></th><td><input id="stq-mail-port" class="small-text" name="port" type="number" value="<?php echo esc_attr($mailer->setting('port', '465')); ?>" required></td></tr>
                    <tr><th><label for="stq-mail-encryption">Encryption</label></th><td><select id="stq-mail-encryption" name="encryption"><option value="ssl" <?php selected($mailer->setting('encryption', 'ssl'), 'ssl'); ?>>SSL</option><option value="tls" <?php selected($mailer->setting('encryption', 'ssl'), 'tls'); ?>>TLS</option></select></td></tr>
                    <tr><th><label for="stq-mail-username">SMTP username</label></th><td><input id="stq-mail-username" class="regular-text" name="username" type="email" value="<?php echo esc_attr($mailer->setting('username', 'support@stoqenta.com')); ?>" required></td></tr>
                    <tr><th><label for="stq-mail-password">SMTP/app password</label></th><td><input id="stq-mail-password" class="regular-text" name="password" type="password" autocomplete="new-password" placeholder="<?php echo $mailer->password() !== '' ? 'Saved — leave blank to keep current password' : 'Zoho mailbox app password required'; ?>"><p class="description">Use the Zoho app password or mailbox SMTP password for support@stoqenta.com. Do not enter it in chat.</p></td></tr>
                    <?php if ($mailer->password() !== '') : ?><tr><th>Clear saved password</th><td><label><input name="clear_password" type="checkbox" value="1"> Remove the saved SMTP password</label></td></tr><?php endif; ?>
                </tbody></table>
                <?php submit_button('Save Zoho SMTP settings'); ?>
            </form>
        </div>
        <?php
    }

    public function render_messaging_settings(): void
    {
        if (! current_user_can('manage_options')) return;
        $messaging = new Messaging_Service();
        $sms_configured = $messaging->configured('sms');
        $whatsapp_configured = $messaging->configured('whatsapp');
        $notices = $messaging->enabled_notices();
        ?>
        <div class="wrap"><h1>Stoqenta messaging settings</h1>
            <?php if (isset($_GET['updated'])) : ?><div class="notice notice-success is-dismissible"><p>Twilio messaging settings saved.</p></div><?php endif; ?>
            <p>Configure Twilio for Stoqenta low-stock, daily summary, udhari, payment and customer reminder messages. Secret values are stored server-side and are not sent to the browser app.</p>
            <p><strong>SMS:</strong> <?php echo $sms_configured ? 'Configured' : 'Not ready'; ?> · <strong>WhatsApp:</strong> <?php echo $whatsapp_configured ? 'Configured' : 'Not ready'; ?> · <strong>Saved SID:</strong> <?php echo esc_html($messaging->masked_account_sid()); ?></p>
            <?php if ('enabled' !== $messaging->mode()) : ?><div class="notice notice-warning"><p>Messaging is not live yet. Use Sandbox while testing, then switch to Enabled after Twilio sender approval, customer consent, and template approval where required.</p></div><?php endif; ?>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="stoqenta_save_messaging">
                <?php wp_nonce_field('stoqenta_save_messaging'); ?>
                <table class="form-table"><tbody>
                    <tr><th><label for="stq-twilio-mode">Messaging mode</label></th><td><select id="stq-twilio-mode" name="mode"><option value="disabled" <?php selected($messaging->mode(), 'disabled'); ?>>Disabled</option><option value="sandbox" <?php selected($messaging->mode(), 'sandbox'); ?>>Sandbox / testing</option><option value="enabled" <?php selected($messaging->mode(), 'enabled'); ?>>Enabled for production</option></select></td></tr>
                    <tr><th><label for="stq-twilio-sid">Twilio Account SID</label></th><td><input id="stq-twilio-sid" class="regular-text" name="account_sid" autocomplete="off" value="<?php echo esc_attr($messaging->setting('account_sid')); ?>" placeholder="AC..."></td></tr>
                    <tr><th><label for="stq-twilio-token">Twilio Auth Token</label></th><td><input id="stq-twilio-token" class="regular-text" name="auth_token" type="password" autocomplete="new-password" placeholder="<?php echo $messaging->auth_token_saved() ? 'Saved — leave blank to keep current token' : 'Twilio auth token required'; ?>"><p class="description">Do not enter this token in chat. Paste it only here in WordPress admin.</p></td></tr>
                    <?php if ($messaging->auth_token_saved()) : ?><tr><th>Clear saved token</th><td><label><input name="clear_auth_token" type="checkbox" value="1"> Remove the saved Twilio auth token</label></td></tr><?php endif; ?>
                    <tr><th><label for="stq-twilio-sms-from">SMS sender number</label></th><td><input id="stq-twilio-sms-from" class="regular-text" name="sms_from" value="<?php echo esc_attr($messaging->setting('sms_from')); ?>" placeholder="+1XXXXXXXXXX"><p class="description">Use a Twilio SMS-capable number.</p></td></tr>
                    <tr><th><label for="stq-twilio-wa-from">WhatsApp sender</label></th><td><input id="stq-twilio-wa-from" class="regular-text" name="whatsapp_from" value="<?php echo esc_attr($messaging->setting('whatsapp_from')); ?>" placeholder="whatsapp:+14155238886"><p class="description">For sandbox testing use Twilio's WhatsApp sandbox sender. For production use your approved WhatsApp sender.</p></td></tr>
                    <tr><th><label for="stq-twilio-callback">Status callback URL</label></th><td><input id="stq-twilio-callback" class="regular-text" name="status_callback_url" value="<?php echo esc_attr($messaging->setting('status_callback_url')); ?>" placeholder="<?php echo esc_attr(rest_url('stoqenta/v1/messaging/twilio/status')); ?>"><p class="description">Optional. Use after a delivery-status webhook route is enabled.</p></td></tr>
                    <tr><th>Enabled reminders</th><td>
                        <label><input name="notice_low_stock" type="checkbox" value="1" <?php checked($notices['low_stock']); ?>> Low-stock and restock reminders</label><br>
                        <label><input name="notice_daily_summary" type="checkbox" value="1" <?php checked($notices['daily_summary']); ?>> Daily morning stock summary</label><br>
                        <label><input name="notice_udhari" type="checkbox" value="1" <?php checked($notices['udhari']); ?>> Udhari/customer credit reminders</label><br>
                        <label><input name="notice_payment" type="checkbox" value="1" <?php checked($notices['payment']); ?>> Subscription/payment notices</label>
                    </td></tr>
                </tbody></table>
                <?php submit_button('Save Twilio messaging settings'); ?>
            </form>
            <h2>Production checklist</h2>
            <ul style="list-style:disc;padding-left:22px">
                <li>Buy or verify a Twilio SMS-capable phone number.</li>
                <li>For WhatsApp, complete Twilio/Meta business approval and sender setup.</li>
                <li>Approve WhatsApp templates before automated business-initiated messages.</li>
                <li>Collect customer consent before sending reminders.</li>
                <li>Keep test/sandbox mode until delivery is verified.</li>
            </ul>
        </div>
        <?php
    }

    public function assets(string $hook): void
    {
        if ('toplevel_page_stoqenta-app' !== $hook) {
            return;
        }
        wp_enqueue_style('stoqenta-app', plugins_url('assets/admin-app.css', STOQENTA_PLUGIN_FILE), array(), STOQENTA_VERSION);
        wp_enqueue_style('stoqenta-responsive-fixes', plugins_url('assets/responsive-fixes.css', STOQENTA_PLUGIN_FILE), array('stoqenta-app'), STOQENTA_VERSION);
        wp_enqueue_script('stoqenta-app', plugins_url('assets/admin-app.js', STOQENTA_PLUGIN_FILE), array(), STOQENTA_VERSION, true);
        wp_localize_script('stoqenta-app', 'stoqentaLocal', array(
            'apiBase' => esc_url_raw(rest_url('stoqenta/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
        ));
    }

    public function render(): void
    {
        ?>
        <div class="stq-app">
            <header class="stq-header">
                <img src="<?php echo esc_url(plugins_url('assets/stoqenta-logo.png', STOQENTA_PLUGIN_FILE)); ?>" alt="Stoqenta — Know what your store needs next.">
                <div class="stq-header-copy"><span class="stq-badge">LIVE WORKSPACE</span><h1><?php esc_html_e('Inventory intelligence', 'stoqenta'); ?></h1></div>
                <div class="stq-header-actions"><button id="stq-tour-start" class="stq-icon-button" type="button" aria-label="Start guided tour">?</button><span class="stq-avatar" aria-hidden="true">S</span></div>
            </header>
            <div id="stq-message" class="stq-message" hidden></div>
            <section id="stq-setup" class="stq-card" hidden>
                <h2><?php esc_html_e('Create your first business', 'stoqenta'); ?></h2>
                <p><?php esc_html_e('This creates an organization, its main store, and your owner membership.', 'stoqenta'); ?></p>
                <form id="stq-organization-form" class="stq-form-grid">
                    <label>Business name<input name="name" required placeholder="ABC Medical Store"></label>
                    <label>Default store name<input name="store_name" required placeholder="Main Store"></label>
                    <label>Business category<select name="business_category_id" id="stq-category" required></select></label>
                    <button class="stq-button" type="submit">Create business</button>
                </form>
            </section>
            <section id="stq-store-setup" class="stq-card" hidden>
                <span class="stq-card-kicker">ONE-MINUTE SETUP</span>
                <h2><?php esc_html_e('Create your first store', 'stoqenta'); ?></h2>
                <p><?php esc_html_e('Your login and business are ready. Add one store to open the inventory workspace.', 'stoqenta'); ?></p>
                <form id="stq-store-form" class="stq-form-grid">
                    <label>Store name<input name="name" required value="Main Store" placeholder="Main Store"></label>
                    <label>Store code<input name="code" required value="MAIN" maxlength="32" placeholder="MAIN"></label>
                    <button class="stq-button" type="submit">Create store and continue</button>
                </form>
            </section>
            <main id="stq-workspace" hidden>
                <section class="stq-welcome" data-tour="overview">
                    <div><span class="stq-eyebrow">YOUR STORE, TODAY</span><h2>Good decisions start with clear stock.</h2><p>Add products, record every movement, and spot inventory risk before shelves become empty.</p></div>
                    <div class="stq-quick-actions"><button class="stq-quick stq-quick-in" data-movement="stock_in" type="button"><span>＋</span><strong>Stock In</strong><small>Receive inventory</small></button><button class="stq-quick stq-quick-out" data-movement="stock_out" type="button"><span>−</span><strong>Stock Out</strong><small>Record usage or sale</small></button></div>
                </section>
                <section class="stq-billing-card stq-card" data-tour="billing">
                    <div><span id="stq-billing-kicker" class="stq-card-kicker">₹1 / 21-DAY INTRO</span><h2 id="stq-billing-title">Loading your plan…</h2><p id="stq-billing-copy">Your intro offer and billing details will appear here.</p><small>₹1 for 21 days · monthly ₹499 or yearly ₹4,999 · 7-day payment notice</small></div>
                    <div class="stq-billing-action"><strong id="stq-billing-price">₹499</strong><span id="stq-billing-period">per month</span><label class="stq-billing-choice">Billing<select id="stq-billing-cycle"><option value="monthly">Monthly · ₹499</option><option value="yearly">Yearly · ₹4,999</option></select></label><button id="stq-billing-button" class="stq-button" type="button" disabled>Loading…</button><small>Yearly saves ₹989/year</small></div>
                </section>
                <section class="stq-toolbar stq-card" data-tour="store">
                    <label>Business<select id="stq-organization"></select></label>
                    <label>Store<select id="stq-store"></select></label>
                    <button id="stq-refresh" class="stq-button stq-secondary">Refresh</button>
                </section>
                <section id="stq-staff-card" class="stq-card" hidden>
                    <div class="stq-section-heading"><div><span class="stq-card-kicker">STAFF LOGINS</span><h2>Give every person their own login.</h2><p>Every stock movement, Udhari entry and purchase will show the staff member who recorded it.</p></div></div>
                    <form id="stq-staff-form" class="stq-form-grid">
                        <label>Staff name<input name="display_name" required placeholder="e.g. Raju"></label>
                        <label>Unique User ID<input name="username" required autocomplete="username" placeholder="e.g. raju_counter"></label>
                        <p class="stq-muted">This ID is unique across all Stoqenta accounts. Use lowercase letters, numbers, dots, hyphens, or underscores.</p>
                        <label>Password<input name="password" required type="password" autocomplete="new-password" minlength="10" placeholder="At least 10 characters"></label>
                        <label>Role<select name="role_key"><option value="cashier">Cashier — products and stock</option><option value="manager">Manager — store and team records</option></select></label>
                        <button class="stq-button" type="submit">Create staff login</button>
                    </form>
                    <div class="stq-table-wrap"><table><thead><tr><th>Name</th><th>User ID</th><th>Role</th><th>Status</th></tr></thead><tbody id="stq-staff-body"></tbody></table></div>
                </section>
                <section id="stq-staff-payments-card" class="stq-card">
                    <div class="stq-section-heading"><div><span class="stq-card-kicker">STAFF SALARY & ADVANCE</span><h2>Keep every staff payment clear.</h2><p>Staff can record their own amount received. Owners see every payment by person, month and date.</p></div></div>
                    <form id="stq-staff-payment-form" class="stq-form-grid">
                        <label id="stq-staff-payment-staff-label">Staff<select name="staff_user_id" id="stq-staff-payment-staff"></select></label>
                        <label>Type<select name="payment_type"><option value="advance">Advance taken</option><option value="salary">Salary paid</option><option value="other">Other payment</option></select></label>
                        <label>Amount<input name="amount" type="number" min="0.01" step="0.01" required placeholder="0"></label>
                        <label>Date<input name="payment_date" type="date"></label>
                        <label>Note (optional)<input name="note" placeholder="Cash / UPI / reason"></label>
                        <button class="stq-button" type="submit">Save staff payment</button>
                    </form>
                    <label class="stq-filter-label">View month<input id="stq-staff-payment-month" type="month" aria-label="Filter staff payments by month"></label>
                    <div id="stq-staff-payment-summary" class="stq-ai-summary"></div>
                    <div class="stq-table-wrap"><table><thead><tr><th>Date</th><th>Staff</th><th>Type</th><th>Amount</th><th>Recorded by</th></tr></thead><tbody id="stq-staff-payments-body"></tbody></table></div>
                </section>
                <section class="stq-metrics" data-tour="metrics">
                    <article class="stq-metric-products"><span>Products</span><strong id="stq-product-count">0</strong><small>Active catalogue</small></article>
                    <article class="stq-metric-units"><span>Total units</span><strong id="stq-unit-count">0</strong><small>Across selected store</small></article>
                    <article class="stq-metric-risk"><span>Needs attention</span><strong id="stq-low-count">0</strong><small>Low or out of stock</small></article>
                </section>
                <section class="stq-grid">
                    <article class="stq-card stq-action-card" data-tour="product">
                        <span class="stq-card-kicker">CATALOGUE</span><h2>Add a product</h2><p>Create the item once, then track every movement. Barcode is optional for loose, kg, litre or packet-based items.</p>
                        <form id="stq-product-form" class="stq-stack">
                            <label>Name<input name="name" required placeholder="Product name"></label>
                            <label>SKU<input name="sku" placeholder="SKU-001"></label>
                            <label>Barcode (optional)<input name="barcode" placeholder="Scan, type, or leave blank"></label>
                            <label>Unit<select name="unit">
                                <option value="unit">Unit</option><option value="piece">Piece</option><option value="packet">Packet</option><option value="kg">Kilogram (kg)</option><option value="g">Gram (g)</option><option value="liter">Litre</option><option value="ml">Millilitre (ml)</option><option value="box">Box</option><option value="carton">Carton</option><option value="dozen">Dozen</option><option value="meter">Meter</option>
                            </select></label>
                            <label>Minimum stock<input name="minimum_stock" type="number" min="0" step="0.0001" value="5"></label>
                            <label>Purchase price<input name="purchase_price" type="number" min="0" step="0.01" placeholder="Cost price"></label>
                            <label>Selling price<input name="selling_price" type="number" min="0" step="0.01" placeholder="Sale price"></label>
                            <button class="stq-button" type="submit">Add product</button>
                        </form>
                    </article>
                    <article class="stq-card stq-action-card" data-tour="movement">
                        <span class="stq-card-kicker">INVENTORY</span><h2>Record stock movement</h2><p>Select by product name when there is no barcode. Decimal quantity supports kg, litre and loose items.</p>
                        <div class="stq-hardware-scanner">
                            <strong>USB / Bluetooth scanner ready</strong>
                            <input id="stq-hardware-scan" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="Click here, then scan" aria-describedby="stq-hardware-status">
                            <small id="stq-hardware-status">Works with keyboard-mode scanners that send Enter after each barcode.</small>
                        </div>
                        <form id="stq-movement-form" class="stq-stack">
                            <label>Product<select name="product_id" id="stq-movement-product" required></select></label>
                            <label>Movement<select name="movement_type" id="stq-movement-type"><option value="stock_in">Stock in</option><option value="stock_out">Stock out</option><option value="sale">Sale / stock out</option><option value="damaged">Damaged</option><option value="return">Return</option><option value="adjustment">Adjustment</option></select></label>
                            <label>Quantity / weight<input name="quantity" type="number" min="0.0001" step="0.0001" required value="1" placeholder="1, 0.5, 2.25"></label>
                            <label>Reason<input name="reason" placeholder="Optional note"></label>
                            <button class="stq-button" type="submit">Confirm movement</button>
                        </form>
                    </article>
                </section>
                <section class="stq-card stq-ai-card" data-tour="intelligence">
                    <div class="stq-section-heading"><div><span class="stq-card-kicker">STOQENTA INTELLIGENCE</span><h2>AI inventory advisor</h2><p>Actionable notices calculated from sales velocity and current stock.</p></div><button id="stq-enable-notices" class="stq-button stq-secondary" type="button">Enable desktop notices</button></div>
                    <div id="stq-ai-summary" class="stq-ai-summary"></div>
                    <div id="stq-ai-notices" class="stq-ai-notices"><p class="stq-ai-empty">Record Stock Out transactions to unlock selling insights.</p></div>
                </section>
                <section class="stq-grid stq-business-tools" data-tour="tools">
                    <article class="stq-card stq-action-card">
                        <span class="stq-card-kicker">UDHARI BOOK</span><h2>Customer credit</h2><p>Record who owes money and keep payment follow-up clear.</p>
                        <form id="stq-udhari-form" class="stq-stack">
                            <label>Customer<select id="stq-udhari-customer" name="customer_id"><option value="">New customer</option></select></label>
                            <label>New customer name<input name="customer_name" required placeholder="Customer name"></label>
                            <label>Phone<input name="customer_phone" placeholder="WhatsApp / mobile number"></label>
                            <label>Type<select name="entry_type"><option value="credit">Credit given</option><option value="payment">Payment received</option></select></label>
                            <label>Amount<input name="amount" type="number" min="0.01" step="0.01" required></label>
                            <label>Due date<input name="due_date" type="date"></label>
                            <label>Note<input name="note" placeholder="Bill, item, or reminder note"></label>
                            <button class="stq-button" type="submit">Save udhari</button>
                        </form>
                    </article>
                    <article class="stq-card stq-action-card">
                        <span class="stq-card-kicker">PURCHASES</span><h2>Supplier purchase</h2><p>Track suppliers, bills, paid amount, and unpaid balance.</p>
                        <form id="stq-supplier-form" class="stq-stack">
                            <label>Supplier name<input name="name" required placeholder="Supplier name"></label>
                            <label>Phone<input name="phone" placeholder="Supplier phone"></label>
                            <label>GSTIN<input name="gstin" placeholder="Optional GSTIN"></label>
                            <button class="stq-button stq-secondary" type="submit">Add supplier</button>
                        </form>
                        <form id="stq-purchase-form" class="stq-stack">
                            <label>Supplier<select name="supplier_id" id="stq-purchase-supplier"></select></label>
                            <label>Bill number<input name="bill_number" placeholder="Bill / invoice number"></label>
                            <label>Total amount<input name="amount" type="number" min="0.01" step="0.01" required></label>
                            <label>Paid amount<input name="paid_amount" type="number" min="0" step="0.01" value="0"></label>
                            <label>Purchase date<input name="purchase_date" type="date"></label>
                            <label>Due date<input name="due_date" type="date"></label>
                            <button class="stq-button" type="submit">Save purchase</button>
                        </form>
                    </article>
                </section>
                <section class="stq-card" data-tour="reports">
                    <div class="stq-section-heading"><div><span class="stq-card-kicker">REPORTS & SYNC</span><h2>Exports and offline status</h2><p>Download records and see what is pending sync.</p></div><span id="stq-sync-status" class="stq-sync-pill">● Synced</span></div>
                    <div class="stq-report-actions"><button class="stq-button stq-secondary" data-export="products" type="button">Export products CSV</button><button class="stq-button stq-secondary" data-export="movements" type="button">Export movement CSV</button><button class="stq-button stq-secondary" data-export="udhari" type="button">Export udhari CSV</button><button class="stq-button stq-secondary" data-export="purchases" type="button">Export purchases CSV</button></div>
                    <div class="stq-language-row"><label>Language<select id="stq-language"><option value="en">English</option><option value="hi">Hindi</option><option value="or">Odia</option><option value="te">Telugu</option><option value="bn">Bengali</option></select></label><small>Language scaffold is ready; full human-reviewed translations are the remaining step.</small></div>
                    <div class="stq-table-wrap"><table><thead><tr><th>Udhari / Purchase</th><th>Person</th><th>Amount</th><th>Status</th></tr></thead><tbody id="stq-business-ledger"></tbody></table></div>
                </section>
                <section class="stq-card stq-inventory-card" data-tour="inventory">
                    <div class="stq-section-heading"><div><span class="stq-card-kicker">LIVE BALANCES</span><h2>Current inventory</h2></div><span class="stq-sync-pill">● Synced</span></div>
                    <div class="stq-table-wrap"><table><thead><tr><th>Product</th><th>SKU</th><th>Barcode</th><th>Quantity</th><th>Status</th></tr></thead><tbody id="stq-inventory-body"></tbody></table></div>
                </section>
            </main>
            <nav class="stq-mobile-nav" aria-label="Mobile navigation"><button type="button" data-scroll="overview">Overview</button><button type="button" data-scroll="product">Add</button><button type="button" data-scroll="movement">Move stock</button><button type="button" data-scroll="inventory">Inventory</button></nav>
            <div id="stq-tour" class="stq-tour" hidden><div class="stq-tour-shade"></div><section class="stq-tour-popover" role="dialog" aria-modal="true" aria-labelledby="stq-tour-title"><span id="stq-tour-count"></span><h2 id="stq-tour-title"></h2><p id="stq-tour-copy"></p><div><button id="stq-tour-skip" type="button">Skip</button><button id="stq-tour-next" class="stq-button" type="button">Next</button></div></section></div>
        </div>
        <?php
    }
}
