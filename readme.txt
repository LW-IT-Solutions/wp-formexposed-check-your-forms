=== formexposed – check your forms ===
Contributors: lwitsolutions
Tags: mainwp, contact form, spam, agency, monitoring
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The contact form protection of all your MainWP child sites, from formexposed.com, in your MainWP dashboard.

== Description ==

A MainWP dashboard extension for the formexposed service of LW IT Solutions. It needs an account on formexposed.com with the paid Business plan, which includes the API; without an API key it shows only the setup steps and the field for the key. The extension lists every child site of your MainWP dashboard with its formexposed rating (Exposed / Partially protected / Protected / No contact form found), risk score, date of the last check, monitoring, number of problems and bots blocked in the last 30 days - and a link to the full report.

* A summary on top: how many sites are exposed, partially protected, protected, and how many child sites are not in formexposed yet.
* Sites that are not in formexposed yet are marked. Add them under Agency → Import on formexposed.com, or connect them with the rollout code of the formexposed plugin: `wp formexposed connect fxc_...`.
* Sites that formexposed checks but that are not child sites of this dashboard are listed too ("not in MainWP").
* The API key is checked before it is saved; errors (revoked key, no Business plan, rate limit, formexposed.com not reachable) are explained in plain words. When formexposed.com cannot be reached, the last list stays visible with a note; when it rejects the key, the page shows the error instead.
* Search, sorting by column, filter tiles and a CSV export of the rows shown, all in the browser.
* In MainWP: a "formexposed portfolio" widget on the Operations page ("Overview" in older MainWP versions), a "formexposed" widget on the page of each child site and a "formexposed" column in Sites → Manage Sites (switch it on under Page Settings → Show columns; it is available once a list is stored). They show the last list of the extension page and send no request of their own.

Without MainWP the extension works as a plain overview under Settings → formexposed portfolio.

The checks themselves run on formexposed.com. To protect the forms of a site, install the plugin [formexposed – Contact form spam check](https://wordpress.org/plugins/formexposed/) on that site.

== Installation ==

1. Install and activate the extension on your MainWP dashboard site.
2. Create an API key on formexposed.com under Agency → API (Business plan).
3. Open MainWP → Add-ons → formexposed ("Extensions" in older MainWP versions; or Settings → formexposed portfolio without MainWP), enter the key and click "Check and save the key".

= How to use =

1. Open MainWP → Add-ons → formexposed. Without MainWP the page is Settings → formexposed portfolio.
2. Until a key is saved, the page shows three first steps and the "API key" box. Paste the key (fxk_ followed by 40 characters) into "formexposed API key" and click "Check and save the key". The key is tested with formexposed.com first; a notice says whether it was accepted and how many sites the account has.
3. The page then shows the summary tiles (all sites, one per rating and, when there are any, sites that are not checked yet and child sites that are not in formexposed), the key figures, "Risk of the sites" (one dot per site with a risk score, from low to high risk) and the table with one row per site. The name of a child site leads to its page in MainWP.
4. Click a tile to filter the table, type / to jump to the search field, click a column heading to sort (on phones: the "Sort by" list). "Export CSV" saves the rows shown, the small button next to a host name copies it, and "Report" opens the full report of the site on formexposed.com in a new tab.
5. "Refresh now" fetches the list again before the 10 minutes are over. "Check and replace the key" changes the key, "Remove the key" deletes it from this dashboard after a confirmation dialog.
6. The help explains the ratings, the matching and the stored data: with MainWP in the help sidebar of MainWP, without MainWP in the "Help" tab at the top of the page.

== Frequently Asked Questions ==

= Does the extension change anything on my child sites? =

No. It reads the results from formexposed.com and shows them in your dashboard. It does not contact your child sites.

= Does it work without MainWP? =

Yes. Without MainWP the page is under Settings → formexposed portfolio and lists the sites of the formexposed account; the MainWP widgets, the column and the "Not in formexposed yet" marks need MainWP.

= Who can see the page? =

Users who may manage options (administrators). The widgets and the column are shown to them only.

= How are child sites matched with formexposed? =

By host name, without "www.". The matching happens in your dashboard; the list of your child sites is not sent to formexposed.com.

= Why is a child site "Not in formexposed yet"? =

The formexposed account of the key has no site with this host name. Add it on formexposed.com under Agency → Import, or connect the site with the formexposed plugin. A key that is limited to one workspace only sees the sites of that workspace.

= What do the ratings and the risk score mean? =

The rating comes from the last check on formexposed.com: Exposed, Partially protected, Protected or No contact form found. "Not checked yet" means formexposed.com has no result for the site yet. The risk score runs from 0 to 100; a higher score means a higher risk. "Monitoring off" means formexposed.com does not check the site again on its own.

= Is the Business plan free? =

No. The API that this extension reads is part of the paid Business plan of formexposed.com. The plans are described on https://formexposed.com/.

= How fresh is the list? =

The answer of formexposed.com is used for 10 minutes. "Refresh now" fetches it again at once. When a request fails, the page waits 60 seconds before it asks again on its own and shows the last list meanwhile, unless the key was rejected. When formexposed.com answers that there were too many requests, the page and "Refresh now" wait as long as it asks (at most 5 minutes).

= What does the CSV export contain? =

The rows shown, with site, host name, workspace, whether the site is in MainWP (only with MainWP), rating, risk score, last check, monitoring, problems, blocked bots and report link. The file is built in the browser.

= Which data does the extension store? =

The API key and the date it was saved (options that are not autoloaded), the last list from formexposed.com, so that the MainWP widgets can show it (also an option that is not autoloaded), the last error for 1 to 5 minutes and the notice after saving or refreshing for up to 2 minutes, per user (both transients). The chosen sort order is kept in the local storage of your browser. Removing the key deletes the key, its date, the list and the error; deactivating deletes the list and the error; uninstalling removes all options and transients of the extension.

== Screenshots ==

1. The portfolio in the MainWP dashboard: summary, key figures, risk line and the child sites matched with formexposed, including sites that are only in one of the two.
2. The "formexposed portfolio" widget on the Operations page of MainWP.
3. The page on a phone: one card per site and the "Sort by" list.

== External services ==

The extension uses the formexposed REST API of LW IT Solutions (formexposed.com):

* GET https://formexposed.com/api/v1/domains, with your API key in the Authorization header - when you save a key (to check it), when you open the page of the extension and there is no list yet or the last one is older than 10 minutes, and when you click "Refresh now". Sent: your API key and, in the user agent, only the name and version of the extension; as with every request, formexposed.com also sees the IP address of the server of your dashboard. Received: the sites of your account with rating, score, date of the last check, monitoring, workspace, whether the site is verified, number of problems, blocked bots and a report link. The list of your child sites is not sent anywhere. The MainWP widgets and the column send no request.
* The "Report" links, the links to "Agency → API" and "Agency → Import" and the link in the help tab open formexposed.com in your browser.

The address of the API is fixed; the extension contacts no other host.

formexposed.com terms of service: https://formexposed.com/en/legal/terms · privacy policy: https://formexposed.com/en/legal/privacy · legal notice: https://formexposed.com/en/legal/imprint

== Changelog ==

= 1.4.0 =
* MainWP: a "formexposed portfolio" widget on the Operations page, a "formexposed" widget on the page of a child site and a "formexposed" column in Manage Sites; all three only read the stored list. The widgets and the column are switched on or off in the page settings of MainWP.
* The last list is kept: when formexposed.com cannot be reached, the page shows it with a note instead of an empty page. A failed request is not repeated on every reload; after too many requests, the "Retry-After" time of formexposed.com is respected (at most 5 minutes).
* Clearer errors: a key that may no longer read its workspace, formexposed.com not available (HTTP 5xx), no answer within 10 seconds, an answer that cannot be read. When the key is the problem, the notice links to the key field.
* The constant FORMEXPOSED_MAINWP_API was removed: the extension contacts only https://formexposed.com. The user agent names only the extension and its version, not the address of the dashboard.
* Workspace (when there is more than one, for sites outside the most common one), monitoring ("Monitoring off" marked) and "not verified" per site; a key figure for sites without monitoring; the CSV export has columns for workspace and monitoring.
* The name of a child site leads to its page in MainWP. "Not in formexposed yet" links to Agency → Import.
* Help on the page (in the help sidebar of MainWP or in the "Help" tab); "List updated …" under the title; the date the key was saved.
* "Refresh now" is a form instead of a link with a security token in the address and shows that it is working; the key form says "Checking the key…" and does not send a key with a wrong format.
* Sorting is announced to screen readers, kept in this browser and available as a list on phones; the chosen tile stays in the address (#fxm-filter-…). Search also finds the workspace, rating and monitoring.
* Accessibility and design: higher contrast of "Partially protected" and of gray texts, table caption and row headings, larger targets on the risk line, visible focus on the copy buttons, right-to-left layout, Windows high contrast and print styles. A click outside the dialog closes it.
* Deactivating deletes the stored list; uninstalling also removes the new options.
* Tested with WordPress 7.2 and MainWP 6.5.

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
* The columns Site, Rating (by risk score), Last check, Problems and Bots blocked sort with a click on the heading.
* "Export CSV" saves the rows shown as a spreadsheet file, built in the browser; a button next to each host name copies it.

= 1.2.0 =
* Summary tiles per rating with a bar of the shares; a click on a tile filters the table.
* Ratings as badges with an icon and a meter for the risk score; problems and blocked bots at a glance.
* Last check as relative time with the full date, and a mark when it is older than 30 days.
* On phones the table becomes one card per site, without sideways scrolling.
* Three first steps instead of an empty page while no key is saved; the key can be shown while typing and its format is checked before saving.
* Removing the key asks for confirmation in a dialog first. "not in MainWP" only appears when MainWP is active.
* Stylesheet and script are files of the plugin, loaded only on its page. Nothing else is sent or stored.

= 1.1.1 =
* The answer of formexposed.com is sanitized field by field before it is stored and shown; the child site list from MainWP as well.
* Requests to formexposed.com wait at most 10 seconds; colors come from a stylesheet loaded only on the page of the extension.

= 1.1.0 =
* The API key is checked before it is saved; plain-words errors for a revoked key, a missing Business plan and the rate limit.
* Summary of the portfolio on top; "No contact form found" as a rating.
* Report links only to formexposed.com; better screen reader texts; "Remove the key".
* "Settings" link in the plugin list; uninstall cleans every site of a multisite network.
* Tested with WordPress 7.1 and MainWP 6.4.

= 1.0.0 =
* First release: portfolio of all child sites with rating, score, last check, problems, blocked bots and report link.

== Upgrade Notice ==

= 1.4.0 =
MainWP widgets and a Manage Sites column, the last list stays visible when formexposed.com cannot be reached, clearer errors. The constant FORMEXPOSED_MAINWP_API is no longer read.

= 1.1.1 =
Sanitizes the answers of formexposed.com where they are read and describes exactly what is sent.

= 1.1.0 =
Checks the API key before saving it and explains errors in plain words. Adds a summary of the portfolio.
