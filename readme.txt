=== Performant Schema Markup ===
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

The plugin's screen is under Tools → Schema Markup. Nothing is checked until you press Check now there: the plugin then reads each of your pages, from your own site only, and lists the structured data it found with what to fix.

== Frequently Asked Questions ==

= Can I run it from WP-CLI? =

Yes. `wp performant-schema check` checks every page and prints the count per status; `wp performant-schema check --url=<page address>` checks one page and prints its findings. `wp performant-schema list [--status=<slug>] [--post_type=<type>] [--format=table|json|csv]` lists the checked pages, and `wp performant-schema show <address>` shows one page's items, findings and notes. Exit codes: 0 done, 1 refused (a check is already running, or the table is missing), 2 a wrong option or an address that is not a page of this site.

== Changelog ==

= 0.1.0 =
* In development.
* Tools → Schema Markup: the status header, Check now with progress and Cancel, and the Pages tab with each page's findings.
* WP-CLI: `wp performant-schema check`, `list` and `show`.
* Yoast SEO and Rank Math: when either is active, our Organization (home page) and Article (single posts) go into their graph instead of a block of our own. Their item of that kind gets only the properties it lacks (a LocalBusiness counts as the organisation); when they have none, ours is added to their graph. Rank Math's Product gets the brand it lacks; a Product is never added.
* WooCommerce: on a single product, WooCommerce's own Product gets the product's brand (`brand.name`, the first brand by name) when it has none. Developers can change the name with the `perfschema_product_brand` filter.
* Settings stored for the coming Settings tab: article types per post type (Article by default for posts), the organisation details (the site title and site logo on first activation) and their field rules.
