=== Performant Schema Markup ===
Contributors: performantweb
Tags: schema, structured data, json-ld, rich snippets, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Checks your structured data against Google's requirements on your own site, adds what's missing, and never duplicates your SEO plugin's.

== Description ==

Performant Schema Markup is in development and not yet released.

Performant Schema Markup is a structured data checker for WordPress. It reads each of your pages the way a visitor gets it, lists every JSON-LD block it finds with who printed it, and tests it against Google's published requirements. Use it to fix structured data errors, a product schema with a missing field, or duplicate schema markup.

The plugin's screen is under Tools → Schema Markup. Nothing is checked until you press Check now there. The check reads only your own site's pages: it requests no other host.

**What is checked**

Five kinds: Article (including NewsArticle and BlogPosting), Product with its offers, ratings and reviews, Organization, LocalBusiness and BreadcrumbList. A block that isn't valid JSON is reported as an error, and a type the plugin has no rules for is listed as "Not checked", never as fine.

Google decides whether to show a rich result. Meeting its requirements makes a page eligible; it is not a guarantee.

**What it adds**

Nothing is added to any page until a check has finished and you press Switch on. Before that, the plan on the Pages tab shows what would be added and what would be left alone.

The Settings tab holds a switch for each kind with its plan line and what is left out, the article type for each post type, your organisation's details (name, logo, profile links, phone, email and address) and Switch everything off. At the foot of the screen, "Keep data when the plugin is deleted" is off unless you tick it.

* Organization on the home page.
* Article on posts (and any post type you choose).
* The brand on WooCommerce's Product.

When Yoast SEO or Rank Math is active, what is added goes into its graph and only what is missing: the plugin adds a property only where the other item lacks it, and never prints a type that something else already prints, or changes or removes what another plugin printed. When neither is active, it prints one JSON-LD block of its own.

Only what the page shows is marked up: a name, author, image, phone number, email address, postal address or brand is printed only when the check found it on the page.

**Also**

* WP-CLI: `wp performant-schema check`, `list`, `show`, `plan`, `enable` and `disable`.
* Copy diagnostics, and a Site Health info section, for support requests.
* Everything is free. There is no account, no card, and nothing is sent to us or to anyone else.

**What it does not do**

* FAQ markup: Google no longer shows FAQ rich results, so generating it would promise something that can't happen.
* Printing LocalBusiness or a breadcrumb trail: both are checked, but printing LocalBusiness well needs a business subtype, opening hours and coordinates, and a breadcrumb trail needs a visible breadcrumb to mark up.
* Checks on a schedule: every check is started by you.
* Microdata and RDFa: only JSON-LD is read. A page that has the other formats gets a note saying so.

== External services ==

None. The check requests only your own site's pages. The link to Google's Rich Results Test is a plain link that opens in your browser and carries no page address.

== Privacy ==

* The plugin stores the organisation details you enter, which are printed on the home page only where the page shows them.
* It stores the addresses of your public pages with the findings, not the values found on them.
* Nothing about visitors or users is stored, and nothing is sent to us or anyone else.

== Frequently Asked Questions ==

= Can I run it from WP-CLI? =

Yes. `wp performant-schema check` checks every page and prints the count per status; `wp performant-schema check --url=<page address>` checks one page and prints its findings. `wp performant-schema list [--status=<slug>] [--post_type=<type>] [--format=table|json|csv]` lists the checked pages, and `wp performant-schema show <address>` shows one page's items, findings and notes. `wp performant-schema plan` prints the plan and what is left out, `wp performant-schema enable` switches on as the plan says, and `wp performant-schema disable` switches everything off. Exit codes: 0 done, 1 refused (a check is already running, no check has finished or your plugins or theme changed since the last one so `enable` waits, or the table is missing), 2 a wrong option or an address that is not a page of this site.

= Does it work with Yoast SEO, Rank Math and WooCommerce? =

Yes. When Yoast SEO or Rank Math is active, what the plugin adds goes into its graph, and only the properties its item lacks. On a WooCommerce product, WooCommerce's own Product gets the brand it lacks; a Product is never added. A page's own markup is never changed or removed.

= Why isn't something added to my pages? =

Nothing is added until you press Switch on, and a kind is added only after a check has run. If a kind is pending, held or ready, the Settings tab says so. "Run a check first." means no check has finished yet. "Your plugins or theme changed since the last check. Check again, then switch on." means something changed since the last check, so the plugin can't know what is on your pages now.

= Why was a property left out? =

A name, author, image, phone number, email address, postal address or brand is printed only when the check found it shown on the page, because search engines say not to mark up content a reader can't see. The left-out list on the Settings tab shows each one and why. Show it on the page, check again, and it can be added.

= A structured data block on this page isn't valid JSON, so search engines can't read it. =

A plugin or theme prints a block that doesn't parse. Find the setting that prints it and correct it or switch it off. The finding shows the start of the block.

= This plugin should add {kind} here, but it wasn't found on the page. =

The plugin is switched on for that kind, but the page doesn't carry it. Your theme may not call `wp_head`, or another plugin may remove structured data from this page. Use Copy diagnostics when you ask for help.

= That address isn't a published page of this site. =

"Check a page" takes the address of the home page or of a published, public page of this site. A draft, a password-protected page, an attachment, WooCommerce's shop, cart, checkout and account pages, and another site's address are refused.

= The check isn't moving. Your site's background tasks may be blocked: see Site Health → Status. =

A check runs in the background through WP-Cron. When WP-Cron is disabled or your server refuses requests to itself, the check waits. Open the screen to let it continue, or fix what Site Health → Status reports.

= The logo must be at least 112 by 112 pixels. =

Google asks for a logo of at least 112 by 112 pixels. Choose a larger image in the organisation details.

= Why no FAQ markup? =

Google's documentation says FAQ rich results are no longer shown. Generating the markup would promise something that can't happen.

= What happens when I delete the plugin? =

Its options, table, event log and scheduled jobs are deleted. If you ticked "Keep data when the plugin is deleted", the settings, organisation details, results and event log stay, so installing it again picks up where you left off. Nothing is printed until a check has run again.

= Filters for developers =

* `perfschema_capability`: the capability needed for every screen and route (default `manage_options`).
* `perfschema_max_urls`: how many pages a check run covers (default 500).
* `perfschema_type_map( $map )`: add types to a kind.
* `perfschema_organization( $item )` and `perfschema_article( $item, $post )`: change our own items before they are merged; an empty array drops the item.
* `perfschema_product_brand( $name, $product )`: the brand put on a WooCommerce product.
* `perfschema_check_request_args( $args, $url )`: the arguments of the check's request, for hosts that need basic auth on loopbacks.
* Action `perfschema_check_finished( $counts )`: after a check run finishes.

== Changelog ==

= 0.2.0 =
* In development.
* Upgrading from 0.1 widens the pages table's post_type column for taxonomy terms and marks the site stale, so Check now runs again before anything new is printed.
* Check: TechArticle, ScholarlyArticle and Report are checked by the Article rules (they were "Not checked" in 0.1).
* Settings → "Also check category, tag and other archive pages" (off by default) adds term archives to the check; the Pages tab gets an "Archives" filter.
* Check: reads social card tags (Open Graph and `twitter:`) and reports missing, repeated and invalid ones; a page with no structured data and no card tags is now a warning, not "none".
* Settings: the organisation form gets Business type, Price range and Opening hours (saved only; nothing is printed from them yet).
* With a business type chosen, the home page's item is that type (same `@id`) with price range and opening hours, held and checked as shown like the phone; another source's Local business is completed with them, its type untouched.
* Social cards: the plan for the new Social cards kind (switch, plan line, which card tags other sources print, left-out list); nothing is printed yet.
* The Settings tab, the plan and `wp performant-schema plan` list every kind, Social cards included.
* Check: reads the breadcrumb trail a page shows (nothing is printed yet) and warns when a page has a breadcrumb trail of ours and one from another plugin.
* Breadcrumb trail: the plan per post type (switch, plan line, which post types show a trail we can match, left-out list); nothing is printed yet.
* Breadcrumb trail: once switched on, single posts and pages of a ready post type get our BreadcrumbList, in Yoast SEO's or Rank Math's graph when it has no trail, otherwise in our block; another source's trail is never touched.

= 0.1.0 =
* In development.
* Tools → Schema Markup: the status header, Check now with progress and Cancel, and the Pages tab with each page's findings.
* WP-CLI: `wp performant-schema check`, `list`, `show`, `plan`, `enable` and `disable`.
* Yoast SEO and Rank Math: when either is active, our Organization (home page) and Article (single posts) go into their graph instead of a block of our own. Their item of that kind gets only the properties it lacks (a LocalBusiness counts as the organisation); when they have none, ours is added to their graph. Rank Math's Product gets the brand it lacks; a Product is never added.
* WooCommerce: on a single product, WooCommerce's own Product gets the product's brand (`brand.name`, the first brand by name) when it has none. Developers can change the name with the `perfschema_product_brand` filter.
* The plan and Switch on: nothing is printed until you switch on, and the plan shows what will be added.
* A single check of a sample page (the newest post of a type, or the home page) updates the left-out list at once.
* What is added: Organization on the home page, Article on posts, the brand on WooCommerce's Product; only what the page shows.
* The Settings tab and the organisation details.
* Copy diagnostics.
* Settings stored for the coming Settings tab: article types per post type (Article by default for posts), the organisation details (the site title and site logo on first activation) and their field rules.
