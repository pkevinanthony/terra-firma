=== Terra Firma ===
Contributors: terrafirma
Tags: security, firewall, backup, migration, mcp
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.47.0
License: GPLv2 or later

One modular toolkit for admin and site enhancements. Every feature is a module you switch on or off.

== Description ==

Everything lives under **Terra Firma** in the admin menu:

* **Overview** — a security health score, a checklist with one-click fixes, things that need attention (blocked search engines, broken snippets, overlapping plugins) and recent changes.
* **Modules** — every module in one searchable list with category and status filters. Switches save instantly with an Undo; settings open in a side panel. Risky modules ask for confirmation and show their emergency off-switch.
* **Performance** — cache status and hit rate, one-click clear and preload, environment checks (server, host cache, conflicting plugins, object cache, OPcache), Google PageSpeed tests with Core Web Vitals and one-click fixes, “Explain with AI”, Nginx/Apache rules, and AI approvals.
* **Security** — firewall status and blocked attacks, scanner results with one-click fixes, live traffic.
* **Backups** — create, download, upload (any size), restore and migrate.
* **AI & MCP** — keys for AI apps, copy-paste connection setups, the tool list and an activity log.
* **Presets** — Blog, Business site, Store or membership, Maximum security, or your own saved setup. See every change before applying.
* **History** — the last 20 settings changes, each restorable.
* **Tools** — export and import settings.

Each module is off until you turn it on.

**Content**: Custom Post Types & Taxonomies, Content Duplication, Content Order, Post Type Switcher, Media Categories, Media Replacement, Image Sizes Panel, SVG Upload (sanitized), Media Library own-files-only, Public Preview for Drafts, External Permalinks, Open External Links in New Tab, Auto-Publish Missed Schedule.

**Admin Interface**: Admin Menu Organizer, Admin Columns Manager, View Admin as Role, Dashboard Access Control, Enhance List Tables, Hide Admin Notices, Clean Up Admin Bar, Admin Bar Logo, Disable Dashboard Widgets, Hide Admin Bar, Wider Admin Menu, Navigation Menu Duplicator, Custom Admin Footer Text.

**Login & Logout**: Change Login URL, Login ID Type, Site Identity on Login Page, Log In/Out Menu Item, Redirect After Login / Logout, Disable User Accounts, Multiple User Roles, Local User Avatars, Registration & Last Login Columns.

**Custom Code**: Code Snippets Manager, Insert head/body/footer code, Custom CSS, Custom Body Class, robots.txt / ads.txt / app-ads.txt.

**Disable Components**: Comments, Updates, XML-RPC, Block Editor, REST API for logged-out users, RSS Feeds, Author Archives, Smaller Components.

**Security**: Firewall (SQL injection, XSS, file inclusion, code injection, malicious uploads, scanners and probes; rate limiting, 404-flood and repeat-attacker blocking, IP/CIDR and country blocking; runs before WordPress via auto_prepend_file or early via a must-use plugin; Learning mode and one-click exceptions), Security Scanner (core and plugin integrity against WordPress.org checksums, malware and backdoor signatures, PHP in uploads, injected scripts in posts and widgets, known vulnerabilities from the WPVulnerability database, hardening checks; restore core files, quarantine files), Security Alerts (email and Slack/Discord webhooks), Security Headers, Two-Factor Authentication (TOTP + backup codes), CAPTCHA (Turnstile, reCAPTCHA, hCaptcha, math), Limit Login Attempts, Password Policy, Site-wide Password Protection, Block Username Discovery, Email Address Obfuscator.

**Performance & Cache**: Page Cache (static HTML served before WordPress loads via advanced-cache.php, with a fallback that works anywhere; gzip copies, ETag/304, separate phone cache, smart clearing when content changes, tracking parameters ignored, WooCommerce-safe), Cache Preload (sitemap-free crawler plus speculative loading), CSS & JavaScript Optimization (minify HTML/CSS, defer JS, delay JS until interaction), Media & Fonts Optimization (lazy loading with LCP priority, missing image sizes, YouTube facades, Google Fonts swap or self-hosting, preconnect), CDN & Cloudflare (URL rewriting and automatic Cloudflare purges), Database Cleanup (scheduled), Performance Insights & AI (PageSpeed tests, one-click fixes, AI explanations and agent tools), plus Image Upload Control, Clean Media Filenames, Revisions & Heartbeat Control.

Page Cache works on Nginx, Apache, LiteSpeed, OpenLiteSpeed and managed hosts with no server changes. On Nginx you can optionally paste the rules from Performance → Server setup so Nginx serves cached files without PHP; on Apache/LiteSpeed Terra Firma can write the .htaccess rules itself. Host caches (Kinsta, WP Engine, SiteGround, Varnish…) are detected and cleared too.

**Backup & Migration**: full-site backups to a single .wpress file (the All-in-One WP Migration format — backups move both ways), resumable export and restore for sites of any size, chunked uploads that ignore PHP upload limits, automatic domain/path replacement that keeps serialized data valid, scheduled backups with retention.

**AI & Agents**: MCP Server — a native Model Context Protocol endpoint so Claude, ChatGPT, Cursor and other AI apps can run the site: content, media, comments, users, settings, menus, plugins, themes, any REST API route, registered Abilities, and every Terra Firma feature. Per-app keys with read / write / full access, an activity log, and no extra plugins required. AI Connection — one provider and key for every built-in AI button.

**Utilities**: User Role Manager, Database Backup, Redirect Manager, Email Delivery (SMTP), Maintenance Mode, Redirect 404s, System Summary widget, Search Engine Visibility Warning.

**SEO**: SEO (titles and templates, meta descriptions, Open Graph and X cards, canonical URLs, robots rules, schema.org JSON-LD graph, breadcrumbs shortcode, sitemap tweaks, category/tag SEO, live content score with 16 checks, SEO column in post lists), plus the SEO dashboard (site audit, bulk editor). AI SEO Assistant: agent tools through the WordPress Abilities API and MCP Adapter with an approval queue, and “Suggest with AI” / “AI review” editor buttons for Claude, OpenAI or any OpenAI-compatible endpoint.

**Tools**: Export and import all settings as JSON.

== Hero headers ==

Hero Headers (Modules › Content) makes the big header at the top of a page: a picture or muted, looping video (Vimeo, YouTube or an MP4 file) with a headline, text, buttons and shapes. It was the separate Terra Nova plugin.

* The picture shows the moment the page opens; the video starts a few seconds later (or at the first scroll or tap) and fades in only once it's playing, so there's never a black flash and it doesn't slow the page.
* Each piece of text, button and shape is placed for desktop, notebook, tablet and phone, and shrinks with the hero in between.
* Photo filters, see-through screen patterns and a colour wash, like Slider Revolution offers.
* Buttons can use your theme's own button classes so they match the rest of the site.

To use it:

1. Switch on Hero Headers, then go to Terra Firma › Heroes and click Add hero. If you use Slider Revolution, "Import from Slider Revolution" rebuilds a slider as a hero (first slide only; your slider isn't changed).
2. Paste the Vimeo or YouTube link, choose a picture (a still from the video works best), and add text and buttons.
3. Publish, then check it at each screen size in the preview at the top of the screen.
4. Put it first on the page: the Hero block in the block editor, the "Hero" element in WPBakery, or the shortcode [tf_hero id="123"] anywhere else.

Moving from Terra Nova: deactivate the Terra Nova plugin. Your heroes, [terra_nova_hero] shortcodes and WPBakery elements keep working from Terra Firma.

== Emergency switches (wp-config.php) ==

* `define( 'TF_DISABLE_CUSTOM_LOGIN_URL', true );` turns off the custom login URL if you are locked out.
* `define( 'TF_SMTP_PASSWORD', '...' );` keeps the SMTP password out of the database.
* `define( 'TF_SNIPPETS_SAFE_MODE', true );` stops every code snippet from running.
* `define( 'TF_AI_API_KEY', '...' );` keeps the AI provider key out of the database.
* `define( 'TF_DISABLE_FIREWALL', true );` turns the firewall off if it ever blocks you.
* `define( 'TF_DISABLE_CACHE', true );` stops the page cache from serving or saving pages.
* `define( 'TF_DISABLE_OPTIMIZE', true );` stops all HTML, CSS, JavaScript and media rewriting.
* `define( 'TF_CLOUDFLARE_TOKEN', '...' );` and `define( 'TF_PSI_KEY', '...' );` keep those keys out of the database.
* Add `?tf_nocache=1` or `?tf_nooptimize=1` to any URL to see the page without the cache or without optimizations.

== Connecting an AI agent ==

Requires WordPress 6.9+ and the official MCP Adapter plugin. Turn on SEO and AI SEO Assistant, then open Terra Firma → SEO → Connect an AI agent for a ready-made MCP config. Agents can read SEO data, run audits and propose changes; nothing goes live until it is approved under SEO → AI approvals (or automatically for titles/descriptions if you choose).

Agent tools: terra-firma/seo-site-overview, seo-list-pages, seo-get-page, seo-run-audit, seo-propose-changes, seo-propose-redirect, seo-list-proposals.

Performance agent tools (turn on Performance Insights & AI; administrator accounts only): terra-firma/perf-status, perf-test-page, perf-clear-cache, perf-propose-settings. Settings proposals wait under Performance → AI approvals and can be reverted. Agents can never read or set API tokens.

== Backup format and trademarks ==

Terra Firma's backup engine is its own code. It writes and reads the open .wpress archive layout so backups can move between tools. All-in-One WP Migration is a trademark of ServMask; Terra Firma is not affiliated with or endorsed by ServMask.

== Native MCP server ==

Turn on MCP Server (AI & Agents), open Terra Firma → AI & MCP and create a key. Endpoint: /wp-json/terra-firma/v1/mcp (Streamable HTTP, JSON-RPC 2.0). Send the key as `Authorization: Bearer tfk_…`; Application Passwords also work. For apps that can’t send headers (claude.ai and ChatGPT connectors), allow the key in the address and use /wp-json/terra-firma/v1/mcp/k/tfk_…. Read-only keys only see read tools; permanent deletions need a full-access key and the “Allow permanent deletions” setting.

== Adding modules ==

Drop a PHP file in `modules/<category>/` that defines a class extending `TF_Module` and ends with `return new Your_Class();`. Categories: content, admin, login, code, disable, security, optimize, utilities. Third-party code can also add modules with the `terra_firma_modules` filter.

== Changelog ==

= 0.50.0 =
* New module: Page Passwords (Security). Lock the middle of a page with a simple shared password: the top sections and the closing section stay public, the rest is replaced by a blurred placeholder and a password box, and is never sent to the browser until the right password is entered. Passwords are stored hashed, set per page in a “Page password” box, with a limit on wrong tries, a “See what visitors see” preview, and a one-click import from the Delta Medical Menu plugin.

= 0.49.7 =
* Product Card: the picture fills its frame again on themes whose styles set image height to auto.

= 0.49.6 =
* Carousels (testimonials, team, logos, posts): the arrows sit in their own margin, so they no longer cover the text of the first and last card.

= 0.49.5 =
* Flip Carousel: new option to start with the middle picture in front (on by default), so the coverflow is balanced on load.
* Event Calendar: on narrow calendars, days with events get a small dot under the date instead of a half-ring.
* Image masks: the blob mask is now square, like the circle, instead of stretching across wide images.
* One Page Navigation: the dots sit on a soft pill so they stay readable over any section, with a new "Background behind the dots" color.

= 0.49.4 =
* Fix: Before & After did not respond to dragging or clicking. Product Compare shared its script name, so the page loaded the wrong script. Product Compare now uses its own name.

= 0.49.3 =
* Container slider works on full-width containers too (slides in view and arrows).
* Form Styler: drop-down fields no longer cut off their text.
* Fixed: Code Block showed only its first line (its height limit defaulted to zero).

= 0.49.2 =
* Fixed: a theme's global link and button colors (Elementor Site Settings) could override Terra Firma's button colors, leaving text unreadable on info boxes, calls to action and others.
* Container slider measures itself again once the page has finished loading.
* Pinterest Feed shortens very long pin descriptions.

= 0.49.1 =
* Container slider: slides in view now follow the setting, and its buttons keep their look under any theme.
* Particles, hover effects, looping motion and tooltips show inside the Elementor editor too.

= 0.49.0 =
* Elementor extensions: new settings on Elementor's own sections, containers and widgets (Advanced tab). Each can be switched off in the module's settings.
* Conditional display: show or hide anything by sign-in, role, dates, days, hours, an address parameter or device. Checked on the server, so hidden content is never sent.
* Motion: entrance animations, looping float/pulse/sway/spin, moves while scrolling, and hover effects (lift, grow, 3D tilt, glow, shine). All of it stops for visitors who ask for less motion.
* Parallax and particle backgrounds, frosted glass, image masks, vertical text, tooltips on any widget, custom cursors and a container slider.
* Custom JavaScript per page (only runs when an administrator saved the page).
* Dynamic tags: post title, excerpt, date, author, categories, custom fields, site name, today's date, the visitor's name, address parameters, post links, featured image and product price.
* Site header and footer from an Elementor template, for themes made for Elementor (Hello, Astra, GeneratePress, OceanWP, Kadence…), without Elementor Pro.

= 0.48.1 =
* Form Styler no longer shows script errors from the form plugin inside the Elementor editor.

= 0.48.0 =
* 15 more Elementor widgets (store and integrations). They appear only when what they need is on the site.
* WooCommerce: Product Grid & List, Product Carousel, Product Collections (category tiles), Product Compare (with “show only differences”), Product Title, Product Rating and Order Thank You.
* Form Styler: one widget that shows and styles a form from Gravity Forms, WPForms, Contact Form 7, Ninja Forms, Fluent Forms or weForms.
* Typeform & Formstack: embed a form on the page or open it from a button.
* Mailchimp Signup: paste the embedded form address; sign-ups go straight to your audience, no API key.
* Social Feed & Reviews: show a Terra Firma social feed (Instagram, Facebook, YouTube, Google reviews or store reviews).
* Pinterest Feed: pins from a public profile or board.
* LearnDash Course List with progress for enrolled visitors, and BetterDocs category grids, boxes and a docs search.

= 0.47.3 =
* Fixed: Protected Content showed an empty box instead of the text typed into it.

= 0.47.2 =
* Fixed: some sliders in the new widgets (map height, code size, menu spacing and others) wrote a broken default into the page's CSS and logged PHP warnings.
* Nav Menu and Mega Menu alignment now lines up the menu items.

= 0.47.1 =
* Post Carousel now starts in the Elementor editor as well as on the page.
* Protected Content has sample text, so it shows something while editing.
* Table of Contents skips headings that belong to other widgets, such as the calendar's month title.

= 0.47.0 =
* 23 more Elementor widgets (posts, data and menus): Post Grid, Post Block, Post Carousel, Post Timeline, Smart Post List (with category tabs), News Ticker, Content Timeline, Data Table, Advanced Table (paste CSV; sort, search and pages), Event Calendar (month grid and list; can read The Events Calendar), Map (several locations, optional click-to-load), Nav Menu, Mega Menu, One-Page Navigation, Live Search, Price Menu, Pricing Comparison, Pricing Slider, Code Block (copy button, line numbers, colors), Product Card (can read a WooCommerce product), Protected Content (password or role), Login Form and Table of Contents.
* Protected Content is checked on the server: locked content is never sent to the browser. Password tries are limited to 10 per 15 minutes.

= 0.46.1 =
* Widgets added in an update are switched on automatically on sites that already use Elementor Widgets.

= 0.46.0 =
* 20 more Elementor widgets (media & motion): Testimonial Slider, Team Carousel, Logo Carousel (continuous, slider or grid), Flip Carousel (3D coverflow), Filterable Gallery (with videos and "Load more"), Post Gallery, Before & After, Image Accordion, Image Hotspots, Image Scroller, Lightbox & Popup (on click, after a delay, on scroll or on exit intent), Off-canvas Panel, Sticky Video, Interactive Card, Interactive Promo, Stacked Cards, Interactive Circle, SVG Draw, Chart (bars, line, pie, doughnut – no chart library) and 360° Viewer.
* A light, built-in carousel (native scrolling, keyboard, pause button, no autoplay for people who prefer less motion) and an accessible lightbox shared by these widgets.
* YouTube and Vimeo players load only when someone presses play.

= 0.45.0 =
* New Elementor Widgets module, with its own "Terra Firma" group in the Elementor panel and an on/off switch for each widget: Info Box, Flip Box, Dual Color Heading, Creative Button (9 hover effects), Feature List, Team Member, Testimonial, Call to Action, Pricing Table, Countdown (date or per-visitor), Counter, Progress Bar (line, circle, half circle), Fancy Text, Divider, Accordion & FAQ (with optional FAQ schema), Tabs, Content Toggle, Tooltip and Breadcrumbs. Each widget's styles and scripts load only on pages that use it; all are keyboard and screen-reader friendly and respect reduced motion.
* Make a whole section, container or column a link (Advanced › Link).
* Optional back-to-top button and reading progress bar (these work without Elementor too).
* Dashboard › Updates › "Check again" now also refreshes Terra Firma's own update check.

= 0.44.1 =
* When an AI assistant updates Terra Firma, it now checks for the newest version first instead of using a cached answer.

= 0.44.0 =
* Fix: in 0.43.0 and 0.43.1 the update signature check was never switched on during normal running (only in safe mode). It now is, and Tools › Updates shows whether the last update was checked.
* Code snippets are sealed when an administrator saves them. A snippet changed any other way (for example directly in the database) is blocked from running, logged and emailed about until someone checks it and clicks Update.
* New File Watch module: fingerprints every PHP and server-config file and reports files that appear or change outside a WordPress update, with the uploads folder treated as critical. It also blocks PHP from running in uploads and has a one-click test that proves it (with the Nginx line to give your host where .htaccess doesn't apply).
* Backups: optional password encryption (XChaCha20-Poly1305, Argon2id), also for the copies sent to cloud storage; long random file names; and a self-test that checks backups can't be downloaded from the web, re-run weekly.
* AI keys: expiry dates, an IP allowlist, an alert when a key is used from a new address, and "ask me first" for high-impact actions (new users, roles, plugins, themes, settings, security changes, deletes) – on by default for new Full control keys, with an Approvals tab. Key records are sealed so they can't be planted or loosened in the database.
* Activity log now also records AI changes, approvals, crash-guard trips, lockouts, backups, file changes and tampering.
* Content Security Policy builder (Security Headers): learn in report-only mode, build a policy from what browsers report, then enforce.

= 0.43.1 =
* First update delivered through signature checking (no other changes).

= 0.43.0 =
* Security: signed updates. Every Terra Firma release is signed with a key that never leaves the developer's computer, and sites check the signature before installing an update – from GitHub or a license server – refusing (and emailing the administrator about) anything that doesn't match. Uploading a zip by hand isn't affected.
* Crash guard: if Terra Firma ever hits a fatal error, the next page load switches off just the module involved – or, for shared code, starts Terra Firma in safe mode – so the rest of the site keeps working. Administrators see what happened with a "Try again" button and get one email; installing an update clears it automatically.
* Update channels (Terra Firma › Tools): Stable, or Beta for test sites that get new versions first.

= 0.42.5 =
* Email Delivery: the connection indicator now sits at the bottom of each mailer's credentials box in the settings, right under the keys it checks.

= 0.42.4 =
* Email Delivery: a live connection indicator on the module card and at the top of Terra Firma › Email. Green when the mail service accepts your keys, amber when it can only be confirmed by sending, red with the reason and a fix when it doesn't work. It also turns red as soon as a real email fails, shows when the last email went out, re-checks daily and whenever the mailer or its keys change, and has a Check now button. Checking signs in without sending anything.

= 0.42.3 =
* Security: every saved password and API key is now encrypted in the database (email provider keys and SMTP passwords, CAPTCHA, Cloudflare, PageSpeed, Google Analytics, AI, Twilio, Redis, site password, and cloud backup tokens and FTP passwords). The key lives in wp-config.php: your own TF_SECRET_KEY if defined, otherwise WordPress's security keys. Existing values are encrypted on update; adding TF_SECRET_KEY later re-encrypts them automatically.
* Security: settings exports, settings history and saved presets no longer contain passwords or API keys, and copies already in history and presets are removed. Importing or restoring keeps the site's current keys.
* A warning lists any saved keys that can't be read (for example after moving to a server with different wp-config keys), and Terra Firma › Tools shows how keys are protected, with a ready-made TF_SECRET_KEY line.

= 0.42.2 =
* Licensing: the license server now decides what an expired license does. "Keep working" leaves every module running, stops offering updates and shows a renewal reminder; "Switch off" keeps the 14-day grace period and then switches modules off. Free trials still stop when they end. Needs Simple License Server 1.8.0; older servers keep the switch-off behaviour.

= 0.42.1 =
* Social Feeds security: hand-picked links are fetched with WordPress's safe request, which also refuses a public link that redirects to a private or local address.
* Social Feeds: new accounts and links are fetched in the background, so connecting can't time out while pictures download. If the site's scheduler doesn't run on its own, the Social Accounts page fetches them instead. Links that can't be read are listed under Connected.
* Social Feeds: adding a Google business that's already connected no longer removes it if Google has a hiccup.
* Social Feeds: connecting Instagram or Facebook uses a one-time ticket from Terra Firma Connect; the license key is no longer in the address. Needs Terra Firma Connect 1.0.1.
* Social Feeds: carousel auto-slide no longer leaves timers running in the feed editor.
* Uninstalling now also removes the saved Google API key and the copied pictures.

= 0.42.0 =
* Social Feeds: Google reviews. Add your Google API key, find your business and add it; shows your rating, review count, reviewer names and photos, and a "Review us on Google" button. New reviews are collected as Google lists them; each is kept up to 30 days after Google stops listing it, as Google's terms require. Checked every 6 hours to stay in Google's free allowance.
* Social Feeds: hand-picked posts. Paste links to TikTok, X, YouTube, Vimeo, Threads, Pinterest or any page; each becomes a post with its picture and text, and TikTok, YouTube and Vimeo videos play in the lightbox.
* Social Feeds: the minimum-stars setting now applies to every kind of review.

= 0.41.0 =
* New module: Social Feeds (Content). Show Instagram, Facebook Page and YouTube posts, and WooCommerce reviews, as a grid, masonry wall, carousel or list, with a lightbox. Instagram and Facebook connect in one click through Terra Firma's approved app – no developer app to make. Mix several accounts in one feed, hide posts, link posts to products, live preview while editing. Pictures are kept on your own site, feeds keep their last posts if a network is down, Instagram sign-ins renew themselves, and you get an email if an account stops updating. Social Feed block and [tf_feed id="…"] shortcode.

= 0.40.1 =
* Modules: a module can be listed under more than one category. Slick Cart now also shows under Gravity Forms, since its checkout can use a Gravity Forms form.

= 0.40.0 =
* Slick Cart: checkout with a Gravity Forms form instead of WooCommerce's checkout. Products, cart and orders stay in WooCommerce; the checkout page shows an order summary and your form, the amount charged always comes from the cart, and the WooCommerce order is created and marked paid when the payment goes through. Carts of yearly licenses can be charged as a yearly Gravity Forms subscription that renews the keys (with Simple License Server 1.7).

= 0.39.1 =
* Backups › Cloud: the Google Drive, Dropbox and FTP cards show just the name in bold, without the letter tiles.
* Backups › Cloud: password managers no longer fill your WordPress login into the Client ID, App key, secret or backup server boxes.

= 0.39.0 =
* New: Hero Headers (Content) — Terra Nova joins Terra Firma. Fast full-screen video or picture headers with text, buttons and shapes laid out per screen size, photo filters, screen patterns and a Slider Revolution importer.
* Hero editor rebuilt: live preview at desktop, notebook, tablet and phone sizes; paste a Vimeo or YouTube link; pick the picture from the Media Library; colour pickers; add, remove and reorder text, buttons and shapes; set size, position, width and visibility for each screen size without editing JSON.
* New Hero block for the block editor, alongside the WPBakery element and the [tf_hero] shortcode. [terra_nova_hero] still works.
* Module settings: your site header (so heroes fill the screen below it), when background videos start, and who can make heroes.
* Step-by-step help on the module card, above the Heroes list and beside the editor.

= 0.38.0 =
* New: choose how module settings open. Six layouts: Expand in place, Cards (with each module's main setting on its card), Split view (list and settings side by side, arrow keys move between modules), Full page (Back button returns to the list), Pop-up, and the classic Side panel.
* New: Display tab (Terra Firma › Display) sets the site default and three rules: let each person switch layouts from above the module list, open big modules as a full page, and confirm before turning a module on.
* Phones and narrow windows always expand settings in place.

= 0.37.0 =
* Branded Emails: 12 new templates — Midnight (dark mode), Minimal, Sage, Editorial, Bold, Gradient, Receipt, Duotone, Pastel, Corporate, Postcard and Outline. They work for every kind of email Branded Emails covers, and each WPForms form can pick one.

= 0.36.2 =
* WPForms extra, delayed and reminder notifications show the answers in the same card as WPForms' own notification when Branded Emails is on.

= 0.36.1 =
* WPForms extra notifications now use the email template chosen for the form (Settings → Email design), the same as WPForms' own notification.

= 0.36.0 =
* New: WPForms Posts & Accounts — turn entries into posts or pages waiting for review, and create WordPress accounts from a form (only roles that can't edit the site).
* New: WPForms Save & Resume — a "Save and finish later" button with a private link back, and (opt-in, with a notice) keeping answers from forms that weren't sent, under Saved Entries → Partial.
* WPForms Notifications: post entries to a Slack channel.
* WPForms Saved Entries: show poll results after someone sends the form.

= 0.35.1 =
* The WPForms modules now have their own WPForms section on the Modules screen, after Gravity Forms.

= 0.35.0 =
* WPForms Logic, Calculations & Fields: calculated fields (live as people type, worked out again on the server), and new Date, Phone, HTML block and File upload fields for free WPForms. Uploads are kept in a private folder and downloaded from Saved Entries.
* WPForms Notifications: send an extra notification later, or as a reminder before / follow-up after a date in the form, and attach a PDF of the entry.
* WPForms Saved Entries: download any entry as a PDF, and delete entries after a number of days (site-wide or per form).
* Fix: a setting added in a newer version could be saved as off (instead of its default) the next time any Terra Firma setting was saved.

= 0.34.0 =
* New: WPForms Logic & Dynamic Values — show or hide fields based on earlier answers, fill fields from the link, the logged-in person or a cookie, and hide fields that only carry data (field → Advanced in the builder).
* WPForms Notifications: webhooks (JSON or form fields, optional HMAC signature, condition) under Settings → Webhooks.
* WPForms Limits, Access & Spam: blocklist for all WPForms forms and a custom spam question per form.
* WPForms Saved Entries: a Summary of each form's answers, and [tf_wpf_math] / [tf_wpf_chart] for totals and charts on pages (only for forms you allow).

= 0.33.0 =
* New: WPForms Saved Entries — every WPForms submission kept in WordPress (WPForms → Saved Entries) with search, dates, view, edit, trash and CSV / Excel export. A form can opt out.
* New: WPForms Notifications — up to three extra notifications per form with CC, BCC, reply-to, smart tags and a condition, plus a condition and BCC for WPForms' own notification.
* New: WPForms Limits & Access — entry limits (total, per person, IP or email, by day/week/month/year), open and close dates, logged-in-only and password-protected forms.
* Branded Emails now covers WPForms: notifications get your logo, colours and template, with the answers in a tidy card. Each form can pick its own template, or keep WPForms' own, under Settings → Email design in the form builder. Preview and sample emails include WPForms.

= 0.31.3 =
* Form Flow & Content: "Entry details on the redirect page" links now stop working after 7 days (adjustable).
* Form Reports: a new or changed scheduled export starts at its next send time instead of sending the period just gone.
* Cart & Checkout: the lifetime purchase limit now counts all of a customer's past orders (it stopped at 500).
* Entry Tools: "Change a field" now shows how many entries it changed.
* Dynamic Choices & Values: "Everyone's entries" no longer shows other people's answers to logged-out visitors on forms that don't require login, unless you allow it.

= 0.31.2 =
* Fix: Gravity Forms stock limits no longer count entries whose payment failed, was cancelled, refunded or voided. Pending payments hold stock for an hour, then release it.
* Fix: the Cost of Goods profit summary now totals every paid order in the period. Before, it stopped at 1,000 orders.

= 0.31.1 =
* Fix: Terra Firma now always tells WooCommerce it supports the new order tables (HPOS) and the block cart and checkout. Before, it only did so while Slick Cart was switched on.
* Fix: Cart & Checkout notes, the "Empty cart" button and the guest lifetime purchase limit now work on the block cart and checkout as well as the classic one.

= 0.31.0 =
* New Entry Tools module (Gravity Forms): a change history on every entry with one-click undo, "Change a field" for many entries at once from the Entries screen, Forms → Import Entries from a CSV file, and [tf_form_calendar] month calendars of entries by any Date field.

= 0.30.0 =
* Form Reports: search every form's entries from one screen (Form Reports → Search all forms).
* Form Reports: [tf_form_math] shows counts, totals, averages, minimums and maximums from entries on any page, with filters and date ranges.
* Form Reports: [tf_form_chart] draws entries per day or an answer breakdown on any page, with no JavaScript.
* Form Reports: scheduled exports email a CSV or Excel file of a form's entries every day, week or month.
* Numbers and charts on pages only show to people who can view that form's reports, unless the form is listed as public in the module.

= 0.29.0 =
* New Dynamic Choices & Values module (Gravity Forms): fill drop-downs, radio buttons, checkboxes and text fields from posts or products, categories and tags, users, or another form's entries. Filter them by earlier answers (pick a category, then see its products) and they update live.
* Smarter Form Inputs: a "Scan" button that reads QR codes and barcodes into a field with the device camera (where the browser supports it).

= 0.28.0 =
* New Form Reports module (Gravity Forms): live reports with columns you pick and reorder, sorting, filters, saved views, charts and CSV/Excel export; read-only share links that update themselves, with optional Google Sheets sync; and a password-protected report hub at an easy address.
* Everything site-specific is a setting: menu name and place, which roles can view, logo and colours, refresh intervals, row limits and the share/hub addresses. Developers get tf_fr_* filters and "wp tf reports reindex".
* Stays off while the separate Delta Form Reports / GF Live Reports plugin is active, since they use the same addresses.

= 0.27.0 =
* Gravity Forms, phase 2: three new modules and more in Form Flow & Content.
* Form Pricing & Payments: price rules that react to other answers or the quantity (including price per word), formulas with if/min/max/round/days for Number fields, stock limits with "X left" and sold-out choices, minimum/maximum for name-your-price fields, and tax and discount lines with live {tf_subtotal}, {tf_discount} and {tf_tax}.
* Smarter Form Inputs: international phone numbers with a country picker, address suggestions (OpenStreetMap or Google), searchable dropdowns, number sliders, List fields whose rows follow another answer, and show/hide rules with AND/OR groups and formulas.
* Form Emails & Users: send notifications later or before/after a date in the entry, email everyone who filled in a form (in batches, with unsubscribe), and a branded activation page for User Registration sign-ups.
* Form Flow & Content: instant sliding between pages, forms in popups ([tf_form_popup]) and auto-saved answers that come back if a visitor returns.

= 0.26.0 =
* New Gravity Forms category with four modules that bring popular form add-ons into Terra Firma.
* Form Limits & Spam Protection: cap submissions in total or per user, IP or email over a day, week, month, year or all time; reject email domains that can't receive mail, throwaway addresses and common typos; block words, emails and IPs; optionally don't keep entries at all.
* Form Field Extras: unique reference numbers, minimum/maximum words, limits on ticked boxes, earliest/latest and blocked dates, read-only fields, copy values between fields, scroll-to-accept terms, shuffled choices and auto-growing paragraph boxes.
* Form Flow & Content: reset forms after sending, clickable page steps, review pages with merge tags, content locked until a form is sent ([tf_gated]), answers carried into later forms, entry details on thank-you pages ([tf_entry]) and auto-login after registration.
* Form File Uploads: rename uploaded files from the visitor's answers and copy uploads into the Media Library.
* Page cache: visitors with unlocked or carried-over form content, or a chosen currency, now always get fresh pages (also in the Apache and Nginx rules).

= 0.25.0 =
* Multi-currency: price a product in its own currency (e.g. affiliate products in euros) or give simple products fixed prices per currency; set the symbol position and decimals for each currency.
* Pricing: show prices with or without tax depending on the shopper's role.
* Shop Catalog: hide product counts next to categories, and keep chosen categories off the main shop page.
* Product Access: hide products in chosen countries.
* Store Tools: extra Products-list columns (stock quantity, units sold, type, ID) and a spreadsheet-style Products → Bulk edit screen for SKUs, prices, stock, weights and any custom field.
* Cart & Checkout: address formats per country.
* Shipping Rules: icons next to shipping methods, and a new "Table rate (Terra Firma)" method that charges by weight, number of items or subtotal.
* PDF Invoices: credit notes for refunded orders, with their own numbering, a download button, an attachment option for the refund email and a My Account link.

= 0.24.0 =
* New Multi-currency module: shoppers see and pay in their own currency, chosen automatically by country or with a switcher ([tf_currency_switcher] or a floating one). Prices, shipping, free-shipping minimums, coupons, fees and Terra Firma thresholds convert using daily European Central Bank rates (plus an optional margin) or your own fixed rates, with rounding to whole numbers, .99 or .95. Page Cache skips visitors who picked a currency.
* New EU VAT Number module: a VAT number field in the classic and block checkouts, checked live with the EU's VIES service; valid cross-border B2B orders have VAT removed (reverse charge), with the number and a reverse-charge line on the order, emails and Terra Firma invoices.
* New Frequently Bought Together module: product plus suggestions (cross-sells and products customers bought together, rebuilt nightly) with a combined price and one "Add selected to cart" button.
* New Email Verification for New Accounts module (Login): new customers confirm their email before they can log in, with resend links and a "Mark email confirmed" action in the Users list.
* Cart & Checkout: the most one customer can ever buy of a product (store-wide or per product), counting their earlier paid orders.
* Slick Cart's free-shipping bar follows the shopper's currency.

= 0.23.0 =
* New Product Add-ons & Input Fields module: tick boxes, dropdowns and text fields on products, free or with a price — for every product, a category, or one product (Product data → Add-ons). Choices show in the cart, on the order and in emails, with a running options total.
* New Product Feeds module: a Google Shopping / Facebook / Pinterest / Bing product feed at /tf-feed/products.xml with prices, sale prices and dates, stock, images, brand, GTIN, categories and variations, rebuilt automatically.
* New Pre-orders module: sell before release with a "Pre-order now" button and release date shown everywhere; paid orders wait in a "Pre-ordered" status and move to Processing on the date.
* New Product Access & Sale Windows module: products only certain roles can see (hidden from the shop, search, related products and feeds) and products that can only be bought between two dates.
* New Shipping Rules module: hide shipping methods by cart total, item count, weight, role or categories; descriptions under methods; a simpler shipping calculator.
* New Store Tools module: orders and customers CSV exports, bulk coupon codes (downloaded as a CSV), and a "Store" admin-bar menu with orders to process.

= 0.22.0 =
* New PDF Invoices & Packing Slips module: branded invoices (logo, address, tax number, accent colour, A4 or Letter) with their own gap-free numbers, attached to the order emails you choose and downloadable from My Account; packing slips; print one or many from an order or the Orders list. Built in — no PDF library or extra plugin.
* New Abandoned Cart Reminders module: saves carts once the shopper's email is known (logged in, or typed at checkout in the classic or block checkout), sends up to three reminders with a one-click link that rebuilds the cart, optional single-use discount codes, an unsubscribe link, recovery stats and email previews. Placing an order stops the reminders; carts are erased with WordPress's personal-data eraser.

= 0.21.0 =
* New Pricing module: a store-wide sale (with optional dates and categories), discounts by user role (including visitors), quantity tiers such as "buy 10+, save 15%" with a table on product pages, name-your-price products for donations and tips, and a bulk price change for all products or one category.
* New Cost of Goods & Profit module: record each product's cost, see cost and margin in the Products list, profit on each order and in the Orders list, and a 30-day profit summary.
* New Wishlist module: a heart button in the shop and on product pages, lists for visitors (kept in the browser and merged at login) and customers, a My Account tab and a [tf_wishlist] shortcode.
* New My Account Page module: rename, hide or add account tabs (with content or a link) and set your own dashboard message.
* Cart & Checkout: per-product extra fees, minimum / maximum / multiple quantities (store-wide or per product, also in the block cart), and coupons limited to certain roles.
* Shop Catalog: product search finds SKUs, and products (and optionally variations) get a SKU automatically when saved.
* Orders: extra Orders-list columns (items, payment method, coupons, contact) and extra recipients or a hidden copy for order emails.

= 0.20.0 =
* Five new WooCommerce modules, covering the most-used parts of Booster for WooCommerce:
* Price & Button Labels: add-to-cart text by product type and page (and when the product is already in the cart), "Call for price" for products without a price, a label for free products, text before or after prices, "From $X" for variable products, and the "Proceed to checkout" and "Place order" buttons.
* Product Display: sale badges that show the % or amount off, an RRP / "Was" price with the saving, your own stock wording, "X sold" counts, extra product tabs for every product, a category or a single product, renamed or hidden tabs, and how many related products and upsells show.
* Shop Catalog: products per page with a picker for shoppers, columns, extra sorting options (Name, SKU, In stock first) or none at all, catalogue mode, members-only buying and prices, where shoppers go after adding to the cart, and hiding the quantity box.
* Cart & Checkout: an "Empty cart" button, coupons that apply from a link (even before anything is in the cart), a minimum order amount, a fixed or percentage fee (or a small-order fee), free shipping that hides the paid rates, notes on the cart, checkout and thank-you pages, and checkout fields you can hide, relabel or make optional or required.
* Orders: order-number prefixes and suffixes (with the date), optional gap-free sequential numbers that order search and order tracking understand, automatic completion of paid virtual orders, and your own order statuses with colours and bulk actions.

= 0.19.0 =
* New WooCommerce category with the Slick Cart module (formerly a separate plugin): a Shopify-style slide-out cart with free-shipping progress, recommendations, discount codes and a big checkout button; product pages with a swipe gallery, colour swatches, "Buy it now", delivery estimate, details accordion, "Pairs well with" and a sticky add-to-cart bar; and five "Slick Shop" Elementor widgets.
* Settings from the stand-alone Slick Cart plugin are copied over the first time the module is switched on. The module stays idle while the old plugin is active.
* Fixes from a code review: the closed cart and sticky bar can no longer be reached with the keyboard or screen readers; "Add" now reports a failure instead of claiming success when nothing was added; the free-shipping bar follows WooCommerce's "ignore discounts" setting; delivery dates use the site's time zone; the image zoom is keyboard-friendly and translatable; a stray cart-fragment key was removed.

= 0.18.0 =
* SEO import: bring titles, descriptions, focus keywords, canonicals, noindex/nofollow, social fields, category and tag SEO and redirects over from Yoast SEO, Rank Math, All in One SEO, SEOPress and Redirection (Terra Firma → SEO → Import). The other plugin's data is only read.
* New 404 Monitor module: logs missing pages with hit counts, last seen and where visitors came from, suggests a matching page, and redirects it in one click through the Redirect Manager.
* Search performance: Google Search Console clicks, impressions, click rate and position, top searches, top pages, page-2 "quick wins" and a "Is this page on Google?" check — using the Google Analytics module's service-account key.
* IndexNow: Bing, Yandex and other IndexNow engines hear about pages the moment they are published, updated or removed. Submit every page with one click.
* Schema: complete WooCommerce product data (price, stock, SKU, GTIN, brand, reviews) plus product social tags; local business details (type, address, phone, hours, map position) with a [tf_business_info] shortcode; FAQ editor with [tf_faq] or automatic display; and Service, Product, Software, Event, Course and Video types.
* Up to five keywords per page — the first gets the full checks, the rest are checked for use.
* Missing image alt text is filled in automatically from the image or page title (alt text you write is never changed).
* Link counter: internal and external links per page in the SEO column and editor, plus new audit checks for orphan pages and pages that link nowhere.
* New AI agent tools: 404 log, Search Console data, IndexNow submissions and SEO import.

= 0.17.0 =
* New look: Terra Firma's own screens use the new brand — deep navy, horizon teal and sunset orange on warm sand — with the mountain-and-horizon mark in the header.
* New monochrome menu icon that matches your dashboard colours.
* The plugin's icon and banner now show on the Plugins and update screens.

= 0.16.0 =
* Branded MemberPress Emails is now Branded Emails, with a section for each kind of email: MemberPress, WordPress's own emails (password resets, new accounts, email changes, comment and update notices, turned from plain text into designed emails with buttons), WooCommerce (order and account emails, keeping WooCommerce's order tables) and Gravity Forms notifications. Each can be switched on separately.
* Two new templates: Elegant (framed letter, centred serif headings, fine ornament) and Spotlight (the email's title in a large colour block).
* Footer extras: postal address and social links.
* The preview shows every template for every kind of email, for members and for staff. Settings panels can now have section headings.

= 0.15.4 =
* Branded MemberPress Emails: new “Member login page address” setting. Leave it blank to use MemberPress’s login page, or enter another address to use it for the login link in every MemberPress email.

= 0.15.3 =
* Branded MemberPress Emails: the sample welcome email now links to the member login page chosen in MemberPress → Settings → Pages (falls back to the WordPress login).

= 0.15.2 =
* Branded MemberPress Emails: “Email me both samples” showed a blank error page until the module was switched on. It now works straight away and confirms where the samples went.

= 0.15.1 =
* Branded MemberPress Emails: pick a design. Warm (cream card with a coloured top edge), Clean (white and minimal, left-aligned) or Banner (dark header band with a light logo). The preview switches as you choose.

= 0.15.0 =
* New: Branded MemberPress Emails (Modules → Utilities). Every MemberPress email that uses the default template gets a modern, phone-friendly design with your logo, colours and footer. Staff notices get their own label and colour so the team can tell them apart. Live preview of both, and a button to email yourself samples.

= 0.14.0 =
* New: passkeys. People can add Face ID, Touch ID, Windows Hello, a phone or a security key from Users → Two-step sign-in, and use it as their second step.
* New: "Sign in with a passkey" on the login screen, and saved passkeys offered in the username box, so staff can sign in without a password. Passkeys must be unlocked with the device's face, fingerprint or PIN for this.
* Two-factor wizard: passkeys are on by default; administrators can be limited to passkeys or the authenticator app.

= 0.13.1 =
* Two-factor wizard: Back and Launch buttons only show on the steps where they belong.

= 0.13.0 =
* New: Two-factor rollout wizard (Terra Firma → Two-factor). Pick which staff roles must use two-step sign-in, which ways to get a code, a start date and how many days people have, and the announcement email. Then follow progress per person, send reminders, reset a lost phone, or give a 24-hour pass to anyone locked out.
* New: text-message codes through your own Twilio Verify account (5 texts per number per hour, administrators can be kept to the app only), and email codes that each organisation can choose to allow.
* New: people can set up more than one method from Users → Two-step sign-in and pick which one they're asked for first; the sign-in screen offers "Use … instead" for the others and backup codes. Optional "Don't ask again on this device" for up to 60 days.
* Member and customer roles never get two-step sign-in.
* Automatic reminder emails 7, 3 and 1 days before each person's deadline.

= 0.12.3 =
* Login & Admin Theme: optional second logo for dark backgrounds (dark menus and dark login screens), and wide logos now get the right height on the login screen and in the menu.

= 0.12.2 =
* Email Delivery: SendLayer can now send through its API with just an API key (like WP Mail SMTP), with a connection check that doesn't send anything. The SMTP option is still there as "SendLayer (SMTP)".

= 0.12.1 =
* Login & Admin Theme: primary buttons in the dashboard showed no text; browser-saved passwords now match the login field colours; the logo lines up with the heading on the Split and Photo layouts.

= 0.12.0 =
* New: Login & Admin Theme (Modules → Admin Interface). Six templates (Aurora, Split, Minimal, Midnight, Photo, Terra) restyle the login screen, the dashboard menu, the toolbar and buttons in one go. Add your logo, accent colour, background picture, heading and typeface, and watch a live preview of the login screen and the dashboard before saving. No web fonts or extra files are loaded.
* Settings panels for big modules now open wider.

= 0.11.2 =
* New: "Skip stylesheets a page doesn't use" (Performance → File optimization). Page by page, Terra Firma leaves out icon packs nothing on the page uses, earlier duplicate copies of the same icon font (for example Font Awesome loaded by three plugins), and form, select-box and media-player styles on pages without those elements. A keep-list lets you force any stylesheet back.

= 0.11.1 =
* Fix: with "Delay JavaScript" on, theme code that runs when the page is ready (fade-in sections, sliders, carousels) could start before the scripts it needs had loaded, leaving sections invisible for logged-out visitors. Terra Firma now holds jQuery's ready event until every delayed script has run.

= 0.11.0 =
* New Object Cache (Redis) module. Keeps database lookups in Redis so logged-in users, members, shops and the admin load faster.
* Server check: finds the PhpRedis extension and Redis by itself (wp-config TF_REDIS_* / WP_REDIS_* constants, REDIS_URL, Unix sockets, port 6379, Docker), notices when Redis needs a password, reads Redis's memory limit, eviction policy and latency, and warns about risky settings.
* When something is missing it shows setup steps for this server (Debian/Ubuntu, RHEL/Alma/Rocky, containers, cPanel, Plesk, Cloudways, RunCloud, GridPane, Bitnami, managed hosts), with copy-ready commands.
* Leaves another plugin's or host's object-cache.php alone (Object Cache Pro, Redis Object Cache, W3 Total Cache, LiteSpeed, Docket Cache…) and explains how to switch if you want to.
* Turns itself on when the server becomes ready (checked twice a day or with "Check again"), and repairs the drop-in after a migration.
* Safe by design: if Redis stops answering the site keeps working with WordPress's normal cache, retries after 20 seconds, and empties its keys when Redis returns so nothing stale is served. Only this site's keys are ever deleted (shared Redis is fine). Emergency off: TF_DISABLE_OBJECT_CACHE.
* Hit rate and Redis time per page load on the module and the Performance screen; "Empty object cache" and "Reset hit rate" buttons.
* Restoring a backup now empties the object cache. AI agents can switch the module on (with your approval) but can never change where it connects.

= 0.10.5 =
* File Manager: new "No extra check (not recommended)" unlock option. Allowed administrators go straight in; a warning is shown and the Lock button is hidden. Admin-only access, wp-content-only paths, Trash, versions and the Activity log still apply.

= 0.10.4 =
* File Manager: the module description now lists all three ways to unlock (emailed code, authenticator app, or a File Manager password).

= 0.10.3 =
* File Manager: choose how it unlocks — authenticator app (two-factor), an emailed code, automatic (authenticator if set up, otherwise email), or a File Manager password you set in its settings. The password is stored hashed, never shown again, can't be read or set by AI agents, and allows 5 wrong tries per 15 minutes.

= 0.10.2 =
* File Manager: simpler wording on the unlock screen ("Once unlocked, it's available for 30 minutes") and no countdown timer; it still locks itself when the time is up.

= 0.10.1 =
* File Manager: the bulk-action buttons only appear once something is selected; the current folder is kept in the address (?dir=…) so a reload stays in the same folder.

= 0.10.0 =
* New module: File Manager (Utilities). Browse wp-content (themes, plugins, uploads) from Terra Firma → Files: open and edit text and code with syntax highlighting (WordPress's built-in CodeMirror), view images, upload (button or drag and drop), new file/folder, rename, move, copy, zip, unzip, download (folders as zip), search file names, and an activity log of every action.
* Extra security: opening it needs a second check every time — your authenticator code (Terra Firma two-factor) or a 6-digit code emailed to you — and stays unlocked only for this login, for 10–60 minutes. Optional allow-list of administrators, read-only mode, and an email each time it's unlocked. Respects DISALLOW_FILE_MODS and DISALLOW_FILE_EDIT. Not available to AI agents.
* Safety nets: deleting moves to Trash (kept 7–90 days, restorable); saving keeps the previous 10 versions; PHP with a syntax error isn't saved; saving refuses if the file changed since you opened it; paths can't leave wp-content (.., absolute paths, symlinks, and zip files that try to escape are refused); critical files are flagged.
* Email log: emails carrying one-time codes are never stored with their content.

= 0.9.11 =
* Email Delivery: the main and backup mailer are now chosen from dropdowns (grouped into API services, SMTP and this server) instead of logo tiles. The credential fields for the chosen mailers still appear below, and the backup list greys out whichever mailer is the main one.

= 0.9.10 =
* Email log: a sent email that needed the backup mailer shows the main mailer's error as an amber note, not a red error. Dropdown arrows no longer overlap their text. The very first logged email now links from the test result.
* Email Test: "Test PHP mail" button when no mailer is chosen; the AI tool tf_email_check checks PHP mail in that case too.

= 0.9.9 =
* New: Terra Firma → Email. An email log of every email WordPress sends, each with a green ✓ (sent) or red ✕ (failed): All / Sent / Failed counts, search by to/from/subject, date range, sort, pages, a details view with the message and any error, resend (one or in bulk), delete, Delete All Logs and CSV export. Shows which plugin sent each email and which mailer delivered it (including backup-mailer failovers). Works with or without a Terra Firma mailer.
* New: Email Test tab. "Check the connection" signs in to your mail service (all 15 supported services) without sending anything and explains common problems (wrong key, blocked port, app passwords). "Send a test email" to any address, through the main mailer, the backup, or exactly as WordPress sends, as HTML or plain text.
* New settings: keep a log of every email (on by default), save email content for viewing and resending, keep emails for 30 days to forever (default 90).
* New AI tools: tf_email_log, tf_email_check, tf_send_test_email.

= 0.9.8 =
* Fix: the Security Scanner reported Terra Firma's own backup-folder index.php (and other plugins' "Silence is golden" placeholders) as a critical "PHP file in uploads". Tiny comment-only placeholders are now ignored; anything with code is still flagged.

= 0.9.7 =
* Fix: after updating, the Plugins page could still offer an update to the version just installed (until the next check, up to 12 hours). The updater now compares with the version on disk.

= 0.9.6 =
* Fix: the Security Scanner flagged its own signature file as a "Known web shell" (critical) on every site. Signatures are now written so they can't match themselves; real web shells and miners are still caught.
* The scanner no longer warns about a "New administrator account" for the account that installed WordPress.

= 0.9.5 =
* Fix: Page Cache and Firewall ran one save behind. Turning either on wrote its config as "off" (pages were never cached, attacks weren't blocked), and turning the Firewall off left it blocking. Settings now refresh before the cache and firewall rebuild their config, for every way settings are saved (module screens, presets, AI agents, History restore, settings import).
* Fix: MCP tools now reject calls that leave out a required argument with a clear message (tf_backup_status without job_id logged PHP warnings).
* Fix: Overview "Last backup" now counts full-site backups, not only database backups.
* Fix: History no longer shows "aI agent changed…".
* Fix: Enhanced list tables no longer shows an empty filter box for taxonomies with no terms in use.

= 0.9.4 =
* Fix: "Run a test" on AI Site Tuneup no longer shows "Sorry, you are not allowed to access this page" on a new site. It now turns on Performance Insights and starts the first speed test.
* The PageSpeed API key setting now explains that Google's shared keyless limit is often used up (429 errors) and how to get a free key.

= 0.9.3 =
* Updates from GitHub releases: Terra Firma checks github.com/pkevinanthony/terra-firma twice a day and shows new versions on the Plugins page, with release notes under "View details". Works with WordPress automatic updates.
* "Check for updates" link under Terra Firma on the Plugins page.
* When a license server is set (TF_LICENSE_SERVER), updates come from it instead.

= 0.9.2 =
* Licensing with Simple License Server (product slug terra-firma, keys TF-…): License page under Terra Firma with activation, daily check, 14-day grace period for annual licenses, free trials (no grace), masked keys and renewal links.
* Without an active license every module is switched off, including the page cache drop-in, firewall and MCP server; settings are kept and come back on activation. If the license server can't be reached, the last answer is kept.
* Automatic updates for licensed sites through the license server, with "View details" changelog. Update URI header so WordPress.org can never replace Terra Firma with a same-named plugin.
* Licensing is off until TF_LICENSE_SERVER is set (in terra-firma.php or wp-config.php).

= 0.9.1 =
* New Google Analytics module (SEO & Analytics): GA4 tag or Google Tag Manager, skips staff visits, Google Consent Mode v2 (everywhere or EU/UK/Switzerland only), phone/email click, 404 and WooCommerce ecommerce events, and a tag check on your home page. The tag is kept out of JavaScript delaying unless you choose otherwise.
* Analytics reports through a GA4 service account: visitors, page views, engagement and key events vs the previous period, daily visitors, top pages, channels and devices, on a Dashboard widget and for AI agents (tf_analytics_report).

= 0.9.0 =
* The AI Agent page is now called “AI Site Tuneup”, with a link in the Terra Firma menu just above Backups.
* Backups: new guided Restore tab. Choose a backup from this server, an upload, or the cloud; see what's inside (source site, date, WordPress version, database/media); read exactly what will be overwritten; take a safety backup (whole site or database only); tick to confirm and type the domain before anything changes.
* Backups: Cloud sync to Google Drive, Dropbox and FTP / FTPS / SFTP. New backups are copied automatically in resumable 8 MB pieces (any size, any host), with per-destination retention, failure emails, and restore straight from the cloud.
* Restoring a backup from another site keeps this server's cloud connections.
* Connect tab on the AI Agent page is now a four-step guided setup with a live "connected" check.
* Maintenance Mode: six responsive designs (Minimal, Split screen, Aurora, Countdown, Bold, Classic) with a visual picker, live preview, logo, accent colour, background photo, optional countdown to a return time (also sent to search engines as Retry-After) and a contact email.
* AI agent: new tools tf_cloud_backups and tf_copy_backup_to_cloud; tf_list_backups shows cloud copies.

= 0.8.0 =
* New “AI Agent” page in the WordPress admin menu (its own page, not a drawer): Performance first, then SEO, Connect, Tools, Activity and Settings.
* Performance: AI agents propose tweaks; you approve; each approved change (and each one-click fix) is re-tested and shown with before → after score, LCP, TBT, CLS and server time.
* Performance suggestions you can apply and measure in one click.
* SEO: live scoring of titles, descriptions and keywords before anything is saved; every SEO proposal shows the score it will reach.
* MCP: performance and SEO tools listed first; agents are told speed is the priority.

= 0.7.1 =
* Email Delivery: choose a provider from tiles — SendGrid, Mailgun, Brevo, Postmark, Resend, SparkPost, SMTP2GO, Mailjet, Elastic Email and Microsoft 365 (all through their APIs), Amazon SES, Gmail, Zoho, SendLayer, SMTP.com, any SMTP server, or PHP mail.
* Email Delivery: backup mailer — if the main service fails, the email is sent through the backup automatically. Failovers show in the delivery log.
* Email Delivery: separate Force From email / Force From name, test buttons for both mailers, recent delivery log. Credentials can live in wp-config.php as TF_MAIL_{PROVIDER}_{FIELD}.
* Image fields (Admin Bar Logo, login logo, social image) can pick from the Media Library or upload.

= 0.7.0 =
* New Security suite: Firewall, Security Scanner, Security Alerts, Security Headers, and a Security screen with live traffic.
* New Backup & Migration with .wpress compatibility (All-in-One WP Migration), unlimited upload size, resumable jobs and safe URL replacement.
* New native MCP server with 50+ tools for WordPress and Terra Firma, per-app keys and an activity log.
* AI Connection moved to the new AI & Agents category.
* Security headers are now sent on cached pages too; the firewall runs before the page cache.

= 0.6.0 =
* New Performance & Cache category: Page Cache, Cache Preload, CSS & JavaScript Optimization, Media & Fonts Optimization, CDN & Cloudflare, Database Cleanup, Performance Insights & AI.
* New Performance screen with cache status, preload progress, environment checks, PageSpeed tests, one-click fixes, “Explain with AI”, server rules and AI approvals.
* New AI Connection module. Keys saved on the AI SEO Assistant move there automatically.
* AI agents can check speed, clear the cache and propose performance settings through MCP.
* Deactivating the plugin removes the cache drop-in, the WP_CACHE line and any .htaccess rules.

= 0.5.1 =
* Fixed “Sorry, you are not allowed to access this page” on the Presets, History and Tools tabs, and on the Replace Media screen.

= 0.5.0 =
* New SEO category: SEO module and AI SEO Assistant.
* SEO dashboard with site audit, bulk editor, AI approvals and agent connection guide.
* Partial module saves keep fields that weren't sent.

= 0.4.0 =
* Redesigned dashboard: Overview with health score and quick fixes, module browser with instant switches and Undo, settings side panel, risk confirmations, overlap warnings for 30+ common plugins, presets, and restorable settings history.
* Saving one module no longer touches any other module's settings.

= 0.3.0 =
* 15 new modules: Two-Factor Authentication, CAPTCHA, Custom Post Types & Taxonomies, User Role Manager, View Admin as Role, Media Categories, Admin Columns Manager, Database Backup, Post Type Switcher, Dashboard Access Control, Admin Bar Logo, Navigation Menu Duplicator, Multiple User Roles, Image Sizes Panel, Local User Avatars.
* Built-in QR code generator (no external services) for 2FA setup.
* Permalinks refresh automatically after settings change.

= 0.2.0 =
* Framework: repeater and custom field types, sortable lists, wide cards, Modules submenu.
* 22 new modules, including Code Snippets Manager, Redirect Manager, Admin Menu Organizer and Content Order.

= 0.1.0 =
* First release: framework plus 29 modules.
