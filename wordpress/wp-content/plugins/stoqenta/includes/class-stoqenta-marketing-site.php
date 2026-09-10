<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Marketing_Site
{
    public function boot(): void
    {
        add_shortcode('stoqenta_marketing', array($this, 'render'));
        add_shortcode('stoqenta_register', array($this, 'register_page'));
        add_shortcode('stoqenta_login', array($this, 'login_page'));
        add_shortcode('stoqenta_content_page', array($this, 'content_page'));
        add_action('wp_enqueue_scripts', array($this, 'assets'));
        add_filter('show_admin_bar', array($this, 'hide_admin_bar_on_site'));
        add_filter('template_include', array($this, 'marketing_template'), 99);
        add_filter('pre_get_document_title', array($this, 'document_title'), 99);
    }

    public function marketing_template(string $template): string
    {
        if (! is_front_page()) {
            return $template;
        }

        $plugin_template = STOQENTA_PLUGIN_DIR . 'templates/marketing.php';
        return is_readable($plugin_template) ? $plugin_template : $template;
    }

    public function document_title(string $title): string
    {
        return is_front_page() ? 'Stoqenta — Know what your store needs next.' : $title;
    }

    public function assets(): void
    {
        if (! is_front_page() && !is_page(array('register','login','about','features','industries','pricing','faq','contact','privacy-policy','terms','refund-cancellation','account-data'))) {
            return;
        }
        wp_enqueue_style('stoqenta-marketing', plugins_url('assets/marketing.css', STOQENTA_PLUGIN_FILE), array(), STOQENTA_VERSION);
        if (is_page(array('register','login'))) wp_enqueue_style('stoqenta-auth',plugins_url('assets/auth.css',STOQENTA_PLUGIN_FILE),array('stoqenta-marketing'),STOQENTA_VERSION);
        if (is_page(array('about','features','industries','pricing','faq','contact','privacy-policy','terms','refund-cancellation','account-data'))) wp_enqueue_style('stoqenta-content',plugins_url('assets/content-pages.css',STOQENTA_PLUGIN_FILE),array('stoqenta-marketing'),STOQENTA_VERSION);
        if (is_page('register')) {
            wp_enqueue_script('stoqenta-registration',plugins_url('assets/registration.js',STOQENTA_PLUGIN_FILE),array(),STOQENTA_VERSION,true);
            wp_localize_script('stoqenta-registration','stoqentaRegistration',array('api'=>esc_url_raw(rest_url('stoqenta/v1/')),'login'=>home_url('/login/')));
        }
    }

    public function hide_admin_bar_on_site(bool $show): bool
    {
        return (is_front_page() || is_page(array('register','login'))) ? false : $show;
    }

    public function render(): string
    {
        $logo = esc_url(plugins_url('assets/stoqenta-logo.png', STOQENTA_PLUGIN_FILE));
        $icon = esc_url(plugins_url('assets/stoqenta-icon.png', STOQENTA_PLUGIN_FILE));
        $app = esc_url(home_url('/register/'));
        $login = esc_url(home_url('/login/'));
        $android = esc_url(plugins_url('downloads/Stoqenta-Android-0.4.6-global-arm64.apk', STOQENTA_PLUGIN_FILE));
        $windows = esc_url(plugins_url('downloads/Stoqenta-Setup-0.4.0.exe', STOQENTA_PLUGIN_FILE));
        ob_start(); ?>
        <div class="stq-site">
            <nav class="stq-site-nav">
                <a class="stq-site-brand" href="<?php echo esc_url(home_url('/')); ?>"><img src="<?php echo $logo; ?>" alt="Stoqenta"></a>
                <div class="stq-site-links"><a href="<?php echo esc_url(home_url('/features/')); ?>">Features</a><a href="<?php echo esc_url(home_url('/industries/')); ?>">Industries</a><a href="<?php echo esc_url(home_url('/pricing/')); ?>">Pricing</a><a href="<?php echo esc_url(home_url('/about/')); ?>">About</a></div>
                <div class="stq-site-actions"><a class="stq-link-button" href="<?php echo $android; ?>">Download Android</a><a class="stq-link-button" href="<?php echo $login; ?>">Log in</a><a class="stq-site-button" href="<?php echo $app; ?>">Start 30 days free</a></div>
            </nav>
            <main>
                <aside class="stq-release-notice"><strong>New releases</strong><span>Update alerts are now built in. Android 0.4.6 and Windows 0.4.0 are available for testing; iOS and macOS follow after Apple signing.</span><a href="<?php echo $android; ?>">Android ↓</a><a href="<?php echo $windows; ?>">Windows ↓</a></aside>
                <section class="stq-hero">
                    <div class="stq-hero-copy">
                        <span class="stq-eyebrow"><i></i> Inventory intelligence for modern retail</span>
                        <h1>Smart inventory.<br><em>Smarter decisions.</em></h1>
                        <p>Track every stock movement, spot shortages early, and know what your store needs next—all from one beautifully simple workspace.</p>
                        <div class="stq-hero-actions"><a class="stq-site-button stq-large" href="<?php echo $app; ?>">Start 30 days free <span>→</span></a><a class="stq-text-link" href="<?php echo $android; ?>">Download Android <span>↓</span></a><a class="stq-text-link" href="#how-it-works">See how it works <span>↘</span></a></div>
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
            <?php echo $this->footer($logo); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
        <?php return (string) ob_get_clean();
    }

    public function register_page(): string
    {
        $logo=esc_url(plugins_url('assets/stoqenta-logo.png',STOQENTA_PLUGIN_FILE));
        ob_start(); ?>
        <main class="stq-auth-page"><a href="<?php echo esc_url(home_url('/')); ?>" class="stq-auth-logo"><img src="<?php echo $logo; ?>" alt="Stoqenta"></a><section class="stq-auth-card stq-register-card"><div class="stq-auth-intro"><span>START YOUR 30-DAY FREE TRIAL</span><h1>Create your Stoqenta business</h1><p>One simple plan: free for 30 days, then ₹999 per month. If payment is missed, a 7-day notice period keeps inventory updates available before restriction.</p></div><div id="stq-register-message" class="stq-auth-message" hidden></div><form id="stq-register-form" class="stq-register-grid"><label>Owner name<input name="owner_name" required autocomplete="name"></label><label>Business name<input name="business_name" required></label><label>Main store name<input name="store_name" required></label><label>Email address<input name="email" type="email" required autocomplete="email"></label><label>Mobile number<input name="mobile" type="tel" autocomplete="tel"></label><label>Password<input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters with letters and numbers</small></label><label>Business category<select name="business_category_id" id="stq-register-category" required></select></label><label>Country<select name="country_code"><option value="IN">India</option><option value="US">United States</option><option value="GB">United Kingdom</option><option value="AE">United Arab Emirates</option><option value="OTHER">Other</option></select></label><button class="stq-site-button stq-register-submit" type="submit">Create my business →</button></form><p class="stq-auth-switch">Already registered? <a href="<?php echo esc_url(home_url('/login/')); ?>">Log in</a></p></section></main>
        <?php return (string)ob_get_clean();
    }

    public function login_page(): string
    {
        $logo=esc_url(plugins_url('assets/stoqenta-logo.png',STOQENTA_PLUGIN_FILE));
        ob_start(); ?>
        <main class="stq-auth-page"><a href="<?php echo esc_url(home_url('/')); ?>" class="stq-auth-logo"><img src="<?php echo $logo; ?>" alt="Stoqenta"></a><section class="stq-auth-card"><div class="stq-auth-intro"><span>WELCOME BACK</span><h1>Log in to your store</h1><p>Continue to your Stoqenta inventory workspace.</p></div><form method="post" action="<?php echo esc_url(site_url('wp-login.php','login_post')); ?>" class="stq-login-form"><label>Email or username<input name="log" required autocomplete="username"></label><label>Password<input name="pwd" type="password" required autocomplete="current-password"></label><input type="hidden" name="redirect_to" value="<?php echo esc_url(home_url('/app/')); ?>"><label class="stq-check"><input type="checkbox" name="rememberme" value="forever"> Keep me logged in</label><button class="stq-site-button" type="submit">Log in →</button></form><p class="stq-auth-switch">New to Stoqenta? <a href="<?php echo esc_url(home_url('/register/')); ?>">Create an account</a></p></section></main>
        <?php return (string)ob_get_clean();
    }

    /** @param array<string,mixed> $attributes */
    public function content_page(array $attributes): string
    {
        $type=sanitize_key((string)($attributes['type']??''));
        $logo=esc_url(plugins_url('assets/stoqenta-logo.png',STOQENTA_PLUGIN_FILE));
        $pages=$this->page_content();
        if(!isset($pages[$type])) return '';
        $page=$pages[$type];
        ob_start(); ?>
        <div class="stq-content-site">
            <nav class="stq-site-nav"><a class="stq-site-brand" href="<?php echo esc_url(home_url('/')); ?>"><img src="<?php echo $logo; ?>" alt="Stoqenta"></a><div class="stq-site-links"><a href="<?php echo esc_url(home_url('/features/')); ?>">Features</a><a href="<?php echo esc_url(home_url('/industries/')); ?>">Industries</a><a href="<?php echo esc_url(home_url('/pricing/')); ?>">Pricing</a><a href="<?php echo esc_url(home_url('/about/')); ?>">About</a></div><div class="stq-site-actions"><a class="stq-link-button" href="<?php echo esc_url(home_url('/login/')); ?>">Log in</a><a class="stq-site-button" href="<?php echo esc_url(home_url('/register/')); ?>">Start free</a></div></nav>
            <header class="stq-content-hero"><span><?php echo esc_html($page['eyebrow']); ?></span><h1><?php echo esc_html($page['title']); ?></h1><p><?php echo esc_html($page['intro']); ?></p></header>
            <main class="stq-content-body"><?php echo wp_kses_post($page['body']); ?></main>
            <?php echo $this->footer($logo); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
        <?php return (string)ob_get_clean();
    }

    private function footer(string $logo): string
    {
        return '<footer class="stq-site-footer stq-full-footer"><div class="stq-footer-brand"><img src="'.$logo.'" alt="Stoqenta"><p>Smart inventory and stock intelligence for physical retail.</p></div><div><strong>Product</strong><a href="'.esc_url(home_url('/features/')).'">Features</a><a href="'.esc_url(home_url('/industries/')).'">Industries</a><a href="'.esc_url(home_url('/pricing/')).'">Pricing</a><a href="'.esc_url(plugins_url('downloads/Stoqenta-Android-0.4.3-global-arm64.apk', STOQENTA_PLUGIN_FILE)).'">Download Android</a><a href="'.esc_url(home_url('/faq/')).'">FAQ</a></div><div><strong>Company</strong><a href="'.esc_url(home_url('/about/')).'">Vision & mission</a><a href="'.esc_url(home_url('/contact/')).'">Contact</a><a href="'.esc_url(home_url('/register/')).'">Start free</a></div><div><strong>Legal</strong><a href="'.esc_url(home_url('/privacy-policy/')).'">Privacy</a><a href="'.esc_url(home_url('/terms/')).'">Terms</a><a href="'.esc_url(home_url('/refund-cancellation/')).'">Cancellation</a><a href="'.esc_url(home_url('/account-data/')).'">Account & data</a></div><span>© '.esc_html(gmdate('Y')).' Stoqenta</span></footer>';
    }

    /** @return array<string,array{eyebrow:string,title:string,intro:string,body:string}> */
    private function page_content(): array
    {
        $updated='24 August 2026';
        return array(
            'about'=>array('eyebrow'=>'Our purpose','title'=>'Retail intelligence for every physical store.','intro'=>'Stoqenta exists to help shop owners move from manual stock checking to clear, timely inventory decisions.','body'=>'<section><h2>Our vision</h2><p>A world where every retailer—regardless of size, category, or technical experience—can understand what is in stock, what is moving, and what the store will need next.</p><h2>Our mission</h2><p>Build the simplest dependable inventory-intelligence platform for physical retail: fast during rush, accurate during normal work, and transparent whenever records do not match.</p><div class="stq-values"><article><h3>Speed without data loss</h3><p>Daily retail work must continue through slow networks, busy counters, and device interruptions.</p></article><article><h3>Clarity over complexity</h3><p>Useful inventory signals should not require a complicated ERP interface.</p></article><article><h3>Trust through history</h3><p>Every stock change belongs in an auditable movement ledger.</p></article></div><h2>What we are building</h2><p>Stoqenta begins with inventory, barcode workflows, stock movement, shortage detection, purchasing, and category-aware retail operations. Forecasting and AI explain verified facts; they do not invent stock figures. Billing and full POS are future modules, not part of the current MVP.</p></section>'),
            'features'=>array('eyebrow'=>'Product','title'=>'Everything your store needs to stay ahead of stock.','intro'=>'A focused toolkit for recording movement, understanding inventory, and preparing the next purchase.','body'=>'<div class="stq-values"><article><h3>Inventory control</h3><p>Products, variants, barcodes, stock balances, and complete movement history.</p></article><article><h3>Fast stock movement</h3><p>Stock in, stock out, sale movement, returns, damage, loss, and adjustments.</p></article><article><h3>Rush Mode</h3><p>Local-first rapid scanning and safe later synchronization, delivered through the staged mobile roadmap.</p></article><article><h3>Smart reorder</h3><p>Low stock, out of stock, coverage, velocity, and deterministic reorder recommendations.</p></article><article><h3>Suppliers & purchasing</h3><p>Order lists, purchase orders, partial receiving, and supplier lead-time support.</p></article><article><h3>Multi-store visibility</h3><p>Tenant-safe organization and store access with role-based permissions.</p></article></div><div class="stq-note"><strong>Current local build</strong><p>Core tenant, product, barcode, inventory movement, self-registration, and authentication foundations are working. Other capabilities are delivered progressively and are not represented as complete until tested.</p></div>'),
            'industries'=>array('eyebrow'=>'Category-aware retail','title'=>'One platform, adapted to your business.','intro'=>'Stoqenta uses shared foundations with category-specific fields, terminology, onboarding, alerts, and insights.','body'=>'<div class="stq-values"><article><h3>Medical & pharmacy</h3><p>Batch, expiry, manufacturer, strength, dosage form, and generic-name architecture.</p></article><article><h3>Clothing & footwear</h3><p>Size, color, model, fabric, and product variants.</p></article><article><h3>Grocery & food</h3><p>Unit, weight, batch, expiry, and supplier workflows.</p></article><article><h3>Liquor retail</h3><p>Brand, bottle/case information, stock reconciliation, and configurable regulatory features.</p></article><article><h3>Electronics</h3><p>Brand, model, serial number, IMEI where applicable, and warranty fields.</p></article><article><h3>General retail</h3><p>A simplified inventory workflow for stores that do not need specialized fields.</p></article></div><p>Category capabilities are configuration—not automatic claims of legal or regulatory compliance. Each business remains responsible for applicable industry requirements.</p>'),
            'pricing'=>array('eyebrow'=>'One simple subscription','title'=>'30 days free, then ₹999 per month.','intro'=>'Every business receives the same Stoqenta plan—no confusing tiers and no charge during the trial.','body'=>'<div class="stq-pricing"><article><span>FREE TRIAL</span><h2>30 days</h2><p>Use the complete inventory workspace with your own products and store. No subscription charge during the trial.</p><a class="stq-site-button" href="'.esc_url(home_url('/register/')).'">Start free</a></article><article><span>ONE MONTHLY PLAN</span><h2>₹999 / month</h2><p>Continue after the trial with one monthly subscription, securely handled by Razorpay.</p></article></div><div class="stq-note"><strong>7-day payment notice period</strong><p>If a payment is missed after the trial or a paid period, inventory updates remain available for seven more days with clear reminders. After that, records remain safely stored and viewable, but new inventory changes require payment.</p></div>'),
            'faq'=>array('eyebrow'=>'Help','title'=>'Frequently asked questions.','intro'=>'Straight answers about what Stoqenta is—and is not.','body'=>'<div class="stq-faq"><details open><summary>Is Stoqenta a billing or POS system?</summary><p>Not in the MVP. Stoqenta records stock-out or sale movements for inventory intelligence. Full invoicing, checkout, tax billing, and retail payment processing are excluded.</p></details><details><summary>Can owners register themselves?</summary><p>Yes. Registration creates the owner account, organization, main store, category, membership, and trial metadata automatically.</p></details><details><summary>Can I use a phone or tablet?</summary><p>The mobile foundation supports registration, login, secure sessions, and durable local movement architecture. Rush Mode and scanner screens are being delivered in stages.</p></details><details><summary>Does scanning a barcode reduce stock?</summary><p>No. A scan identifies a product. Stock changes only after a movement is confirmed or safely recorded by an approved Rush Mode workflow.</p></details><details><summary>What happens without internet?</summary><p>The Rush Mode architecture stores supported movements locally and synchronizes movement records later. The server remains the global source of truth.</p></details><details><summary>Does Stoqenta guarantee regulatory compliance?</summary><p>No. Regulatory capabilities are configurable, but businesses must obtain advice and meet the laws that apply to their industry and location.</p></details></div>'),
            'contact'=>array('eyebrow'=>'Contact','title'=>'Let’s talk about your store.','intro'=>'Questions, product feedback, privacy requests, and early-access enquiries are welcome.','body'=>'<div class="stq-contact"><article><h2>Product and support</h2><p>Email: <a href="mailto:support@stoqenta.com">support@stoqenta.com</a></p><p>Include your registered email and business name, but never send your password or authentication token.</p></article><article><h2>Privacy and data requests</h2><p>Email: <a href="mailto:privacy@stoqenta.com">privacy@stoqenta.com</a></p><p>Identity verification may be required before account data is disclosed, corrected, exported, or deleted.</p></article></div><div class="stq-note"><strong>Pre-launch contact details</strong><p>These addresses must be provisioned and monitored before the website is published to a production subdomain.</p></div>'),
            'privacy-policy'=>array('eyebrow'=>'Legal · Draft for review','title'=>'Privacy Policy','intro'=>'This policy explains the categories of information Stoqenta expects to process and the controls planned for account holders.','body'=>'<p><strong>Last updated: '.$updated.'. This is a pre-launch draft and requires review by qualified counsel and completion of the legal entity, address, grievance contact, subprocessors, hosting location, and retention schedule before production.</strong></p><h2>1. Scope and roles</h2><p>This policy applies to the Stoqenta website, web application, mobile application, and related support. A retail business controls the employee, product, supplier, and inventory information it enters. Stoqenta processes that information to provide the service and may separately control account, security, billing, and website data for its own legitimate service purposes.</p><h2>2. Information processed</h2><ul><li>Owner and employee identity, contact, role, organization, and store information.</li><li>Product, barcode, supplier, inventory, stock movement, device, synchronization, and audit information.</li><li>Authentication/session metadata, IP address, device details, security events, and support communications.</li><li>Subscription and referral records when those modules become active. Payment-card data should be handled by the selected payment provider, not stored directly by Stoqenta.</li></ul><h2>3. Why information is used</h2><p>To create and secure accounts; operate tenant-scoped inventory services; synchronize devices; prevent fraud and duplicate movements; provide support; send configured operational notifications; maintain audit history; improve reliability; meet legal duties; and enforce agreements.</p><h2>4. Sharing</h2><p>Information may be shared with contracted hosting, email, monitoring, support, analytics, and payment providers only as needed for the service and under appropriate terms. Information may also be disclosed where lawfully required, to protect users and the service, or during a properly structured business transaction. Stoqenta does not sell personal data.</p><h2>5. Retention and security</h2><p>Retention will depend on account status, contractual needs, inventory/audit integrity, backup cycles, disputes, and legal obligations. Controls include tenant scoping, role checks, hashed session tokens, TLS in production, logging, backups, and restricted administrative access. No security system is guaranteed to be perfect.</p><h2>6. Rights and choices</h2><p>Users may request access, correction, erasure, account closure, or grievance handling where applicable, subject to identity verification and lawful retention. Notification preferences can be managed as features become available.</p><h2>7. International processing and children</h2><p>Hosting and subprocessors must be disclosed before launch. Stoqenta is intended for business users capable of entering contracts and is not directed to children.</p><h2>8. Contact</h2><p>Privacy requests: privacy@stoqenta.com. A production grievance officer/contact and postal address must be added before launch.</p>'),
            'terms'=>array('eyebrow'=>'Legal · Draft for review','title'=>'Terms and Conditions','intro'=>'These draft terms describe the expected rules for using Stoqenta.','body'=>'<p><strong>Last updated: '.$updated.'. Pre-launch draft: legal entity identity, governing law, courts/arbitration, pricing, taxes, service levels, liability caps, and notice addresses require counsel approval before production.</strong></p><h2>1. Eligibility and authority</h2><p>The person registering represents that they can bind the named business and will provide accurate account information.</p><h2>2. Service scope</h2><p>Stoqenta provides inventory and stock-intelligence tools. The current MVP is not a full POS, tax-invoice, checkout, accounting, medical-advice, or regulatory-compliance service. Recommendations require business review and do not automatically place orders.</p><h2>3. Account responsibility</h2><p>Customers control authorized users, roles, devices, passwords, local pending movements, and the legality/accuracy of submitted business data. Credentials must not be shared insecurely. Suspected compromise must be reported promptly.</p><h2>4. Acceptable use</h2><p>Users must not access another tenant, bypass security, disrupt the service, upload unlawful or malicious material, reverse engineer except where law permits, or use the service to violate law or third-party rights.</p><h2>5. Inventory accuracy</h2><p>Stoqenta records submitted movements and calculates balances, but physical counts, receiving errors, offline conflicts, device use, and user input can create discrepancies. Businesses must review warnings, perform counts, and resolve discrepancies. The service does not guarantee that recorded inventory equals physical inventory.</p><h2>6. Trial, subscription, and notice period</h2><p>One Stoqenta subscription applies: 30 days free after registration, followed by ₹999 per month. If payment is not completed when due, a seven-day notice period applies. Inventory records remain stored and viewable; inventory-changing actions may be restricted after the notice period until payment is completed.</p><h2>7. Customer data and licence</h2><p>Customers retain rights in their business data and grant Stoqenta the limited rights needed to host, process, secure, back up, and transmit it to provide the service.</p><h2>8. Suspension and termination</h2><p>Access may be restricted for security threats, unlawful use, material breach, or non-payment after the seven-day notice period. Account export/deletion follows the Account and Data Information page and applicable law.</p><h2>9. Disclaimers and liability</h2><p>The service is provided subject to the warranties and remedies in the final production agreement. Forecasts and recommendations are decision support, not guarantees. Final exclusions and liability limits require jurisdiction-specific legal review.</p>'),
            'refund-cancellation'=>array('eyebrow'=>'Legal · Draft for review','title'=>'Refund and Cancellation Policy','intro'=>'Clear cancellation rules for Stoqenta’s single monthly subscription.','body'=>'<h2>Free trial</h2><p>Every newly registered business receives 30 days free. Registration does not create a subscription charge during the trial.</p><h2>Monthly subscription</h2><p>After the trial, continued inventory updates cost ₹999 per month through Razorpay. If payment is missed, a seven-day notice period applies before inventory-changing actions are restricted.</p><h2>Cancellation</h2><p>Customers can cancel future renewal through account settings or support. Cancellation ordinarily takes effect at the end of the paid period unless law or the final checkout terms require otherwise.</p><h2>Refunds</h2><p>Final refund eligibility, partial-period treatment, duplicate or incorrect charge handling, taxes, payment-provider timelines, and statutory consumer rights will be presented before live payment activation. Nothing in the final policy limits non-waivable rights.</p><h2>Data after cancellation or non-payment</h2><p>Inventory records remain stored and viewable after the notice period. Cancellation of renewal and deletion of account data are separate actions. See Account and Data Information for export, retention, and deletion handling.</p>'),
            'account-data'=>array('eyebrow'=>'Trust centre','title'=>'Account and Data Information','intro'=>'Understand how to access, export, correct, and close a Stoqenta account.','body'=>'<h2>Access and correction</h2><p>Owners can manage business users and core business details through supported account settings. Requests for information that cannot yet be self-served can be sent to privacy@stoqenta.com.</p><h2>Data export</h2><p>Before production launch, Stoqenta will define export formats for products, inventory balances, movement ledger, receipts, suppliers, and account records. Large or security-sensitive exports may require identity and owner-authority verification.</p><h2>Account closure and deletion</h2><p>Only an authorized owner can request organization closure. Stoqenta may retain information needed for movement/audit integrity, security, fraud prevention, disputes, backups, and legal obligations. Where deletion applies, active data will be removed or de-identified and backup copies will expire according to the documented retention schedule.</p><h2>Mobile pending data</h2><p>Offline or Rush Mode movements may remain only on a device until synchronized. Users will be warned before logout when supported pending data exists. Owners should synchronize or review devices before closure.</p><h2>Request process</h2><ol><li>Contact privacy@stoqenta.com from the registered owner email.</li><li>Identify the organization and request type.</li><li>Complete reasonable identity/authority verification.</li><li>Stoqenta confirms the outcome, lawful limitations, and expected timeline.</li></ol><div class="stq-note"><strong>Production requirement</strong><p>Final response timelines, grievance escalation, retention periods, and the legal entity/contact details must be approved and published before launch.</p></div>'),
        );
    }
}
