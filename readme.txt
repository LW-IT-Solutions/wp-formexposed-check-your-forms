=== formexposed – check your forms ===
Contributors: lwitsolutions
Tags: mainwp, contact form, spam, agency, monitoring
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The contact form protection of all your MainWP child sites, from formexposed.com, in your MainWP dashboard.

== Description ==

A MainWP dashboard extension for the formexposed service of LW IT Solutions. It needs an account on formexposed.com with the paid Business plan, which includes the API; without an API key it shows only the setup steps. The extension lists every child site of your MainWP dashboard with its formexposed rating (Exposed / Partially protected / Protected / No contact form found), risk score, date of the last check, number of problems and bots blocked in the last 30 days - and a link to the full report.

* A summary on top: how many sites are exposed, partially protected, protected, and how many child sites are not in formexposed yet.
* Sites that are not in formexposed yet are marked. Add them under Agency → Import on formexposed.com, or connect them with the rollout code of the formexposed plugin: `wp formexposed connect fxc_...`.
* Sites that formexposed checks but that are not child sites of this dashboard are listed too ("not in MainWP").
* The API key is checked before it is saved; errors (revoked key, no Business plan, rate limit) are explained in plain words.
* Search, sorting by column, filter tiles and a CSV export of the rows shown, all in the browser.

Without MainWP the extension works as a plain overview under Settings → formexposed portfolio.

The checks themselves run on formexposed.com. To protect the forms of a site, install the plugin "formexposed – Contact form spam check" on that site.

== Installation ==

1. Install and activate the extension on your MainWP dashboard site.
2. Create an API key on formexposed.com under Agency → API (Business plan).
3. Open MainWP → Extensions → formexposed (or Settings → formexposed portfolio without MainWP), enter the key and click "Check and save the key".

= How to use =

1. Open MainWP → Extensions → formexposed. Without MainWP the page is Settings → formexposed portfolio.
2. Until a key is saved, the page shows three first steps and the "API key" box. Paste the key (fxk_ followed by 40 characters) into "formexposed API key" and click "Check and save the key". The key is tested with formexposed.com first; a notice says whether it was accepted and how many sites the account has.
3. The page then shows the summary tiles (one per rating, plus child sites that are not in formexposed), the key figures, "Risk of the sites" (one dot per checked site from low to high risk) and the table with one row per site.
4. Click a tile to filter the table, type / to jump to the search field, click a column heading to sort. "Export CSV" saves the rows shown, the small button next to a host name copies it, and "Report" opens the full report of the site on formexposed.com in a new tab.
5. "Refresh now" fetches the list again before the 10 minutes are over. "Check and replace the key" changes the key, "Remove the key" deletes it from this dashboard after a confirmation dialog.

== Frequently Asked Questions ==

= Does the extension change anything on my child sites? =

No. It reads the results from formexposed.com and shows them in your dashboard. It does not contact your child sites.

= How are child sites matched with formexposed? =

By host name, without "www.". The matching happens in your dashboard; the list of your child sites is not sent to formexposed.com.

= What do the ratings and the risk score mean? =

The rating comes from the last check on formexposed.com: Exposed, Partially protected, Protected or No contact form found. "Not checked yet" means formexposed.com has no result for the site yet. The risk score runs from 0 to 100; a higher score means a higher risk.

= Is the Business plan free? =

No. The API that this extension reads is part of the paid Business plan of formexposed.com. The plans are described on https://formexposed.com/.

= How fresh is the list? =

The answer of formexposed.com is kept for 10 minutes. "Refresh now" fetches it again at once.

= Which data does the extension store? =

The API key (an option that is not autoloaded) and the list from formexposed.com for 10 minutes (a transient). Uninstalling removes both.

== Screenshots ==

1. The portfolio in the MainWP dashboard: summary, child sites matched with formexposed, sites that are only in one of the two, and the API key form.

== External services ==

The extension uses the formexposed REST API of LW IT Solutions (formexposed.com):

* GET https://formexposed.com/api/v1/domains, with your API key in the Authorization header - when you save a key (to check it), when you open the page and the list is older than 10 minutes, and when you click "Refresh now". Sent: your API key (and, as with every request WordPress makes, the WordPress version and the address of your dashboard site in the user agent). Received: the domains of your account with rating, score, date of the last check, number of problems, blocked bots and a report link. The list of your child sites is not sent anywhere.
* The "Report" links and the link to "Agency → API" open formexposed.com in your browser.

A developer can point the extension at another formexposed installation (for example a test installation) by defining the constant `FORMEXPOSED_MAINWP_API` in wp-config.php as an HTTPS address; the settings page then names that host. Without the constant, only formexposed.com is contacted.

formexposed.com terms of service: https://formexposed.com/en/legal/terms · privacy policy: https://formexposed.com/en/legal/privacy · legal notice: https://formexposed.com/en/legal/imprint

== Changelog ==

= 1.3.2 =
* Several child sites on the same host (for example sub-folder installs) all show the formexposed result, not only the first one.
* The notice after saving or removing the key is kept per user.
* A dot on the risk line without a known rating names "Not checked yet" for screen readers.
* Readme: the paid Business plan is named, plus a "How to use" section and an FAQ about the ratings.

= 1.3.1 =
* The dialog for removing the key fits on phones: its width now includes the padding.
* "Risk of the sites": dots closer than 7 points move up a row instead of overlapping, also on phones.
* Tiles with a two-line label keep their number on the same line as the other tiles.
* The placeholder of a saved key is shorter, in the normal font and ends with an ellipsis when it does not fit.

= 1.3.0 =
* Key figures above the table: average risk, problems found, bots blocked in 30 days and checks older than 30 days; the numbers count up once (not with reduced motion).
* "Risk of the sites": every checked site as a dot on one line from low to high risk. A tip names the site on hover or focus, and the dot leads to its row.
* Search for a site name or host name with marked hits (shortcut /), together with the filter tiles.
* The columns Site, Rating, Last check, Problems and Bots blocked sort with a click on the heading.
* "Export CSV" saves the rows shown as a spreadsheet file, built in the browser; a button next to each host name copies it.

= 1.2.0 =
* Summary tiles per rating with a bar of the shares; a click on a tile filters the table.
* Ratings as badges with an icon and a meter for the risk score; problems and blocked bots at a glance.
* Last check as relative time with the full date, and a mark when it is older than 30 days.
* On phones the table becomes one card per site, without sideways scrolling.
* Three first steps instead of an empty page while no key is saved; the key can be shown while typing and its format is checked before saving.
* Removing the key asks in an own dialog first. "not in MainWP" only appears when MainWP is active.
* Stylesheet and script are files of the plugin, loaded only on its page. Nothing else is sent or stored.

= 1.1.1 =
* The answer of formexposed.com is sanitized field by field before it is stored and shown; the child site list from MainWP as well.
* The API address is https://formexposed.com unless the constant FORMEXPOSED_MAINWP_API is set in wp-config.php; the readme says so, and what each request sends.
* Requests to formexposed.com wait at most 10 seconds; colours come from a stylesheet loaded only on the page of the extension.

= 1.1.0 =
* The API key is checked before it is saved; plain-words errors for a revoked key, a missing Business plan and the rate limit.
* Summary of the portfolio on top; "No contact form found" as a rating.
* Report links only to formexposed.com; better screen reader texts; "Remove the key".
* "Settings" link in the plugin list; uninstall cleans every site of a multisite network.
* Tested with WordPress 7.1 and MainWP 6.4.

= 1.0.0 =
* First release: portfolio of all child sites with rating, score, last check, problems, blocked bots and report link.

== Upgrade Notice ==

= 1.1.1 =
Sanitizes the answers of formexposed.com where they are read and describes exactly what is sent.

= 1.1.0 =
Checks the API key before saving it and explains errors in plain words. Adds a summary of the portfolio.
