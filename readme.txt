=== MetCPT ===
Contributors: Ismet Fitri
Tags: corporate, events, careers, tenders, listings
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Corporate Content Hub for WordPress. Manage Events, Tenders, and Careers with structured listings and elegant single-page templates.

== Description ==

MetCPT is a corporate content management plugin designed for enterprise and institutional websites.

Features include:

* Events management
* Tender listings
* Career opportunities
* Structured custom post types
* Beautiful single-page templates

Perfect for corporate websites that need organized public information publishing.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/metcpt` directory
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Configure content from the WordPress admin dashboard

== Frequently Asked Questions ==

= Does this plugin work with any theme? =

Yes, but it works best with themes that support modern WordPress templating.

= Can I customize the templates? =

Yes. Developers can override or customize templates as needed.

== Changelog ==

= 1.9.0 =

* Fix: tender and career status now uses the site time zone (`wp_date`) and the closing time. A tender that closes today at 3.00 PM is open until 3.00 PM and closed after. A tender with no closing time stays open until the end of the day. This applies to the classic views too. The cron emails keep the same schedule and wording, only the date calculation changed.
* New: modern lists. Add `view="modern"` to `[tenders_list]` or `[careers_list]`. It adds Open and Closed tabs with counts, a search box, a table on wide screens and cards on tablets and phones, and the company logo. Status, days left, counts and order are recalculated in the browser, so cached pages stay correct. Without JavaScript all items still show. Attribute `band` (yes or no) controls the cream band behind the list.
* New: modern single pages for tenders and careers, chosen in Settings (Tenders and Careers tabs). Petrol hero, summary band, styled content and tables, and a General Terms and Conditions block on tenders. The default stays Classic.
* New: optional Tender Briefing fields (date, time, place, attendance). If the date is empty, the briefing is not shown.
* New: settings for the General Terms and Conditions URL, the JobStreet URL and the recruitment email.
* New: company logos on modern views, from the linked company (careers) or the matching issuer name (tenders).
* Lists and pages without `view="modern"` and with the design setting on Classic look the same as 1.8.0.

= 1.8.0 =

* New: modern events list. Add `view="modern"` to `[events_list]`, for example `[events_list view="modern" order="DESC"]`. It adds search, Upcoming, Past and All tabs, a year filter and a live count, with no page reload. Upcoming events show as cards (3 columns on desktop, 2 on tablet, 1 on mobile). Past events show as a compact timeline grouped by month, newest first.
* New: Add to calendar on upcoming events (Google Calendar, Outlook and an .ics download), and a Register button when the event has an RSVP link. The .ics comes from `/?metcpt_ics=POST_ID` and works for published events only. Times are read from the free-text event time (for example "7.30PM - 11.30PM"). If the time cannot be read, the event is added as an all-day event.
* New: attributes `default_tab` (upcoming, past or all) and `show_search` (yes or no) for the modern view. Without `default_tab` the list opens on Upcoming, or on Past when nothing is upcoming.
* New: schema.org Event data (JSON-LD) for the listed events.
* `[events_list]` without `view`, or with `view="classic"`, is unchanged. The new CSS and JS load only on pages that use `view="modern"`.

= 1.7.1 =

* New: `default_tab` attribute for `[tenders_list]` template A. Values: `all` (default), `open`, `soon`, `closed`. Example: `[tenders_list template="a" default_tab="open"]` starts on the Open tab while visitors can still click All or Closed. Invalid values fall back to `all`. Pages without the attribute are unchanged.

= 1.7.0 =

* New: Bulk Posts Importer (MetCPT > Bulk Posts Importer). Upload a CSV of ready-written posts and import all of them in one run, as ordinary WordPress posts.
* Each row sets title, HTML content, excerpt, slug, author, category (created automatically if it does not exist), a back-dated publish date, comment status, featured image (matched by filename to an image already in the Media Library), image alt text, and the three Yoast SEO fields (focus keyphrase, SEO title, meta description).
* Preview step checks every row before anything is written: a missing title, missing content, or an unreadable date stops that row only, not the batch. A missing image, empty SEO field, or a category that will be created shows as a warning, not an error.
* Importing the same CSV twice does not create duplicate posts; a row already imported is reported and skipped.
* A copy-to-clipboard writing prompt and a blank CSV template are built into the screen.

= 1.6.0 =

* Events are now written as ordinary WordPress posts, not a separate content type. Create one from Posts > Add New, tick "Use this post for MetCPT Events" in the Event Details box, and fill in the date, time, venue and organiser. The single page uses your theme's normal post design, with a short summary card added above or below the content (position is configurable per post, with a site-wide default in Settings > Events).
* The `[events_list]` listing page is unchanged in appearance and continues to sort by event date.
* Existing events can be moved over from Settings > Events with a one-click migration (preview first, then run). Old `/event/<slug>/` links keep working and redirect to the new post address.
* Event pages now carry structured Event data for search engines (schema.org), and their "back" link points to the events listing.
* The old Events content type is kept, hidden from the admin menu once migration is run, so nothing already published is lost and the change can be rolled back if needed.

= 1.5.0 =

* Front-end stylesheets now load only where they are used, not on every page. Each module's CSS loads on its single post, its archive, or a page carrying its shortcode. A page with no MetCPT content now loads no MetCPT CSS, cutting about 75 KB from every such page.
* Shortcode detection now also reads Elementor page data, so listing Pages built in Elementor load the right CSS.
* Removed the Google Fonts request from the events stylesheet. Fonts fall back to the system stack, matching the self-hosted-font direction used elsewhere on the site.

= 1.4.0 =

* Restructured the codebase to the standard WordPress layout: single and archive templates moved from includes/ to templates/, CSS moved to assets/css/, added coding-standards tooling (phpcs, composer, editorconfig) and a LICENSE file. No functional or visual change.
* Fixed the release zip and repo export list so development files (DOCS, CLAUDE.md, composer.json, phpcs.xml.dist) no longer ship to sites.
* The How-To tab stylesheet is now enqueued through the normal WordPress asset pipeline instead of a raw <link> tag, so it gets the same cache-busting as every other stylesheet.

= 1.3.1 =

* Fixed single Event, Tender, and Career pages rendering a duplicate page structure (two document shells, a repeated page title, and the head section loading twice) — pages now output clean, valid HTML with a single title, improving SEO and load weight. No visual change.
* Fixed the deactivation cleanup so scheduled background tasks are properly unscheduled when the plugin is deactivated (previously the hook was registered against the wrong path and never ran)
* Added a flood guard to the error logger so a repeated error can no longer write thousands of rows in a single request
* Capped the error-log table size (keeps the most recent entries, pruned daily) so it can no longer grow without bound
* Removed a redundant per-request database check on every page load

= 1.3.0 =

* Redesigned the admin Settings page into one unified, consistent house design (header, tabs and body now read as a single card) with a blue accent throughout
* Fixed the Error Log and How-To pages so they stay within the page width and no longer run off to the right on smaller screens
* Renamed all remaining internal "hrk" CSS classes and design tokens (leftover from the old plugin name) to the "mcpt" prefix; no change to functionality or content

= 1.2.2 =

* Rewrote the plugin description to a clearer, standards-based summary of what the plugin does

= 1.2.1 =

* Rewrite rules now flush automatically after a plugin update, so the manual Settings -> Permalinks -> Save step is no longer needed following an update

= 1.2.0 =

* Removed six settings that were registered and rendered but never read (accent colour, organisation name, events default order, events show-excerpt, default submission address, default tender fee)
* Removed the redundant News-Grid preview from the Posts settings tab
* Fixed an undefined-array-key warning in the manual cron trigger nonce check
* Made the dummy-data seeder idempotent to prevent duplicate seeding
* Completed and corrected the uninstall option-cleanup list

= 1.1.0 =

* Rebranded from "Haraka" to "MetCPT" with a one-time automatic data migration
* Switched updates to public-repo GitHub releases (no token required)
* Redesigned settings page and refreshed newsroom and tenders-preview layouts

= 1.0.0 =

* Initial production release
* Events management with archive and single page templates
* Tenders management with Template A and Template B support
* Careers management with company relational system
* News grid shortcode for WordPress posts
* Dashboard widget with content health monitoring
* Email notifications for closing tenders
* Polished archive pages for Events, Tenders, and Careers

== Upgrade Notice ==

= 1.9.0 =

Adds optional modern views for [tenders_list], [careers_list] and the single tender and career pages. Fixes tender and career open/closed status to use the site time zone and the closing time. No action required.

= 1.8.0 =

Adds an optional modern view for [events_list] (view="modern"). Existing pages look the same. No action required.

= 1.7.1 =

Adds an optional default_tab attribute to [tenders_list]. No action required, existing pages look the same.

= 1.7.0 =

Adds a Bulk Posts Importer under a new admin page, MetCPT > Bulk Posts Importer. Upload a CSV to create many posts at once, with featured image, Yoast fields, and a back-dated publish date all set. No changes to Events, Tenders, Careers, or existing content. No action required.

= 1.6.0 =

Events move from a separate content type to ordinary posts. Existing events keep working as-is; use the new migration tool on Settings > Events (preview first) when you are ready to move them over. Old event links redirect automatically once migrated. No action required to keep the site running as before.

= 1.5.0 =

Performance release: MetCPT stylesheets now load only on pages that use them, and the events stylesheet no longer pulls Google Fonts. No visual change on pages that use MetCPT; your content and configuration are unaffected.

= 1.4.0 =

Internal restructuring release: files reorganised into a standard WordPress layout (templates/, assets/css/), plus coding-standards tooling and a fix so development files no longer ship in the release zip. No functional or visual change; your content and configuration are unaffected.

= 1.3.1 =

Stability and SEO fix release. Cleans up duplicate HTML on single Event/Tender/Career pages (fixes a doubled page title), hardens the error logger against runaway growth, and fixes deactivation cleanup. No visual changes; your content and configuration are unaffected.

= 1.3.0 =

Visual refresh of the admin Settings page (unified design, blue accent) and a fix so the Error Log and How-To pages display neatly on all screen sizes. No functional changes; your content and configuration are unaffected.

= 1.2.2 =

Metadata-only update: clarifies the plugin description. No functional changes; your content and configuration are unaffected.

= 1.2.1 =

Adds automatic rewrite-rule flushing after updates. Apply this update once via Settings -> Permalinks -> Save (the last manual flush you will need); every update after this one flushes automatically.

= 1.2.0 =

Housekeeping release: removes non-functional settings and hardens the cron and dummy-data tools. No action required; your content and configuration are unaffected.

= 1.0.0 =

Initial production release of MetCPT.
