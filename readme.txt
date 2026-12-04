=== Encadena CRM ===
Contributors: farowp
Tags: crm, contacts, leads, sales, pipeline
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.7.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A CRM inside your WordPress: contacts, sales pipeline, tasks and quotes with PDF and client acceptance. Your data stays on your site.

== Description ==

Encadena CRM keeps inside your own WordPress what usually lives in a notebook and a WhatsApp thread: who
each customer is, what you talked about, where the sale stands and what needs doing today.

**What this version does (0.7.2)**

* **First steps** screen with the three steps that get the CRM running: import your book of contacts, pick
  your funnel stages and issue your first quote. Progress is read from your own data, not ticked by hand,
  and the guide can be hidden from the dashboard without losing the screen.
* **Funnel templates per trade**: trades and repairs, accounting, online store and freelance. They rename
  the open stages and adjust order and probability; no stage is deleted and opportunities are never touched.
* Quotes with line items, VAT per line, a branded PDF and a **public acceptance link**: the client accepts
  without an account and the date, IP and browser are recorded. Accepting moves the opportunity to won with
  the quote amount.
* Contacts and companies with profile, notes and history.
* Sales pipeline with headline figures (pipeline, probability-weighted value, average deal and stalled
  opportunities), search, a "mine only" filter, overdue warnings, list view and drag and drop that saves on
  drop.
* Tasks with due dates; overdue ones are marked in red.
* Dashboard with contacts, open opportunities, money in play, won this month and close rate.
* Import and export contacts, opportunities and tasks as CSV, and delete contacts and opportunities into a
  30-day trash.

Six custom tables in your database. Nothing leaves your server.

**What comes later**

* Invoicing: from an accepted quote to an Encadena SIF (Veri*factu) invoice.
* Capture from WooCommerce and forms.
* Campaigns over a sending API, with no mail server of our own.

**Privacy**

Personal data does not leave the customer's server: no data processor, no per-contact fee and no export to
third parties. On uninstall the data is kept unless `ENCADENA_CRM_BORRAR_DATOS` is set to `true` in
`wp-config.php`.

== Installation ==

1. Upload the `encadena-crm` folder to `/wp-content/plugins/`.
2. Activate it in the Plugins menu.
3. Open "Encadena CRM" in the sidebar.

== Frequently Asked Questions ==

= Does it need WooCommerce? =
No. It lives alongside it and will use it later to capture orders.

= Where is the data? =
In your WordPress database, in tables prefixed `ecrm_`.

= Can I export my data? =
Yes. Contacts, opportunities and tasks can be exported to CSV at any time, which also covers the GDPR
right to portability.

== Screenshots ==

1. Sales pipeline: every opportunity in its stage, with the amount, the expected close date and the odds.
2. Dashboard: open pipeline, weighted value, what needs doing today and the latest activity.
3. Contact profile: details, opportunities and a running history of what was said and done.
4. Quote editor: line items, VAT per line, live totals, branded PDF and the client acceptance link.
5. All quotes with their status: draft, sent, accepted or rejected.
6. Contacts with company, source and last activity. As many as you need: there is no cap.

== Changelog ==

= 0.7.7 =
* Security: an expired link no longer gives access to the quote. The expiry is decided by the token's
  own date whatever the quote's state (pending, accepted or declined): the page answers 410 and shows
  only the expiry notice. Line items, amounts, notes and terms are never rendered.
* Security: a quote sent before the link had its own expiry date no longer keeps a working link for
  ever. It expires with the validity it had when it was sent, and a quote with no send date at all
  is no longer served: without data there is no way to tell it is still valid.
* Security: the public page checks the token's shape (48 hexadecimal characters, exactly what the
  plugin generates) before reading the database, so no other value in the URL ever reaches a query,
  and the page no longer writes on read: opening or reloading a link changes nothing, so there is no
  state change to protect with a nonce. The only change made from that page is accepting or declining,
  a POST with a nonce tied to the token. Every admin action checks a nonce and then a capability.
* Security: a quote back in draft is not served publicly, even with its old token.
* Expired quotes are marked from the quotes screen, where the capability is already checked, instead
  of from the anonymous page.

= 0.7.6 =
* Packaging: smaller directory build without bundled translation sources. No functional changes.


= 0.7.5 =
* Security: accepting or declining a quote from the public link now checks a nonce tied to the
  quote token before changing anything, so a third-party site cannot force the client's answer.
  The token is still the credential; the nonce stops cross-site request forgery.
* The public page explains the problem and asks to reload the link when that check fails.

= 0.7.4 =
* Fixed: the "New quote" button (and "Create the first one" on the First steps screen) opened the
  quote list instead of the editor. On a fresh install there was no way to create a quote at all.
* Fixed: uninstalling with ENCADENA_CRM_BORRAR_DATOS left the quotes, their line items and the trash
  tables behind. All nine tables are now dropped.
* Tested end to end on a clean WordPress 7.1.3 with no other plugins: activation, every screen, a
  contact, a quote with lines, its PDF and the uninstall leave no notices and no leftovers.

= 0.7.3 =
* The Modules screen no longer lists the two unbuilt modules ("Facturación AEAT" and "Campañas") with a
  disabled checkbox. They were dead controls: nothing to turn on and nothing to configure. The roadmap
  belongs on the product page, not as a greyed-out switch in the settings.
* Distribution builds from farowp.com ship a self-updater that checks the product page for new versions.

= 0.7.2 =
* Fix: editing an accepted or lost quote no longer drops its opportunity. The dropdown used to list only
  open opportunities, so the current one was missing and saving reset the link to none.

= 0.7.1 =
* Plugin Check audit cleanup: PDF date through `wp_date()` so it follows the site timezone, VAT clamped to
  0-100 and sanitised, uploaded file size checked before use, and uninstall variables prefixed.
* `readme.txt` in English as the directory requires, with the full history and the feature list up to date.

= 0.7.0 =
* **First steps**: a new screen with the three steps that get the CRM running (import your contacts, choose
  your stages, issue your first quote). Progress is read from the data, not ticked by hand, and the guide
  can be hidden from the dashboard without losing the screen.
* **Funnel templates per trade**: trades and repairs, accounting, online store and freelance. They rename
  the open stages and adjust order and probability; no stage is deleted and opportunities are not touched.
* The dashboard no longer repeats the welcome block: it shows what is left with a link to the guide.

= 0.6.0 =
* **Unlimited contacts**: the 40-contact cap of the free plan is gone. As many contacts as needed can be
  created and imported, with their companies, opportunities and tasks. There is no user limit either.
* The `encadena_crm_limite_contactos` filter and the "free plan full" notices are removed. Existing data is
  untouched: nothing is deleted or hidden.
* CSV import no longer drops rows because of the cap: the whole file goes in.

= 0.5.0 =
* **Quotes**: line items with quantity, price and their own VAT, live totals and a branded A4 PDF with no
  external libraries.
* **Acceptance by link**: a token with an expiry date is generated; the client sees the quote on a clean
  page (without the theme) and accepts or rejects it. Accepting stores date, IP and browser, marks the
  opportunity won with the amount and leaves the event in the timeline.
* Accepted or rejected can also be set by hand (answer by phone or email) and the link can be regenerated.
* **Trash**: anything deleted (contact or opportunity) is kept for 30 days with its tasks, history and the
  opportunities left without a contact; it is restored from *Encadena CRM -> Trash* with the same ID. After
  30 days it is cleaned up automatically.
* Two new tables (`ecrm_presupuestos`, `ecrm_presupuesto_lineas`) plus the trash one; the schema goes up to
  3 and updates itself.

= 0.4.0 =
* Import and export also cover **opportunities** and **tasks**, not only contacts. The import screen has
  three tabs and each one explains its columns.
* Opportunities: links contact (by email or full name) and company with what already exists, finds the
  stage by name (first open stage if it does not match) and understands amounts in Spanish or English format
  and dates as 20/11/2026 or 2026-11-20.
* Tasks: links contact and opportunity, accepts a due date with time (09:00 when no time is given) and
  done/not-done states in several forms.
* The summary tells rows with problems apart from rows with warnings (for example, a stage that does not
  exist but is imported anyway) and still overwrites nothing: duplicates are skipped.

= 0.3.0 =
* Delete contacts and opportunities, with confirmation. Deleting a contact also deletes its tasks and leaves
  its opportunities without a person, so money in play is not lost.
* Import contacts from CSV: semicolon, comma or tab; Excel files from Windows (Windows-1252); headers in
  Spanish or English; emails and phone numbers that already exist are skipped, never overwritten.
* Export all contacts to CSV with BOM and semicolon, ready for Excel and for the GDPR portability right.
* A 40-contact cap in the free plan: it blocked creation, never hid or deleted existing data. It could be
  raised with the `encadena_crm_limite_contactos` filter. Removed in 0.6.0.

= 0.2.1 =
* The pipeline updates itself: every 30 seconds, when coming back to the tab and when dropping a card. No
  reload needed to see figures and totals up to date.

= 0.2.0 =
* The pipeline becomes a working board: pipeline, probability-weighted value, average deal and stalled
  opportunities in the header.
* Date traffic lights (orange: closes this week; red: already past), owner avatar and probability bar on
  every card.
* Instant search, "mine only" filter and keyboard shortcuts ("/" searches, "n" creates, Esc clears).
* List view with amount, stage, close date, owner and days stalled.
* Closed stages (won, lost) show the current month instead of always sitting at zero.

= 0.1.0 =
* First version: contacts, drag-and-drop pipeline, tasks and dashboard.
