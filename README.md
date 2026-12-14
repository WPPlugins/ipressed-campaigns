# iPressed Campaigns

Developed by iPressed Web. Version 1.1.0 · WordPress 6.4+ · PHP 8.1+

Create campaign tracking URLs, download local PNG/SVG QR codes and manage editable branded short links. No subscriptions, API keys, remote QR services or build step are needed.

## Installation

1. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**.
2. Upload **ipressed-campaigns.zip**, install it and activate it.
3. Open **iPressed Campaigns → Generate Link**. Administrators receive access automatically.
4. Review **iPressed Campaigns → Settings**, particularly your default destination, click retention and short-link prefix.

Alternatively, extract the ZIP into `wp-content/plugins/`, producing `wp-content/plugins/ipressed-campaigns/ipressed-campaigns.php`, then activate it. On multisite, activate separately on each site; network activation is intentionally unavailable.

No core or theme changes are made. Installation creates two site-specific database tables and plugin options. WooCommerce is optional; published products appear in destination search when WooCommerce registers its product post type. Existing ecommerce tracking remains responsible for measuring purchases.

## Creating a campaign

Search for a page, post or product, or enter a full URL on the website. Enter a campaign name such as **December Open Day**, choose a channel and promotion, and optionally describe the design. Click **Generate Tracking Link**, then copy the URL or **Save campaign**.

The default naming convention produces `december_open_day`. A Facebook organic post uses `utm_source=facebook&utm_medium=social&utm_campaign=december_open_day`. The destination's existing query parameters and fragment are preserved. Existing `utm_*` parameters are removed before the new values are appended.

Use the **same campaign name** for every channel in a promotion. Each saved row is a separate tracking link. Matching campaign identifiers connect the rows in analytics. **Duplicate** makes a separate saved row with the same campaign identifier, a fresh short slug and zero clicks. Change its channel, promotion or content description, generate it again and save it. Campaign name and identifier are shown together in the management table, and both are searchable.

**Advanced options** can override each UTM value, including the optional search term. Overrides are stored separately so changing a channel still updates automatic attribution when the corresponding override is blank. Internal notes are never appended to URLs.

## Branded short links and QR codes

Use **Suggest a unique slug**, or enter a lowercase slug such as `december-facebook`. Saving activates a URL resembling:

`https://your-website.example/go/december-facebook/`

The short link sends an uncached **302** redirect to the configured tracking URL. It does not count unique visitors. Edit the destination or attribution later, keeping the slug unchanged, to update published QR codes without reprinting them. Changing or deleting a slug breaks its previous URL. Disable a short link to return **404** until it is enabled again. Disabling a short link does not disable its direct tracking URL.

QR codes use the branded URL when a slug is present, otherwise the full tracking URL. **Save and enable the short link before printing.** PNG and SVG download buttons are available after generation and from each saved row. Both formats include a four-module white quiet zone and medium error correction. Test printed artwork with a phone before ordering a print run. Long URLs may exceed QR capacity; use a short link. Avoid printing long direct URLs at small dimensions.

All QR encoding and rendering happens in the browser with the locally bundled MIT-licensed qrcode-generator library. There are no requests to a QR provider. URLs are never embedded into SVG markup, scripts or remote images.

The default prefix is `go`. Choose an unused prefix before publishing short links. It cannot change while any saved row has a slug, including disabled rows, to protect published links. Remove those slugs first only if breaking their existing URLs is acceptable. No rewrite rules are added or flushed by this plugin. Standard WordPress pretty permalinks use `/prefix/slug/`; **Plain** permalinks use `/?ipressed_campaign=slug` to work without rewrite rules. Existing WordPress content and routes take precedence over pretty short links. Do not configure another redirect plugin to own the same path.

## Saved campaigns and exports

**iPressed Campaigns → Saved Campaigns** offers search, channel filters, editing, duplication, copying, QR downloads, enable/disable and permanent deletion. The table is paginated at 20 rows. Export produces UTF-8 CSV for all matching rows, in batches, including notes, direct and short URLs, status, lifetime redirect totals and UTC creation dates. Cells that could be interpreted as spreadsheet formulas are prefixed with an apostrophe.

## Click tracking and retention

Only eligible GET requests that are successfully sent to a configured short-link destination increment the aggregate counts. HEAD requests, common bots/link-preview agents and requests marked prefetch/prerender are excluded where detectable. User agents are inspected only in memory; the plugin stores **no IP addresses, user agents, cookies, fingerprints or per-visitor records**. Web server or other plugin logging is outside this plugin's storage.

Each campaign has a lifetime redirect total. A second table stores one count per campaign per calendar day in the **WordPress timezone**. Today, last 7 days (today plus six days) and last 30 days (today plus 29 days) are shown on the edit screen. Daily history lists days with recorded clicks; omitted days have zero clicks. Totals do not refresh live; reload the screen.

Daily records older than the configured retention are removed by the daily WordPress cron event `ipressed_campaigns_cleanup`. Saving settings also prunes them immediately. Campaign records and lifetime totals remain until a campaign is deleted or data removal is requested on uninstall. A retention below 30 days makes the 30-day result incomplete. Sites using `DISABLE_WP_CRON` must run WordPress cron through their existing scheduler.

Repeat visits and undetected automation may count. Cached redirects that never reach WordPress cannot count. Exclude `/go/*` (or your configured prefix), and the `ipressed_campaign` query parameter when using Plain permalinks, from page/CDN caching. Redirect responses set no-cache/no-store headers and `DONOTCACHEPAGE`, but a cache serving responses before WordPress loads must be configured separately.

Direct UTM links do not pass through this plugin and have no local click counts. Local redirect counts will differ from analytics sessions, users, consented visits and purchases.

## Google Analytics 4

With GA4 installed, open **Reports → Acquisition → Traffic acquisition** and select **Session campaign** or **Session source / medium**. Navigation can vary with the property's report collection. Your existing analytics/consent setup must capture the landing page, and ecommerce events must already be implemented for WooCommerce revenue reporting. This plugin does not install GA4 or recreate its reports.

Automatic mappings:

| Channel | Promotion | Source | Medium |
| --- | --- | --- | --- |
| Facebook, Instagram, LinkedIn | Paid advertisement | channel name | `paid_social` |
| Facebook, Instagram, LinkedIn | Other available selections | channel name | `social` |
| YouTube, TikTok | Paid advertisement | channel name | `paid_video` |
| YouTube, TikTok | Other available selections | channel name | `video` |
| Google | Paid advertisement | `google` | `cpc` |
| Google | Other available selections | `google` | `organic` |
| Email newsletter | Email / Other | `newsletter` | `email` |
| WhatsApp | Available selections | `whatsapp` | `referral` |
| Flyer, poster, banner, business card | Available selections | print type, using underscores | `qr` |
| Other | Paid / Email / Printed QR code | `other` | `paid` / `email` / `qr` |
| Other | Remaining selections | `other` | `referral` |

These follow [Google's channel definitions](https://support.google.com/analytics/answer/9756891) where a standard channel applies. Google also uses its own source lists and advertising integrations, which can affect the final channel. Offline QR traffic uses the custom medium `qr`, which can appear as **Unassigned**; create a custom GA4 channel group if you want a separate Offline group. Google Ads automatic tagging can affect attribution independently of manual UTMs.

## Access and security

The dedicated capability is `manage_ipressed_campaigns`. Administrators get it on activation. Grant it to a marketing role using a role editor or WP-CLI, for example:

```sh
wp cap add editor manage_ipressed_campaigns
```

This grants access to all campaigns on that site. Campaign-only users are directed to Campaigns after the default WordPress login. WooCommerce admin blocking recognises the campaign capability; no post-editing or store-management permission is granted. It does not grant settings access: **Settings** requires `manage_options`. Use the role appropriate to your organisation; the example grants it to all editors. Do not grant access to untrusted users because campaign managers can edit published marketing destinations and export internal notes.

All mutation/export endpoints verify a capability, POST method and nonce. Anonymous AJAX endpoints are not registered. Queries use prepared values or WordPress database APIs; table names use WordPress's trusted site prefix. Slugs are unique at database level, preventing a race from producing duplicate branded links. Campaign names and free text are escaped when rendered. Export guards against spreadsheet formula injection.

Destinations must match the homepage's scheme, hostname and effective port and stay within its path on subdirectory installs. Credentials, control characters, backslashes, dot-path traversal and short-link loops are rejected. Redirects revalidate stored destinations and use `wp_safe_redirect`. A domain/scheme migration requires updating saved destinations and the default setting to the new origin before links will resolve.

Incoming query parameters can add flat scalar values such as `gclid`, `fbclid`, `coupon` and `ref`. They cannot override any configured query key, any `utm_*` key (case-insensitive), or WordPress routing/redirect controls. Array keys, control characters, long values, invalid names and duplicate keys are ignored. Incoming fragments are not sent to servers; the configured destination fragment is retained.

## Technical layout

- `ipressed-campaigns.php`: plugin header, namespace, class loading and lifecycle hooks.
- `includes/Plugin.php`: hooks, activation, capabilities and daily cleanup.
- `includes/Settings.php`: defaults, naming and validation.
- `includes/Url.php`: destination validation, attribution, URL generation and query merging.
- `includes/Store.php`: schema, campaign CRUD, listing, slug uniqueness, counters and retention.
- `includes/Redirector.php`: request matching, bot/prefetch checks and local 302 redirects.
- `includes/Admin.php`: native admin screens, AJAX, POST actions and streamed CSV export.
- `assets/admin.js`, `assets/admin.css`: assets loaded only on plugin admin screens.
- `assets/vendor/qrcode.js`: local QR encoder; licence in `LICENSE-qrcode.txt`.
- `languages/ipressed-campaigns.pot`: translation template; text domain `ipressed-campaigns`.
- `uninstall.php`: optional deletion of tables, options and assigned capability grants.

Tables use the current site's `$wpdb->prefix`:

- `ipressed_campaigns`: campaign rows, nullable unique slug, serialized attribution JSON, notes, UTC timestamps, enabled state and lifetime aggregate count. Indexed by campaign identifier and channel/creation date.
- `ipressed_campaign_clicks`: `(campaign_id, click_date)` primary key with an aggregate count, plus a date index for retention.

Storage uses normal MySQL/MariaDB-compatible WordPress SQL, including an atomic `INSERT … ON DUPLICATE KEY UPDATE` for daily counters. No vendor PHP framework, external analytics SDK or Composer/npm runtime is required. The QR library is bundled, so installation is self-contained.

## Data removal

Deactivation removes the scheduled cleanup and keeps data. Deleting the plugin keeps data by default. Enable **Permanently remove plugin data when the plugin is deleted** first to opt into removing tables, options and campaign capability grants. This also removes all branded redirects. On multisite, deletion checks each site's own setting. Back up important campaign information before permanent deletion.

## Validation and licence

The delivered build includes a separate validation report beside the ZIP. QA files and the disposable test site are excluded from the installable package. Production MySQL/MariaDB testing is listed separately from the checks actually performed.

Plugin code: GPL-2.0-or-later; see `LICENSE`. Bundled QR encoder: MIT; see `assets/vendor/LICENSE-qrcode.txt` and `THIRD-PARTY.txt`.


## Optional usage reporting (1.1.0)

Off by default. Only a user with manage_options can opt in through Settings. Daily reports to https://web.ipressed.co.uk/plugin-usage.php contain a random installation ID, software versions, saved-link and short-link counts, and whether local click counting is on. There are no campaign contents, website URLs, visitor counts or customer/contact details. The HTTP user agent deliberately omits the site URL. Reports have no advertising or feature-unlock role.

Untick and save to stop reports and request deletion. Failures retry daily while active. Deactivation stops reporting and requests deletion; reactivation leaves it off. Uninstall requests deletion too. Remote reports expire after 90 days without contact. Minimal withdrawal records remain up to 90 days to reject delayed reports. Only the latest installation snapshot is retained. The receiving host sees a connecting server IP in normal network processing and may keep separate security logs. Read https://web.ipressed.co.uk/privacy/#plugin-usage.

The plugin displays local iPressed artwork and optional guide/web-services links only inside its own admin screens. No public footer credits or remote branding assets are injected.


Opted-in reporting queues a background report after a Campaigns upgrade. Routine reports remain daily. Extra upgrade reports and their retries are limited to once an hour; WordPress cron and connectivity determine delivery. No new data fields are collected and an upgrade never enables reporting for an opted-out site. The receiver updates the same authenticated installation and only grants the early-report exception for a strictly newer plugin version.
