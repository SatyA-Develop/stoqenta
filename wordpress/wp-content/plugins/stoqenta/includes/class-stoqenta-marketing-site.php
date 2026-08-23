<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Marketing_Site
{
    public function boot(): void
    {
        add_shortcode('stoqenta_marketing', array($this, 'render'));
        add_action('wp_enqueue_scripts', array($this, 'assets'));
        add_filter('show_admin_bar', array($this, 'hide_admin_bar_on_site'));
    }

    public function assets(): void
    {
        if (! is_front_page()) {
            return;
        }
        wp_enqueue_style('stoqenta-marketing', plugins_url('assets/marketing.css', STOQENTA_PLUGIN_FILE), array(), STOQENTA_VERSION);
    }

    public function hide_admin_bar_on_site(bool $show): bool
    {
        return is_front_page() ? false : $show;
    }

    public function render(): string
    {
        $logo = esc_url(plugins_url('assets/stoqenta-logo.png', STOQENTA_PLUGIN_FILE));
        $icon = esc_url(plugins_url('assets/stoqenta-icon.png', STOQENTA_PLUGIN_FILE));
        $app = esc_url(home_url('/app/'));
        $login = esc_url(wp_login_url(home_url('/app/')));
        ob_start(); ?>
        <div class="stq-site">
            <nav class="stq-site-nav">
                <a class="stq-site-brand" href="<?php echo esc_url(home_url('/')); ?>"><img src="<?php echo $logo; ?>" alt="Stoqenta"></a>
                <div class="stq-site-links"><a href="#features">Features</a><a href="#industries">Industries</a><a href="#how-it-works">How it works</a></div>
                <div class="stq-site-actions"><a class="stq-link-button" href="<?php echo $login; ?>">Log in</a><a class="stq-site-button" href="<?php echo $app; ?>">Start 30 days free</a></div>
            </nav>
            <main>
                <section class="stq-hero">
                    <div class="stq-hero-copy">
                        <span class="stq-eyebrow"><i></i> Inventory intelligence for modern retail</span>
                        <h1>Smart inventory.<br><em>Smarter decisions.</em></h1>
                        <p>Track every stock movement, spot shortages early, and know what your store needs next—all from one beautifully simple workspace.</p>
                        <div class="stq-hero-actions"><a class="stq-site-button stq-large" href="<?php echo $app; ?>">Start 30 days free <span>→</span></a><a class="stq-text-link" href="#how-it-works">See how it works <span>↘</span></a></div>
                        <div class="stq-trust-row"><span>✓ No credit card required</span><span>✓ Set up in minutes</span><span>✓ Built for every store</span></div>
                    </div>
                    <div class="stq-hero-visual">
                        <div class="stq-orbit"></div><img class="stq-hero-icon" src="<?php echo $icon; ?>" alt="">
                        <div class="stq-float stq-float-one"><span>Low stock</span><strong>8 products</strong><small>Needs attention</small></div>
                        <div class="stq-float stq-float-two"><span>Stock health</span><strong>92%</strong><div class="stq-mini-bar"><i></i></div></div>
                        <div class="stq-float stq-float-three"><b>↑ 18%</b><span>Faster decisions</span></div>
                    </div>
                </section>
                <section class="stq-proof"><p>One intelligent inventory platform for</p><div><span>PHARMACY</span><span>GROCERY</span><span>APPAREL</span><span>ELECTRONICS</span><span>RETAIL</span></div></section>
                <section id="features" class="stq-section">
                    <div class="stq-section-heading"><span class="stq-kicker">Everything in control</span><h2>From shelf to supplier,<br>nothing gets missed.</h2><p>Simple daily workflows backed by clear, trustworthy inventory intelligence.</p></div>
                    <div class="stq-feature-grid">
                        <article class="stq-feature stq-feature-primary"><div class="stq-feature-icon">⌁</div><h3>Scan. Record. Done.</h3><p>Use a phone camera, barcode scanner, SKU, or search. Stock changes only after your team confirms the movement.</p><div class="stq-scan-demo"><span></span><i></i><small>Product identified</small></div></article>
                        <article class="stq-feature"><div class="stq-feature-icon">↗</div><h3>Know before you run out</h3><p>Clear low-stock and out-of-stock signals help your team act before sales are missed.</p><div class="stq-alert-row"><span>Out of stock</span><b>5</b></div><div class="stq-alert-row amber"><span>Running low</span><b>8</b></div></article>
                        <article class="stq-feature"><div class="stq-feature-icon">≋</div><h3>Every movement, accountable</h3><p>Stock in, sale, return, damage, loss, and adjustment—all preserved in a reliable audit trail.</p><ul><li><i class="green"></i>Stock received <b>+24</b></li><li><i class="blue"></i>Sale recorded <b>−3</b></li><li><i class="purple"></i>Return <b>+1</b></li></ul></article>
                    </div>
                </section>
                <section id="industries" class="stq-industries"><div><span class="stq-kicker">Made for your business</span><h2>One platform.<br>Built around your store.</h2><p>Fields, alerts, onboarding, and insights adapt to the way your industry manages stock.</p></div><div class="stq-industry-list"><span>Medical & pharmacy <b>Batch · Expiry · Generic</b></span><span>Clothing & footwear <b>Size · Color · Variant</b></span><span>Grocery & food <b>Unit · Weight · Expiry</b></span><span>Electronics <b>Model · Serial · Warranty</b></span></div></section>
                <section id="how-it-works" class="stq-steps"><span class="stq-kicker">A clearer way to work</span><h2>Track. Understand. Act.</h2><div><article><b>01</b><h3>Record movement</h3><p>Your team confirms stock in or stock out in seconds.</p></article><article><b>02</b><h3>Understand stock</h3><p>Stoqenta turns movements into live inventory status.</p></article><article><b>03</b><h3>Know what is next</h3><p>See what needs attention and prepare the next order.</p></article></div></section>
                <section class="stq-final-cta"><img src="<?php echo $icon; ?>" alt=""><div><span>Ready to know what your store needs next?</span><h2>Make inventory your advantage.</h2></div><a class="stq-site-button stq-large" href="<?php echo $app; ?>">Start 30 days free →</a></section>
            </main>
            <footer class="stq-site-footer"><img src="<?php echo $logo; ?>" alt="Stoqenta"><p>Smart inventory and stock intelligence for physical retail.</p><span>© <?php echo esc_html(gmdate('Y')); ?> Stoqenta</span></footer>
        </div>
        <?php return (string) ob_get_clean();
    }
}
