=== iPressed Campaigns ===
Contributors: ipressed
Tags: campaigns, utm, analytics, qr-code, short-links
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create UTM tracking links, local QR codes and editable branded short URLs. Free, by iPressed Web.

== Description ==
Make consistent campaign links for social media, newsletters, messages and printed promotions from your WordPress dashboard. No subscription, API key or iPressed account is required.

* Generate UTM labels with channel and promotion presets and advanced overrides.
* Save, edit, duplicate, search and export campaign links as CSV.
* Create branded short URLs on your own domain; update a destination while keeping the same slug.
* Download locally generated PNG and SVG QR codes.
* See daily and lifetime aggregate redirect counts, with bot and prefetch filtering.
* Find published pages, posts and WooCommerce products as destinations.
* Give marketing staff campaign access separately from administrator settings.

The plugin does not install analytics or ecommerce tracking. Direct tracking URLs are measured by your existing analytics. Redirect counts are not unique visitors. Network activation is not supported; activate individually per site.

[User guide and support](https://web.ipressed.co.uk/campaigns/)

Developed by [iPressed Web](https://web.ipressed.co.uk/), providing optional website design, hosting and support. These services are separate; the plugin works with other hosts. Branding appears only on the plugin's admin screens, never automatically on your public site.

= Privacy and external services =
Campaign data and aggregate redirect counts are stored in your own WordPress database. The local counter does not store visitor IP addresses, cookies or fingerprints. Your hosting or analytics provider may keep separate logs. QR encoding uses bundled code in your browser without a QR service.

Optional product usage reporting is OFF by default. An administrator can explicitly opt in in Settings. It sends routine reports at most once a day, plus a report after a plugin upgrade (extra upgrade reports and their retries are limited to once an hour). It sends a random installation ID, plugin/WordPress/PHP versions, number of saved links and short links, and whether local click tracking is enabled to https://web.ipressed.co.uk/plugin-usage.php, operated by Justin Edwards trading as iPressed Web. It never sends website addresses, campaign names, destinations, notes, visitor click totals, customer details or email addresses. The random ID is pseudonymous. The receiver necessarily sees your server IP in the connection; hosting logs are separate from the usage database.

All features work without reporting. Untick and save to stop reporting and request deletion of metrics. Failed deletions retry daily while active. Deactivation stops reports and attempts deletion; reactivation requires a fresh opt-in. Uninstall also attempts deletion. Inactive reports expire after 90 days. Minimal revocation records are kept up to 90 days to reject delayed requests. See [privacy and reporting details](https://web.ipressed.co.uk/privacy/#plugin-usage) and [web services terms](https://web.ipressed.co.uk/terms/).

== Installation ==
1. Upload ipressed-campaigns.zip in Plugins > Add New Plugin > Upload Plugin, or extract it into wp-content/plugins/.
2. Activate, then open iPressed Campaigns > Generate Link.
3. Review Settings before publishing short links. Exclude the short-link path from page/CDN caching.
4. Reporting is optional and disabled until an administrator chooses it in Settings.

== Screenshots ==
1. Create and manage editable branded short links from your WordPress dashboard.
2. Build campaign tracking links and download locally generated QR codes.

== Frequently Asked Questions ==
= Does this install Google Analytics? =
No. Your existing analytics reads the UTM labels. Local counts apply only to short-link redirects.

= Can I use it without iPressed hosting? =
Yes. There is no paid service or account requirement.

= Can I change a printed QR destination? =
Yes, if it uses a saved, enabled branded short URL. Edit the destination and keep the slug unchanged. The website and plugin must remain available.

= Does it support Plain permalinks? =
Yes, using a homepage query-based short URL.

= What happens on uninstall? =
Campaign data is retained unless an administrator enables permanent removal before deletion. Reporting stops and remote deletion is attempted regardless of that choice. If the request cannot connect, remote expiry still applies.

= Can marketing staff manage links? =
Grant manage_ipressed_campaigns to their role. Changing settings or reporting requires manage_options.

== Changelog ==

= 1.1.2 =
* Opted-in installations automatically queue a version report after Campaigns upgrades.
* Routine daily reporting and consent remain; upgrade reports and retries are limited to once an hour.

= 1.1.1 =
* Sanitise allowlisted request fields before passing them to campaign operations and redirect counting.
* Use a standard .txt filename for the bundled QR library licence.
= 1.1.0 =
* Free public release preparation with iPressed Web branding and setup/support links.
* Optional, off-by-default usage reports with withdrawal and deletion controls.

= 1.0.2 =
* Initial privately distributed release.

== Upgrade Notice ==
= 1.1.2 =
Opted-in sites now report Campaigns upgrades in the background. Routine reports remain daily; no additional data is collected.
= 1.1.1 =
Existing campaigns are preserved. Optional usage reporting stays disabled until an administrator opts in.
