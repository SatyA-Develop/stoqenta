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
        add_action('template_redirect', array($this, 'google_site_verification'), 0);
        add_filter('show_admin_bar', array($this, 'hide_admin_bar_on_site'));
        add_filter('template_include', array($this, 'marketing_template'), 99);
        add_filter('pre_get_document_title', array($this, 'document_title'), 99);
        add_action('wp_head', array($this, 'seo_head'), 1);
        add_filter('robots_txt', array($this, 'robots_txt'), 10, 2);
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
        $seo = $this->current_seo();
        return $seo['title'] ?? $title;
    }

    public function seo_head(): void
    {
        $seo = $this->current_seo();
        if (empty($seo)) {
            return;
        }

        $canonical = $this->canonical_url();
        $image = plugins_url('assets/stoqenta-icon.png', STOQENTA_PLUGIN_FILE);
        $title = (string) $seo['title'];
        $description = (string) $seo['description'];

        echo "\n<!-- Stoqenta SEO + AEO -->\n";
        printf("<meta name=\"description\" content=\"%s\">\n", esc_attr($description));
        printf("<meta name=\"robots\" content=\"%s\">\n", esc_attr('index, follow, max-image-preview:large'));
        printf("<meta name=\"theme-color\" content=\"%s\">\n", esc_attr('#2563eb'));
        printf("<link rel=\"canonical\" href=\"%s\">\n", esc_url($canonical));
        printf("<meta property=\"og:type\" content=\"%s\">\n", is_front_page() ? 'website' : 'article');
        printf("<meta property=\"og:locale\" content=\"%s\">\n", esc_attr('en_IN'));
        printf("<meta property=\"og:site_name\" content=\"%s\">\n", esc_attr('Stoqenta'));
        printf("<meta property=\"og:title\" content=\"%s\">\n", esc_attr($title));
        printf("<meta property=\"og:description\" content=\"%s\">\n", esc_attr($description));
        printf("<meta property=\"og:url\" content=\"%s\">\n", esc_url($canonical));
        printf("<meta property=\"og:image\" content=\"%s\">\n", esc_url($image));
        printf("<meta name=\"twitter:card\" content=\"%s\">\n", esc_attr('summary_large_image'));
        printf("<meta name=\"twitter:title\" content=\"%s\">\n", esc_attr($title));
        printf("<meta name=\"twitter:description\" content=\"%s\">\n", esc_attr($description));
        printf("<meta name=\"twitter:image\" content=\"%s\">\n", esc_url($image));

        foreach ($this->schema_graph($title, $description, $canonical, $image) as $schema) {
            $json = wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (is_string($json)) {
                printf("<script type=\"application/ld+json\">%s</script>\n", $json);
            }
        }
        echo "<!-- /Stoqenta SEO + AEO -->\n";
    }

    public function robots_txt(string $output, bool $public): string
    {
        $sitemap = 'Sitemap: ' . home_url('/wp-sitemap.xml');
        return str_contains($output, $sitemap) ? $output : rtrim($output) . "\n\n" . $sitemap . "\n";
    }

    public function google_site_verification(): void
    {
        $path = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $path = (string) parse_url($path, PHP_URL_PATH);

        if ($path !== '/google8791cf6bbe992852.html') {
            return;
        }

        status_header(200);
        header('Content-Type: text/html; charset=UTF-8');
        echo 'google-site-verification: google8791cf6bbe992852.html';
        exit;
    }

    private function current_seo(): array
    {
        if (is_front_page()) {
            return $this->seo_pages()['home'];
        }

        $slug = $this->current_slug();
        $pages = $this->seo_pages();
        return $slug !== '' && isset($pages[$slug]) ? $pages[$slug] : array();
    }

    private function current_slug(): string
    {
        $object = get_queried_object();
        return isset($object->post_name) ? (string) $object->post_name : '';
    }

    private function canonical_url(): string
    {
        if (is_front_page()) {
            return home_url('/');
        }

        $link = get_permalink();
        return is_string($link) ? $link : home_url('/');
    }

    private function seo_pages(): array
    {
        return array(
            'home' => array(
                'title' => 'Stoqenta — Inventory Management Software for Retail Stores',
                'description' => 'Stoqenta helps retail stores manage stock with barcode scanning, stock in, sell workflows, udhari, supplier records, smart notices, web, Android and Windows access.',
            ),
            'register' => array(
                'title' => 'Create your Stoqenta account — ₹1 for 21 days',
                'description' => 'Register your business, create your first store and start using Stoqenta inventory management for ₹1 during the first 21 days.',
            ),
            'login' => array(
                'title' => 'Stoqenta Login — Web Inventory App',
                'description' => 'Log in to Stoqenta to manage store inventory, scan products, review stock movement, check subscription status and continue Razorpay checkout.',
            ),
            'about' => array(
                'title' => 'About Stoqenta — Inventory Intelligence for Shops',
                'description' => 'Learn Stoqenta’s mission to make inventory, stock decisions and daily retail operations simpler for Indian business owners.',
            ),
            'features' => array(
                'title' => 'Stoqenta Features — Barcode, Stock, Udhari and Reports',
                'description' => 'Explore Stoqenta features including barcode scanning, stock in, sell, udhari, supplier management, multilingual UI, reports and offline-ready mobile work.',
            ),
            'industries' => array(
                'title' => 'Stoqenta for Retail Industries — Pharmacy, Grocery, Apparel and More',
                'description' => 'See how Stoqenta supports store categories such as grocery, pharmacy, apparel, electronics and local retail with flexible inventory workflows.',
            ),
            'pricing' => array(
                'title' => 'Stoqenta Pricing — ₹1 Trial, ₹499 Monthly or ₹4,999 Yearly',
                'description' => 'Start Stoqenta for ₹1 during the first 21 days, then choose ₹499 monthly or ₹4,999 yearly billing through secure Razorpay checkout.',
            ),
            'faq' => array(
                'title' => 'Stoqenta FAQ — Inventory App Questions Answered',
                'description' => 'Answers about Stoqenta registration, barcode scanners, offline use, data storage, payment, udhari and supported devices.',
            ),
            'contact' => array(
                'title' => 'Contact Stoqenta — Product, Support and Privacy Help',
                'description' => 'Contact Stoqenta for product questions, support, privacy requests, account help and early access enquiries.',
            ),
            'privacy-policy' => array(
                'title' => 'Stoqenta Privacy Policy — Data Storage and Account Privacy',
                'description' => 'Read how Stoqenta handles business account data, products, stock movements, device data, payment-provider records and privacy requests.',
            ),
            'terms' => array(
                'title' => 'Stoqenta Terms and Conditions',
                'description' => 'Read the Stoqenta terms covering account use, subscription access, inventory accuracy, acceptable use, payment and service limitations.',
            ),
            'refund-cancellation' => array(
                'title' => 'Stoqenta Refund and Cancellation Policy',
                'description' => 'Understand Stoqenta’s ₹1 intro access, monthly and yearly subscription cancellation, refund review process and payment notice period.',
            ),
            'shipping-delivery' => array(
                'title' => 'Stoqenta Shipping and Delivery Policy — Digital Software Access',
                'description' => 'Stoqenta is delivered digitally through website login and app downloads. Learn delivery timelines for account access and software downloads.',
            ),
            'account-data' => array(
                'title' => 'Stoqenta Account and Data Information',
                'description' => 'Learn where Stoqenta stores business data, how account data is separated, and how export, correction and closure requests are handled.',
            ),
        );
    }

    private function schema_graph(string $title, string $description, string $canonical, string $image): array
    {
        $site = home_url('/');
        $schemas = array(
            array(
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                '@id' => $site . '#organization',
                'name' => 'Stoqenta',
                'legalName' => 'Stoqenta',
                'url' => $site,
                'logo' => plugins_url('assets/stoqenta-logo.png', STOQENTA_PLUGIN_FILE),
                'founder' => array(
                    '@type' => 'Person',
                    'name' => 'SATYABRATA Dash',
                ),
                'address' => array(
                    '@type' => 'PostalAddress',
                    'streetAddress' => '15, Hindolkothi, Tulasipur',
                    'addressLocality' => 'Cuttack',
                    'addressRegion' => 'Odisha',
                    'postalCode' => '753008',
                    'addressCountry' => 'IN',
                ),
                'contactPoint' => array(
                    array(
                        '@type' => 'ContactPoint',
                        'contactType' => 'customer support',
                        'email' => 'support@stoqenta.com',
                        'telephone' => '+916370419323',
                        'areaServed' => 'IN',
                        'availableLanguage' => array('English', 'Hindi', 'Odia', 'Telugu', 'Bengali'),
                    ),
                ),
            ),
            array(
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                '@id' => $site . '#website',
                'name' => 'Stoqenta',
                'url' => $site,
                'publisher' => array('@id' => $site . '#organization'),
                'inLanguage' => 'en-IN',
            ),
            array(
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                '@id' => $site . '#software',
                'name' => 'Stoqenta',
                'description' => $description,
                'url' => $site,
                'image' => $image,
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web, Android, Windows',
                'featureList' => array(
                    'Barcode and QR stock scanning',
                    'Stock in and sell workflows',
                    'Udhari and customer credit tracking',
                    'Supplier and purchase management',
                    'Profit, stock movement and daily reports',
                    'WhatsApp and SMS reminder readiness',
                    'Offline-first Android stock movement sync',
                ),
                'audience' => array(
                    '@type' => 'Audience',
                    'audienceType' => 'Retail store owners in India',
                ),
                'offers' => array(
                    array(
                        '@type' => 'Offer',
                        'name' => 'Stoqenta monthly subscription',
                        'price' => '499',
                        'priceCurrency' => 'INR',
                        'description' => '₹1 for the first 21 days, then ₹499 per month.',
                        'availability' => 'https://schema.org/InStock',
                    ),
                    array(
                        '@type' => 'Offer',
                        'name' => 'Stoqenta yearly subscription',
                        'price' => '4999',
                        'priceCurrency' => 'INR',
                        'description' => '₹1 for the first 21 days, then ₹4,999 per year.',
                        'availability' => 'https://schema.org/InStock',
                    ),
                ),
            ),
            array(
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                '@id' => $canonical . '#webpage',
                'url' => $canonical,
                'name' => $title,
                'description' => $description,
                'isPartOf' => array('@id' => $site . '#website'),
                'about' => array('@id' => $site . '#software'),
                'primaryImageOfPage' => array('@type' => 'ImageObject', 'url' => $image),
                'inLanguage' => 'en-IN',
            ),
        );

        if (is_front_page() || is_page('faq')) {
            $schemas[] = $this->faq_schema();
        }

        if (! is_front_page()) {
            $schemas[] = $this->breadcrumb_schema($title, $canonical);
        }

        return $schemas;
    }

    private function faq_schema(): array
    {
        $questions = array(
            'Can I register and use Stoqenta without assistance?' => 'Yes. Website and Android registration create the owner account, business, first store and ₹1 intro access without manual WordPress admin work.',
            'Can I buy Stoqenta from the website?' => 'Yes. Start for ₹1 during the first 21 days. After the intro period, choose monthly or yearly billing and complete secure Razorpay checkout from the logged-in billing card.',
            'Will a barcode scanner work with Stoqenta?' => 'Yes. Standard USB, Bluetooth and USB-OTG scanners using HID keyboard mode work alongside Android phone-camera barcode scanning.',
            'What happens if the internet stops?' => 'Supported Android stock movements can continue locally and synchronize when connectivity returns, with pending and synced states shown in the app.',
            'Where is my store data stored?' => 'Business accounts, products, barcodes, stock movements, udhari records and subscription status are stored in the Stoqenta WordPress/MySQL database on the stoqenta.com hosting server.',
            'How is payment handled?' => 'Razorpay handles subscription checkout. Stoqenta stores subscription status and identifiers needed for access, but does not store card details.',
        );

        $entities = array();
        foreach ($questions as $question => $answer) {
            $entities[] = array(
                '@type' => 'Question',
                'name' => $question,
                'acceptedAnswer' => array(
                    '@type' => 'Answer',
                    'text' => $answer,
                ),
            );
        }

        return array(
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $entities,
        );
    }

    private function breadcrumb_schema(string $title, string $canonical): array
    {
        return array(
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array(
                array(
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Home',
                    'item' => home_url('/'),
                ),
                array(
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => $title,
                    'item' => $canonical,
                ),
            ),
        );
    }

    public function assets(): void
    {
        if (! is_front_page() && !is_page(array('register','login','about','features','industries','pricing','faq','contact','privacy-policy','terms','refund-cancellation','shipping-delivery','account-data'))) {
            return;
        }
        wp_enqueue_style('stoqenta-marketing', plugins_url('assets/marketing.css', STOQENTA_PLUGIN_FILE), array(), STOQENTA_VERSION);
        if (is_page(array('register','login'))) wp_enqueue_style('stoqenta-auth',plugins_url('assets/auth.css',STOQENTA_PLUGIN_FILE),array('stoqenta-marketing'),STOQENTA_VERSION);
        if (is_page(array('about','features','industries','pricing','faq','contact','privacy-policy','terms','refund-cancellation','shipping-delivery','account-data'))) wp_enqueue_style('stoqenta-content',plugins_url('assets/content-pages.css',STOQENTA_PLUGIN_FILE),array('stoqenta-marketing'),STOQENTA_VERSION);
        wp_enqueue_style('stoqenta-responsive-fixes', plugins_url('assets/responsive-fixes.css', STOQENTA_PLUGIN_FILE), array('stoqenta-marketing'), STOQENTA_VERSION);
        if (is_page('register')) {
            wp_enqueue_script('stoqenta-registration',plugins_url('assets/registration.js',STOQENTA_PLUGIN_FILE),array(),STOQENTA_VERSION,true);
            wp_localize_script('stoqenta-registration','stoqentaRegistration',array('api'=>esc_url_raw(rest_url('stoqenta/v1/')),'login'=>home_url('/login/')));
        }
    }

    public function hide_admin_bar_on_site(bool $show): bool
    {
        return $this->is_stoqenta_public_page() ? false : $show;
    }

    private function is_stoqenta_public_page(): bool
    {
        return is_front_page() || is_page(array('register','login','about','features','industries','pricing','faq','contact','privacy-policy','terms','refund-cancellation','shipping-delivery','account-data'));
    }

    public function render(): string
    {
        $logo = esc_url(plugins_url('assets/stoqenta-logo.png', STOQENTA_PLUGIN_FILE));
        $icon = esc_url(plugins_url('assets/stoqenta-icon.png', STOQENTA_PLUGIN_FILE));
        $app = esc_url(home_url('/register/'));
        $login = esc_url(home_url('/login/'));
        $android = esc_url(plugins_url('downloads/Stoqenta-0.5.20.apk', STOQENTA_PLUGIN_FILE));
        $windows = esc_url(plugins_url('downloads/Stoqenta-Setup-0.4.3.exe', STOQENTA_PLUGIN_FILE));
        ob_start(); ?>
        <div class="stq-site">
            <nav class="stq-site-nav">
                <a class="stq-site-brand" href="<?php echo esc_url(home_url('/')); ?>"><img src="<?php echo $logo; ?>" alt="Stoqenta"></a>
                <input class="stq-menu-toggle" id="stq-menu-toggle" type="checkbox" aria-label="Open navigation menu">
                <label class="stq-menu-button" for="stq-menu-toggle" aria-hidden="true"><span></span><span></span><span></span></label>
                <label class="stq-menu-scrim" for="stq-menu-toggle" aria-hidden="true"></label>
                <div class="stq-site-links"><a href="#features">Features</a><a href="#growth">Growth tools</a><a href="#platforms">Platforms</a><a href="#pricing">Pricing</a><a href="<?php echo esc_url(home_url('/about/')); ?>">About</a><a href="<?php echo esc_url(home_url('/faq/')); ?>">Help</a><a class="stq-mobile-download-link" href="<?php echo $android; ?>">Download Android ↓</a><a class="stq-mobile-download-link" href="<?php echo $windows; ?>">Download Windows ↓</a></div>
                <div class="stq-site-actions"><a class="stq-link-button" href="<?php echo $android; ?>">Download Android</a><a class="stq-link-button" href="<?php echo $login; ?>">Log in</a><a class="stq-site-button" href="<?php echo $app; ?>">Start ₹1 for 21 days</a></div>
            </nav>
            <main>
                <aside class="stq-release-notice"><input class="stq-release-toggle" id="stq-release-toggle" type="checkbox" aria-label="Close new releases popup"><div class="stq-release-card"><label class="stq-release-close" for="stq-release-toggle" aria-label="Close new releases popup">×</label><strong>New releases</strong><span>Android 0.5.15 is available now. Windows 0.4.3 is available now; iOS and macOS follow after Apple signing.</span><a href="<?php echo $android; ?>">Android ↓</a><a href="<?php echo $windows; ?>">Windows ↓</a></div></aside>
                <section class="stq-hero">
                    <div class="stq-hero-copy">
                        <span class="stq-eyebrow"><i></i> Inventory intelligence for modern retail</span>
                        <h1>Smart inventory.<br><em>Smarter decisions.</em></h1>
                        <p>Track every stock movement, spot shortages early, manage udhari, and keep every kind of business hassle-free from one beautifully simple workspace.</p>
                        <div class="stq-hero-actions"><a class="stq-site-button stq-large" href="<?php echo $app; ?>">Start ₹1 for 21 days <span>→</span></a><a class="stq-text-link" href="<?php echo $android; ?>">Download Android <span>↓</span></a><a class="stq-text-link" href="#how-it-works">See how it works <span>↘</span></a></div>
                        <div class="stq-trust-row"><span>✓ No credit card required</span><span>✓ Set up in minutes</span><span>✓ Built for every business</span></div>
                    </div>
                    <div class="stq-hero-visual">
                        <div class="stq-orbit"></div><img class="stq-hero-icon" src="<?php echo $icon; ?>" alt="">
                        <div class="stq-float stq-float-one"><span>Low stock</span><strong>8 products</strong><small>Needs attention</small></div>
                        <div class="stq-float stq-float-two"><span>Stock health</span><strong>92%</strong><div class="stq-mini-bar"><i></i></div></div>
                        <div class="stq-float stq-float-three"><b>↑ 18%</b><span>Faster decisions</span></div>
                    </div>
                </section>
                <section class="stq-proof"><p>One intelligent inventory platform for</p><div><span>PHARMACY</span><span>GROCERY</span><span>APPAREL</span><span>ELECTRONICS</span><span>RETAIL</span></div></section>
                <section class="stq-simple-suite">
                    <div class="stq-section-heading"><span class="stq-kicker">Easy like a billing app</span><h2>Made simple for real shop owners.</h2><p>Stoqenta keeps the daily screen clean: register, scan, update stock, sell, and see what needs attention next.</p></div>
                    <div class="stq-suite-grid">
                        <article><b>01</b><h3>Quick setup</h3><p>Owner registration creates the business, first store, category and ₹1 / 21-day intro without WordPress admin work.</p></article>
                        <article><b>02</b><h3>Barcode-ready counter</h3><p>Phone camera, USB, Bluetooth and USB-OTG scanners can identify products and keep the scan flow moving.</p></article>
                        <article><b>03</b><h3>Inventory dashboard</h3><p>Remaining stock, stock in, stock sold, date-wise activity and product ledger stay visible without messy scrolling.</p></article>
                        <article><b>04</b><h3>Smart notices</h3><p>Morning stock summaries, fast-selling items, low-stock risks and mismatch warnings help owners decide what to buy.</p></article>
                    </div>
                </section>
                <section id="features" class="stq-section">
                    <div class="stq-section-heading"><span class="stq-kicker">Everything in control</span><h2>From shelf to supplier,<br>nothing gets missed.</h2><p>Simple daily workflows backed by clear, trustworthy inventory intelligence.</p></div>
                    <div class="stq-feature-grid">
                        <article class="stq-feature stq-feature-primary"><div class="stq-feature-icon">⌁</div><h3>Scan. Record. Done.</h3><p>Use a phone camera, barcode scanner, SKU, or search. Stock changes only after your team confirms the movement.</p><div class="stq-scan-demo"><span></span><i></i><small>Product identified</small></div></article>
                        <article class="stq-feature"><div class="stq-feature-icon">↗</div><h3>Know before you run out</h3><p>Clear low-stock and out-of-stock signals help your team act before sales are missed.</p><div class="stq-alert-row"><span>Out of stock</span><b>5</b></div><div class="stq-alert-row amber"><span>Running low</span><b>8</b></div></article>
                        <article class="stq-feature"><div class="stq-feature-icon">≋</div><h3>Every movement, accountable</h3><p>Stock in, sale, return, damage, loss, and adjustment—all preserved in a reliable audit trail.</p><ul><li><i class="green"></i>Stock received <b>+24</b></li><li><i class="blue"></i>Sale recorded <b>−3</b></li><li><i class="purple"></i>Return <b>+1</b></li></ul></article>
                    </div>
                </section>
                <section class="stq-operations">
                    <div class="stq-operations-copy"><span class="stq-kicker">Built for the counter</span><h2>Fast enough for rush hour.<br>Clear enough for everyone.</h2><p>Receive a carton, sell individual units, connect more than one barcode to the same product, and continue scanning without breaking the flow.</p><div class="stq-check-list"><span><b>01</b><i><strong>Identify instantly</strong>Camera, SKU, search, USB or Bluetooth HID scanner.</i></span><span><b>02</b><i><strong>Work continuously</strong>Repeated scans increase quantity; a new barcode moves to the next item.</i></span><span><b>03</b><i><strong>Understand every change</strong>Date, product, quantity and resulting balance stay visible in the ledger.</i></span></div></div>
                    <div class="stq-workflow-card"><div class="stq-workflow-top"><span>LIVE STOCK FLOW</span><em>● Synced</em></div><h3>Today at your store</h3><div class="stq-workflow-row"><i class="in">+</i><div><strong>Stock received</strong><small>Premium biscuits · 2 cartons</small></div><b>+40</b></div><div class="stq-workflow-row"><i class="out">−</i><div><strong>Items sold</strong><small>Premium biscuits · 4 scans</small></div><b>−4</b></div><div class="stq-balance"><span>Current balance</span><strong>36 units</strong></div></div>
                </section>
                <section id="growth" class="stq-growth-suite"><div><span class="stq-kicker">Customer growth tools</span><h2>Inventory, udhari, reminders and language support together.</h2><p>Stoqenta is being shaped for real Indian retail counters where owners need fast stock updates, credit tracking, and simple local-language guidance.</p></div><div class="stq-growth-grid"><article><b>✉</b><h3>WhatsApp & SMS notices</h3><p>Send low-stock reminders, udhari follow-ups, payment notices, purchase lists and morning stock summaries through connected messaging gateways. Manual sharing and gateway-based automation are planned separately so owners stay in control.</p></article><article><b>₹</b><h3>Udhari manager</h3><p>Maintain a customer credit ledger with amount given on credit, partial payments, due dates, pending balance, and reminder notes. This is designed for local shops that still sell on trust.</p></article><article><b>अ</b><h3>Translate the app</h3><p>Language options are prepared for English, Hindi, Odia, Telugu, Bengali, Tamil, Kannada, Marathi and Gujarati so less-technical users can work in the language they understand.</p></article></div></section>
                <section id="industries" class="stq-industries"><div><span class="stq-kicker">Made for your business</span><h2>One platform.<br>Built around your store.</h2><p>Fields, alerts, onboarding, and insights adapt to the way your industry manages stock.</p></div><div class="stq-industry-list"><span>Medical & pharmacy <b>Batch · Expiry · Generic</b></span><span>Clothing & footwear <b>Size · Color · Variant</b></span><span>Grocery & food <b>Unit · Weight · Expiry</b></span><span>Electronics <b>Model · Serial · Warranty</b></span></div></section>
                <section id="platforms" class="stq-section stq-platforms"><div class="stq-section-heading"><span class="stq-kicker">Work from anywhere</span><h2>One store. Every screen.</h2><p>Your business account and inventory stay connected across the web, Android and Windows.</p></div><div class="stq-platform-grid"><article><span>WEB</span><h3>Full browser workspace</h3><p>Register, log in, review the dashboard and manage stock without exposing WordPress administration.</p><a href="<?php echo $login; ?>">Open web app →</a></article><article><span>ANDROID</span><h3>Scan from the shop floor</h3><p>Use the phone camera or a Bluetooth/USB-OTG barcode scanner, with offline-ready movement capture.</p><a href="<?php echo $android; ?>">Download Android →</a></article><article><span>WINDOWS</span><h3>Made for the counter</h3><p>Use a keyboard-wedge USB scanner and keep daily receiving and selling close at hand.</p><a href="<?php echo $windows; ?>">Download Windows →</a></article></div><p class="stq-platform-note">iPhone and macOS releases will be offered after Apple signing and store-distribution requirements are completed.</p></section>
                <section id="how-it-works" class="stq-steps"><span class="stq-kicker">A clearer way to work</span><h2>Track. Understand. Act.</h2><div><article><b>01</b><h3>Record movement</h3><p>Your team confirms stock in or stock out in seconds.</p></article><article><b>02</b><h3>Understand stock</h3><p>Stoqenta turns movements into live inventory status.</p></article><article><b>03</b><h3>Know what is next</h3><p>See what needs attention and prepare the next order.</p></article></div></section>
                <section class="stq-intelligence"><div><span class="stq-kicker">Inventory intelligence</span><h2>Not just numbers.<br>Next actions.</h2><p>Clear notices explain what is selling, what is running low and where an inventory mismatch may have occurred.</p><ul><li><b>Best sellers</b><span>See which products move fastest.</span></li><li><b>Restock risks</b><span>Prioritize products likely to run out.</span></li><li><b>Daily summaries</b><span>Review stock received, sold and remaining.</span></li><li><b>Discrepancy signals</b><span>Spot when sales exceed the recorded balance.</span></li></ul></div><aside><span>MORNING BRIEF</span><h3>3 things need attention</h3><div><b>01</b><p><strong>Restock drinking water</strong><small>Estimated 1 day remaining</small></p></div><div><b>02</b><p><strong>Biscuits are selling faster</strong><small>18% above the recent average</small></p></div><div><b>03</b><p><strong>Review one stock mismatch</strong><small>2 more units sold than recorded</small></p></div></aside></section>
                <section class="stq-trust"><div class="stq-section-heading"><span class="stq-kicker">Designed for trust</span><h2>Your records stay understandable.</h2></div><div><article><b>↻</b><h3>Offline continuity</h3><p>Supported mobile movements can be kept locally and synchronized when connectivity returns.</p></article><article><b>⌁</b><h3>Movement history</h3><p>Every confirmed stock change records the product, quantity, time and updated balance.</p></article><article><b>◉</b><h3>Business separation</h3><p>Organization and store access are scoped so owners work only with their authorized business data.</p></article><article><b>◇</b><h3>Secure payment</h3><p>Subscription checkout is handled by Razorpay; Stoqenta does not store card details.</p></article></div></section>
                <section class="stq-data-storage"><div><span class="stq-kicker">Data storage</span><h2>Where your store data is kept.</h2><p>Business accounts, products, stock movements, udhari records, subscription status and audit history are stored in the Stoqenta WordPress/MySQL database on the stoqenta.com hosting server. Data is separated by business and store, protected by authenticated sessions, and served over HTTPS. Android may temporarily keep pending offline stock movements in local device storage until internet returns and synchronization completes.</p></div></section>
                <section id="pricing" class="stq-home-pricing"><div><span class="stq-kicker">Simple pricing</span><h2>Less than common billing plans.<br>Everything in one plan.</h2><p>Start with your real store and products for ₹1 during the first 21 days. After that, choose monthly or save more with yearly billing.</p><div class="stq-pricing-toggle"><input id="stq-plan-monthly" name="stq-plan-cycle" type="radio" checked><input id="stq-plan-yearly" name="stq-plan-cycle" type="radio"><div class="stq-price-switch" role="tablist" aria-label="Choose billing cycle"><label class="stq-price-tab stq-monthly-tab" for="stq-plan-monthly" role="tab">Monthly</label><label class="stq-price-tab stq-yearly-tab" for="stq-plan-yearly" role="tab">Yearly · save ₹989</label></div><div class="stq-price-options"><article class="stq-monthly-plan"><b>Monthly</b><strong>₹499</strong><span>per month after intro</span></article><article class="recommended stq-yearly-plan"><em>Best value</em><b>Yearly</b><strong>₹4,999</strong><span>per year · effectively ₹417/month</span></article></div></div><ul><li>✓ Complete web, Android and Windows access</li><li>✓ Barcode, QR and hardware-scanner workflows</li><li>✓ Stock in, sell, return, damage and adjustment history</li><li>✓ Daily dashboard, movement ledger and AI stock notices</li><li>✓ Offline-ready Android operations with later sync</li><li>✓ 7-day payment notice period</li><li>✓ Yearly option at ₹4,999/year</li></ul><div class="stq-pricing-actions"><a class="stq-site-button stq-large" href="<?php echo $app; ?>">Start ₹1 for 21 days →</a><a class="stq-text-link" href="<?php echo $login; ?>">Already registered? Log in to pay</a></div><small>The first 21 days are ₹1. When regular payment becomes due, complete secure Razorpay checkout from your account.</small></div><aside><span>YOUR FIRST 28 DAYS</span><ol><li><b>Day 1</b><p><strong>Create your business</strong><small>Activate the ₹1 intro period and use every included feature.</small></p></li><li><b>Day 21</b><p><strong>Intro period ends</strong><small>Choose monthly ₹499 or yearly ₹4,999.</small></p></li><li><b>Days 22-28</b><p><strong>Payment notice period</strong><small>Clear reminders while inventory updates remain available.</small></p></li></ol></aside></section>
                <section class="stq-home-faq"><div><span class="stq-kicker">Questions, answered</span><h2>Know exactly what you are getting.</h2><a href="<?php echo esc_url(home_url('/faq/')); ?>">View all questions →</a></div><div><details open><summary>Can I register and log in on the website?</summary><p>Yes. Registration creates your owner account, business and first store. You can then log in to the frontend inventory application without seeing WordPress administration.</p></details><details><summary>Can I purchase directly from the website?</summary><p>Yes. Start with ₹1 intro access. When your ₹1 / 21-day intro ends, log in and continue to secure Razorpay subscription checkout from your billing card.</p></details><details><summary>Will a barcode scanner work?</summary><p>Yes. Standard USB, Bluetooth and USB-OTG scanners using HID keyboard mode work alongside phone-camera scanning.</p></details><details><summary>What happens if the internet stops?</summary><p>Supported Android movements continue locally and synchronize after connectivity returns. The interface clearly shows pending and synchronized states.</p></details></div></section>
                <section class="stq-final-cta"><img src="<?php echo $icon; ?>" alt=""><div><span>Ready to know what your store needs next?</span><h2>Make inventory your advantage.</h2></div><a class="stq-site-button stq-large" href="<?php echo $app; ?>">Start ₹1 for 21 days →</a></section>
            </main>
            <?php echo $this->footer($logo); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
        <?php return (string) ob_get_clean();
    }

    public function register_page(): string
    {
        $logo=esc_url(plugins_url('assets/stoqenta-logo.png',STOQENTA_PLUGIN_FILE));
        ob_start(); ?>
        <main class="stq-auth-page"><a href="<?php echo esc_url(home_url('/')); ?>" class="stq-auth-logo"><img src="<?php echo $logo; ?>" alt="Stoqenta"></a><section class="stq-auth-card stq-register-card"><div class="stq-auth-intro"><span>START YOUR 21-DAY INTRO OFFER</span><h1>Create your Stoqenta business</h1><p>One simple plan: ₹1 for the first 21 days, then ₹499/month or ₹4,999/year.</p></div><div id="stq-register-message" class="stq-auth-message" hidden></div><form id="stq-register-form" class="stq-register-grid"><label>Owner name<input name="owner_name" required autocomplete="name"></label><label>Business name<input name="business_name" required></label><label>Main store name<input name="store_name" required></label><label>Email address<input name="email" type="email" required autocomplete="email"></label><label>Mobile number<input name="mobile" type="tel" autocomplete="tel"></label><label>Password<input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters with letters and numbers</small></label><label>Confirm password<input name="confirm_password" type="password" minlength="10" required autocomplete="new-password"></label><label>Business category<select name="business_category_id" id="stq-register-category" required><option value="">Loading categories…</option></select></label><label>Country<select name="country_code"><option value="IN">India</option><option value="US">United States</option><option value="GB">United Kingdom</option><option value="AE">United Arab Emirates</option><option value="OTHER">Other</option></select></label><label class="stq-register-consent"><input name="terms_accepted" type="checkbox" value="1" required><span>I agree to the <a href="<?php echo esc_url(home_url('/terms/')); ?>" target="_blank">Terms</a> and <a href="<?php echo esc_url(home_url('/privacy-policy/')); ?>" target="_blank">Privacy Policy</a>.</span></label><button class="stq-site-button stq-register-submit" type="submit">Create my business →</button></form><p class="stq-auth-switch">Already registered? <a href="<?php echo esc_url(home_url('/login/')); ?>">Log in</a></p></section></main>
        <?php return (string)ob_get_clean();
    }

    public function login_page(): string
    {
        $logo=esc_url(plugins_url('assets/stoqenta-logo.png',STOQENTA_PLUGIN_FILE));
        ob_start(); ?>
        <main class="stq-auth-page"><a href="<?php echo esc_url(home_url('/')); ?>" class="stq-auth-logo"><img src="<?php echo $logo; ?>" alt="Stoqenta"></a><section class="stq-auth-card"><div class="stq-auth-intro"><span>WELCOME BACK</span><h1>Log in to your store</h1><p>Owners use their email. Staff use the User ID and password created by the owner.</p></div><form method="post" action="<?php echo esc_url(site_url('wp-login.php','login_post')); ?>" class="stq-login-form"><label>Email or staff User ID<input name="log" required autocomplete="username" placeholder="Owner email or staff User ID"></label><label>Password<input name="pwd" type="password" required autocomplete="current-password"></label><input type="hidden" name="redirect_to" value="<?php echo esc_url(home_url('/app/')); ?>"><label class="stq-check"><input type="checkbox" name="rememberme" value="forever"> Keep me logged in</label><button class="stq-site-button" type="submit">Log in →</button></form><p class="stq-auth-switch">New owner? <a href="<?php echo esc_url(home_url('/register/')); ?>">Create an account</a><br>Staff member? Enter your User ID above.</p></section></main>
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
            <nav class="stq-site-nav"><a class="stq-site-brand" href="<?php echo esc_url(home_url('/')); ?>"><img src="<?php echo $logo; ?>" alt="Stoqenta"></a><input class="stq-menu-toggle" id="stq-content-menu-toggle" type="checkbox" aria-label="Open navigation menu"><label class="stq-menu-button" for="stq-content-menu-toggle" aria-hidden="true"><span></span><span></span><span></span></label><label class="stq-menu-scrim" for="stq-content-menu-toggle" aria-hidden="true"></label><div class="stq-site-links"><a href="<?php echo esc_url(home_url('/features/')); ?>">Features</a><a href="<?php echo esc_url(home_url('/industries/')); ?>">Industries</a><a href="<?php echo esc_url(home_url('/pricing/')); ?>">Pricing</a><a href="<?php echo esc_url(home_url('/about/')); ?>">About</a><a href="<?php echo esc_url(home_url('/faq/')); ?>">Help</a><a class="stq-mobile-download-link" href="<?php echo esc_url(plugins_url('downloads/Stoqenta-0.5.20.apk', STOQENTA_PLUGIN_FILE)); ?>">Download Android ↓</a><a class="stq-mobile-download-link" href="<?php echo esc_url(plugins_url('downloads/Stoqenta-Setup-0.4.3.exe', STOQENTA_PLUGIN_FILE)); ?>">Download Windows ↓</a></div><div class="stq-site-actions"><a class="stq-link-button" href="<?php echo esc_url(home_url('/login/')); ?>">Log in</a><a class="stq-site-button" href="<?php echo esc_url(home_url('/register/')); ?>">Start ₹1 intro</a></div></nav>
            <header class="stq-content-hero"><span><?php echo esc_html($page['eyebrow']); ?></span><h1><?php echo esc_html($page['title']); ?></h1><p><?php echo esc_html($page['intro']); ?></p></header>
            <main class="stq-content-body"><?php echo wp_kses_post($page['body']); ?></main>
            <?php echo $this->footer($logo); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
        <?php return (string)ob_get_clean();
    }

    private function footer(string $logo): string
    {
        return '<footer class="stq-site-footer stq-full-footer"><div class="stq-footer-main"><div class="stq-footer-brand"><img src="'.$logo.'" alt="Stoqenta"><p>Smart inventory and stock intelligence for physical retail. Built for shop owners who need clear stock, udhari, reminders and daily decisions.</p><a class="stq-footer-cta" href="'.esc_url(home_url('/register/')).'">Start ₹1 intro →</a></div><div class="stq-footer-links"><div><strong>Product</strong><a href="'.esc_url(home_url('/features/')).'">Features</a><a href="'.esc_url(home_url('/industries/')).'">Industries</a><a href="'.esc_url(home_url('/pricing/')).'">Pricing</a><a href="'.esc_url(plugins_url('downloads/Stoqenta-0.5.20.apk', STOQENTA_PLUGIN_FILE)).'">Download Android</a><a href="'.esc_url(plugins_url('downloads/Stoqenta-Setup-0.4.3.exe', STOQENTA_PLUGIN_FILE)).'">Download Windows</a></div><div><strong>Company</strong><a href="'.esc_url(home_url('/about/')).'">Vision & mission</a><a href="'.esc_url(home_url('/contact/')).'">Contact</a><a href="'.esc_url(home_url('/faq/')).'">FAQ</a><a href="'.esc_url(home_url('/login/')).'">Log in</a></div><div><strong>Legal</strong><a href="'.esc_url(home_url('/privacy-policy/')).'">Privacy Policy</a><a href="'.esc_url(home_url('/terms/')).'">Terms & Conditions</a><a href="'.esc_url(home_url('/refund-cancellation/')).'">Refunds & cancellation</a><a href="'.esc_url(home_url('/shipping-delivery/')).'">Shipping & delivery</a><a href="'.esc_url(home_url('/account-data/')).'">Account & data</a></div><div><strong>Support</strong><a href="mailto:support@stoqenta.com">support@stoqenta.com</a><a href="tel:+916370419323">+91 6370419323</a><span>9:00 AM – 10:00 PM IST</span><span>15, Hindolkothi, Tulasipur, Cuttack, Odisha - 753008</span></div></div></div><div class="stq-footer-bottom"><span>© '.esc_html(gmdate('Y')).' Stoqenta. All rights reserved.</span><span>Owned by SATYABRATA Dash.</span></div></footer>';
    }

    /** @return array<string,array{eyebrow:string,title:string,intro:string,body:string}> */
    private function page_content(): array
    {
        $updated='24 August 2026';
        return array(
            'about'=>array('eyebrow'=>'Our purpose','title'=>'Business intelligence for every physical store.','intro'=>'Stoqenta exists to help shop owners and local businesses move from manual stock checking to clear, timely inventory decisions.','body'=>'<section><h2>Our vision</h2><p>A world where every business owner—regardless of size, category, or technical experience—can understand what is in stock, what is moving, and what the store will need next.</p><h2>Our mission</h2><p>Build the simplest dependable inventory-intelligence platform for physical business: fast during rush, accurate during normal work, and transparent whenever records do not match.</p><div class="stq-values"><article><h3>Speed without data loss</h3><p>Daily business work must continue through slow networks, busy counters, and device interruptions.</p></article><article><h3>Clarity over complexity</h3><p>Useful inventory signals should not require a complicated ERP interface.</p></article><article><h3>Trust through history</h3><p>Every stock change belongs in an auditable movement ledger.</p></article></div><h2>What we are building</h2><p>Stoqenta begins with inventory, barcode workflows, stock movement, shortage detection, purchasing, udhari, reminders, and category-aware operations so many kinds of businesses can work hassle-free. Forecasting and AI explain verified facts; they do not invent stock figures. Billing and full POS are future modules, not part of the current MVP.</p></section>'),
            'features'=>array('eyebrow'=>'Product','title'=>'Everything your store needs to stay ahead of stock.','intro'=>'A focused toolkit for recording movement, understanding inventory, and preparing the next purchase.','body'=>'<div class="stq-values"><article><h3>Inventory control</h3><p>Products, variants, barcodes, stock balances, and complete movement history.</p></article><article><h3>Fast stock movement</h3><p>Stock in, stock out, sale movement, returns, damage, loss, and adjustments.</p></article><article><h3>Rush Mode</h3><p>Local-first rapid scanning and safe later synchronization, delivered through the staged mobile roadmap.</p></article><article><h3>Smart reorder</h3><p>Low stock, out of stock, coverage, velocity, and deterministic reorder recommendations.</p></article><article><h3>Suppliers & purchasing</h3><p>Order lists, purchase orders, partial receiving, and supplier lead-time support.</p></article><article><h3>Udhari and customers</h3><p>Customer credit, partial payments, due dates, reminders and outstanding balance views are planned for small-store credit workflows.</p></article><article><h3>WhatsApp and SMS notices</h3><p>Operational messages can be shared manually first, then automated through connected messaging gateways.</p></article><article><h3>Multi-store visibility</h3><p>Tenant-safe organization and store access with role-based permissions.</p></article></div><div class="stq-note"><strong>Current local build</strong><p>Core tenant, product, barcode, inventory movement, self-registration, and authentication foundations are working. Other capabilities are delivered progressively and are not represented as complete until tested.</p></div>'),
            'industries'=>array('eyebrow'=>'Category-aware retail','title'=>'One platform, adapted to your business.','intro'=>'Stoqenta uses shared foundations with category-specific fields, terminology, onboarding, alerts, and insights.','body'=>'<div class="stq-values"><article><h3>Medical & pharmacy</h3><p>Batch, expiry, manufacturer, strength, dosage form, and generic-name architecture.</p></article><article><h3>Clothing & footwear</h3><p>Size, color, model, fabric, and product variants.</p></article><article><h3>Grocery & food</h3><p>Unit, weight, batch, expiry, and supplier workflows.</p></article><article><h3>Liquor retail</h3><p>Brand, bottle/case information, stock reconciliation, and configurable regulatory features.</p></article><article><h3>Electronics</h3><p>Brand, model, serial number, IMEI where applicable, and warranty fields.</p></article><article><h3>General retail</h3><p>A simplified inventory workflow for stores that do not need specialized fields.</p></article></div><p>Category capabilities are configuration—not automatic claims of legal or regulatory compliance. Each business remains responsible for applicable industry requirements.</p>'),
            'pricing'=>array('eyebrow'=>'One simple subscription','title'=>'₹1 for 21 days, then monthly or yearly pricing.','intro'=>'Every business receives the complete Stoqenta plan with monthly or yearly billing—no confusing feature tiers and a simple ₹1 intro period for the first 21 days.','body'=>'<div class="stq-pricing stq-pricing-three"><article><span>INTRO OFFER</span><h2>₹1 / 21 days</h2><p>Let owners explore the web, Android and Windows experiences with real products for the first 21 days.</p><a class="stq-site-button" href="'.esc_url(home_url('/register/')).'">Start ₹1 intro →</a></article><article><span>MONTHLY</span><h2>₹499 / month</h2><p>Pay month by month after the intro period. Good for shops that want maximum flexibility.</p><a class="stq-site-button" href="'.esc_url(home_url('/login/')).'">Choose monthly →</a></article><article><span>YEARLY · BEST VALUE</span><h2>₹4,999 / year</h2><p>Effectively about ₹417/month, saving ₹989 every year compared with monthly billing.</p><a class="stq-site-button" href="'.esc_url(home_url('/login/')).'">Choose yearly →</a></article></div><h2>Everything included</h2><div class="stq-values"><article><h3>All platforms</h3><p>Web application, Android app and Windows desktop access.</p></article><article><h3>Flexible scanning</h3><p>Phone camera, USB, Bluetooth and USB-OTG HID scanners.</p></article><article><h3>Inventory intelligence</h3><p>Live balances, movement ledger, low-stock signals and daily insights.</p></article><article><h3>Udhari manager</h3><p>Track customer credit, partial payments, due dates and pending balances.</p></article><article><h3>WhatsApp/SMS ready</h3><p>Prepare customer reminders, payment notices and stock summaries for gateway-based messaging.</p></article><article><h3>Multi-language UI</h3><p>English, Hindi, Odia, Telugu and more regional language options are part of the product direction.</p></article><article><h3>Offline-ready work</h3><p>Supported Android movements continue locally and sync when online.</p></article><article><h3>Secure business account</h3><p>Owner registration, authenticated sessions and tenant-scoped data.</p></article><article><h3>Future updates</h3><p>Update notices keep supported applications current.</p></article></div><div class="stq-note"><strong>How website purchase works</strong><p>Start the ₹1 intro period, then log in to your web dashboard when regular payment becomes due. Choose monthly or yearly billing and continue to Razorpay checkout. If payment is missed, a seven-day notice period keeps inventory updates available before restriction; existing records remain stored and viewable.</p></div>'),
            'faq'=>array('eyebrow'=>'Help','title'=>'Frequently asked questions.','intro'=>'Straight answers about starting, scanning, payment and daily inventory work.','body'=>'<div class="stq-faq"><details open><summary>Can I register and use Stoqenta without assistance?</summary><p>Yes. Website and Android registration create your owner account, business, first store, category, membership and ₹1 / 21-day intro. If a returning login has no store, the application guides the owner through store creation.</p></details><details><summary>Do I pay when I register?</summary><p>Yes. Your first 21 days cost ₹1 as an introductory access period. After the intro period, Stoqenta costs ₹499/month or ₹4,999/year. Payment is completed securely through Razorpay from your logged-in account.</p></details><details><summary>What is the seven-day payment notice period?</summary><p>If payment becomes overdue, inventory updates remain available for seven days with reminders. After that, existing records remain stored and viewable, while new inventory changes require an active subscription.</p></details><details><summary>Which devices can I use?</summary><p>Use the frontend web application in a modern browser, the Android application or the Windows desktop application. iPhone and macOS releases require Apple signing before public distribution.</p></details><details><summary>Where is my data stored?</summary><p>Business accounts, products, barcodes, stock movements, udhari records and subscription status are stored in the Stoqenta WordPress/MySQL database on the stoqenta.com hosting server. Android may temporarily keep pending offline movements on the device until synchronization completes.</p></details><details><summary>Will my barcode scanner work?</summary><p>Standard USB, Bluetooth and USB-OTG scanners operating in HID keyboard mode are supported. Configure the scanner to send Enter or Tab after each barcode. Phone-camera scanning is also available on Android.</p></details><details><summary>What happens when I scan during a sale?</summary><p>A known barcode selects its product. Repeating the same scan increases the pending quantity, while scanning a different item continues the workflow. A new barcode opens product creation with an initial quantity field.</p></details><details><summary>What happens without internet?</summary><p>Supported Android stock movements continue locally and synchronize after connectivity returns. Pending and synchronized states remain visible so the owner can understand what has reached the global account.</p></details><details><summary>Can Stoqenta send WhatsApp or SMS reminders?</summary><p>The product now includes messaging-ready workflows for low-stock alerts, udhari reminders, payment notices and daily summaries. Actual automatic delivery requires a connected messaging provider and approved templates where required.</p></details><details><summary>Can I manage udhari?</summary><p>Yes, the Udhari manager is being added as a customer credit ledger for amount due, partial payments, due dates and follow-up reminders.</p></details><details><summary>Which languages are planned?</summary><p>English is active now. Hindi, Odia, Telugu, Bengali, Tamil, Kannada, Marathi and Gujarati are listed as translation options for the next language pack.</p></details><details><summary>Is Stoqenta a tax-invoice or accounting system?</summary><p>Not currently. “Sell” records inventory leaving the store for stock intelligence; it does not yet create a tax invoice, collect a customer payment or replace accounting software.</p></details><details><summary>How is my payment handled?</summary><p>Razorpay provides the subscription checkout. Stoqenta stores the subscription status and identifier needed to manage access, but does not store your card details.</p></details><details><summary>Does Stoqenta guarantee regulatory compliance?</summary><p>No. Category-aware fields can support an operation, but every business remains responsible for the laws and industry requirements that apply to it.</p></details></div>'),
            'contact'=>array('eyebrow'=>'Contact','title'=>'Let’s talk about your store.','intro'=>'Questions, product feedback, privacy requests, account help, and subscription support are welcome.','body'=>'<div class="stq-contact"><article><h2>Product and support</h2><p>Email: <a href="mailto:support@stoqenta.com">support@stoqenta.com</a></p><p>Phone: <a href="tel:+916370419323">+91 6370419323</a></p><p>Business hours: 9:00 AM to 10:00 PM IST.</p><p>Include your registered email and business name, but never send your password, OTP, authentication token, or complete payment-card information.</p></article><article><h2>Privacy and grievance contact</h2><p>Name: SATYABRATA Dash</p><p>Email: <a href="mailto:satyabrata@stoqenta.com">satyabrata@stoqenta.com</a></p><p>Address: 15, Hindolkothi, Tulasipur, Cuttack, Odisha, India - 753008.</p><p>Identity verification may be required before account data is disclosed, corrected, exported, restricted, or deleted.</p></article></div><div class="stq-note"><strong>Legal owner</strong><p>Stoqenta is an individual-owned digital service owned by SATYABRATA Dash.</p></div>'),
            'privacy-policy'=>array('eyebrow'=>'Legal','title'=>'Privacy Policy','intro'=>'This policy explains what information Stoqenta processes, why it is used, where it is stored, and how users can contact us.','body'=>'<p><strong>Last updated: '.$updated.'.</strong></p><h2>1. Legal owner and scope</h2><p>Stoqenta is an individual-owned digital service owned by SATYABRATA Dash. Registered address: 15, Hindolkothi, Tulasipur, Cuttack, Odisha, India - 753008. This policy applies to the Stoqenta website, web application, mobile application, desktop application, and related support.</p><h2>2. Information processed</h2><ul><li>Owner and staff identity, contact, role, business, organization, and store information.</li><li>Product, barcode, supplier, inventory, stock movement, udhari/customer-credit, device, synchronization, and audit information.</li><li>Authentication/session metadata, IP address, device details, security events, support communications, and operational notices.</li><li>Subscription, billing status, payment references, and Razorpay identifiers. Payment-card data is handled by Razorpay and is not stored by Stoqenta.</li></ul><h2>3. Why information is used</h2><p>Information is used to create and secure accounts; operate tenant-scoped inventory services; synchronize devices; prevent fraud and duplicate movements; provide support; send configured operational notifications; maintain audit history; improve reliability; meet legal duties; and enforce agreements.</p><h2>4. Sharing</h2><p>Information may be shared with contracted hosting, email, monitoring, support, analytics, and payment providers only as needed for the service and under appropriate terms. Information may also be disclosed where lawfully required, to protect users and the service, or during a properly structured business transaction. Stoqenta does not sell personal data.</p><h2>5. Storage location, retention, and security</h2><p>Stoqenta stores business data in the Stoqenta WordPress/MySQL database on the stoqenta.com hosting server. Android may temporarily keep pending offline stock movements on the device until they synchronize. Payment-card data is handled by Razorpay and is not stored by Stoqenta.</p><p>After account closure, Stoqenta may retain business, audit, security, billing, and payment records for as long as required by law, dispute handling, fraud prevention, backup cycles, and legitimate service operation. Where deletion applies after a verified request, optional or no-longer-needed data will be deleted or de-identified.</p><p>Controls include tenant scoping, role checks, hashed session tokens, HTTPS/TLS, logging, backups, and restricted administrative access. No security system is guaranteed to be perfect.</p><h2>6. Rights and choices</h2><p>Users may request access, correction, export, erasure, account closure, or grievance handling where applicable, subject to identity verification and lawful retention. Notification preferences can be managed as features become available.</p><h2>7. Children</h2><p>Stoqenta is intended for business users capable of entering contracts and is not directed to children.</p><h2>8. Grievance and privacy contact</h2><p>Grievance/contact person: SATYABRATA Dash. Email: <a href="mailto:satyabrata@stoqenta.com">satyabrata@stoqenta.com</a>. Support: <a href="mailto:support@stoqenta.com">support@stoqenta.com</a>. Phone: <a href="tel:+916370419323">+91 6370419323</a>. Address: 15, Hindolkothi, Tulasipur, Cuttack, Odisha, India - 753008.</p>'),
            'terms'=>array('eyebrow'=>'Legal','title'=>'Terms and Conditions','intro'=>'These terms describe the rules for using Stoqenta’s website, web application, mobile application, desktop application, and related services.','body'=>'<p><strong>Last updated: '.$updated.'.</strong></p><h2>1. Legal owner</h2><p>Stoqenta is an individual-owned digital service owned by SATYABRATA Dash. Registered address: 15, Hindolkothi, Tulasipur, Cuttack, Odisha, India - 753008.</p><h2>2. Eligibility and authority</h2><p>The person registering represents that they can bind the named business and will provide accurate account information.</p><h2>3. Service scope</h2><p>Stoqenta provides inventory and stock-intelligence tools. The current service is not a full POS, tax-invoice, checkout, accounting, medical-advice, or regulatory-compliance service. Recommendations require business review and do not automatically place orders.</p><h2>4. Account responsibility</h2><p>Customers control authorized users, roles, devices, passwords, local pending movements, and the legality/accuracy of submitted business data. Credentials must not be shared insecurely. Suspected compromise must be reported promptly.</p><h2>5. Acceptable use</h2><p>Users must not access another tenant, bypass security, disrupt the service, upload unlawful or malicious material, reverse engineer except where law permits, or use the service to violate law or third-party rights.</p><h2>6. Inventory accuracy</h2><p>Stoqenta records submitted movements and calculates balances, but physical counts, receiving errors, offline conflicts, device use, and user input can create discrepancies. Businesses must review warnings, perform counts, and resolve discrepancies. The service does not guarantee that recorded inventory equals physical inventory.</p><h2>7. Intro access, subscription, and notice period</h2><p>One Stoqenta subscription applies: ₹1 for the first 21 days after registration, followed by ₹299 per month or ₹2,988 per year. If payment is not completed when due, a seven-day payment notice period applies. Inventory records remain stored and viewable; inventory-changing actions may be restricted after the notice period until payment is completed.</p><h2>8. Customer data and licence</h2><p>Customers retain rights in their business data and grant Stoqenta the limited rights needed to host, process, secure, back up, and transmit it to provide the service.</p><h2>9. Suspension and termination</h2><p>Access may be restricted for security threats, unlawful use, material breach, or non-payment after the seven-day notice period. Account export/deletion follows the Account and Data Information page and applicable law.</p><h2>10. Disclaimers and liability</h2><p>Forecasts, reminders, and recommendations are decision support, not guarantees. Stoqenta is provided as a digital service and is not responsible for business losses caused by incorrect entries, physical stock differences, scanner/device issues, internet outages, third-party service failures, or decisions made without physical verification, except where liability cannot lawfully be excluded.</p><h2>11. Contact</h2><p>Support: <a href="mailto:support@stoqenta.com">support@stoqenta.com</a>. Phone: <a href="tel:+916370419323">+91 6370419323</a>. Business hours: 9:00 AM to 10:00 PM IST.</p>'),
            'refund-cancellation'=>array('eyebrow'=>'Legal','title'=>'Refund and Cancellation Policy','intro'=>'Clear cancellation and refund rules for Stoqenta’s monthly or yearly digital subscription.','body'=>'<p><strong>Last updated: '.$updated.'.</strong></p><h2>Intro period</h2><p>Every newly registered business receives introductory access for ₹1 during the first 21 days. Subscription pricing applies after that intro period.</p><h2>Monthly or yearly subscription</h2><p>After the intro period, continued inventory updates cost ₹299 per month or ₹2,988 per year through Razorpay. If payment is missed, a seven-day notice period applies before inventory-changing actions are restricted.</p><h2>Cancellation</h2><p>Customers may cancel future renewal from their account where available or by emailing support@stoqenta.com from the registered owner email. Cancellation takes effect at the end of the current paid period. Access already provided for a paid period ordinarily continues until that period ends.</p><h2>Refund eligibility</h2><p>Because Stoqenta is a digital subscription service made available immediately after successful payment, completed subscription charges are ordinarily non-refundable after the paid service period begins. We will review requests involving a duplicate charge, an incorrect amount, a payment collected after a confirmed cancellation, or a material failure to provide the paid service. Nothing in this policy limits rights that cannot lawfully be excluded.</p><h2>Refund request and timeline</h2><p>Send an eligible request to support@stoqenta.com within seven calendar days of the charge and include the registered business email, payment reference, date and reason. Approved refunds are initiated to the original payment method within 5–7 working days. The customer’s bank or payment provider may require additional time to credit the amount after initiation.</p><h2>Data after cancellation or non-payment</h2><p>Inventory records remain stored and viewable after the notice period. Cancellation of renewal and deletion of account data are separate actions. See Account and Data Information for export, retention, and deletion handling.</p>'),
            'shipping-delivery'=>array('eyebrow'=>'Legal','title'=>'Shipping and Delivery Policy','intro'=>'How Stoqenta’s digital software and downloadable applications are delivered.','body'=>'<p><strong>Last updated: '.$updated.'.</strong></p><h2>Digital service only</h2><p>Stoqenta sells access to inventory-management software. No physical product is sold or shipped, so courier charges, physical shipping timelines and delivery tracking do not apply.</p><h2>Minimum and maximum delivery timeline</h2><p>Account access is normally provided immediately after successful registration. Please allow a minimum of immediate access and a maximum of 24 hours for account provisioning if automated delivery is delayed. After an eligible subscription payment succeeds, paid access is normally updated immediately and no later than 24 hours.</p><h2>Application delivery</h2><p>Supported Android and Windows installers are provided as digital downloads through the official Stoqenta website. Web application access is provided through the secure login page. iPhone and macOS applications will be distributed only after their applicable signing and store requirements are completed.</p><h2>Delivery problems</h2><p>If registration, download, login or paid access is not available within the maximum timeline, contact support@stoqenta.com from the registered owner email and include the business name and payment reference where applicable. Do not send passwords, OTPs or complete payment-card information.</p>'),
            'account-data'=>array('eyebrow'=>'Trust centre','title'=>'Account and Data Information','intro'=>'Understand how to access, export, correct, and close a Stoqenta account.','body'=>'<h2>Access and correction</h2><p>Owners can manage business users and core business details through supported account settings. Requests for information that cannot yet be self-served can be sent to satyabrata@stoqenta.com or support@stoqenta.com.</p><h2>Where data is stored</h2><p>Your business account, product catalogue, barcodes, stock movements, udhari records, subscription status and audit history are stored in the Stoqenta WordPress/MySQL database on the stoqenta.com hosting server. Data is separated by business and store. Android offline movements may remain locally on the device until synchronization completes.</p><h2>Data export</h2><p>Stoqenta may provide exports for products, inventory balances, movement ledger, suppliers, udhari/customer-credit records, and account records where technically available. Large or security-sensitive exports may require identity and owner-authority verification.</p><h2>Account closure and deletion</h2><p>Only an authorized owner can request organization closure. Stoqenta may retain information needed for movement/audit integrity, security, fraud prevention, disputes, backups, payment records, tax/accounting duties, and legal obligations. Where deletion applies, active data will be removed or de-identified after a verified request, and backup copies will expire according to normal backup cycles.</p><h2>Mobile pending data</h2><p>Offline or Rush Mode movements may remain only on a device until synchronized. Owners should synchronize or review devices before closure.</p><h2>Request process</h2><ol><li>Contact satyabrata@stoqenta.com or support@stoqenta.com from the registered owner email.</li><li>Identify the organization and request type.</li><li>Complete reasonable identity/authority verification.</li><li>Stoqenta confirms the outcome, lawful limitations, and expected timeline.</li></ol><div class="stq-note"><strong>Owner details</strong><p>Stoqenta is owned by SATYABRATA Dash. Address: 15, Hindolkothi, Tulasipur, Cuttack, Odisha, India - 753008.</p></div>'),
        );
    }
}
