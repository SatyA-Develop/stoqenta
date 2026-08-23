<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Admin_App
{
    public function boot(): void
    {
        add_action('admin_menu', array($this, 'menu'));
        add_action('admin_enqueue_scripts', array($this, 'assets'));
    }

    public function menu(): void
    {
        add_menu_page(
            __('Stoqenta', 'stoqenta'), __('Stoqenta', 'stoqenta'),
            'read', 'stoqenta-app', array($this, 'render'), 'dashicons-chart-area', 2
        );
    }

    public function assets(string $hook): void
    {
        if ('toplevel_page_stoqenta-app' !== $hook) {
            return;
        }
        wp_enqueue_style('stoqenta-app', plugins_url('assets/admin-app.css', STOQENTA_PLUGIN_FILE), array(), STOQENTA_VERSION);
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
                <div><span class="stq-badge">LOCAL TEST</span><h1><?php esc_html_e('Inventory workspace', 'stoqenta'); ?></h1></div>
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
            <main id="stq-workspace" hidden>
                <section class="stq-toolbar stq-card">
                    <label>Business<select id="stq-organization"></select></label>
                    <label>Store<select id="stq-store"></select></label>
                    <button id="stq-refresh" class="stq-button stq-secondary">Refresh</button>
                </section>
                <section class="stq-metrics">
                    <article><span>Products</span><strong id="stq-product-count">0</strong></article>
                    <article><span>Total units</span><strong id="stq-unit-count">0</strong></article>
                    <article><span>Low / out</span><strong id="stq-low-count">0</strong></article>
                </section>
                <section class="stq-grid">
                    <article class="stq-card">
                        <h2>Add product</h2>
                        <form id="stq-product-form" class="stq-stack">
                            <label>Name<input name="name" required placeholder="Product name"></label>
                            <label>SKU<input name="sku" placeholder="SKU-001"></label>
                            <label>Barcode<input name="barcode" placeholder="Scan or type"></label>
                            <label>Unit<input name="unit" value="unit"></label>
                            <label>Minimum stock<input name="minimum_stock" type="number" min="0" step="0.0001" value="5"></label>
                            <button class="stq-button" type="submit">Add product</button>
                        </form>
                    </article>
                    <article class="stq-card">
                        <h2>Record stock movement</h2>
                        <form id="stq-movement-form" class="stq-stack">
                            <label>Product<select name="product_id" id="stq-movement-product" required></select></label>
                            <label>Movement<select name="movement_type"><option value="stock_in">Stock in</option><option value="stock_out">Stock out</option><option value="sale">Sale / stock out</option><option value="damaged">Damaged</option><option value="return">Return</option><option value="adjustment">Adjustment</option></select></label>
                            <label>Quantity<input name="quantity" type="number" step="0.0001" required value="1"></label>
                            <label>Reason<input name="reason" placeholder="Optional note"></label>
                            <button class="stq-button" type="submit">Confirm movement</button>
                        </form>
                    </article>
                </section>
                <section class="stq-card">
                    <h2>Current inventory</h2>
                    <div class="stq-table-wrap"><table><thead><tr><th>Product</th><th>SKU</th><th>Barcode</th><th>Quantity</th><th>Status</th></tr></thead><tbody id="stq-inventory-body"></tbody></table></div>
                </section>
            </main>
        </div>
        <?php
    }
}
