# Release read: v0.1 against SPEC

Commit read: `75a3869` (main, 2026-12-25), plus the one fix below. Issue #126.

## Result in one line

One defect found and fixed (the Pages table made the whole admin page scroll sideways at 390 px). Nothing found that breaks a "Must never" line. Details of what was and was not checked follow.

## Must never (SPEC §6)

| # | Line | What proves it |
| --- | --- | --- |
| 1 | No duplicate type | `MergerTest` `test_present_value_stays`, `GraphAdapterTest` `test_yoast_without_organization_gets_ours_appended`, `test_yoast_local_business_is_completed_and_no_organization_appended`, `test_rank_math_product_gains_brand_and_none_is_appended`; `PlanTest` `test_other_source_leaves_and_switches_off`. By hand: with the plugin switched on, `/` printed one Organization and a post printed one Article, both in our block, and no other source printed either. Yoast SEO and Rank Math were not installed on the dev site, so not seen by hand. |
| 2 | Change or remove nothing of another plugin's | `MergerTest` `test_no_key_of_theirs_is_removed_or_changed`, `test_at_keywords_are_never_copied_or_changed`, `test_their_author_is_byte_for_byte_the_same`; `GraphAdapterTest` `test_yoast_article_author_is_left_byte_for_byte`. |
| 3 | Mark up only what is visible | `VisibleTest` (hidden author, telephone, image, address cases). By hand: Organization saved with a phone and an email; both were left out of the printed block, and the settings screen said why ("the phone number isn't shown on your home page"). |
| 4 | No promise of a rich result | `StringsTest` `test_plugin_files_make_no_promise`, `test_readme_has_the_messages`; `RulesTest` `test_rules_promise_nothing`. |
| 5 | No other host | `FetcherTest` `test_other_host_throws_without_request`; `ScreenTest` `test_render_makes_no_http_request`; `MultisiteTest` `test_a_site_checks_only_its_own_addresses`. Read: the only HTTP call in `src/` is `wp_safe_remote_get` in `Check/Fetcher.php`, after a host comparison with `home_url()`. |
| 6 | Nothing before Switch on; JSON-LD only | `PrinterTest` `test_off_hooks_nothing_without_token`, `test_off_with_a_valid_token_prints_only_the_marker`, `test_without_argument_nothing_is_hooked`; `OutputTest` `test_archive_search_and_page_print_nothing_and_cost_no_queries`. By hand: before Switch on the home page held no block; after, one `<script type="application/ld+json" data-perfschema>` and nothing else of ours. |
| 7 | No unbounded work | `JobsTest` `test_three_batches_run_to_done`, `test_second_start_is_refused`; `FetcherTest` `test_two_fetches_are_a_second_apart`; `RunnerTest` `test_a_detail_of_50_items_with_long_property_lists_fits_32_kb`; `ScreenTest` `test_500_rows_render_20_worst_first_within_10_queries`. Read: the SQL in `Pages.php` is limited or chunked to 500 rows. |
| 8 | Never call unreadable fine | `PlanTest` `test_unparsable_fails`; `ValidatorTest` `test_item_of_no_kind`; the screen shows the rules date (seen: "as read on December 19, 2026"). |

## Parity table (v0.1 rows)

| Row | What proves it |
| --- | --- |
| Organization and Article added, WooCommerce Product completed | `OutputTest` `test_post_prints_one_article_the_check_accepts`, `test_organization_gets_only_the_missing_properties`; `WooAdapterTest` `test_brand_is_appended_on_the_single_product`. Product by hand: not done (see below). |
| Check covers LocalBusiness, BreadcrumbList, ratings and reviews | `ValidatorTest` `test_breadcrumb_with_one_item`, `GraphAdapterTest` `test_yoast_local_business_is_completed_and_no_organization_appended`. |
| One article type per post type; no conditions | Settings screen, seen: Posts = Article, Pages = None. `SettingsTest`. |
| Organisation details (name, logo, profiles, phone, email, address) | Seen at 1280 and 390 px: all fields present, saved, profile link printed as `sameAs`. Logo picker not used by hand. |
| JSON-LD only; any viewable post type | `SettingsTest`; Products appear in the post-type filter on the screen. |
| No wizard; one check, then one button | Seen: Check now, then Switch on. |
| Breadcrumbs checked | `ValidatorTest`. |
| "Not checked" for types with no rules | `ValidatorTest` `test_item_of_no_kind`. |
| Validation on the site, link to Rich Results Test | `ScreenTest` `test_redirect_rich_results_link_and_escaping`. |
| Yoast SEO and Rank Math through their filters | `GraphAdapterTest` (both). Not seen by hand. |
| Markup after the owner switches on | `SwitchOnTest`; seen by hand. |
| WP-CLI, Copy diagnostics, Site Health info | `CliTest`; Copy diagnostics seen on both tabs. Site Health tab not opened by hand. |
| Rows marked later / not doing | Not built; nothing in `src/` for FAQ, a builder, AMP, or other types. |

## Security read

Read: `Rest.php`, `Cli.php` (entry points), `Pages.php` and `Jobs.php` (all SQL), `Printer.php` (the one request input), `Admin/Screen.php`, `uninstall.php`.

- **Routes:** all eight REST routes share one `permission_callback` (`manage_options`, filterable); `RestTest` `test_every_route_refuses_logged_out_and_subscribers`. REST cookie auth supplies the nonce. There are no `admin-post` or `admin-ajax` handlers and no `$_POST` use; settings go through REST.
- **Input:** `/check/page` takes `esc_url_raw` and `Runner::single` refuses other hosts; `/settings` checks kinds against a list (`test_an_unknown_kind_in_settings_is_a_400_naming_kinds`); `/pages` filters are checked. Screen `$_GET` values go through `sanitize_key`/`absint`.
- **SQL:** every value is bound with `prepare()`; the interpolated statements use our own table name, constants, or `absint`ed ids. The `LIKE '%…%'` statements in `Status.php` and `Pages.php` use fixed strings.
- **Front end:** `?perfschema_check=` is compared with a stored token (`Fetcher::token_matches`); `PrinterTest` `test_wrong_token_prints_nothing_and_hooks_nothing`. Block output is escaped (`test_block_prints_one_article_and_escapes_script`).
- **Multisite:** `MultisiteTest` covers per-site settings, per-site addresses and per-site uninstall. Not run by hand.
- **WP-CLI:** commands act as the shell user, so have no capability check by design. `CliTest` covers refusals.

## Used by hand

Dev site, Chrome, admin user. 4 posts added (plus the sample post and page), WooCommerce active with no products.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Activate | Screen loads, "Check now", nothing printed on the site. | Not repeated. |
| Check now (7 pages) | Progress "0 of 7 pages checked", then the screen reloaded with 7 rows, all "No structured data", and the plan with "Switch on". | Table seen; see finding 1. |
| Switch on | Post printed one Article, no other block. | Not repeated. |
| Organisation details, save | Saved; home page printed an Organization with `name`, `url`, `sameAs`; phone and email correctly left out. | Settings tab fits the width; all fields usable. |
| Home page recheck after saving the organisation | Done by the save itself; the home row then showed "Has warnings (1)" and "Organization (This plugin)". | Same row seen. |
| Copy diagnostics | Block shown, "Copy" button; not clicked. | Fits. |
| Deactivate, uninstall (`wp plugin uninstall --skip-delete`) | All `perfschema_*` options gone and the table query returned no rows; plugin reactivated afterwards. | n/a |

Seen and not a finding: one `ERR_NAME_NOT_RESOLVED` per admin page (admin-bar avatar). Diagnostics shows `Home URL: http://localhost` for a site on `localhost:8888` (the port is dropped; not changed here).

## Found

1. **Fixed here:** at 390 px the Pages table was 641 px wide and the whole screen scrolled sideways. The table is now in a box that scrolls on its own. Test: `ScreenTest::test_the_table_scrolls_inside_its_own_box_on_a_narrow_screen` (failed first). After the fix the page width equals the screen width.
2. **Dev stack, not the plugin:** `wp` with WooCommerce, Query Monitor and our plugin all active runs out of the 128 MB memory limit. With our plugin skipped the same command peaks at 125 MB, so the plugin only tips it over. Not changed.

## Not checked

- A WooCommerce product, Yoast SEO and Rank Math by hand (none of them has products or is installed on the dev site).
- The logo picker, Site Health tab, the `Check this page` button, Cancel, and Copy's clipboard result.
- A site with 500 pages by hand (covered by `tests/e2e/large.spec.ts`, not run here).
- Multisite by hand; the front end at 390 px; the one-second pacing by wall clock.
- `bin/check --full` Playwright specs were left to CI.
