# SPEC: Performant Schema Markup

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-schema-markup` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | search-growth |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-schema-markup.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfschema_` (options, hooks, table); REST `performant-schema/v1`; namespace `Performant\SchemaMarkup`; CLI `wp performant-schema` |

## 1. One-liner

Checks your structured data against Google's requirements on your own site, adds what's missing, and never duplicates your SEO plugin's.

(136 characters.)

## 2. The problem and who has it

Structured data (JSON-LD) tells search engines what a page is: an article, a product, a business. On a WordPress site it comes from several places at once: the SEO plugin, WooCommerce, the theme, a schema plugin. Nobody shows the owner what the page ends up with. Two plugins print the same Article, a product has no price in its markup, a block is broken JSON, and the owner finds out weeks later from Search Console, in words that don't say what to change in WordPress.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or shop owner | "Is my structured data right, and if not, what do I change?" | One list of pages, each problem with its cause and a fix in WordPress terms |
| SEO consultant or agency | Find duplicates and missing properties after a theme or plugin change | Every page's items, whoever printed them, checked the same way; exportable from the command line |
| Developer | Add the missing pieces without fighting the SEO plugin | Nothing printed twice; nothing another plugin set is changed; filters for the rest |

## 3. Evidence: the pains we fix

From 102 one- and two-star reviews of the category's top plugins, keyword-tagged, 10% from the last 24 months (factory research, 2026-12-06), the plugin pages and the two support threads read on the dates in §16.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Two sources print the same type. A support reply in one thread says a "3rd party source" also generates the Article and that one of the two has to be disabled | [thread](https://wordpress.org/support/topic/duplicate-schema-article/), [thread title: "Schema.org markup shown 2 schema for same post"](https://support.rankmath.com/?p=761650) | Must never 1: where a source we know prints a type, we add only the properties it lacks, into its own item; where a source we don't know prints it, we leave the type alone. The check reports every duplicate, whoever caused it (F2, F4, F5) |
| P2 | "Pro or else its useless"; "Important features behind paywall" (35% of low-star reviews are about billing or licensing). One competitor's page lists Product and LocalBusiness among its premium-only types | [review](https://wordpress.org/support/topic/pro-or-else-its-useless/), [two-star reviews](https://wordpress.org/support/plugin/schema/reviews/?filter=2), [Schema](https://wordpress.org/plugins/schema/) | The check covers every item on the page, products included, and everything in §7 is free |
| P3 | "Not working with products/woocommerce" | [two-star reviews](https://wordpress.org/support/plugin/schema/reviews/?filter=2) | WooCommerce's own Product markup is checked against Google's product requirements, and completed, never replaced (F2, F5) |
| P4 | "Displays on front end – publically on your pages" | [review](https://wordpress.org/support/topic/displays-on-front-end-publically-on-your-pages/) | Must never 6: the plugin adds JSON-LD only. Nothing a visitor can see, and no script or style, is ever added to a page |
| P5 | Crash and performance reports (36% of low-star reviews) | [review](https://wordpress.org/support/topic/broken-link-46/), factory research theme counts | +0 queries and 0 bytes on pages we add nothing to; counted budgets on the pages we do (§10); the check runs in the background in small batches |
| P6 | Support complaints (31% of low-star reviews): "Worse support ever" | [review](https://wordpress.org/support/topic/worse-support-ever-2/) | Every finding states its cause and a fix; Copy diagnostics gives support the whole picture in one paste (F7) |
| P7 | Markup that was right last year stops earning anything: Google removed FAQ rich results in 2026 | [Google's documentation updates](https://developers.google.com/search/docs/appearance/structured-data/faqpage) (§16) | The rules are one dated data file; the screen shows its date; no FAQ markup is generated (§7) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [SureRank SEO](https://wordpress.org/plugins/surerank/) | 300,000+ | 2026-11-23 (API, 12-06); "1 week ago" on the page copy of 2026-12-17 | 4.8/5 (60: 55 five-star, 3, 0, 1, 1 one-star; 3% are 1–2★) | A complete SEO plugin with schema built in: Article, Product, Organization, Person, Event and breadcrumbs, a per-page Schema tab, and a builder for custom JSON-LD. Requires WordPress 6.7 and PHP 7.4 | It is the SEO plugin, not a companion to one: its page offers migration from other SEO plugins. Its page describes site and page SEO checks, but no check of a page's structured data against Google's per-type requirements; the one other schema source its changelog names is a single plugin, beside which its own schema switches off |
| [Schema & Structured Data for WP & AMP](https://wordpress.org/plugins/schema-and-structured-data-for-wp/) | 100,000+ | 2026-11-23 (API, 12-06); "3 weeks ago" on the page copy of 2026-12-17 | 4.5/5 (252: 214, 9, 3, 3, 23; 10% are 1–2★) | The closest product: more than 35 schema types, 11 blocks, conditions for where each type shows, importers from other schema plugins, AMP support | Its description does not mention a check against Google's requirements, or what happens when the SEO plugin already prints a type. Reviews fetched from other platforms are marked Premium. Requires WordPress 5.3 and PHP 5.6.20 |
| [Schema](https://wordpress.org/plugins/schema/) | 30,000+ | 2025-06-14 (API, 12-06); "2 years ago" on the page copy of 2026-12-18; tested up to WordPress 6.8.13, with wordpress.org's warning that it hasn't been tested with the latest 3 major releases | 4.3/5 (221: 171, 8, 5, 7, 30; 17% are 1–2★) | Automatic JSON-LD with minimal settings; article types, breadcrumbs, author pages; says it works with Yoast SEO | Product, LocalBusiness, FAQPage, Event and others are premium-only types on its page; WooCommerce support is a premium extension; for validation its page points to a Google testing tool outside the site |

**Our angle in one sentence:** the plugin that reads the page a search engine reads, tells the owner what is wrong with the structured data on it and how to fix it, and adds only what is missing.

We do not compete on the number of types. A site with an SEO plugin already has most of its markup; what it lacks is a check, and the last few properties.

**Parity with the closest competitor's free version** (Schema & Structured Data for WP & AMP, page copy of 2026-12-17; the description only, the plugin was not installed). Rows from the other two pages follow it.

| Their free version | Ours | Where |
| --- | --- | --- |
| More than 35 schema types (Article, BlogPosting, NewsArticle, Product, LocalBusiness, Recipe, Event, VideoObject and others) | v0.1 adds Organization and Article (Article, BlogPosting or NewsArticle) and completes WooCommerce's Product; the check covers those plus LocalBusiness, BreadcrumbList, and ratings and reviews inside a Product, whoever printed them. Other types later | F2, F5, §7 |
| Schema templates and conditional display (where each type shows) | v0.1: one article type per post type; no conditions | F5 |
| "Knowledge Base" support (organisation details) | v0.1: name, logo, profiles, phone, email, address | F6 |
| JSON-LD format | v0.1 | F5 |
| Unlimited custom post types | v0.1: any viewable post type (`is_post_type_viewable()`) can be given an article type | F5 |
| Minimal settings and a setup wizard | v0.1: no wizard; one check, then one button | F4 |
| Breadcrumbs | v0.1: checked wherever a theme or plugin prints them; printing our own later | F2, §7 |
| Advanced settings: Defragment, Add in Footer, Pretty Print, MicroData CleanUp | not doing: we never remove or rewrite another source's markup | Must never 2 |
| Full AMP compatibility | later | §7 |
| Migration from other schema plugins | later | §7 |
| Compatibility with rating, forum, job-board and event plugins | later | §7 |
| Review module (a rating box with pros and cons) and Google Review | not doing: it adds visible content to pages | Must never 6 |
| *Premium:* reviews fetched from 75+ platforms | not doing | — |
| Schema type blocks (FAQ, How To, Recipe, Event, Job, Course, Q&A, Book, Location, Live Blog, Reviews Collection) | not doing in v0.1; FAQ not at all while Google shows no FAQ rich results | §7 |
| Archive page listing; comments | later | §7 |
| Extensions on its page: WooCommerce compatibility | v0.1: WooCommerce's Product is checked and completed | F2, F5 |
| Extensions on its page: WPML, Polylang, event, recipe, course, real estate, job posting, Q&A, FAQ | later | §7 |
| *Schema:* markup added automatically, enabled per post type | v0.1, after the owner switches it on | F4, F5 |
| *Schema:* Report, ScholarlyArticle, TechArticle, Blog, CollectionPage, ItemList, AboutPage, ContactPage, Person, WPHeader, WPFooter, video and audio objects for embeds | later; v0.1 has no rules for them, so they are listed as "Not checked" | F2, §7 |
| *Schema:* logo, contact numbers and social profile links | v0.1 | F6 |
| *Schema:* sitelinks search box and site name | not doing in v0.1: the WebSite item is left to the SEO plugin | §7 |
| *Schema:* validation through a Google testing tool | v0.1, on the site itself, with a link to open Google's Rich Results Test | F1 to F3, F7 |
| *Schema:* works with Yoast SEO; reuses data other plugins saved in post meta | v0.1: Yoast SEO and Rank Math, through their documented filters; no reading of other plugins' post meta | F5 |
| *SureRank:* per-page Schema tab | later | §7 |
| *SureRank:* builder for custom JSON-LD | not doing | §7 |
| *SureRank:* schema type suggestions from an AI service | not doing: no AI features | STANDARDS N5 |

**Parity rows moved from later to v0.2** (the rows above keep their v0.1 wording; the row of the same name below is the v0.2 answer). Facts about other plugins are only those in the rows above.

| Their feature (row above) | Ours in v0.2 | Where |
| --- | --- | --- |
| Breadcrumbs: "printing our own later" | **v0.2:** printed only where the page already shows a breadcrumb trail, and never where anything else prints one | F9 |
| More than 35 schema types: LocalBusiness | **v0.2:** the organisation can be a Local business (type, price range, opening hours), printed or completed on the home page | F10 |
| *Schema:* Report, ScholarlyArticle, TechArticle | **v0.2:** counted as Articles and checked by the Article rules. Blog, CollectionPage, ItemList, AboutPage, ContactPage, Person, WPHeader, WPFooter and video and audio objects stay "Not checked" (open question 9) | F11, §15 |
| Archive page listing | **v0.2:** category, tag and other public term archives can be added to the check (off until the owner turns it on); we print nothing on them | F12 |
| Full AMP compatibility | later: nothing is known from the pages read about how an AMP page is served (open question 6) | §15 |
| Migration from other schema plugins | not written: it reads and moves other plugins' data (Decisions for Mike in the PR) | — |
| Compatibility with rating, forum, job-board and event plugins | later: needs each plugin's documented filter read first (open question 7) | §15 |
| Comments | later (open question 10) | §15 |
| Extensions on its page: WPML, Polylang, event, recipe, course, real estate, job posting, Q&A, FAQ | later (open questions 7 and 8); FAQ never (§7) | §15 |
| *SureRank:* per-page Schema tab | not written: it stores post data and changes uninstall (Decisions for Mike in the PR) | — |
| *(new, Mike 2026-12-24)* Social preview cards: the title, text and image a shared link shows | **v0.2:** Open Graph and the matching card tags, printed only for the tags nothing else prints | F8 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Schema Markup |
| Tags (up to 5) | schema, structured data, json-ld, rich snippets, woocommerce |
| Other phrases for the readme | fix structured data errors; product schema missing field; duplicate schema markup; schema markup for WordPress; structured data checker |

How these were chosen: the category's plugins are named for "schema" and "structured data"; the first two phrases are seed searches from the factory research. `woocommerce` names a product we work with (NAMING rule 4). Volumes were not measured (METHOD.md, known limits).

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 3 is stricter than the plugins read, on Google's own guideline; rule 6's first step (a check before anything is printed) is no more setup than the closest competitor asks for.

1. **Print a type that something else already prints on that page.** Where Yoast SEO, Rank Math or WooCommerce prints an item of a kind we handle, we add only the properties it lacks, into its item. Where a source we don't know prints it on a sample page, the check that finds it switches the kind off (F4). After every finished check run, no sample page has two items of one kind where one is ours.
2. **Change or remove anything another plugin printed.** We add a property only where the other item's is missing (absent, null, an empty string or an empty list, as in F2). A value that is there (not missing in that sense) stays as it is, and nothing is deleted (STANDARDS N9). Other plugins are reached only through the filters their own documentation or source gives (§16).
3. **Mark up what a reader can't see.** A name, author, an Article's image, a phone number, email address, postal address or brand (the *shown properties*, §8) is printed only when the latest check found it on the sample page (F4). The organisation's logo, dates and addresses of pages and profiles are not held to this. Google's general guidelines say not to mark up content that is not visible to readers.
4. **Promise a rich result.** Google decides what it shows, and says it does not guarantee that structured data appears in results. Our best status reads "No problems found". A test greps the plugin's strings and readme: "guarantee" appears only in sentences that say there is none, and "rank higher", "boost" and "instant" do not appear (whole words, any case, so "instance" doesn't match).
5. **Contact another host.** The check requests the site's own pages and nothing else, and only after the owner presses a check button, saves the organisation details (which rechecks the home page, F6) or runs the command. Activation makes no request. No address is sent to any testing service (request-log test, STANDARDS N4).
6. **Add anything to a page before the owner switches it on, or anything visible ever.** Until Switch on, the plugin prints nothing (the check's own requests get one HTML comment, F1). After it, the plugin prints JSON-LD only: no visible markup, no script that runs, no style.
7. **Do unbounded work** (STANDARDS N8). A check run goes through the job runner, in batches, one request a second; a single check is one page and one request. The table and the log have row caps (§9).
8. **Call something fine that it couldn't read.** A block that isn't valid JSON is an error. A type we have no rules for is listed as "Not checked", never counted as "No problems found". The screen shows the date of the rules.
9. **(v0.2) Print a social card tag that something else prints, or print one that isn't true of the page.** The card tags of F8 are `<meta>` elements in the page head: not visible, no script, no style, so rule 6's "JSON-LD only" is widened for them and for nothing else. Each tag is printed only when the latest check found no other source printing that tag on the sample page, and its text, address or image only when the page shows it (rule 3). A test greps the build for any other output. Rules 1, 2, 3, 5, 6 and 7 apply to every v0.2 feature as they do to v0.1.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| The check: read each page as a visitor gets it, list every JSON-LD item on it with who printed it, and test it against Google's published requirements | up to 500 pages a run: the home page and the sample pages (§8) always, then the most recently changed published posts of every viewable post type (`is_post_type_viewable()`), products included (the cap is filterable; WooCommerce's shop, cart, checkout and account pages are left out, F3), and any single page on demand; started by the owner |
| Kinds checked | Article (Article, NewsArticle, BlogPosting), Product with its offers, ratings and reviews, Organization, LocalBusiness, BreadcrumbList |
| Duplicates, blocks that aren't valid JSON, and marked-up content that isn't shown on the page | reported on every checked page |
| Adding what is missing | Organization on the home page; Article on posts (and any post type the owner chooses); the brand on WooCommerce's Product. Into Yoast SEO's or Rank Math's graph when one is active, otherwise in one block of our own |
| Organisation details | name, logo, profile links, phone, email, address |
| WP-CLI, Copy diagnostics, Site Health info | yes |

The plugin does the whole job for one site: it shows what is wrong with the structured data on every recent page, and fills the gaps it can fill safely. All of it is free: no account, no card, nothing sent to us or to anyone else.

**Not doing (v1), and why:**
- **FAQ markup.** Google's documentation updates say FAQ rich results are no longer shown, and the FAQ documentation was removed in June 2026 (§16). Generating it would promise something that can't happen.
- **Printing LocalBusiness or a breadcrumb trail.** Both are checked. Printing LocalBusiness well needs a business subtype, opening hours and coordinates; printing a breadcrumb trail needs a visible breadcrumb to mark up (Must never 3), and themes, WooCommerce and SEO plugins that show one already mark it up. Later.
- **Other types** (Event, Recipe, Video, JobPosting, HowTo, Course, Review and the rest), **type blocks, per-post overrides, archive pages, AMP, WPML or Polylang integration, importers:** parity rows marked later; added from support requests.
- **A custom JSON-LD builder.** It can't be checked against anything, and it is the easiest way to mark up what isn't on the page.
- **Review boxes, and star ratings of the business itself.** A review box adds visible content (Must never 6), and Google's review snippet rules make a business's own reviews of itself ineligible for stars (§16).
- **Checks on a schedule.** Every check in v0.1 is started by the owner.
- **Microdata and RDFa.** Only JSON-LD is read. A page that has the other formats gets a note saying so.
- **Checking image sizes.** It would mean downloading every image.
- **Removing or rewriting another source's markup** (Must never 2). The fix for a duplicate between two other sources is shown as words: which two, and where to switch one off.
- **Search Console data.** The check works from Google's published requirements, on the site.

### v0.2: the second version

Written from every **later** line above, on 2026-12-25 (the issue's Decisions: Mike, 2026-12-25, and for social cards 2026-12-24). It stays free, sends nothing off the site, adds no dependency and stores no new personal data. v0.1 text above is unchanged. Everything in this block is marked **v0.2**.

| Capability | In v0.2 | Flow |
| --- | --- | --- |
| Social preview cards: Open Graph and the matching card tags for the front page, single posts of post types with an article type, and single products | **v0.2**, only the tags nothing else prints, only what the page shows | F8 |
| A breadcrumb trail of our own | **v0.2**, only on pages that already show a trail, and only where nothing else prints one | F9 |
| Local business: type, price range, opening hours | **v0.2**, from the organisation details | F10 |
| More article types checked | **v0.2** | F11 |
| Archive pages in the check | **v0.2**, off until switched on | F12 |

**Not in v0.2, and why** (Open questions in §15 unless noted):
- **Importers from other schema plugins** and **per-post overrides** (a per-page Schema tab): each reads or stores data outside our options and touches uninstall; Mike decides (PR description).
- **AMP, WPML and Polylang, rating, forum, job-board and event plugins, comments, and the types Event, Recipe, Video, JobPosting, HowTo, Course, Review, Person:** each needs facts this file does not hold (a plugin's documented hook, Google's requirements for the type). Questions 6 to 10.
- **Opening coordinates (`geo`)** of a Local business: not shown on a page, so Must never 3 would forbid it (question 11).
- **Everything in "Not doing (v1)"** above stays out, FAQ markup included.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\SchemaMarkup`, under `src/`), its empty and error states, and what it leaves out. Capability for every screen, route and action: `manage_options` (filter `perfschema_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1, the checker, which prints nothing: `Lifecycle`, the table, the schema lab (§12), F1, F2, F3 and the Pages tab and status header of F7. Milestone 2, adding what is missing: F5 (`Output\*`), F4 (the plan and Switch on), F6 and the Settings tab. Milestone 3: WP-CLI, Copy diagnostics, the multisite suite, and the nightly runs beside the real Yoast SEO and Rank Math. Open questions 1 to 4 touch milestone 2 only; question 5 touches milestone 3.

**Words used below.**
- An *item* is one JSON-LD object that has an `@type`, at the top level of a block or inside its `@graph`. Objects nested inside an item's properties are part of that item, not items.
- A *kind* is a family of types that share rules. The five kinds and their types:

| Kind (stored slug) | Shown as | Types counted | We add it |
| --- | --- | --- | --- |
| `article` | Article | `Article`, `NewsArticle`, `BlogPosting` | yes |
| `product` | Product | `Product` | only the brand, into an existing item |
| `organization` | Organization | `Organization`, `OnlineStore` | yes |
| `local_business` | Local business | `LocalBusiness`, `Store`, `Restaurant` | no |
| `breadcrumb` | Breadcrumb | `BreadcrumbList` | no |

  An item whose `@type` is a list belongs to the first kind in this table that any of its types matches. The filter `perfschema_type_map` adds types to a kind. An item of no kind is an *unknown item*.
- A *source* is who printed an item (stored slug, shown as): `ours` (This plugin), `yoast` (Yoast SEO), `rankmath` (Rank Math), `woocommerce` (WooCommerce), `other` (Your theme or another plugin). The first three after `ours` are the *known sources*.
- A *tracked page* is a row of the table: the home page, or one published post without a password of a viewable post type (`is_post_type_viewable()`), other than attachments and WooCommerce's own shop, cart, checkout and account pages (F3).
- A *check run* is one press of Check now or one `wp performant-schema check` without `--url`. A *single check* checks one page at once.
- The *sample pages* are the home page, the most recently modified published post without a password of each post type that has an article type (F5), and, when WooCommerce is active, the most recently modified published product without a password. A post type with no such post has no sample page. Sample pages are always part of a check run (F3).
- *Ours* means an item whose source is `ours` (above): what this plugin printed, found on the page by the check like anything else. Our items are checked by the same rules as every other item and count in `duplicate`, but they never count as "another source already prints this kind" when the plan is computed (F4).
- *Switched on* means the option `enabled` is 1 (F4). Until then nothing is printed.
- The *shown properties* are the ones a reader should be able to see (Must never 3): `headline`, `author` and `image` of an Article; `name`, `telephone`, `email` and `address` of an Organization; `name` and `brand` of a Product; `name`, `telephone` and `address` of a Local business. A Breadcrumb has none.
- The *left-out list* is, per kind, the shown properties we would print that the latest check did not find in the sample page's text (F4).

**F1 Reading a page.** Code: `Check\Fetcher`, `Check\Extractor`. The site requests its own page as a logged-out visitor: `wp_safe_remote_get`, no cookies, `redirection` 0, a 10-second timeout, the first 2 MB of the body, user agent `PerformantSchemaMarkup/<version>`, and the query argument `perfschema_check=<token>`. The token is 32 random characters kept in the transient `perfschema_check_token`. A new token is made at the start of each check run and each single check, so no two checks request the same address; each batch of a run only extends its expiry to 10 minutes from then. The token keeps page caches from answering with a stored copy, and it asks our own front-end code for the marker below. One request a second at most. The fetcher does not go through CORE C7, which would write one log entry per page: a check run writes one summary entry to the event log (counts per status) and one entry for each page that could not be checked, holding the post ID (0 for the home page) and the HTTP code or error class (`timeout`, `dns`, `tls`, `refused`), never an address or any page content.

`Extractor` takes the HTML and returns:
- *The items.* Every `<script type="application/ld+json">` element is decoded with `json_decode`. A block that can't be decoded is kept as an unparsable block. From a decoded block: an object with `@graph` gives the objects in that list; a list gives its objects; any other object is one item. Objects without `@type` are ignored. A property whose value is only `{"@id": "…"}` is read as the item on the same page that has that `@id`, when there is one, up to three steps deep; this is how `author` is found when it lives in its own node. Two items with the same non-empty `@id` are read as one item with the properties of both (the first value wins). At most 50 items a page are kept.
- *The page's text.* The `<title>`, plus the body with `<script>`, `<style>`, `<noscript>`, `<template>` and elements that have the `hidden` attribute removed, tags stripped, plus every `alt` attribute; entities decoded, white space collapsed, lower-cased. Text hidden by CSS can't be told apart and counts as shown (a known limit).
- *The image addresses:* every `src`, `srcset`, `data-src` and `data-srcset` value of `<img>` and `<source>` elements in the body.
- *The marker.* When the request carries the current token, `Output\Printer` adds one HTML comment at `wp_footer`, priority `PHP_INT_MAX`: `<!-- perfschema-check {"fired":[…],"found":{…},"added":{…},"printed":[…]} -->`. `fired` lists the known sources whose filter ran in this request; `found` gives, per known source, `kinds` (the kinds its data held before we touched it) and `ids` (an 8-character CRC32 hash, in hex, of the `@id` of each item it held; 50 hashes at most on the page, all sources together, matching the 50-item cap below); `added` gives, per kind, the properties we added to another source's item; `printed` lists the kinds we put in as whole items. On a token request the adapters of F5 listen and record even when the plugin is not switched on; they add nothing unless it is. Without a valid token no comment is printed. The comment is 2 KB at most; with the caps above (three known sources, five kinds, 50 hashes of 11 bytes each) it stays near 1.2 KB, and a test fills every field to its cap and asserts the 2 KB limit, so nothing is ever cut. A page with no marker (a theme that doesn't call `wp_footer`, or the plugin's front-end code not loaded) is read with an empty marker.
- *Notes:* `other_format` when the HTML has an `itemscope` or `typeof` attribute; `partial` when the body was cut at 2 MB or more than 50 items were found.

The source of an item, the first line that applies: (1) it sits in a block whose script element has the `data-perfschema` attribute, or its `@id` is one of ours (F5): `ours`; (2) the hash of its `@id` is in a known source's `ids`: that source; (3) it has no `@id` and another item of its block got a source by line 2: that source; (4) otherwise `other`.

- [ ] Given a lab page with three blocks (one Article object; one `@graph` holding a WebSite and an Organization; one list of two BreadcrumbList objects), when it is read, then 5 items are returned, of kinds `article`, none, `organization`, `breadcrumb`, `breadcrumb`.
- [ ] Given an Article whose `author` is `{"@id":"#p1"}` and a Person node `#p1` with the name "Avery Lab" on the same page, then the Article's `author.name` reads "Avery Lab".
- [ ] Given a block with a trailing comma, then it is returned as an unparsable block and the page's other blocks are still read.
- [ ] Given a check of one page, then the request log shows exactly one check request (§12), to the site's own host, with the `perfschema_check` argument and our user agent, and no request to another host.
- [ ] Given a page requested without the token, or with a wrong one, then its HTML has no `perfschema-check` comment.
- [ ] Given a post page where the Yoast stub prints an Article with an `@id` and the theme stub prints an Article without one in its own block, then the first item's source is `yoast` and the second's is `other`; on a product page, WooCommerce's Product has the source `woocommerce`.
- [ ] Given a page whose body is 3 MB, then the items in the first 2 MB are read and the page has the note `partial`.

**F2 Rules and findings.** Code: `Check\Rules` (the data file `src/data/rules.php` and its lookups), `Check\Validator`, `Check\Visible`. `Rules::DATE` is `2026-12-25`, the day the rules last changed (§14; F11 changed them without a new read of Google's pages, §16); the screen shows it as "Checked against Google's published requirements as read on 2026-12-25". A *finding* is one problem on one page: a code, a level (`error` or `warning`), the item and property it concerns, a message and a fix. `Validator` produces findings from the items; nothing else does.

The rules. "Missing" means the property is absent, null, an empty string or an empty list. A property path such as `author.name` is read on each object when the value is a list. A row marked E gives the finding `missing_required` (or `invalid_value` when the property is there and wrong); W gives `missing_recommended` (or `weak_value`). A rule that applies "in each" object of a list (each offer, each review, each author) gives one finding per object that fails it. A finding names one property, or a list of properties when one rule names several (the Product row for `offers`, `review` and `aggregateRating`).

Terms used in the rules. An *ISO 8601 date or date-time* is `YYYY-MM-DD`, or that followed by `T` and `hh:mm`, `hh:mm:ss` or `hh:mm:ss` with a decimal fraction, optionally ending in `Z` or `±hh:mm`; any other form (week dates, the basic form without dashes) is not. *A number* is a JSON number, or a string of digits with at most one `.` and digits after it (so "19.00" is a number and "19,00", "$19" and "1e3" are not). *Decimal places* of `geo` values are counted on a string as written, and on a JSON number as PHP writes it back with `wp_json_encode` (so `43.65000` counts as 2).

| Kind | Rule | Level | Feature named in the message |
| --- | --- | --- | --- |
| `article` | `headline`, `image`, `datePublished`, `dateModified`, `author.name` missing; `author.url` and `author.sameAs` both missing | W each | Article |
| `article` | `datePublished` or `dateModified` is not an ISO 8601 date or date-time | E | Article |
| `article` | `datePublished` or `dateModified` is a date-time without a time zone | W (`weak_value`) | Article |
| `product` | `name` missing | E | product snippets |
| `product` | `offers`, `review` and `aggregateRating` all missing | E | product snippets |
| `product` | in each `offers` object of type `Offer`: `price` and `priceSpecification.price` both missing, or the price is not a number | E | product snippets |
| `product` | in each `Offer`: `priceCurrency` and `priceSpecification.priceCurrency` both missing | W | merchant listings |
| `product` | a `priceCurrency` that is not three capital letters | E | product snippets |
| `product` | in each `Offer`: `availability` missing | W | product snippets |
| `product` | in each `Offer`: `priceValidUntil` is before today (site time) | W (`weak_value`) | product snippets |
| `product` | in each `offers` object of type `AggregateOffer`: `lowPrice` missing or not a number; `priceCurrency` missing | E each | product snippets |
| `product` | `image` missing; `description` missing | W each | merchant listings |
| `product` | `aggregateRating` present and its `ratingValue` missing or not a number, or `ratingCount` and `reviewCount` both missing | E each | review snippets |
| `product` | in each `review`: `author.name` missing; `reviewRating.ratingValue` missing or not a number | E each | review snippets |
| `organization` | `name`, `url`, `logo` missing | W each | Organization |
| `organization` | `url` or `logo` (its `url` or `contentUrl` when it is an object) is not an absolute `http` or `https` address | E | Organization |
| `local_business` | `name` missing; `address` missing | E each | Local business |
| `local_business` | `telephone` missing; `url` missing | W each | Local business |
| `local_business` | `priceRange` of 100 characters or more; `geo.latitude` or `geo.longitude` with fewer than 5 decimal places | W (`weak_value`) each | Local business |
| `breadcrumb` | `itemListElement` missing, or fewer than two `ListItem` objects | E | Breadcrumb |
| `breadcrumb` | in each `ListItem`: `position` missing; `name` missing, unless `item` is an object that has a `name`; `item` missing on any but the last | E each | Breadcrumb |

Recommended properties Google lists that have no fix inside WordPress (shipping details, return policy, item condition, identifiers, ratings a product doesn't have yet) are not findings in v0.1.

Findings that are not property rules:

| Code | Level | When | Message | Fix shown |
| --- | --- | --- | --- | --- |
| `unparsable` | error | an unparsable block | "A structured data block on this page isn't valid JSON, so search engines can't read it." | "Find the plugin or theme setting that prints it, and correct it or switch it off." with the block's first 200 characters |
| `duplicate` | error | the page's row has an `object_id` above 0 (a post, or a static front page) and has more than one item of kind `article`, or more than one of kind `product`; or any page has more than one item of kind `organization`, or more than one of kind `local_business`. Items that share an `@id` were already read as one. Breadcrumbs never count: Google allows several trails | "This page has {n} {kind} items, from {sources}." and, when they differ in `name`, `headline`, `offers.price` or `url`: "They disagree on {properties}." | one of them is ours: the button "Stop adding ours", which switches that kind off (F4). Otherwise: "Switch one of them off in its own settings." |
| `not_shown_ours` | error | a shown property this plugin printed on this page (in `added`, or in an item of ours) is not found by `Visible` | "This plugin prints `{property}` here, but it isn't shown on the page." | "Show it on the page, or leave it out." with the button "Leave it out", which adds the property to the left-out list |
| `not_shown` | warning | a shown property of another source's item of a kind we know is not found by `Visible` | "`{property}` is in the structured data but isn't shown on the page. Google's guidelines say to mark up only what readers can see." | "Show it on the page, or remove it in {source}." |
| `missing_item` | warning | the page is a WooCommerce product and has no `product` item; or the plugin is switched on, the kind is on, the page wants our `article` or `organization` (F5), the left-out list does not hold the item back (F4), and the page has no item of that kind (for `organization`, an item of kind `local_business` counts, F4) | product: "This product page has no Product structured data. WooCommerce prints it only for a product that has a price or a rating." Ours: "This plugin should add {kind} here, but it wasn't found on the page." | product: "Give the product a price." Ours: "Your theme may not call `wp_head`, or another plugin may remove structured data from this page. Copy diagnostics when you ask for help." (The check's own request is never answered from a page cache, F1, so a cache is not the cause here.) |

`Visible` decides whether a value is shown: a text value (`headline`, `name`, `author.name`, `brand.name`, `email`, and `address.streetAddress`, or `address.postalCode` when there is no street address) is shown when the page's text contains it after the same clean-up; `telephone` is shown when the page's text with everything but digits removed contains the number's last 7 digits; an `image` is shown when one of the image addresses contains its file name without the extension and without a `-<width>x<height>`, `-scaled` or `-rotated` suffix (WordPress adds the last two to large or turned uploads, while themes show the sized copies). For `author`, `brand` and `address` the property as a whole is shown or not.

Shapes of values, for `Visible` and for the property rules alike: a plain string given for `author`, `brand` or `address` is read as that object's text value (so a string `author` satisfies the `author.name` rule and is shown when the text contains it); an `image` given as an object (an `ImageObject`, directly or through an `@id`) is read by its `url`, then its `contentUrl`; a list (of images, of authors, of addresses) is shown when any one member is shown.

Every message ends with a "Learn more" link to the matching guide, and every property rule has its own fix sentence in `rules.php` (for example, Product `image`: "Add a product image in WooCommerce."; Article `image`: "Set a featured image."; a rule on another source's item names that source: "Fill this in in {source}.").

A page's status is the first matching line:

| # | `status` | Shown as | When | Fix or note shown |
| --- | --- | --- | --- | --- |
| 1 | `failed` | Could not check | the request failed (timeout, DNS, TLS, refused), or answered anything but 200 | the error message; "HTTP {code}"; for 301, 302, 307 and 308 "Redirects to {location}"; and "Site Health → Status → loopback requests" for a failed request |
| 2 | `error` | Has errors | at least one finding of level `error` | each finding's fix |
| 3 | `warning` | Has warnings | at least one finding | each finding's fix |
| 4 | `ok` | No problems found | at least one item of a known kind, and no finding | "Google decides whether to show a rich result. Meeting its requirements makes a page eligible; it is not a guarantee." |
| 5 | `unknown` | Not checked | items exist, none of a known kind | the types found, and "This version has no rules for these types." |
| 6 | `none` | No structured data | no item and no unparsable block | — |

Unknown items on a page of any status are listed under it as "Not checked: {types}".

- [ ] Given a product page whose Product has `name` (shown on the page), `description`, and one Offer with `price` "19.00", `priceCurrency` "CAD" and `availability` "https://schema.org/InStock", and no `image`, then the page has exactly one finding, `missing_recommended` for `image`, and status `warning`.
- [ ] Given a Product with `name` and none of `offers`, `review`, `aggregateRating`, then the page has the error `missing_required` naming all three, and status `error`.
- [ ] Given a BreadcrumbList with one ListItem, then the finding is `invalid_value` on `itemListElement` and the status is `error`; given two trails of two valid ListItems each, then no finding and no `duplicate`.
- [ ] Given a post page with one Article in Yoast SEO's graph and one Article printed by the lab's theme stub with a different `headline`, then one `duplicate` error names Yoast SEO and "Your theme or another plugin" and says they disagree on `headline`.
- [ ] Given an Article with every recommended property, its headline, author and image shown on the page, `datePublished` "2026-12-01T09:00:00-05:00" and `dateModified` "2026-12-02T10:00:00" (no zone), then exactly one finding, `weak_value` on `dateModified`, and status `warning`.
- [ ] Given a page with only a `Recipe` item, then status `unknown` and "Not checked: Recipe"; given the same page plus an Organization with `name` (shown on the page), `url` and `logo`, then status `ok` with "Not checked: Recipe" under it.
- [ ] Given another source's Article whose `author.name` "Avery Lab" is not in the page's text, then a `not_shown` warning names `author`.
- [ ] Given each rule row and each code of the two tables from the lab's fixture pages, then the finding, level and status are as the row says; every finding has a non-empty fix (unit test over `rules.php`).

**F3 A check run.** Code: `Check\Runner` (one page: read it, produce findings, set the status, store the row), `Pages` (the table, the inventory, the cap), `Jobs\CheckJob`. Started by Check now on the screen or by WP-CLI; never by itself.

*The inventory* is built at the start of a run, with no request: the home page, then the sample pages, then published posts of every viewable post type (`is_post_type_viewable()`) except attachments, without a password, most recently modified first (`post_modified_gmt`; ties on the higher ID), until the cap of 500 pages is reached (filter `perfschema_max_urls`, 1 or more). The home page and the sample pages always go in and count toward the cap, even when they alone are more than the cap. When WooCommerce is active, its shop, cart, checkout and account pages (`wc_get_page_id()` for `shop`, `cart`, `checkout` and `myaccount`) are left out: they are not single pages of their own content, and cart and checkout can redirect. The run stores the number of eligible pages (the home page plus every post that passes these rules) as `total`.

*The run.* `CheckJob` takes the inventory in batches of 20 pages or 20 seconds, one request a second, and `Runner` writes each page's row as it goes. Progress is pages done of pages in the inventory. One run at a time (`perfschema_busy`). A run must not stay stuck when the host blocks background requests (WP-Cron disabled, loopbacks refused): while our screen is open, its progress poll (`GET /status`, every 5 seconds) runs one overdue batch inside that request when the run has made no progress for 60 seconds; after 5 minutes without progress the progress line under the header reads "The check isn't moving. Your site's background tasks may be blocked: see Site Health → Status." Cancel always ends the run and clears `perfschema_busy`, whatever state the job is in. Cancel stops within one batch; rows written stay, and rows of pages not reached keep their earlier result. When a run finishes (not when it is cancelled): rows whose page is not in this inventory are deleted; the plan and the left-out list are recomputed from the sample pages' rows (F4); the stale-site flag is cleared; one summary entry (counts per status) goes to the event log.

*A single check.* "Check again" on a row, or the "Check a page" field on the Pages tab, which takes an address: the home page, or one that `url_to_postid` resolves to a post the inventory could hold (published, no password, a viewable post type, not an attachment or one of WooCommerce's four pages). The page that is fetched and stored is the resolved post's permalink (`get_permalink()`), or `home_url( '/' )` for the home page, never the typed address, so extra query arguments, a fragment, `?p=` or `http` for `https` don't make a second row. It runs inside the request and returns the row. Any other address is refused with "That address isn't a published page of this site." An address must start with this site's home address (scheme ignored), so a `www` form of a home address that has none, or another host whose name begins with the home host, is refused the same way, without a request. A single check of a sample page also recomputes that kind's part of the left-out list. A single check is refused while a run is going.

*Staleness, without any request.* Saving a published post sets `stale` on its row, if it has one (shown as "Changed since the last check"). Moving a post out of `publish`, or deleting it, deletes its row. These set the stale-site flag with the reason, which the status header shows (F7): activating or deactivating any plugin (this one included, on reactivation); switching the theme; a release that changes `Rules::DATE` (§14); and every successful `POST /settings`, `/enable`, `/disable` and `/organization`, and their WP-CLI equivalents (`enable`, `disable`). A finished check run clears it; a single check does not.

Empty state (no check has run): the screen shows "See what structured data your site already has. Nothing is added to your pages until you say so." and the Check now button. Out of scope: term archives, the shop page, author and date archives, search pages, feeds.

- [ ] Given the lab's 6 posts, 2 pages and 3 products and a home page that shows the latest posts (12 pages), when a check run finishes, then the table has 12 rows, `total` is 12, and the request log shows 12 check requests (§12), all to the site's own host, at least one second apart, and no request to another host.
- [ ] Given `perfschema_max_urls` filtered to 5 on the same site, then 5 rows exist: the home page, the newest post, the newest product and the two most recently modified of the remaining pages; `total` is 12; and `GET /status` reports 5 checked of 12 (the status header's cap line reads "5 of 12 pages were checked." when no higher line applies).
- [ ] Given `perfschema_max_urls` filtered to 1 on the same site, then 3 rows exist (the home page, the newest post and the newest product), `total` is 12, and the header's cap line reads "3 of 12 pages were checked." when no higher line applies.
- [ ] Given WooCommerce's shop, cart, checkout and account pages (WooCommerce creates them in the lab), then none of them has a row or is requested, and they are not in `total`; "Check a page" with the cart's address answers 400 with "That address isn't a published page of this site."
- [ ] Given a draft, a private page and a password-protected post, then none has a row.
- [ ] Given a site with 30 pages in the inventory and Cancel pressed during the first batch, then at most 20 rows were written and the job stopped within one batch.
- [ ] Given a published post with a row, when the post is saved, then its row has `stale` 1 and no HTTP request was made in the save; when it is trashed, then its row is gone.
- [ ] Given the "Check a page" field with a draft's preview address, then the answer is 400 with "That address isn't a published page of this site." and no request was made.
- [ ] Given a page that answers 404 (lab), then its row is `failed` with "HTTP 404"; given one that answers 301, then `failed` with "Redirects to" and the location; neither is followed.
- [ ] Given no check has run, then the screen shows the empty state and the request log holds no check request and no request to another host.

**F4 The plan and Switch on.** Code: `Plan`. The plan says, for each of the three kinds we add, what the plugin will do. It is computed when a check run finishes, from the sample pages' rows and their markers, and stored in `perfschema_state`.

Items of source `ours` are ignored when the plan is computed: what this plugin printed itself never makes a kind `leave` or `complete`. They are still checked like any other item (F2), and a page that has one of ours and one from another source still gets a `duplicate` (F2). For `organization`, an item of kind `local_business` on the home page counts as an item of kind `organization` (the site's organisation): the plan is `complete` or `leave` by its source, and nothing of kind `organization` is added beside it.

The plan for kind K is the first matching line, looking at all of K's sample pages together (one for `organization`, one for `product`, one per post type with an article type for `article`):

| # | Plan (stored slug) | When, for kind K | Line shown | Switch on sets K |
| --- | --- | --- | --- | --- |
| 1 | `na` | K is `product` and WooCommerce is not active, or no published product without a password exists; or K is `article` and no post type has an article type, or none of those post types has a sample page; or K is `organization` and no organisation name is set | "Needs WooCommerce." / "No published product yet." / "No post type is set to an article type." / "No published {post type} yet." / "Set your organisation's name below." | off |
| 2 | `leave` | on any sample page of K, an item of kind K has the source `other` | "Already printed by your theme or another plugin. We'll leave it alone." | off |
| 3 | `failed` | a sample page of K has the status `failed`, or has an unparsable block (it may hold an item of kind K that we can't see) | "Could not check {page}. Check again to see the plan." / "A structured data block on {page} isn't valid JSON, so we can't tell what it holds. Fix it, then check again." | off; a kind that is already on stays on |
| 4 | `complete` | on a sample page of K, an item of kind K has a known source; or K is `product` and no item of kind `product` was found | "Printed by {source}. We add only what it lacks: {properties}." (or "Nothing to add." or, for a product without an item, "WooCommerce prints Product for products that have a price. We add the brand when a product has one.") | on |
| 5 | `print` | the only items of kind K on its sample pages are ours (the plugin is switched on and already adds K) | "Added by this plugin." | on |
| 6 | `print` | no item of kind K on its sample pages | "Not on your site yet. We'll add it." | on |

*Checked before printed.* One rule holds whatever order the owner does things in: nothing of ours is printed for a kind, a post type or an organisation value until a check has seen it under the current settings. The marks below live in `perfschema_settings`, so F5 reads them with no query.
- **Post types.** A post type is marked *pending* when it is given an article type or its article type changes, whatever `enabled` and the kind switches are at that moment (before Switch on, while switched on, or after "Switch everything off"). On activation and reactivation, every post type that has an article type starts pending. No Article of ours is printed on a pending post type's posts. The mark is cleared only by a finished check run that checked that post type's sample page with a status other than `failed`. Its line on the Settings tab reads "Check again to add {type} to {post type}."
- **Kinds.** Each kind has a *ready* mark, set when a finished check run gives it the plan `complete` or `print`, and cleared when a run gives it `leave` or `na`. A `failed` plan leaves the mark as it was, so a kind that was printing keeps printing as before. On activation, on reactivation and after an uninstall with "Keep data", no kind is ready. Nothing of a kind that isn't ready is printed, whatever its switch says.
- **Organisation values.** A shown field of the organisation details (name, phone, email, address) that is filled in or changed is *held*: it goes on the `organization` left-out list marked "not checked yet", and is printed only after a check of the home page finds the new value shown (the single check that saving the form runs, F6, or a later check run). If that check is refused as busy, or the home page is `failed`, the value stays held. A held name means no Organization of ours is printed (below).
- **Turning things on.** Switch on, and turning a kind on (the Settings tab, `POST /enable`, `POST /settings`, `wp performant-schema enable`), are refused with 409 `perfschema_no_check` ("Run a check first.") when the kind is not ready, and with 409 `perfschema_stale` ("Your plugins or theme changed since the last check. Check again, then switch on.") while the stale-site flag is set for a reason outside our settings (a plugin activated or deactivated, the theme switched, a new rules date, our own reactivation). Changes to our own settings don't need that refusal: the pending and held marks cover them.
- **Changes elsewhere.** Output that is already on keeps printing after a theme or plugin change: the stale-site line asks for a check, and the next finished run switches off a kind that is now `leave`.

*The left-out list.* When `Runner` checks a sample page, it also builds the item we would add for it (`Output\Builder`, ignoring the current left-out list), asks `Visible` about each shown property against that page's text, and stores the answers in the row's `detail` as `shown` (§9). `Plan` then works only from stored rows, with no new request, for each kind whose plan is `complete` or `print`; a single check of one sample page is combined with the other sample pages' stored answers. Our own JSON-LD is never part of a page's text (F1 removes `<script>`), so what we print can't make itself count as shown. A shown property goes on the kind's left-out list when any sample page of the kind does not show it (with several article post types, the list is the union), and, for `article` and `product`, also when a sample page has no value for it (for example the newest post has no featured image, or the newest product no brand, so it can't be checked): it stays out until a sample page that has the value shows it, and the plan line says why ("Left out: image (your newest post has no featured image to check)."). For `organization` the values come from the organisation details, the same on every page; an empty field is simply not printed and is not put on the list. The properties on the list are named under the plan line: "Left out: author (the author's name isn't shown on your posts)." A kind whose plan is `failed` keeps its earlier list. The list is recomputed after every finished check run and after a single check of a sample page, so a property comes back by itself once the page shows it. Each time the list changes (recomputed, or "Leave it out" pressed), every row's `not_shown_ours` findings for a property now on its kind's list are dropped, since that property is no longer printed, and the row's status, counts and severity are recomputed from its stored findings, with no request. The "Leave it out" button (F2) adds a property by hand; a property added by hand stays until the owner presses "Add it again" on the Settings tab. An Article whose `headline` is left out, and an Organization whose `name` is left out, are not printed at all.

*Switch on.* After the first finished check run, the Pages tab shows the plan above the list with one button, "Switch on". The first Switch on sets each kind as the table says and sets `enabled` to 1. Nothing is printed before that press. A later Switch on (after "Switch everything off") only sets `enabled` back to 1 and leaves the kind switches as the owner left them, so a kind stopped with "Stop adding ours" stays off. The kind switches can be changed while `enabled` is 0; turning one on is refused in the same cases as above. Afterwards the Settings tab shows the same plan lines, each with its own on/off switch, and "Switch everything off", which sets `enabled` to 0. A kind whose plan is `leave`, `na` or `failed` can't be switched on: its switch is disabled and its line says why (for `leave`: "Switch that off and check again to use ours."; for `failed`, the line of row 3). Every later finished check run updates the plan lines and the left-out list and applies one rule: a kind that is on and whose plan is now `leave` is switched off, and the status header says so (F7). A run never switches a kind on. A duplicate on a page that is not a sample page is reported with "Stop adding ours" (F2).

- [ ] Given a site with no SEO plugin and a theme that prints nothing, when the first check run finishes, then the plan is `print` for Organization and Article and `complete` for Product, and no page of the site has output of ours.
- [ ] Given the Yoast stub (Organization and Article in its graph), then the plan is `complete` for both, naming Yoast SEO; given the lab's theme stub printing an Article on posts and no SEO plugin, then Article is `leave`, and after Switch on the kind `article` is off and no post has an Article of ours.
- [ ] Given the lab theme set to hide the author's name, when the check run finishes, then the left-out list for `article` is exactly `author`, the plan says so, and after Switch on no post's Article of ours has an `author`.
- [ ] Given that theme is set to show the author again and Check now is pressed, then `author` is off the left-out list and the next page view prints it.
- [ ] Given "Switch on" is requested before any check run has finished (REST), then the answer is 409 `perfschema_no_check` and `enabled` stays 0.
- [ ] Given a switched-on site where the theme stub is then activated, when a check run finishes, then the kind `article` is off, the status header reads "Article is now printed by your theme or another plugin, so this plugin stopped adding it.", and no post has an Article of ours. Given the stub is then deactivated and a check run finishes, then the plan for Article is `print`, its switch can be turned on, and it is still off until the owner turns it on.
- [ ] Given a switched-on site with no SEO plugin and a theme that prints nothing, where the home page carries our Organization and posts our Article, when a second check run finishes, then the home page's and the newest post's items of those kinds have the source `ours` and are checked by F2 like any other (their findings and status are stored on their rows), no row has a `duplicate`, the plan for Organization and Article is `print` with the line "Added by this plugin.", and both kinds are still on.
- [ ] Given the Yoast stub and the theme stub both active, so the newest post has Yoast SEO's Article and the theme's Article, when the check run finishes, then the plan for Article is `leave` (row 2 comes before row 4).
- [ ] Given a switched-on site where the lab makes the newest post's address answer 404, when a check run finishes, then the plan for Article is `failed` with "Could not check {page}. Check again to see the plan.", `article` stays on, and `POST /settings` switching it off and on again answers 409 `perfschema_plan_leave` for the switch-on.
- [ ] Given a site with no published product and WooCommerce active, then the plan for Product is `na` with "No published product yet."
- [ ] Given the lab's broken stub printing its block on the newest post, when a check run finishes, then the plan for Article is `failed` with "A structured data block on {page} isn't valid JSON, so we can't tell what it holds. Fix it, then check again." and its switch can't be turned on.
- [ ] Given a switched-on site, when the newest post (the article sample page) answers 404 in one run, then the post type `post` keeps its state: a post type that was pending stays pending, and one that was printing keeps printing.
- [ ] Checked before printed, each order (theme prints nothing on pages unless said):
  - Given a switched-on site, when the owner gives the post type `page` the article type Article, then no page carries an Article of ours and its Settings line reads "Check again to add Article to Pages."; after the next finished check run, pages carry our Article.
  - Given a site where a check run has finished but Switch on has not been pressed, when the owner gives `page` the article type Article and then presses Switch on with no new check, then posts carry our Article and pages do not; after the next finished check run, pages do.
  - Given a switched-on site, when the owner presses "Switch everything off", gives `page` the article type Article, and presses Switch on again, then pages carry no Article of ours until the next finished check run.
  - Given the same as the first case but with the lab theme stub printing an Article on pages too, when the next check run finishes, then the plan for Article is `leave`, the kind is switched off, and no page or post ever carried two Articles of which one is ours.
  - Given a site where a check run finished with the theme stub off, when the theme stub is activated and Switch on is pressed with no new check, then the answer is 409 `perfschema_stale` and `enabled` stays 0.
  - Given a switched-on site whose home page shows the phone number, when the owner changes the phone to a number that is not on the home page while a check run is going (the form's home check is refused as busy), then the details are saved, `telephone` is held, and the home page's Organization has no `telephone` until a check finds the new number shown.
  - Given a site uninstalled with "Keep data" and installed again, then no page carries anything of ours, and once a check run finishes, output resumes as the kept switches say, with no new Switch on press.
- [ ] Given a switched-on site and one post (not the newest) that also carries an Article from a block of another source, when a check run finishes, then that post's row has a `duplicate` error with "Stop adding ours", the kind is still on, and pressing the button switches `article` off.

**F5 What we add.** Code: `Output\Builder`, `Output\Merger`, `Output\GraphAdapter`, `Output\WooAdapter`, `Output\Printer`. Nothing in this flow adds anything unless the plugin is switched on; on an ordinary request of a site that is not switched on, none of these classes is hooked at all, and on a token request they only record what they see (F1). Which kinds a request wants is decided from the main query alone, with no database query of ours (the settings are autoloaded):

| Request | Wanted kind | When its switch is on, the kind is ready (F4), and |
| --- | --- | --- |
| the front page (`is_front_page()`), first page only | `organization` | an organisation name is set and not held (a flag kept in the autoloaded `perfschema_settings`, updated when the details are saved, so no query is needed; activation stores the site title as the name and sets the flag) |
| a single post of a post type that has an article type, no password required | `article` | the post type is not pending (F4) |
| a single WooCommerce product | `product` (brand only) | WooCommerce is active |
| anything else (archives, search, 404, feeds, REST, admin, embeds) | none | — |

*What `Builder` makes*, minus the properties on the left-out list:

| Item | `@id` | Properties and where each comes from |
| --- | --- | --- |
| Organization | `<home URL>#/perfschema/organization` | `@type` `Organization`; `name`, `logo` (an address), `sameAs` (a list), `telephone`, `email`, `address` (a `PostalAddress` with `streetAddress`, `addressLocality`, `addressRegion`, `postalCode`, `addressCountry`) from the organisation details (F6), each only when filled; `url` the home URL |
| Article | `<permalink>#/perfschema/article` | `@type` the post type's article type; `headline` the post title without tags; `datePublished` and `dateModified` in ISO 8601 with the site's UTC offset; `author` a `Person` with `name` (the display name) and `url` (the author's posts address); `image` a list holding the featured image's full-size address, when the post has one; `mainEntityOfPage` the permalink |
| Product brand | — | `brand`: a `Brand` with `name`, the name of the product's first brand term by name (open question 3) |

Article types are set per post type on the Settings tab: none, Article, BlogPosting or NewsArticle. Default: `post` is Article, every other post type none. WooCommerce's `product` post type is not offered.

*`Merger`* takes another source's item and ours and returns theirs with every top-level property of ours that theirs is missing (absent, null, empty string or empty list). It never changes a property that is there, never touches `@id` or `@type`, and never removes anything.

*`GraphAdapter`* listens on Yoast SEO's `wpseo_schema_graph` filter (priority 99, two arguments: the graph and the context) and on Rank Math's `rank_math/json_ld` filter (priority 99, two arguments: the data and the JsonLD object). In either, for each wanted kind: when the data holds an item of that kind, the first such item is completed by `Merger`; when it holds none and the kind is `organization` or `article`, our item is appended (in Rank Math's data under the key `perfschema_<kind>`). A Product is never appended, only completed. For the wanted kind `organization`, an item of kind `local_business` counts as the item to complete. The adapter notes that the source fired and what it found, added and printed, for the marker.

*`WooAdapter`* listens on WooCommerce's `woocommerce_structured_data_product` filter (priority 99, two arguments: the markup and the product) and completes the markup with the brand.

*`Printer`*, on `wp_head` at priority 99: when no graph filter fired in this request and the request wants `organization` or `article`, it prints one element, `<script type="application/ld+json" data-perfschema>`, holding `{"@context":"https://schema.org","@graph":[…]}` with our items, encoded with `wp_json_encode` and PHP's `JSON_HEX_TAG` flag, so that no `<` or `>` appears inside the block. When a graph filter fired, it prints nothing. It also prints the marker of F1 on token requests. With the kind's switch off, or the plugin not switched on, none of the four classes adds anything. A request can want more than one kind (a static front page whose post type has an article type).

Filters for developers (§9) can change or drop our items; they receive only our own items.

- [ ] Given a switched-on site with no SEO plugin, when a post with a featured image is viewed, then the page has exactly one block with `data-perfschema`, holding one Article with `headline`, `datePublished`, `dateModified`, `author` and `image`, and a check of that page has status `ok`.
- [ ] Given the same site, when a category archive, a search page and a page (post type `page`) are viewed, then they hold no output of ours and the queries of ours are 0.
- [ ] Given the Yoast stub, whose Organization has `name` and `url` only, and organisation details with a logo and a phone number that the home page shows, when the home page is viewed on a switched-on site, then the stub's graph holds one Organization with the stub's `name` and `url` unchanged plus our `telephone` and `logo`, the page has no block with `data-perfschema`, and the marker's `added` lists `telephone` and `logo`.
- [ ] Given the Rank Math stub with no Article in its data, when a post is viewed, then its output holds exactly one Article, ours, and no block with `data-perfschema` exists.
- [ ] Given the Yoast stub's Article has an `author`, then our `author` is not added and theirs is byte-for-byte what the stub printed.
- [ ] Given the Yoast stub set to print a `LocalBusiness` with `name` and `address` on the home page and no Organization, then the plan for Organization is `complete`, the home page has no item of kind `organization`, and our `telephone` is added to the LocalBusiness.
- [ ] Given a WooCommerce product with the brand "Northwind" shown on its page, then WooCommerce's Product item has `brand.name` "Northwind" and the page has exactly one Product; given a product with no brand, then WooCommerce's item is unchanged.
- [ ] Given a post title containing `</script><b>`, then the printed block is valid JSON, the page's HTML has no unescaped `</script>` inside it, and the Article's `headline` is the title without tags.
- [ ] Given the plugin is not switched on, then no page of the lab has output of ours, with each stub active in turn.

**F6 Organisation details.** Code: `Settings`, the Settings tab of `Admin\Screen`. One form: name (default: the site title; 200 characters), logo (a media library image; default: the site logo, or none; must be at least 112 by 112 pixels, refused otherwise with "The logo must be at least 112 by 112 pixels."), profile links (up to 10 `http` or `https` addresses, 300 characters each), phone (40), email (a valid address), street address (200), city (100), region (100), postcode (20), country (a two-letter ISO 3166-1 code chosen from a list). The logo is stored with its address, width and height, so printing it costs no query. Saving the form runs a single check of the home page (F3), which recomputes the left-out list for `organization`; the form then shows, under each field that was left out: "Not added: this isn't shown on your home page. Add it to the page, for example in the footer, then save again."

- [ ] Given a switched-on site, a phone number that is in the home page's footer and an email address that is nowhere on the home page, when the form is saved, then the left-out list for `organization` is exactly `email`, the note shows under the email field, the home row has no `not_shown_ours` finding for `email` (F4: dropped when the list changed), and the home page's Organization has `telephone` and no `email`.
- [ ] Given a logo of 100 by 100 pixels, then the save is refused with the message and the stored details are unchanged.
- [ ] Given an eleventh profile link, or one that is not `http` or `https`, then the save is refused naming the field.

**F7 Screen, status, WP-CLI.** Code: `Admin\Screen` (CORE C3), `Rest`, `Status`, `Cli`. Tools → Schema Markup, one screen, rendered by the server.

- **Status header** (`Status`), the first matching line:

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the table could not be created | "The plugin's table could not be created: {database error}" | creation succeeds (tried on each visit) |
| red | a row has a `duplicate` finding in which one item is ours | "This plugin and another source both print {kind} on {n} pages." with "Stop adding ours" | the kind is switched off, or a check finds no such row |
| red | rows with status `error` exist | "{n} of {m} checked pages have errors." with a link to the filtered list | none remain |
| amber | a check has finished and the plugin is not switched on | "Nothing is being added to your pages yet. Review the plan below, then switch on." | Switch on; or the owner presses "Keep it off", which hides this line |
| amber | the last finished run switched a kind off (F4) | "{kind} is now printed by your theme or another plugin, so this plugin stopped adding it." with "OK" | the owner presses OK, or the next finished run |
| amber | the stale-site flag is set | "Your plugins, theme or settings changed since the last check on {date}. Check again. If you use a page cache, clear it so visitors get the new markup." | a check run finishes |
| amber | rows with status `failed` exist | "{n} pages could not be checked." with a link | none remain |
| amber | rows with status `warning` exist | "{n} of {m} checked pages have warnings." with a link | none remain |
| amber | `total` is above the number of pages in the last run's inventory | "{checked} of {total} pages were checked." ({checked} is the number of pages in that inventory, which can be above the cap when the sample pages alone exceed it, F3) with the fix (the `perfschema_max_urls` filter) | every eligible page was in the inventory |
| green | a check has finished | "No problems found on {m} checked pages. Last check {date}." and the sentence of status `ok` | — |
| grey | otherwise | the F3 empty state | — |

  Under the header, always: the rules' date (F2), Check now with its progress and Cancel.
- **Pages tab:** before Switch on, the plan (F4). Then counts per status as filter links, a post-type filter, the "Check a page" field, and the list: page title and address, status, kinds found with their sources, errors, warnings, last checked, "Changed since the last check". Default order: most severe status first, then most recently modified; 20 a page. Opening a row shows its items (types, source, property names), its findings with their fixes, its notes, "Check again", "Copy page address" and a link to Google's Rich Results Test (`https://search.google.com/test/rich-results`, opened by the owner in a new tab; the page's address is not put in the link). Empty filter result: "No pages with this status."
- **Settings tab:** the three kinds with their plan lines, switches and left-out lists (F4); article type per post type (F5); organisation details (F6); "Switch everything off".
- **Foot of the screen, both tabs:** "Keep data when the plugin is deleted" (off), and Copy diagnostics (CORE C8), also in Site Health → Info: switched on or not, the kind switches, the ready and pending marks, article types, the left-out lists (held entries marked), the plan slugs and sources, which organisation fields are filled (not their values), counts per status and per finding code, the rules' date, the last check's time, the cap and `total`, and whether the last check saw a marker.

WP-CLI (a person at the shell counts as the owner):
- `wp performant-schema check [--url=<address>]`: a check run to the end in the CLI process, or a single check. Prints the counts per status, or the page's findings.
- `wp performant-schema list [--status=<slug>] [--post_type=<type>] [--format=table|json|csv]`; columns `url`, `status`, `errors`, `warnings`, `kinds`, `checked`.
- `wp performant-schema show <address> [--format=table|json]`: one page's items, findings and notes.
- `wp performant-schema plan`: the plan lines and left-out lists.
- `wp performant-schema enable` and `disable`: Switch on (as the plan says) and Switch everything off.
- Exit codes: 0 when the command finished, whatever it found (findings and `failed` pages are printed, not errors); 1 when it stopped on an error (the table is missing, a check is already running, `enable` refused because no check run has finished or the stale-site flag is set for a change outside our settings, F4); 2 for a value we check and refuse (an unknown `--status` or `--format`, an address that isn't a published page of this site, `show` for a page with no row); WP-CLI's own argument errors exit 1 before our code runs.

- [ ] Given a subscriber or a logged-out request, then the screen and every REST route answer 403 or 401.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given the row of a page, then its Rich Results Test link is exactly `https://search.google.com/test/rich-results` with no query string.
- [ ] Given `wp performant-schema list --status=error --format=csv` after the lab's check run, then the output has a header and one line per `error` row, and the exit code is 0; given `--status=bogus`, then exit code 2.
- [ ] Given `wp performant-schema enable` on a site where no check run has finished, then exit code 1 and `enabled` stays 0.

### v0.2 flows (F8 to F12)

**v0.2 build order** (the same rule as v0.1: the checker before the printer; none of these waits for a release). Milestone 4: F11, F12, and the reading half of F8 and F9 (`Check\Cards`, `Check\Trail`, the card and trail findings), which print nothing. Milestone 5: F10, the printing half of F8, then F9. Open questions 6 to 13 touch no milestone.

**Words added in v0.2.** Two kinds join the table of kinds, each with its own switch and plan line like the three of F4: `social` (Social cards, F8) and `breadcrumb` (Breadcrumb trail, F9; the item kind `breadcrumb` of v0.1 stays as it is, and "we add it" is now yes). The Settings tab and `wp performant-schema plan` list five kinds. A *card tag* is one of: `og:title`, `og:type`, `og:url`, `og:site_name`, `og:description`, `og:image`, `twitter:card`, `twitter:title`, `twitter:description`, `twitter:image`. The *shown properties* gain: for `social`, `og:title`, `og:description`, `og:image` and their `twitter:` twins; for `breadcrumb`, each crumb's name; for `local_business`, `priceRange` and `openingHoursSpecification`. Everything else in F4 (plan lines, checked before printed, left-out list, Switch on, "Stop adding ours") applies to the two new kinds as written, with the differences below.

**F8 Social preview cards (v0.2).** Code: `Output\SocialCards` (prints the tags), `Check\Cards` (card findings), `Check\Extractor` (reads the tags), `Plan`. When a link to a page is shared, the title, text and image shown come from these tags. We print a tag only where nothing else prints it.

*Reading.* `Extractor` also returns the page's *tags*: every `<meta>` element in the HTML whose `property` starts with `og:` or whose `name` starts with `twitter:`, as name, `content`, and `ours` when the element has the attribute `data-perfschema`. At most 40 tags a page; more adds the note `partial`. The tags carry no source other than ours or not ours, so F8 never names a plugin.

*Findings* (`Cards`, dated like the rules; open question 12 says what is checked until the documentation is read), in the F2 table's form:

| Code | Level | When | Message | Fix shown |
| --- | --- | --- | --- | --- |
| `card_missing` | warning | the page is a tracked page and `og:title`, `og:description`, `og:image` or `og:url` has no tag, or an empty `content` | "Shared links to this page may show no {tags}." | "Add it in your SEO plugin or theme." Ours: nothing to fix here, it is printed once the kind is switched on |
| `card_duplicate` | error | a tag name appears more than once on the page | "{tag} is printed {n} times on this page." | one of them is ours: "Stop adding ours" (switches `social` off). Otherwise "Switch one of them off in its own settings." |
| `card_invalid` | error | `og:url` or `og:image` is not an absolute `http` or `https` address | "{tag} must be a full web address." | "Fix it where it is printed." |
| `not_shown_ours` | error | a shown tag of ours (F2's code, reused) whose text or image is not found by `Visible` | as F2 | "Leave it out" adds the tag to the left-out list of `social` |

They count toward the page's status like any finding (F2's table), so a page with no structured data and no card tags is `warning`, no longer `none`. Releasing this sets the stale-site flag (§14).

*The plan for `social`*, from the sample pages and their tags, first matching line (rows of F4 apply with these changes): `failed` as F4 row 3 (a sample page `failed`); `leave` when, on every sample page, every card tag we could print is already printed by another source (nothing to add); `complete` when another source prints some of them, with the line "Printed by your theme or another plugin. We add only what it lacks: {tags}."; `print` when none is printed by another source. The tags we print on a request are the ones the plan found absent on its sample page (the home page for the front page; the sample page of the post type for single posts; the product sample page for products), stored as one number per group (a bit per card tag) in `perfschema_settings`; a tag found there from another source is never in the number. The left-out list of `social` gets a tag only when a sample page doesn't show it; a tag with no value there (the front page has no image) is simply not printed on that page, and is not left out. A request wants `social` on the front page (first page), on a single post of a post type with an article type (not pending), and on a single product; anywhere else none.

*What `SocialCards` prints*, at `wp_head` priority 99, one `<meta property|name=… content=… data-perfschema>` element per tag in the number, `content` escaped with `esc_attr`, and nothing when the kind is off or not ready (F4):

| Tag | Value |
| --- | --- |
| `og:title`, `twitter:title` | the post title without tags (the site title on the front page); a shown tag |
| `og:description`, `twitter:description` | the post's own excerpt (`post_excerpt`, never generated text), at most 200 characters; the site tagline on the front page; a shown tag; no tag when empty |
| `og:image`, `twitter:image` | the featured image's full-size address; the front page has none; a shown tag; no tag when there is no image |
| `og:url` | the permalink (the home URL on the front page) |
| `og:type` | `article` on a post, `website` on the front page, `product` on a product |
| `og:site_name` | the site title |
| `twitter:card` | `summary_large_image` when an image tag is printed, otherwise `summary` |

A tag whose value is empty is not printed. The marker's `printed` lists `social` when any tag was printed.

*States.* Empty (no tag found on any sample page and the kind off): the plan line reads "Not on your site yet. We'll add it." Error: a `failed` sample page keeps the kind as it was (F4 row 3). Permission: the same as every v0.2 route, `manage_options`; a subscriber and a visitor get 403 and 401, and the tags are public only after Switch on.

- [ ] Given a switched-on site with no source printing card tags and a post with a title, an excerpt and a featured image that the page shows, then the post's head has each tag of the table once, each with `data-perfschema`, no other `<meta>` of ours, and the check of that page has no `card_missing` and no `card_duplicate`.
- [ ] Given the lab's theme stub printing `og:title` and `og:image` on posts, when a check run finishes, then the plan for `social` is `complete` naming `og:description`, `og:url`, `og:type`, `og:site_name` and the `twitter:` tags, and no post carries `og:title` or `og:image` of ours.
- [ ] Given the stub is then changed to print every tag, when a check run finishes, then the plan is `leave` and the kind is switched off with the F4 status line.
- [ ] Given a post whose excerpt is not in the page's text (the lab theme hides it), then the left-out list for `social` is exactly `og:description` and `twitter:description`, and no description tag of ours is printed.
- [ ] Given a post with no featured image, then no image tag and `twitter:card` is `summary`.
- [ ] Given a page where another source prints `og:title` twice, then one `card_duplicate` error and status `error`; given the same page with one of ours, then its fix is "Stop adding ours".
- [ ] Given a page whose `og:image` is `/a.jpg`, then `card_invalid` for `og:image`.
- [ ] Given a post title with `"><script>`, then the printed element is well-formed and the `content` is the title without tags, escaped.
- [ ] Given the plugin is not switched on, or `social` is off, then no `<meta>` of ours is on any page, with each stub active in turn.
- [ ] Given an archive, a search page and a page (post type with no article type), then no tag of ours and 0 queries of ours.

**F9 Breadcrumb trail (v0.2).** Code: `Check\Trail` (finds the trail a page shows), `Output\Builder`, `Output\Printer`, `Output\GraphAdapter`, `Plan`. Google's breadcrumb rules are already in F2. Printing a trail marks up what the page shows (Must never 3), so we print one only where the page shows one.

*Reading a visible trail.* `Trail` reads the first element of the body whose `aria-label` is `breadcrumb` or `breadcrumbs` (any case) or whose `class` has a word that starts with `breadcrumb`, with the HTML API, and returns the texts of its links and of its last text, in order. A trail has two names or more; with fewer, the page shows no trail. The names are used for the match only and are not stored: the row's `detail` keeps `trail_shown` and `trail_match` (below).

*What `Builder` makes* for a single post or page: a `BreadcrumbList` with `@id` `<permalink>#/perfschema/breadcrumb`, the home page first (name "Home" or the site title, whichever the sample page's trail shows, kept as `home_label`; `item` the home URL), then for a post the first category by lowest term ID (when the post type has `category` and the post has one), for a page its ancestors, then the title (no `item`). Positions run from 1.

*The plan for `breadcrumb`*, per post type, from that post type's sample page (the sample pages of F4 plus the most recently modified published `page`): `na` with "No breadcrumb is shown on your {post type}. Show one first." when the page shows no trail; `na` with "The breadcrumb on your {post type} doesn't start with \"Home\" or your site's name." when the first name is neither; `leave` with F4's line when any item of kind `breadcrumb` on the sample page has a source other than ours (a known source counts as well: we never merge trails); `failed` as F4 row 3; otherwise `print` ("Not on your site yet. We'll add it."). A post type is ready when its plan is `print`; the left-out list for `breadcrumb` holds `trail` when our trail's every name is not found among the trail's names on the sample page (`trail_match`), and then nothing is printed for that post type.

*Printing.* A request wants `breadcrumb` on a single post or page of a ready post type. Where a graph filter fired and the graph holds no `breadcrumb` item, `GraphAdapter` adds ours; otherwise `Printer` puts it in our block. Another source's trail is never touched, so the plan being `leave` means we print nothing.

*New finding* `breadcrumb_twice`, warning, when a page that is not a sample page has an item of ours of kind `breadcrumb` and another item of that kind from another source: "This page has two breadcrumb trails: ours and {source}'s." Fix: "Stop adding ours" (switches `breadcrumb` off). Several trails from other sources stay allowed (F2).

*States.* Empty: no sample page shows a trail, so the plan is `na` and the switch is disabled with the line. Error: a trail whose names don't match leaves the post type unprinted and says why. Permission as F8.

- [ ] Given a lab theme that shows a trail "Home › Notes › Post title" and a post in the category "Notes", when a check run finishes and the kind is on, then the post carries one BreadcrumbList of ours with three ListItems in that order, and its check has no `breadcrumb` finding.
- [ ] Given a theme showing no trail, then the plan is `na` with "No breadcrumb is shown on your post. Show one first." and the switch can't be turned on.
- [ ] Given a theme that prints its own BreadcrumbList, then the plan is `leave` and no post has a trail of ours; given a post that also carries a trail from a block of another source after a run, then that post's row has `breadcrumb_twice`.
- [ ] Given a trail whose first name is "Start", then the plan is `na` with the "doesn't start with" line.
- [ ] Given the Yoast stub with a graph holding no breadcrumb, then our trail is in its graph, and no block with `data-perfschema` exists.
- [ ] Given a page type that has no `category`, then the trail is Home then the title, and is printed only when the trail shown has those two names.
- [ ] Given the plugin is not switched on, then no breadcrumb of ours on any page.

**F10 Business details (v0.2).** Code: `Settings`, `OrganizationForm`, `Output\Builder`, the Settings tab. Extends F6 with three optional fields; empty means v0.1's Organization.

| Field | Rule |
| --- | --- |
| Business type | none, Local business, Store or Restaurant (the types counted as `local_business`, the table of kinds in §8). Chosen: refused unless an address is filled in ("A local business needs an address."), the one thing Google's local business page requires besides the name |
| Price range | text, at most 99 characters (F2 warns at 100) |
| Opening hours | up to 14 rows of days (one or more of the seven), an opening time and a closing time in 24-hour `HH:MM`; a closing time earlier than the opening time means it closes after midnight; equal times are refused with "Closing is the same as opening." |

*Printing.* With a type chosen, our home-page item has that `@type` instead of `Organization` and the same `@id`, plus `priceRange` and `openingHoursSpecification` (a list of `OpeningHoursSpecification` with `dayOfWeek`, `opens`, `closes`). The plan still treats the home page's `local_business` as the organisation (F4). Where another source prints the item, `Merger` adds the properties it lacks and never changes `@type` (Must never 2). `priceRange` is shown when the page's text holds it; opening hours are shown when the text holds every row's opening time written as `H:MM` or `HH:MM` (a 12-hour form is open question 11), and a row that is not shown goes on the left-out list as `openingHoursSpecification`, held like any new organisation value (F4). Our rules for a Local business (F2) apply to it as to any.

*States.* Empty: no type, behaves as v0.1. Error: the refusals above, with the field named, and the details unchanged. Permission: `manage_options`. Stored in `perfschema_organization`, so uninstall is unchanged.

- [ ] Given type Restaurant, an address, hours "Mon to Fri 09:00–17:00", and a home page that shows the address and "9:00", then the home page has one item of type `Restaurant` of ours, with the hours, and its check has no `duplicate`.
- [ ] Given a type and no address, then the save is refused with "A local business needs an address." and nothing is stored.
- [ ] Given a closing time equal to the opening time, then the save is refused naming the row; given 22:00 to 02:00, then it is accepted.
- [ ] Given hours that the home page doesn't show, then `openingHoursSpecification` is on the left-out list and absent from the item.
- [ ] Given the Yoast stub printing a LocalBusiness with `name` and `address`, then ours adds `openingHoursSpecification` and `priceRange` into it and its `@type` is unchanged.
- [ ] Given no type, then the home page's Organization is exactly as v0.1 prints it.

**F11 More article types checked (v0.2).** Code: `Check\Rules`. `TechArticle`, `ScholarlyArticle` and `Report` count as types of kind `article` (they join the `article` row of the table of kinds, through the same map `perfschema_type_map` exposes; open question 13), so the Article rules of F2 and the duplicate rule apply to them, and they stop being listed as "Not checked". We do not print them; the article types the owner can choose (F5) are unchanged. *States:* nothing to configure; a page with such an item and no problem is `ok`. Releasing it changes `Rules::DATE` (§14).

- [ ] Given a page with a `TechArticle` with `headline` and nothing else, then the findings are the Article warnings of F2 and the status is `warning`, not `unknown`.
- [ ] Given a page with a `ScholarlyArticle` and a Yoast Article, then one `duplicate` error.
- [ ] Given `Blog`, `CollectionPage`, `ItemList`, `AboutPage`, `ContactPage`, `Person`, `WPHeader`, `WPFooter` or a video object, then "Not checked" as in v0.1.

**F12 Archive pages in the check (v0.2).** Code: `Pages`, `Jobs\CheckJob`, `Check\Runner`, the Pages tab filter. A setting "Also check category, tag and other archive pages" (`check_archives`, default off, on the Settings tab and `POST /settings`). Off, the check is exactly v0.1's, so no v0.1 criterion changes.

*On.* The inventory adds term archives after the posts: terms of public, `publicly_queryable` taxonomies that have at least one published post without a password, most posts first (ties on the lower term ID), first page only, at most 50 (filter `perfschema_max_archives`, 0 or more), and they come out of the same 500 cap only after every post. `total` counts them. Their rows have `object_type` `term`, `object_id` the term ID, and the taxonomy in the column that holds the post type. A single check accepts a term archive's address when the rewrite rules resolve it to such a term. Saving or deleting a term, or a post's change of terms, sets `stale` on the row. We print nothing on archives (F5's last row), so F2's findings are all that archive pages get; `missing_item` is never raised for one.

*States.* Empty: no eligible term, so no archive row, and the Pages tab filter "Archives" shows "No archive pages to check." Error: as any page (`failed`). Permission: `manage_options`. Turning the setting off deletes the archive rows at the next finished run (F3's rule for rows not in the inventory).

- [ ] Given the setting off, then the criteria of F3 hold unchanged and no archive row exists.
- [ ] Given the setting on and the lab's category "Notes" with two posts, then it has a row, requested once at the site's own host, and `total` includes it.
- [ ] Given a category with only a draft, a private tag and a password-protected post's tag, then no row.
- [ ] Given 60 eligible terms, then 50 rows; given `perfschema_max_archives` filtered to 0, none.
- [ ] Given the cap filtered to 5 and the setting on, then the 5 are posts and sample pages, and no archive is checked.
- [ ] Given "Check a page" with the category's address, then its row is stored with the term's link, not the typed address; given a post's tag archive with `?paged=2`, then it is refused with "That address isn't a published page of this site."
- [ ] Given a term deleted, then its row is gone.

## 9. Design

- **Components** (21, one job each; CORE excluded): `Lifecycle` (activation, migrations, uninstall, multisite), `Settings` (our options and the organisation form's rules; the field rules sit in `src/OrganizationForm.php`, and the v0.2 opening hours rows' rules in `src/OpeningHours.php`, to keep each file short), `Output\Builder` (makes our items for a request or a given post), `Output\Merger` (adds missing properties to another item), `Output\GraphAdapter` (the Yoast SEO and Rank Math filters), `Output\WooAdapter` (the WooCommerce filter), `Output\Printer` (our own block and the check marker), `Check\Fetcher` (the request to our own page), `Check\Extractor` (items, text, image addresses, marker, notes from HTML), `Check\Rules` (the dated rules and fix sentences), `Check\Validator` (items to findings, duplicates included), `Check\Visible` (is a value shown on the page), `Check\Runner` (one page from request to stored row), `Pages` (the table, the inventory, the cap, staleness hooks; v0.2 archive terms in `src/Archives.php`), `Plan` (the plan, the left-out list, Switch on), `Jobs\CheckJob` (the check run on CORE C5), `Admin\Screen` (the two tabs), `Rest` (the routes), `Status` (header; Site Health and diagnostics through `Diagnostics`), `Diagnostics` (the Copy diagnostics text and the Site Health section, from stored state only; its own file to keep `Status` short), `Cli`.
- **Components added in v0.2** (3, one job each, so 24 in all; the 21 above are unchanged): `Output\SocialCards` (prints the card tags, F8), `Check\Cards` (the card findings, F8), `Check\Trail` (the breadcrumb trail a page shows, F9). The other v0.2 work extends existing components: `Check\Extractor` (tags), `Check\Rules` (article types), `Output\Builder`, `Output\Printer` and `Output\GraphAdapter` (the trail), `OrganizationForm` (business details), `Pages`, `Jobs\CheckJob` and `Check\Runner` (archives), `Plan` (two kinds). No new dependency; no new CORE component.
- **Data added in v0.2.** Nothing is stored outside what v0.1 stores, so the uninstall list is unchanged.

| Stored data | Where | Default |
| --- | --- | --- |
| switches and ready marks of `social` and `breadcrumb`; the card tags to print, one number per group (front page, each post type with an article type, product); post types whose trail is ready and `home_label`; `check_archives` | `perfschema_settings` | off; none; off |
| business type, price range, opening hours | `perfschema_organization` | none |
| plan, `shown`, `trail_shown` and `trail_match` per row | `perfschema_state` and the row's `detail` | empty |
| rows of term archives | the table, `object_type` `term`; `post_type` widened to VARCHAR(32) for a taxonomy | none |
- **CORE:** C1, C2, C3, C4, C5, C6, C8, C12. C7 is not used: the only requests are to the site itself and are summarised, not logged one by one (F1). How CORE reaches this repo is settled when the repo is created. C5 (the job runner) is built in this repo as `src/Jobs.php`, and C6 (the event log) as `src/EventLog.php`; neither counts among the 21.
- **No dependency.** JSON-LD is read with `json_decode` and written with `wp_json_encode`; HTML is read with WordPress's own HTML API (`WP_HTML_Tag_Processor`) for elements and attributes, and with `wp_strip_all_tags` for text.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| `enabled`; the three kind switches; article type per post type (20 post types at most), each with its pending mark (F4); the three kinds' ready marks (F4); whether an organisation name is set (F5); the left-out lists, each entry marked as found by a check, added by hand, or held as not checked yet | option `perfschema_settings` (autoload on; one array) | off; all kinds off; `post` → Article; empty | yes unless "Keep data" |
| Organisation details (F6), the logo with its address, width and height | option `perfschema_organization` (autoload off) | name: the site title; logo: the site logo; the rest empty | yes unless "Keep data" |
| Schema version | option `perfschema_db_version` (autoload on; CORE C12) | set on activation | yes unless "Keep data" |
| Run state: the last finished run's time, `total` and counts; the plan; the kinds the last run switched off; the sample pages' addresses per kind (`samples`); when an organisation value was last held (`held_at`); the stale-site flag and its reason; whether the last check saw a marker; "Keep it off" pressed; the table-creation error | option `perfschema_state` (autoload off) | empty | yes |
| Network-wide plugin change: when a plugin was last activated or deactivated network-wide (multisite only; marks every site stale, F4) | network option `perfschema_network_changed` (`site_option`, autoload off) | none | yes (run state, removed on network uninstall whatever "Keep data" says) |
| The check token | transient `perfschema_check_token`, 10 minutes | none | yes |
| Tracked pages | table `{prefix}perfschema_pages`, cap 500 rows (`perfschema_max_urls`); at the cap, the pages beyond it are not checked and the header says how many | empty | yes unless "Keep data" |
| Job progress | CORE C5 | none | yes |
| Event log | CORE C6, 30 days, cap 1,000 rows (oldest dropped) | empty | yes unless "Keep data" |
| Keep data on uninstall | option `perfschema_keep_data` (autoload off) | off | yes |

Table `{prefix}perfschema_pages`: `id` BIGINT UNSIGNED, primary key; `url_hash` CHAR(32), unique (MD5 of the address); `url` TEXT; `object_type` VARCHAR(10) (`home` or `post`); `object_id` BIGINT UNSIGNED (0 for the home page shown as latest posts); `post_type` VARCHAR(20) (empty for the home row); `status` VARCHAR(10) (the six slugs of F2); `severity` TINYINT (`failed` 5, `error` 4, `warning` 3, `unknown` 2, `none` 1, `ok` 0); `errors`, `warnings` SMALLINT UNSIGNED; `kinds` VARCHAR(100) (the kind slugs found, in the order of the kinds table, comma-separated); `detail` MEDIUMTEXT (JSON, 32 KB at most: per item its types, `@id`, source and top-level property names; the findings; the notes; the marker; for `failed`, the reason; and, on a sample page, `shown`: for each kind it is a sample page of, each shown property of the item `Builder` would make for it, as `shown`, `not_shown` or `no_value`); `modified` DATETIME (UTC, the post's); `checked` DATETIME (UTC); `stale` TINYINT(1). Indexes: unique `url_hash`; (`object_type`, `object_id`) for the save and delete hooks; (`severity`, `modified`) for the default order; (`status`, `severity`, `modified`) and (`post_type`, `severity`, `modified`) for the two filters. `detail` holds property names, not values, except a wrong value quoted in an `invalid_value` or `weak_value` finding and an unparsable block's start, each cut to 200 characters.

- **REST in v0.2:** no new route. `POST /settings` also takes the switches `social` and `breadcrumb`, `check_archives`, and their "Leave it out", "Add it again", "Stop adding ours" actions; `POST /organization` takes the business fields of F10 (400 with the field, as F6). `POST /check/page` also accepts a term archive's address (F12). `GET /pages` accepts `object_type=term`. New filter: `perfschema_max_archives( int )`. The filters `perfschema_article` and `perfschema_organization` gain no change; `perfschema_social_tags( array $tags, string $group )` and `perfschema_breadcrumb( array $item, WP_Post $post )` receive only our own output, as the others do.

- **REST**, under `performant-schema/v1`. Every route needs `manage_options` and the REST nonce; errors use CORE C4's shape. The tabs are rendered by the server; routes are for actions and progress.

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /check` | starts a check run | 409 `perfschema_busy` |
| `POST /check/page` (`url`) | a single check; returns the row | 400 `perfschema_not_a_page`; 409 `perfschema_busy` |
| `POST /check/cancel` | stops the run | 200 even when none runs |
| `GET /status` | run progress, the status header, counts per status | — |
| `GET /pages` (`status`, `post_type`, `page`) | the rows, 20 a page, with their detail | 400 for an unknown status |
| `POST /enable` | Switch on | 409 `perfschema_no_check`; 409 `perfschema_stale` (F4, "Checked before printed") |
| `POST /disable` | Switch everything off | — |
| `POST /settings` | kind switches, article types, "Leave it out", "Add it again", "Stop adding ours", "Keep it off", the header's "OK", Keep data | 400 with the field; 409 `perfschema_plan_leave` for switching on a kind whose plan is `leave`, `na` or `failed`; 409 `perfschema_no_check` or `perfschema_stale` as for `/enable` |
| `POST /organization` | saves the organisation details, then checks the home page | 400 with the field; the save stands when the check is refused as busy, and the answer says the home page was not rechecked |

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfschema_capability`; `perfschema_max_urls`; `perfschema_type_map( array $map )` (type name to kind slug); `perfschema_organization( array $item )` and `perfschema_article( array $item, WP_Post $post )` (our own items before the left-out list is applied and before merging; returning an empty array drops the item); `perfschema_product_brand( string $name, WC_Product $product )`; `perfschema_check_request_args( array $args, string $url )` (for hosts that need basic auth on loopbacks). Action: `perfschema_check_finished( array $counts )`.
- **Admin UI.** One submenu, Tools → Schema Markup (STANDARDS N2). No dashboard widget, no admin-bar item, no notice outside our screen, nothing on the post editor or the post lists.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Check/Fetcher.php`, `src/Check/Extractor.php` | F1, F3 | administrator |
| `src/Check/Rules.php`, `src/data/rules.php`, `src/Check/Validator.php`, `src/Check/Visible.php` | F2, F4, F6 | administrator |
| `src/Check/Runner.php`, `src/Pages.php`, `src/Jobs/CheckJob.php` | F3, F4, F6 | administrator, editor (saving a post marks its row) |
| `src/Plan.php`, `src/PlanRows.php`, `src/PlanCards.php`, `src/PlanLines.php`, `src/LeftOut.php` | F4, F6 | administrator |
| `src/Output/Builder.php`, `src/Output/Merger.php`, `src/Output/Printer.php` | F5, F4, F1 (marker) | logged-out visitor |
| `src/Output/GraphAdapter.php`, `src/Output/WooAdapter.php` | F5 | logged-out visitor, with each stub and WooCommerce |
| `src/Settings.php` | F5, F6 | administrator |
| `src/Admin/Screen.php`, `src/Status.php` | F7, F3, F4, F6 | administrator, subscriber (refused) |
| `src/Rest.php` | F3, F4, F6, F7 | administrator, subscriber and logged-out (refused) |
| `src/Cli.php` | F7 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |
| `src/Output/SocialCards.php`, `src/Check/Cards.php` (v0.2) | F8, F4 | logged-out visitor (print); administrator (findings) |
| `src/Check/Trail.php` (v0.2) | F9, F4 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Any front-end page while the plugin is not switched on, and any page that wants no kind (F5's last row) when it is | +0 queries, 0 bytes of ours (PR gate); time judged nightly | QUALITY.md §5; the org pain suite's `frontend-zero.spec` runs with default settings, where nothing is switched on, so every one of its URLs must show +0; a product test repeats it switched on, for an archive, a search page and a page |
| The home page, switched on, printing our Organization | +1 query of ours (the organisation option); one block of 2 KB or less with the lab's organisation details; no script that runs, no style, no request | a test on that page in the schema lab |
| A single post, printing our Article | +2 queries of ours or fewer (the featured image, when the theme hasn't loaded it); one block of 1.5 KB or less on the lab's posts | the same |
| The same pages when Yoast SEO or Rank Math carries our properties | the same query budgets; 0 bytes outside their block | the same, with each stub |
| A single product | +1 query of ours or fewer (the brand terms, when not already loaded) | the same, with WooCommerce |
| A token request (the check's own) | the budgets above, plus 2 queries of ours or fewer to read the token and the marker comment of 2 KB or less. A request with a wrong token costs the same 2 queries and prints nothing | the same |
| Saving a post | +1 query of ours (the `stale` update); no HTTP request | a test on the save request |
| A check run | 20 pages or 20 seconds a batch; one request a second; 6 queries of ours or fewer per page, the sample pages' extra work for the plan apart; idle cost nothing (no recurring job exists) | job runner test; large fixture nightly with the cap filtered to 2,000 |
| Our screen | 10 queries of ours or fewer; under 300 ms on 500 rows (nightly) | product fixture with 500 rows |
| Autoloaded options | `perfschema_settings` and `perfschema_db_version` together under 1,500 bytes with 20 post types and every left-out list full | autoload test (STANDARDS §4.3) |
| **v0.2** A front page, post or product that wants `social`, switched on | +2 queries of ours or fewer (the featured image and the excerpt, when not already loaded); 1 KB of `<meta>` or less; no script, no style | a test in the schema lab |
| **v0.2** A post or page that wants `breadcrumb`, switched on | +1 query of ours or fewer (the first category, when not already loaded); one item of 1 KB or less inside the existing block or graph | the same |
| **v0.2** A token request | the budgets above, plus the marker's `printed` entries; the comment stays 2 KB or less with 40 tags counted by name only | the same |
| **v0.2** A check run with `check_archives` on | at most 50 extra pages; the same 20 pages or 20 seconds a batch and one request a second; 6 queries of ours or fewer per page; nothing recurring | job runner test |
| **v0.2** Autoloaded options | `perfschema_settings` and `perfschema_db_version` together under 2,400 bytes with 20 post types, every left-out list full (the six `social` tags included) and every card number set (v0.1's 1,500 bytes stands for a site that does none of v0.2) | autoload test |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside the factory conflict set. Yoast SEO, Rank Math and WooCommerce are part of the product: the nightly conflict run repeats the F4 and F5 criteria with the real plugins in place of the stubs (open questions 1, 2 and 5). Every other SEO plugin, schema plugin or theme that prints JSON-LD is a source of kind `other`: their items are checked, and a kind they print is left alone (F4). LiteSpeed Cache with page caching on: the check's token argument gets an uncached page, so the check always sees what the site prints now; our block is part of the cached HTML like any other markup, so after a settings change or Switch on visitors may get a cached copy until the cache is cleared. The stale-site line (F7) says so.
- Themes and builders: a block theme, a classic theme, Elementor. Output needs `wp_head`; the marker and WooCommerce's own markup need `wp_footer`. A theme without them is reported by `missing_item` (F2) and by "the last check saw no marker" in diagnostics.
- Multisite: supported, each site with its own table, options and check. A plugin activated or deactivated network-wide marks every site stale (F4, "Checked before printed") until that site's next finished run. The table for a new site is created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` creates it the first time our screen is opened or a WP-CLI command of ours runs there with no `perfschema_db_version`.
- Editors: nothing is added to the block or classic editor. Article markup follows the post, whichever editor wrote it.
- WooCommerce: simple, variable, grouped and external products are all read as WooCommerce prints them (an `Offer`, or an `AggregateOffer` for a variable product with a price range). The plugin reads no order and touches no checkout, so HPOS and the cart and checkout blocks are unaffected; both compatibilities are declared (CORE C1). Prices, taxes and rounding are WooCommerce's: we add no price and change none.

## 12. Tests that prove it

**The schema lab.** The sandbox has no network, and nothing in this plugin needs one. The lab is dev-only code in `tests/lab/`:
- *Stubs* that use the documented filters exactly as the real plugins do: `lab-yoast-stub` builds a graph (WebSite, WebPage, an Organization with `name` and `url`; on single posts an Article with `headline`, `datePublished`, and an `author` given as an `@id` pointing at a Person node), passes it through `apply_filters( 'wpseo_schema_graph', $graph, $context )` and prints it in `wp_head` at priority 1; `lab-rankmath-stub` does the same through `apply_filters( 'rank_math/json_ld', $data, $jsonld )` with keyed entities; `lab-theme-stub` prints its own Article on single posts in `wp_footer`; `lab-broken-stub` prints a block with a trailing comma.
- *The lab theme*, with two options: hide the author's name, hide the featured image.
- *Fixture pages* (`tests/fixtures/html/`), one per rule row and finding code of F2, for unit tests of `Extractor`, `Validator` and `Visible`.
- *The product fixture* `tests/fixtures/schema`: a home page that shows the latest posts and whose footer shows a phone number; organisation details with a name, a logo of 512 by 512 pixels, three profile links, that phone number, and an email address that is on no page; 6 posts by "Avery Lab" (5 with a featured image: the newest has one, the oldest has none), 2 pages, 3 WooCommerce products, each with a description (one with no price and no rating; one with a price and no image; and, the most recently modified, one with a price, an image and the brand "Northwind"); and 500 rows for the screen budget.
- *The request log* (CORE C14) records every request the site makes; a lab page answering 404 and one answering 301. A *check request* is one that carries the `perfschema_check` argument. Counts in the criteria are of check requests; the job runner's own WP-Cron or Action Scheduler loopbacks are not counted. Any request to another host fails a test, whatever made it.
WooCommerce is real in every run (it is in the small fixture). The real Yoast SEO and Rank Math run nightly in the conflict suite (QUALITY.md §4: no live service is called).

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, Must never 1 | Playwright `no-duplicates.spec`; PHPUnit `GraphAdapterTest` | after Switch on and after each later finished check run, with each stub in turn and with none, no sample page has two items of one kind where one is ours; the theme stub's kind is left off; a duplicate with ours on a page that is not a sample page is reported with "Stop adding ours" (F4) |
| P2 | `fresh-install.spec`; the org pain suite | nothing asks for an account, a key or a card; no licence code is in the build |
| P3, F5 | PHPUnit `WooAdapterTest`; Playwright `product.spec` | the product with no price has a `warning` row with `missing_item`; the one with no image a `warning` row naming `image`; the one with the brand an `ok` row, and its Product has `brand.name` "Northwind"; no product page has more than one Product |
| P4, Must never 6 | Playwright `frontend-output.spec` | before Switch on, no output of ours on any lab page; after, only `application/ld+json` and, on token requests, one comment; no visible text, enqueued script or style of ours |
| P5, §10 | perf harness; the org pain suite's `frontend-zero.spec`; nightly large fixture | every §10 row |
| P6 | PHPUnit `RulesTest` | every rule and finding code has a message and a fix; Copy diagnostics holds the F7 fields and no organisation values |
| P7, Must never 8 | PHPUnit `ValidatorTest`; `screen.spec` | an unknown type gives `unknown` or a "Not checked" line, never `ok` by itself; an unparsable block is an error; the rules' date is on the screen; no code path builds a `FAQPage` |
| Must never 2 | PHPUnit `MergerTest` | for every property present in the other item (not missing in F2's sense), the result is byte-for-byte the same; nothing is removed |
| Must never 3 | PHPUnit `VisibleTest`, `PlanTest`; Playwright `left-out.spec` | the F4 and F6 left-out criteria; no item of ours on a lab page, and no property we added to another source's item (the marker's `added`), has a shown property absent from the page's text; a changed organisation value is not printed before a home check has seen it |
| Must never 4 | PHPUnit `StringsTest` | the grep of strings and readme as the rule says: whole-word, case-insensitive |
| Must never 5 | request log in every suite; `fresh-install.spec` | activation and a visit to both tabs make no request; a check requests only the site's own host; no link carries a page address to another host |
| Must never 7 | job runner test; nightly large fixture | batches inside §10; the cap holds; the event log stays under its cap |
| F1 | PHPUnit `ExtractorTest`, `FetcherTest` | every F1 criterion |
| F2 | PHPUnit `ValidatorTest`, `VisibleTest` | every F2 criterion, each rule row from its fixture page |
| F3 | PHPUnit `PagesTest`, `RunnerTest`; Playwright `check-run.spec` | every F3 criterion |
| F4 | PHPUnit `PlanTest`; Playwright `switch-on.spec` | every F4 criterion |
| F5 | PHPUnit `BuilderTest`, `MergerTest`, `GraphAdapterTest`; Playwright `output.spec` | every F5 criterion |
| F6 | PHPUnit `SettingsTest`; Playwright `organization.spec` | every F6 criterion |
| F7 | Playwright `screen.spec`, `permissions.spec`, `a11y.spec`; PHPUnit `StatusTest`, `CliTest` | the status-header table; 401, 403 and 409 answers; exit codes; axe-core clean |
| §14 | upgrade and uninstall suites (CORE C12, C14) | the leftover scan is empty after uninstall: no options, transient, table or log rows |
| F8 (v0.2) | PHPUnit `SocialCardsTest`, `CardsTest`, `ExtractorTest`; Playwright `social-cards.spec` | every F8 criterion; the build prints no `<meta>` outside `data-perfschema`; a title with markup is escaped |
| F9 (v0.2) | PHPUnit `TrailTest`, `BuilderTest`, `GraphAdapterTest`; Playwright `breadcrumb.spec` | every F9 criterion; no page has a trail of ours beside another source's on a sample page |
| F10 (v0.2) | PHPUnit `SettingsTest`, `BuilderTest`, `MergerTest`; Playwright `organization.spec` | every F10 criterion; `@type` of another source's item unchanged |
| F11 (v0.2) | PHPUnit `RulesTest`, `ValidatorTest` | every F11 criterion, from fixture pages |
| F12 (v0.2) | PHPUnit `PagesTest`, `RunnerTest`; Playwright `check-run.spec` | every F12 criterion; with the setting off, F3's criteria unchanged |
| v0.2, Must never 1, 2, 3, 9 | `no-duplicates.spec`, `left-out.spec`, `frontend-output.spec` extended with the two kinds | with each stub and none: no sample page has a second item or card tag where one is ours; no shown tag or crumb of ours is absent from the page; before Switch on nothing of ours; after, only JSON-LD, `data-perfschema` `<meta>` and the marker |
| v0.2, Must never 4 | `StringsTest` | the grep also covers the card and trail strings |
| v0.2, §10 | perf harness; `frontend-zero.spec` | every **v0.2** row of §10; the front-end zero rows with no kind of v0.2 on |
| v0.2, upgrade | upgrade suite | from v0.1 data: settings kept, `post_type` widened, no kind of v0.2 on or ready, stale-site flag set |

Edge cases to test, each with its expected result: a block that is valid JSON but a string or a number (ignored, no finding); an item with `@type` given as a list of `Article` and `NewsArticle` (one item of kind `article`, no `duplicate`); two items with the same `@id` (read as one); an `@graph` nested inside an object that also has properties (only the `@graph` list is read); a static front page (one row, `object_type` `home`, `object_id` the page; the page gets no second row); a paginated front page (page 2 wants no kind); a post title with quotes, an ampersand and an emoji (`headline` round-trips through JSON; `Visible` finds it); a site title that appears only in the `<title>` (the organisation `name` counts as shown); a phone number written "+1 (416) 555-0100" on the page and "416-555-0100" in the form (shown); a featured image shown only as `image-300x200.jpg` (shown); a post with a password (no row, no output); a product page with WooCommerce and the Rank Math stub both printing a Product (a `duplicate` between two other sources, with the words-only fix); a page of 3 MB (`partial`); 51 items (the first 50 kept, `partial`); a check run with the job runner on Action Scheduler and on plain WP-Cron; a loopback that the host blocks (the run still moves through the screen's progress poll; every row `failed`, the header amber, the fix names Site Health); WP-Cron disabled and the screen closed (after 5 minutes the progress line says the check isn't moving; Cancel ends the run and a new one can start); a featured image uploaded at 3,000 pixels so its full-size address ends `-scaled.jpg`, with the theme showing `-1024x768.jpg` (shown); `geo.latitude` given as the string "43.65000" (5 places, no finding) and as the number 43.65 (`weak_value`); a price "19,00" (`invalid_value`); `datePublished` "2026-W50" (`invalid_value`).

## 13. Privacy, security and outside connections

- **Requests made by the site:** only to itself. A check run, a single check and saving the organisation details request the site's own pages, each started by the owner's press or command (STANDARDS N4). No request is ever made to another host, so the readme's "External services" section says "None". The Rich Results Test link is a plain link the owner may follow in their own browser; it carries nothing.
- Nothing is sent to us or to anyone. No account, no card, no email address asked for.
- **What becomes public:** the organisation details the owner enters are printed in the home page's markup, and only those that the page already shows (Must never 3). Author names are printed only where the page shows them.
- **Personal data stored:** the organisation details, which are the owner's own business contact details; no data about visitors or users. The table holds addresses of public pages, property names and messages, not the values found on pages (§9). Nothing is tied to a WordPress user, so no exporter or eraser is registered. Event-log lines carry counts, post IDs and error codes only: no addresses, no values from pages.
- **v0.2:** no new request, no new connection and no new personal data. The card tags and the trail are made from public page data and the shown properties only; business details are the owner's business hours, price range and type, stored with the organisation details. Archive pages are the site's own addresses. "External services" in the readme stays "None".
- **Security beyond STANDARDS §3:** every route needs the capability and the nonce; there is no public route. The check fetches only addresses the inventory built or that resolve to a published post of this site, so it can't be pointed at another host. The token is random, short-lived and compared with `hash_equals`; the marker it unlocks holds only source names, kind slugs and property names. Fetched HTML is treated as text: nothing from it is executed, and anything from it shown on our screen is escaped. Our own block is encoded so that it can't close its script element (F5).

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the table, sets `perfschema_db_version`. Makes no request and shows no notice. On a first install it stores the site title as the organisation name (held, F4) and prints nothing on any page (`enabled` is 0). On every activation, reactivation and reinstall after "Keep data", no kind is ready and every post type with an article type is pending (F4, "Checked before printed"), and the stale-site flag is set: nothing of ours is printed until a check run finishes, because the plugin can't know what changed while it was off. Then output resumes as the kept settings say (`enabled`, the kind switches, the article types, the left-out lists) with no new Switch on press. Where the run state (the plan) was removed, the Settings tab shows "Check again to see the plan." in place of the plan lines until then.
- **Upgrade:** versioned, idempotent migrations keyed on `perfschema_db_version` (CORE C12); v0.1 is the first version. A release that changes `rules.php` changes `Rules::DATE` and sets the stale-site flag, so the owner is asked to check again.
- **Upgrade to v0.2 (a migration, CORE C12):** widens the table's `post_type` column to VARCHAR(32), adds the new keys to `perfschema_settings` with the defaults of §9 (no kind of v0.2 switched on or ready, `check_archives` off), changes `Rules::DATE` and sets the stale-site flag, so nothing new is printed until the owner checks again and switches the new kinds on. Page statuses can change on the next run, since card findings count (F8). Downgrading keeps the data; uninstall is unchanged.
- **Deactivate:** stops a running check and deletes the token. Our output stops with the plugin, including what we added to another plugin's items; nothing of ours stays in their data. Settings, organisation details and results are kept.
- **Uninstall:** deletes every option, the transient, the table, the event log and the scheduled jobs. With "Keep data" ticked, the settings, the organisation details, the schema version, the table and the event log stay; the run state, the token, the jobs and the "Keep data" option itself are removed.
- **Multisite:** as §11; uninstall walks the sites 100 at a time.

## 15. Open questions

1. **Yoast SEO's graph filter in a real run.** The documentation read gives `wpseo_schema_graph` with the graph and the context. To confirm from a recorded run with Yoast SEO from the conflict set: that the graph is a flat list of nodes, that the filter runs on the front page and on single posts, and that it runs before `wp_head` priority 99. If it runs later, `Printer` moves to `wp_footer`. *The developer, in the first F5 issue (milestone 2).* **Status (2026-12-23, #54):** still open. Neither Yoast SEO's source nor a recorded run is in the dev stack or the PR gate's stack (no network in the sandbox), so `GraphAdapter` is built to the documented filter (§16) and the lab stub (a flat list of nodes, filtered inside `wp_head` at priority 1, so before our `wp_head` 99); `Printer` stays on `wp_head`. The nightly conflict run of milestone 3 confirms it with the real plugin (§11). **Nightly spec (#80):** `tests/e2e/conflict/real-seo-plugins.spec.ts` runs it with the real plugin and records its version in the run's annotations. Answer: pending the first nightly run; fill in the versions and the date here from it.
2. **Rank Math's data in a real run.** The documentation read shows `rank_math/json_ld` returning a changed array and one key (`ProfilePage`), not the whole shape. To confirm: how entities are keyed, that each carries an `@id` (F1's source rule needs it; without one its items read as `other` and the kind is left alone), that an entity added under a new key is printed in the graph, and the timing as in question 1. *The developer, in the first F5 issue (milestone 2).* **Status (2026-12-23, #54):** still open, for the same reason as question 1. `GraphAdapter` reads the data as the lab stub gives it (entities by key, and the members of an entity's `@graph` list), completes the first item of a kind in that order, and appends ours under `perfschema_<kind>`. The nightly conflict run of milestone 3 confirms the shape, the `@id`s, that a new key is printed, and the timing (§11). **Nightly spec (#80):** `tests/e2e/conflict/real-seo-plugins.spec.ts` runs it with the real plugin and records its version in the run's annotations. Answer: pending the first nightly run; fill in the versions and the date here from it.
3. **WooCommerce's brand.** The post read says Brands is part of WooCommerce core and on for every store from 9.6; the taxonomy name `product_brand` appears only in a reader's comment on it, and where the brand is shown on the product page is not stated. To confirm from WooCommerce's code: the taxonomy name, and that the brand name is shown on the single product page by default. If either fails, `brand` is not added in v0.1 and the Product kind is checked only. *The developer, in the `WooAdapter` issue (milestone 2).* **Answer (WooCommerce 11.4.1, read 2026-12-23):** both hold. `Automattic\WooCommerce\Internal\Brands::is_enabled()` returns `true` ("As of WooCommerce 9.6, Brands is enabled for all users"); `WC_Brands::init_taxonomy()` registers `product_brand` on `product`; `WC_Brands::show_brand()` prints the brand names on `woocommerce_product_meta_end` on a single product (and block themes get a `core/post-terms` block for `product_brand` through `hooked_block_types`). WooCommerce also adds `brand` itself: `WC_Brands::add_structured_data()` on `woocommerce_structured_data_product` at priority 20 sets `brand` (the first term as `get_the_terms()` returns it, with `logo` when the brand has a thumbnail) unless the markup already has one. So on a stock store `WooAdapter` (priority 99) finds `brand` already there and `Merger` leaves it; it adds the brand only where that step is missing or was removed.
4. **WooCommerce's filter and markup in the installed version.** The signature `woocommerce_structured_data_product( $markup, $product )`, the `@id` ending `#product`, and printing on `wp_footer` at priority 10 were read from a copy of WooCommerce's source labelled 11.3.2 on a reference site, not from WooCommerce itself. *The developer confirms against the WooCommerce version in the fixture (milestone 2).* **Answer (WooCommerce 11.4.1, read 2026-12-23):** confirmed. `WC_Structured_Data::generate_product_data()` calls `apply_filters( 'woocommerce_structured_data_product', $markup, $product )` with the `WC_Product`; the Product's `@id` is the permalink plus `#product`; `output_structured_data()` prints on `wp_footer` at priority 10 (after `generate_online_store_data` at 9).
5. **What a product page carries with Rank Math and WooCommerce both active** (one Product or two) was not established from the pages read. It changes no code, only the expected result of the nightly conflict test. *The developer records it in milestone 3.* **Status (#80):** the spec's last test records the number of Product items on a product page with both active, with the versions; answer pending the first nightly run.
6. **AMP.** Nothing read says how an AMP version of a page is served or which hooks it runs. To write when read: from the AMP plugin's documentation, whether an AMP address is a second page of ours to check, and whether our output is wanted there. *A new issue after the documentation is read.*
7. **Rating, forum, job-board and event plugins.** Each needs its documented filter read before it can be a source in F1 or an adapter in F5. *One issue per plugin; none is started until its documentation is in §16.*
8. **WPML and Polylang.** The pages of each language are separate pages in the table already; whether the home URL, the permalink and the organisation name need a per-language form is unknown. *Read each plugin's documentation first.*
9. **Other types** (Event, Recipe, Video, JobPosting, HowTo, Course, Review, Person) **and the types still "Not checked"** (Blog, CollectionPage, ItemList, AboutPage, ContactPage, WPHeader, WPFooter, video and audio objects): Google's requirements for each were not read. *One type a release: read Google's page, add its rules and a source line to §16, then a flow.*
10. **Comments.** What the competitor's comments feature marks up is not stated on the pages read, and visible comments are other people's text. *Decide after the page is read.*
11. **Opening hours.** Google's page for a local business (§16) gives coordinates to 5 decimal places, but a coordinate isn't shown on a page, so Must never 3 forbids printing it; the recommendation is to leave it out and say so in the fix text. Whether to also read 12-hour times ("9 am") when checking that hours are shown. *The developer proposes the rule in the F10 issue.*
12. **Card tag rules.** F8's tag list and its four checked tags (`og:title`, `og:description`, `og:image`, `og:url`) are the Open Graph protocol's and the card tags' names as the issue gave them; the protocol's page and X's card documentation were not read in this file. To confirm from them, with their dates added to §16: which tags are required, the card values, the image rules. *The developer, in the first F8 issue, before `Cards` is built.* **Status (2026-12-25):** decided by the planner on #151: built to F8's table as written; the protocol's page and X's card documentation not read. Recheck against them before release.
13. **Article subtypes.** `TechArticle`, `ScholarlyArticle` and `Report` are counted as Articles because schema.org makes them subtypes; Google's Article page read (§16) names Article, NewsArticle and BlogPosting. To confirm that applying its list to them is right, or count only the three. *The developer, in the F11 issue.* **Status (2026-12-25, #148):** decided by the planner on #148: counted as Articles, as F11 says; Google's page not re-read (no network in the sandbox). Alternative: count only the three named types (remove them from `Rules::KINDS`).

## 16. Sources

- SureRank SEO: https://wordpress.org/plugins/surerank/ (version 1.11.3, installs, ratings by star, requirements, schema features and changelog entries, the Pro feature list; page copy of 2026-12-17). Last-updated 2026-11-23 from factory `research/performant-schema-markup.md` (API, 2026-12-06).
- Schema & Structured Data for WP & AMP: https://wordpress.org/plugins/schema-and-structured-data-for-wp/ (version 1.71.1, installs, ratings by star, requirements, features, blocks, extensions, the two items marked Premium; page copy of 2026-12-17). Last-updated 2026-11-23 from the factory research.
- Schema: https://wordpress.org/plugins/schema/ (version 1.7.9.6, installs, ratings by star, requirements, wordpress.org's "not tested" warning, free and premium types and extensions; page copy of 2026-12-18). Last-updated 2025-06-14 from the factory research. Its two-star reviews, titles only: https://wordpress.org/support/plugin/schema/reviews/?filter=2 (page copy of 2026-11-25).
- Low-star review themes and the linked reviews in §3: factory `research/performant-schema-markup.md` (102 reviews, 2026-12-06); the reviews themselves were not re-read on 2026-12-19.
- Duplicate Article thread (Yoast SEO's forum, May and June 2019): https://wordpress.org/support/topic/duplicate-schema-article/ (page copy of 2026-11-27). The Rank Math support thread is cited by its title as a search result of 2026-12-19; the thread was not opened.
- Google, general structured data guidelines (no guarantee of appearing; JSON-LD recommended; don't mark up content not visible to readers; items missing required properties aren't eligible; put markup on the page it describes): https://developers.google.com/search/docs/appearance/structured-data/sd-policies (last updated 2026-07-10; read 2026-12-19).
- Google, Article (no required properties; the recommended list; date formats and time zone advice): https://developers.google.com/search/docs/data-types/article (the page says last updated 2026-09-08; read 2026-12-19). The Portuguese edition, https://developers.google.com/search/docs/appearance/structured-data/article?hl=pt, gave the same lists and says last updated 2026-11-15 (page copy of 2026-12-03).
- Google, Product snippet (name plus one of review, aggregateRating, offers; Offer and AggregateOffer properties; single-product pages only): https://developers.google.com/search/docs/appearance/structured-data/product-snippet?authuser=1 (last updated 2026-09-08; page copy of 2026-10-27).
- Google, Merchant listing (name, image, offers; price and currency; the recommended lists; shipping and returns): https://developers.google.com/search/docs/appearance/structured-data/merchant-listing (last updated 2026-09-08; read 2026-12-19).
- Google, Review snippet (aggregateRating and review properties; reviews a business controls about itself are not eligible for stars on LocalBusiness or Organization): https://developers.google.com/search/docs/advanced/structured-data/review-snippet (last updated 2026-09-08; read 2026-12-19).
- Google, Organization (no required properties; the recommended list; logo at least 112 by 112 pixels; home page or one page about the organisation): https://developers.google.com/search/docs/data-types/logo (last updated 2026-09-08; read 2026-12-19).
- Google, Local business (name and address required; the recommended list; priceRange under 100 characters; coordinates to 5 decimal places): https://developers.google.com/structured-data/local-businesses/ (last updated 2026-09-08; read 2026-12-19).
- Google, Breadcrumb (itemListElement; item, name, position; at least two items; several trails allowed): https://developers.google.com/search/docs/data-types/breadcrumbs (last updated 2026-09-08; read 2026-12-19).
- Google, FAQ: the address of the FAQ documentation, https://developers.google.com/search/docs/appearance/structured-data/faqpage, now shows Google's list of documentation updates. Its entries of 2026-05-08 (a notice that the feature stops appearing from 2026-05-07) and 2026-06-15 (the FAQ documentation removed; the feature no longer shown) were read on 2026-12-19.
- Google, Rich Results Test help (the tool's address; tests an address or pasted code; no documented way to pre-fill an address): https://support.google.com/webmasters/answer/7445569?hl=en (page copy of 2026-12-07).
- Yoast SEO, Schema API (`wpseo_json_ld_output`, `wpseo_schema_graph_pieces`, `wpseo_schema_<class>`, `wpseo_schema_graph` with the graph and the context): https://developer.yoast.com/features/schema/api (page copy of 2026-12-18). Integration guidelines (add to Yoast SEO's graph instead of a separate output; where Yoast SEO's item is less complete, filter it to include yours): https://developer.yoast.com/features/schema/integration-guidelines/ (read 2026-12-19). What the plugin prints (Organization, WebSite and WebPage on every page; Article on single posts; a breadcrumb): https://developer.yoast.com/features/schema/plugins/yoast-seo (read 2026-12-19).
- Rank Math, filters and hooks (`rank_math/json_ld` with the data and the JsonLD object, priority 99 in its examples; `rank_math/snippet/rich_snippet_product_entity`; `rank_math/json_ld/breadcrumbs_enabled`): https://rankmath.com/kb/filters-hooks-api-developer/ and https://rankmath.com/docs/filters-and-hooks/frontend/rich-snippets (read 2026-12-19).
- WooCommerce's structured data (`WC_Structured_Data`: the Product markup, `woocommerce_structured_data_product`, `woocommerce_structured_data_product_offer`, `woocommerce_structured_data_type_for_page`, output on `wp_footer`): a copy of the source labelled WooCommerce 11.3.2 at https://wp-kama.com/plugin/woocommerce/function/WC_Structured_Data and https://wp-kama.com/plugin/woocommerce/function/WC_Structured_Data::generate_product_data (read 2026-12-19; open question 4).
- WooCommerce Brands in core from 9.6: https://developer.woocommerce.com/2025/01/17/enabling-brands-update-for-woocommerce-9-6 (page copy of 2026-12-19; open question 3).
