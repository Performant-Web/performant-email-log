# SPEC: Performant Email Log

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-email-log` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | site-health-performance |
| Last updated | 2026-12-28 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-email-log.md` (figures of 2026-12-06 and 2026-12-17), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfmail_` (options, hooks, table); REST `performant-email-log/v1`; namespace `Performant\EmailLog`; CLI `wp performant-email-log` |

## 1. One-liner

Logs every email your site sends and shows which ones failed, and why. Message content is kept only if you switch it on.

(120 characters.)

## 2. The problem and who has it

A WordPress site sends email all day: order confirmations, password resets, form notifications. When one fails, nothing tells the owner; they hear about it from a customer. The plugins that connect a site to a mail server are many and well liked, but two of the three largest list the log and the failure alert as paid features (§4), and the closest free logger lists message content among what it logs, with no setup step.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site or shop owner | Know that the site's emails go out, and be told when they don't | Opens one screen and sees what was sent today, what failed, and why |
| Developer or agency | Find out whether an email was sent at all, by which plugin, and with what result | A row per `wp_mail()` call, with its source and the mailer's error, within seconds of the call |
| Whoever answers for the site's personal data | Keep as little as possible about the people the site writes to | Message content is off until switched on; the log empties itself; WordPress's export and erase tools cover it |

## 3. Evidence: the pains we fix

From 300 one- and two-star reviews of the category's top plugins, keyword-tagged (factory research, 2026-12-06), the newest 30 of 203 read in full on 2026-12-17, and the plugin pages read on the dates in §16. This category's users are mostly content (1–2★ share 5%), so the pains are few and specific. The review links are the research file's; they were not opened again on 2026-12-19.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | The log costs extra. A reviewer expected the advertised email log and found it was not in the free version; two of the three largest plugins list the email log as Pro | [review](https://wordpress.org/support/topic/email-logging-not-included-in-free-version/); [WP Mail SMTP](https://wordpress.org/plugins/wp-mail-smtp/), [Easy WP SMTP](https://wordpress.org/plugins/easy-wp-smtp/) | The whole log is in the plugin: every email, its result and its error (F1, F2, F4) |
| P2 | Nobody is told when mail stops: a connection kept dropping and customers got no order emails | [review](https://wordpress.org/support/topic/constantly-disconnecting-3/) | Failures are on our screen with cause and fix, always (F2, F10). An email alert when the owner switches it on (F7) |
| P3 | Promotion: another plugin installed, a banner that can't be dismissed, a newsletter sign-up nobody asked for | [review](https://wordpress.org/support/topic/add-wpforms/), [review](https://wordpress.org/support/topic/cant-dismiss-your-banner-ad-in-wp-admin-dashboard/), [Steals your email address without asking, violates GDPR](https://wordpress.org/support/topic/steals-your-email-address-without-asking-violates-gdpr/) | STANDARDS N1 to N3 and N13: one submenu, no notices, no promotion, no email address asked for; the org pain suite tests it |
| P4 | Weight and breakage (35% of low-star reviews are crash or performance reports): a slower admin, a 20 MB download, mail that became unreliable | [Slowed down my site](https://wordpress.org/support/topic/slowed-down-my-site-8/), [review](https://wordpress.org/support/topic/bloat-9/), [Unreliable](https://wordpress.org/support/topic/unreliable-53/) | Nothing runs unless an email is sent; an email costs two small queries; the release zip is under 1 MB (§10). A fault in the log can never stop or change an email (Must never 1) |
| P5 | A log of mail is a store of personal data. The closest plugin's page lists message content among the logged fields and says nothing about privacy tools; another keeps logs until deleted by hand unless the paid version is bought | [WP Mail Logging](https://wordpress.org/plugins/wp-mail-logging/), [Email Log](https://wordpress.org/plugins/email-log/) | Content is stored only when switched on, never for password emails; 30 days and 10,000 rows by default; exporter and eraser (Must never 2 and 3, F3, F8, F9) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [WP Mail SMTP](https://wordpress.org/plugins/wp-mail-smtp/) | 4+ million (page copy of 2026-12-19) | "1 week ago" on that copy; 2026-11-24 in the API on 12-06 | 4.8/5 (5,235: 4,942 five-star, 70, 41, 26, 156 one-star; 3% are 1–2★) | Fifteen free connections (fourteen mail services and any other SMTP server), with a setup wizard | The email log, email alerts, resend and the backup connection are listed as Pro |
| [FluentSMTP](https://wordpress.org/plugins/fluent-smtp/) | 800,000+ (page copy of 2026-12-18); 700,000+ in the API on 12-06 | "2 weeks ago" on that copy | 4.8/5 (422: 393, 7, 5, 5, 12; 4% are 1–2★) | Entirely free: sending, a log with headers and body, resend, failure alerts to Telegram, Slack, Discord or Pushover, log auto-delete | Email is not among its alert channels; its page lists fluentsmtp.com as contacted for documentation, Gmail sign-in and Telegram alerts |
| [Easy WP SMTP](https://wordpress.org/plugins/easy-wp-smtp/) | 500,000+ (page copy of 2026-12-19) | "2 days ago" on that copy | 4.6/5 (710: 634, 8, 8, 4, 56; 8% are 1–2★) | Fourteen free connections, any SMTP server among them; free "Debug Events" record failed sends with the error and the plugin that sent them | The email log, alerts, resend and the Gmail and Microsoft 365 connections are listed as Pro |
| [WP Mail Logging](https://wordpress.org/plugins/wp-mail-logging/) | 300,000+ (page copy of 2026-12-17) | "2 months ago" on that copy; changelog 1.17.1 dated 2026-10-14 | 4.7/5 (385: 352, 10, 1, 2, 20; 6% are 1–2★) | The closest product: a log and nothing else, working on activation; search, filters, resend, HTML and raw views, remote images blocked in previews | Its page lists message content among the logged fields and describes no switch for it; it mentions no failure alert and no export or erase tools |
| [Check & Log Email](https://wordpress.org/plugins/check-email/) | 90,000+ (page copy of 2026-12-16) | "1 week ago" on that copy | 4.8/5 (293: 273, 8, 2, 2, 8; 3% are 1–2★) | A test email, a log, resend, a retention period, error tracking, a notification after a set number of failures | Its page does not say which of its newer features are free; showing which code sent an email is Pro |
| [Email Log](https://wordpress.org/plugins/email-log/) | 80,000+ (page copy of 2026-12-18) | "1 week ago" on that copy | 4.2/5 (43: 33, 1, 0, 3, 6; 21% are 1–2★) | A simple log with filters and bulk delete; multisite | Resend, automatic deletion after a number of days, CSV export and the Cc, Bcc and attachment fields are Pro add-ons |

**Our angle in one sentence:** the log that works beside whichever mail plugin the site already has, shows every failure with its cause and a fix, tells the owner when they ask to be told, and keeps as little about the site's recipients as the job needs.

This is a well-served category. We do not send mail or replace anyone's mail plugin in v0.1; we are the careful, complete log.

**Parity with the closest competitor's free version** (WP Mail Logging, page copy of 2026-12-17; the description, FAQ and changelog only, the plugin was not installed). The last five rows are free features of the other plugins above that people in this category expect.

| Their free version | Ours | Where |
| --- | --- | --- |
| Logs every email on activation, with no configuration | v0.1 | F1 |
| Logged: date and time, receiver, subject | v0.1 | F1 |
| Logged: headers (to, from, reply-to, cc, bcc) | v0.1: the addresses of To, Cc and Bcc and the From address always; the header lines themselves only with message content | F1, F3 |
| Logged: content (HTML or text) | v0.1, when the owner switches it on | F3 |
| Logged: attachments (the file path) | v0.1: file names only, never the path or the file | F1 |
| Logged: error message | v0.1, with a cause and a fix | F2 |
| Logged: originating IP (optional) | not doing: it is personal data about whoever triggered the email, and no review asks for it | — |
| Resend any logged email | v0.1 for an email whose content was stored whole, with no attachments and 50 recipients at most | F6 |
| Search, and filters | v0.1: search in recipients and subject; filters by result and date | F4 |
| HTML preview and raw view | v0.1: a preview that can load nothing and run nothing, and the source | F4 |
| JSON preview | not doing: the raw view covers it | — |
| Remote images blocked in previews, with "Load images" per entry | v0.1: always blocked. "Load images" is later: decided not now (Mike, 2026-12-30, #149): loading them contacts the hosts the email names and can fire tracking pixels; revisit from support requests | F4 |
| Bulk delete | v0.1 | F4 |
| Automatic deletion (log rotation) | v0.1, on by default | F8 |
| Administrators always see the log; an option to let others | v0.1: administrators only, with the capability filter `perfmail_capability`; a setting for other roles: decided not now (Mike, 2026-12-30, #150); revisit from support requests | §8, §9 |
| Top-level menu whose position can be moved | not doing: one submenu under Tools (STANDARDS N2) | §9 |
| UTF-8 and long subjects; "Name <address>" recipients | v0.1 | F1 |
| A filter on the data before saving; an action when a log is saved | v0.1 | §9 |
| Says it does not track delivery after the email is handed over | v0.1: the same limit, said on the screen | F2 |
| *Check & Log Email:* send a test email | v0.1 | F5 |
| *Check & Log Email, FluentSMTP:* a notification when emails fail | v0.1: on our screen always; by email when switched on. Chat channels and webhooks are later: decided not now (Mike, 2026-12-30, #151); revisit from support requests, then as a Pro candidate | F7 |
| *Easy WP SMTP:* which plugin sent the email | v0.1 | F1 |
| *FluentSMTP:* a WP-CLI command to prune the log | v0.1 | F10 |
| *Check & Log Email:* export | later | §7 |
| *Check & Log Email:* export (the row above, now written) | **v0.2**: a CSV file of the listed emails, without message content | F11 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Email Log |
| Tags (up to 5) | email log, mail log, email logging, wp mail, failed emails |
| Other phrases for the readme | wordpress email log; log wp_mail; woocommerce emails not sending; resend email; email failure alert |

How these were chosen: the category's loggers are named "mail logging", "email log" and "log email"; "Email Log" was free as a slug (factory research). The other phrases are the research file's seed searches. No tag names another plugin. Volumes were not measured (METHOD.md, known limits).

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 2 changes a default of the closest competitor (its page lists message content as logged; ours stores it only when switched on). The switch is offered on the first screen (F3), so the product is not worse.

1. **Stop, delay or change an email.** Our callbacks on the mail hooks return what they were given, unchanged, and each is wrapped so that an error of ours (a missing table, a database error, an exception) is caught, recorded once, and the email goes on exactly as it would without the plugin.
2. **Store message content the owner didn't ask for.** The body and the header lines are stored only while "Keep message content" is on (off by default). Even then: never the body of WordPress's password-reset and new-user emails, never an attachment's contents or path, never more than 100 KB of a body.
3. **Keep the log past its limits.** While the plugin is active, no row is older than the retention setting plus one day, and the table never holds more than the cap plus 99 rows (F8).
4. **Send anything off the site.** v0.1 has no code path that makes an HTTP request. The only emails the plugin itself creates are the test email, a "Send again" and the failure alert, each through the site's own `wp_mail()`, each started or switched on by the owner (§13).
5. **Email the owner uninvited, or flood them.** No alert before the owner switches it on; never more than one alert email in 60 minutes; never an alert about a failed alert.
6. **Touch mail credentials.** The plugin never reads the mailer's user name or password, and never reads another plugin's options (STANDARDS N9). It stores no credentials of its own: it has none.
7. **Load or run anything from a stored message.** A message preview makes no request to any host and runs no script.
8. **Show the log to anyone but an administrator.** No REST route is public. Copy diagnostics and the event log never contain an address, a subject, message text or the mailer's error text.
9. **Say "delivered".** The plugin knows that WordPress handed an email to the mailer without an error, and says exactly that.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Log every email the site sends: when, to whom, subject, result, the mailer's error, which plugin sent it | yes, up to 10,000 rows and 30 days by default |
| Failures shown with a cause and a fix | yes |
| Message content | yes, when the owner switches it on |
| Search, filters, view, delete | yes |
| Send a test email | yes |
| Send a logged email again | yes, when its content was stored whole and it had no attachments and 50 recipients at most (F6 lists every case) |
| Failure alert by email | yes, when the owner switches it on |
| Automatic deletion, a row cap, "Empty the log" | yes |
| WordPress's personal-data export and erase tools | yes |
| WP-CLI, Copy diagnostics, Site Health info | yes |
| CSV export of the listed emails, no message content (F11, the v0.2 scope) | yes: shipped in the 0.1.0 build, as the readme says |

The plugin does the whole job of an email log for one site, and all of it is free: no account, no card, no email address asked for, nothing sent to us.

**Not doing (v1), and why:**
- **Sending email: SMTP or a provider connection.** v0.1 records what WordPress sends through whatever the site already uses, so it works beside any mail plugin and stores no password. Several plugins in §4 do the sending for free and are rated 4.6 to 4.8. Connecting to Gmail or Microsoft 365 the supported way means signing in with Google or Microsoft: Google classes its full-mailbox scope as restricted and its send-only scope as sensitive, and both need Google's verification of the app; Microsoft's January 2026 timeline turns basic sign-in for SMTP off by default at the end of December 2026 (§16). That is a product of its own.
- **Checking that an email arrived** (bounces, opens, clicks): WordPress reports only that the mailer accepted the email (§16). Open and click tracking would add tracking to the site's mail.
- **SPF, DKIM and DMARC checks:** they belong with sending.
- **Trying a failed email again automatically:** without knowing the cause it can send duplicates. The owner sends again by hand (F6).
- **Sending again with attachments, to more than 50 recipients, or to a changed recipient:** attachment files are not kept (Must never 2) and no more than 50 addresses are (F1); a changed recipient is a new email, not a repeat.
- **Alerts to chat apps or webhooks:** each is an outside connection with its own settings and its own failure mode, and no researched review asks for one (P2 is answered by the screen and the alert email). Decided not now (Mike, 2026-12-30, #151): revisit after the first release, only from support requests, and then as a Pro candidate. Must never 4 and the readme's External services stand unchanged.
- **"Load images" in previews:** decided not now (Mike, 2026-12-30, #149). Loading them sends a request from the administrator's browser to each host the email names, and open-tracking pixels would record an "open" and the owner's IP address. The Source view already shows every image URL. Must never 7, F4 and the preview's CSP stand unchanged.
- **Letting other roles see the log:** the log holds every recipient's address and subject, and with message content on, order details. A setting that widens who reads it would break Must never 8, and the filter `perfmail_capability` already covers the agency case without putting that one click from a non-admin role. Decided not now (Mike, 2026-12-30, #150): no setting; revisit from support requests. (The CSV export is not among them: it is in the 0.1.0 build, F11.)
- **The sender's IP address:** not stored (parity table).
- **A line in Site Health → Status:** nothing of ours appears outside our own screen (STANDARDS N1); failures show on our screen and, when switched on, by email.

**v0.2 scope** (Mike, 2026-12-25: the **later** list becomes the next version now, and v0.2 issues do not wait for v0.1 to be released). Every item here fits §6 Must never and needs no outside connection, no dependency and no new personal data.

| Capability | In v0.2 |
| --- | --- |
| **v0.2** Export the logged emails to a CSV file: the rows the Log tab's filters select, newest 10,000 at most, never message content (F11) | yes |

**Later items that are not in v0.2.** Each would break a Must never, send data off the site or add a setting that changes who sees the log. All three were decided on 2026-12-30: not now. "Load images" in previews (Must never 7, #149), letting other roles see the log (Must never 8, #150) and alerts to chat apps or webhooks (outside connections, Must never 4, #151). The "Not doing" lines above give the reasons. No item waits for Mike's decision.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\EmailLog`, under `src/`), its empty and error states, and what it leaves out. Capability for every screen, route and action: `manage_options` (filter `perfmail_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, the table, the mail lab (§12), `Capture`, `Message`, `Source`, `Log` (F1, and F2's three results), the Log tab's list (F4) and the status header's main line (F10; each note under it comes with its own milestone). Milestone 2: retention, the cap and "Empty the log" (F8), the privacy tools (F9), message content and the email view (F3, F4). Milestone 3: `Causes` (F2), the test email (F5), "Send again" (F6). Milestone 4: the alert email (F7). Milestone 5: WP-CLI, Copy diagnostics, the multisite and conflict suites (F10, §11). Open question 3 touches milestone 2; question 2, milestone 3; question 1, milestone 5.

**Words used below.** A *logged email* is one row of the table: one per call to `wp_mail()`. Its *result* is the stored `status` (F2). *The mailer* is whatever WordPress hands the email to: PHP's `mail()`, an SMTP server, or a mail plugin. *Content* is the message body and the header lines (F3). The *origin* says who created the email: `site` (anything on the site), `test` (F5), `resend` (F6), `alert` (F7). A *failure* is a logged email whose result is `failed`. *The last 24 hours* means rows whose `created` is within 86,400 seconds of now. *The status header* is the coloured block above the tabs: a main line, and notes under it (F10).

**F1 Capture: one row per email.** Code: `Capture` (the hooks and the in-memory list of entries), `Message` (arguments to a record), `Source`, `Log` (the table). WordPress's `wp_mail()` runs these hooks in this order (§16): the `wp_mail` filter; the `pre_wp_mail` filter, which lets a plugin take over sending (when it returns anything but null, `wp_mail()` returns that value and no later hook runs); `phpmailer_init`; then `wp_mail_succeeded` or `wp_mail_failed`. `Capture` listens to all five at priority `PHP_INT_MAX`, registered when the plugin's main file loads. Registering them costs no query, and nothing else of ours runs on a request that sends no email.

`Capture` keeps a list of *entries* for the request, one per `wp_mail()` call, in the order the calls began. An entry is never removed. It holds the row's id (none when the email was not logged), the subject as passed, and three marks: *pre seen* (our `pre_wp_mail` callback has run for this call), *settled* (the row has its result) and *closed* (the call is over). Calls to `wp_mail()` nest (one can start inside another's hooks) and never overlap, so the marks say which call a hook belongs to without comparing anything else.

1. **`wp_mail` filter:** `Message` builds the record from the arguments; `Log` inserts the row with `status` `unknown`; `Capture` adds an entry for the call. An email that is not logged (the `perfmail_record` filter said no, or our insert failed) still gets an entry, without a row id, so that its result is never given to another row. The arguments are returned untouched.
2. **`pre_wp_mail` filter:** WordPress runs this filter exactly once per call, straight after step 1, so our callback belongs to the newest entry that is not yet *pre seen*. It marks that entry *pre seen*. When the value passed in is null, nothing else happens. When it is anything else, the call ends here, so the entry is marked *closed*; and if it is not yet *settled*, a value of `true` makes the row `sent` with `mailer` `plugin`, `false` makes it `failed` with `cause` `plugin` (F2), any other value leaves it `unknown`, and the entry is marked *settled*. The value is returned untouched.
3. **`phpmailer_init`:** belongs to the newest entry that is not *closed*. `Capture` reads three public values from the mailer object and keeps them in memory with that entry: the From address, the content type, and the mailer's name (`mail`, `smtp`, `sendmail`, `qmail`, or whatever a mail plugin set, cut to 50 characters). It reads nothing else (Must never 6) and changes nothing.
4. **`wp_mail_succeeded` / `wp_mail_failed`:** belongs to the newest entry that is not *closed*. The report is ignored when there is no such entry (a plugin reporting outside any call), when that entry is already *settled* (the first result reported for an email stands), or when the action's data carries a `subject` that differs from the entry's. Otherwise the row gets its result in one UPDATE (`status`, `from_email`, `content_type`, `mailer`, and for a failure `error` and `cause`) and the entry is marked *settled*. If the entry is already *pre seen*, this is WordPress's own report, the last thing the call does, and the entry is marked *closed*. If it is not (a mail plugin reported from inside `pre_wp_mail`, before returning), the entry stays open until step 2 runs for it, which closes it and changes nothing.
5. An entry that is never *settled* leaves its row `unknown`.

*The record.* `Message` reads the six arguments WordPress passes (`to`, `subject`, `message`, `headers`, `attachments`, and from WordPress 6.9 `embeds`; a missing `embeds` is an empty list):
- **Recipients:** `to` may be a string or a list; strings are split on commas. Cc and Bcc come from the header lines (names matched without regard to case; `headers` may be a string split on line breaks, or a list). From each entry the address is taken (`Ann Lee <ann@lab.test>` gives `ann@lab.test`), trimmed and lower-cased; the name is dropped. An entry with no address that passes `is_email()` is kept as given, cut to 254 characters. Stored as JSON `{"to":[…],"cc":[…],"bcc":[…]}` (written with slashes and non-ASCII characters unescaped), 50 addresses at most in total, in that order; when there were more, a fourth key `"more"` holds how many were left out. The same entries are also stored in the column `addresses` as plain text: each entry with any white space inside it removed, separated by single spaces, with one space before the first and after the last (` ann@lab.test bob@lab.test `). Search and the privacy tools match on `addresses`, never on the JSON, so only addresses can match; once a row has matched, the exporter reads from `recipients` whether the address was To, Cc or Bcc.
- **Subject:** as passed, cut to 255 characters.
- **Attachments:** the base name of each attachment and embed (`/tmp/invoice-1001.pdf` gives `invoice-1001.pdf`), each cut to 100 characters, 20 at most, as a JSON list; null when there are none.
- **From address and content type:** until step 3 fills them, the address of a `From:` header line and the type of a `Content-Type:` header line (without parameters), or null and `text/plain`.
- **Source** (`Source`): from `debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 20 )`, the file that called `wp_mail()`: `plugin:<folder or file>` under the plugins folder, `mu-plugin:<folder or file>` under the must-use folder, `theme:<folder>` under a theme root, `core` under `wp-includes` or `wp-admin`, otherwise `unknown`. Cut to 100 characters. The screen shows the plugin's or theme's name when it is installed.
- **Content:** F3.
- **Origin:** `TestEmail`, `Resend` and `AlertJob` tell `Capture` the origin (and, for a resend, the original row's id) just before they call `wp_mail()`; every other email is `site`. Their `source` is `plugin:performant-email-log`.

The filter `perfmail_record( array $record, array $args )` receives the record before it is saved: `recipients` (an array with the lists `to`, `cc`, `bcc`, and `more` when set), `subject` (string), `attachments` (a list of names, empty when none), `source`, `origin`, `from_email` (string or null) and `content_type`; never the body or the header lines. A callback may change `recipients`, `subject`, `attachments` and `source` (the limits above are applied again, and `addresses` is built from the result; changes to other keys are ignored), or return `false` so that the email is not logged at all. `$args` is what WordPress passed to the `wp_mail` filter. After a result is saved, the action `perfmail_result( int $id, string $status, array $record )` runs: `$record` is the saved row as an array keyed by column name, with `recipients` and `attachments` as arrays and without `addresses`, `body` and `headers`. It runs for every `sent` or `failed` result, one from `pre_wp_mail` included, and never for a row that stays `unknown`.

*When our own write fails.* The insert or the update is tried once, with `$wpdb`'s own error output suppressed for that call (`Log` reads `last_error` instead), so nothing is printed or written to `debug.log`. On failure `Capture` stores the time and the database error in `perfmail_state` (once per request) and does nothing more; the status header shows it (F10). On a site whose `perfmail_db_version` option is missing (a site that existed before network activation), `Lifecycle` first does everything activation does for that site (§14: the table, the version, the daily `CleanupJob` and its first run), then the insert goes on. Any other error caught in a callback of ours is stored in the same slot of `perfmail_state`, the same way.

Out of scope: emails sent without `wp_mail()` (a plugin calling a provider's API itself); what happens to an email after the mailer accepted it.

- [ ] Given the mail lab and default settings, when `wp_mail( 'ann@lab.test', 'Hello', 'Body text' )` is called once, then exactly one row exists with `status` `sent`, recipients `{"to":["ann@lab.test"],"cc":[],"bcc":[]}`, `subject` `Hello`, `body` null, `body_state` `off`, `origin` `site`, `mailer` `mail`, and the request made exactly 2 queries of ours (one INSERT, one UPDATE).
- [ ] Given `wp_mail( 'Ann Lee <Ann@Lab.test>, bob@lab.test', 'Hi', 'x', array( 'Cc: Cy <cy@lab.test>', 'bcc: dee@lab.test' ), array( '/tmp/invoice-1001.pdf' ) )`, then `to` is `ann@lab.test` and `bob@lab.test`, `cc` is `cy@lab.test`, `bcc` is `dee@lab.test`, `addresses` is ` ann@lab.test bob@lab.test cy@lab.test dee@lab.test `, `attachments` is `["invoice-1001.pdf"]`, and neither "Ann Lee", "Cy" nor `/tmp/` is anywhere in the row.
- [ ] Given a call from the lab plugin `lab-sender/lab-sender.php`, then `source` is `plugin:lab-sender`; given WordPress's own new-user email, `core`.
- [ ] Given the lab plugin takes over through `pre_wp_mail` and returns `true`, then the row is `sent` with `mailer` `plugin`; returning `false`, `failed` with `cause` `plugin`; and `wp_mail()` returns the same value as without our plugin.
- [ ] Given the lab ends the request while the mailer is sending, then the row exists with `status` `unknown`.
- [ ] Given another plugin's `wp_mail_failed` callback sends a second email before ours runs (`lab-nested`), then two rows exist and each has its own result (the first `failed`, the second `sent`).
- [ ] Given `lab-nested` and `lab-double` together: an email to `connect@lab.test` fails in the mailer, and from that failure `lab-nested` sends one email with the subject `double: inner`, which `lab-double` takes over, reporting "lab-double error" through `wp_mail_failed` itself and then returning `false`. Then two rows exist: the inner one `failed` with `error` "lab-double error", and the outer one `failed` with the lab's connect error; neither has the other's error, and neither has `cause` `plugin`.
- [ ] Given `lab-double` alone and one email with the subject `double: one`, then exactly one row exists, `failed` with `error` "lab-double error" (the first report stands; the `false` returned afterwards changes nothing).
- [ ] Given the table has been dropped, when `wp_mail()` is called, then the mailer receives the same recipients, subject, body, headers and attachments as with our plugin inactive, `wp_mail()` returns the same value, `debug.log` has no entry from our files, and `perfmail_state` holds the database error.
- [ ] Given a callback on `perfmail_record` that returns `false`, then no row is written and the email is sent.
- [ ] Given 60 addresses in `to`, then 50 are stored and `"more"` is 10.
- [ ] Given five front-end pages and three admin screens that send no email (Dashboard, Posts, Plugins), then each adds 0 queries of ours and no markup, script or style of ours, apart from our one entry in the Tools menu on the admin screens.

**F2 Results and causes.** Code: `Capture`, `Causes`. The result is one of three stored values:

| `status` | Shown as | When | What the row shows |
| --- | --- | --- | --- |
| `sent` | Sent | `wp_mail_succeeded` ran for this email, or a plugin that took over sending returned `true` | "WordPress handed this email to <mailer> without an error. That doesn't prove it arrived." |
| `failed` | Failed | `wp_mail_failed` ran for this email, or a plugin that took over sending returned `false` | the cause, the fix, the mailer's error word for word |
| `unknown` | No result | neither happened before the request ended | "The request ended before WordPress reported a result. Usual causes: the connection to the mail server timed out, PHP ran out of time or memory, or a mail plugin that doesn't report its result. Send a test email to see which." |

For a failure, `error` is the message of the `WP_Error` that `wp_mail_failed` carries, cut to 500 characters, and `cause` is the key of the first matching line of this table, stored with the row:

| `cause` | Shown as | Matches when the error says | Fix shown (short form) |
| --- | --- | --- | --- |
| `mail-function` | The server's mail function isn't working | PHP's `mail()` could not be started | "This server can't send email by itself. Ask your host to enable it, or set up a mail plugin that sends through a mail service." |
| `connect` | Could not reach the mail server | the connection to the SMTP host failed or timed out | "Check the server name and port in your mail plugin. Some hosts block outgoing mail ports: ask yours." |
| `auth` | The mail server refused the sign-in | the server rejected the user name or password | "Check the user name and password in your mail plugin. Gmail and Microsoft accounts may need an app password or a sign-in connection." |
| `from` | The From address was refused | the From address is invalid or was rejected | "Use a From address on your own domain that your mail service allows." |
| `recipient` | A recipient address was refused | an address is invalid, was rejected, or no recipient was given | "Check the address. The email was not sent to anyone." |
| `plugin` | Your mail plugin reported a failure | a plugin that took over sending returned `false` (F1) | "Your mail plugin didn't say why. Look at its own log or settings." |
| `other` | Other error | anything else | the error word for word; no guess at a cause |

`Causes` holds, for each key, the label, the cause sentence, the fix and a "Learn more" link from the single map `Causes::GUIDES` (a key with no guide yet shows no link; a test asserts every link in the map is on `performantweb.com`). The first five lines recognise the mailer's errors by PHPMailer's own language strings, in English and in the site's language (`instantiate`, `connect_host`, `smtp_connect_failed`, `authenticate`, `from_failed`, `recipients_failed`, `provide_address`, and `invalid_address`, which is `from` when the message names `(From)` and `recipient` otherwise); an error from another mailer's own words is `other`, which hides nothing. The test asserts the key for each recorded error and that each key has a non-empty label and fix.

- [ ] Given the lab's recorded error for each of the first five causes, when an email fails with it, then the row has that `cause`, shows that label and fix, and shows the error word for word.
- [ ] Given an error the map doesn't know, then `cause` is `other` and the error is shown word for word.
- [ ] Given an error message of 700 characters, then `error` holds its first 500.
- [ ] Given a `sent` row, then the screen shows the "doesn't prove it arrived" line and the word "delivered" appears nowhere on our screens or in our strings (Must never 9).

**F3 Message content.** Code: `BodyPolicy`, `Message`. While the setting `store_bodies` is off (the default), `body` and `headers` are null and `body_state` is `off`. While it is on, `BodyPolicy` decides, the first matching line:

| # | `body_state` | Shown as | When | Stored |
| --- | --- | --- | --- | --- |
| 1 | `skipped` | Not stored: a password email, or excluded by code | the email is WordPress's password-reset or new-user email (below), or the filter `perfmail_store_body( bool $store, array $args )` returned `false` | nothing |
| 2 | `cut` | Stored in part (the first 100 KB) | the body is longer than 102,400 bytes, or the header lines together are longer than 4,000 bytes | the first 102,400 bytes of the body, ending on a whole character; the first 4,000 bytes of the header lines |
| 3 | `stored` | Stored | otherwise | the body as passed; the header lines as passed, joined by line breaks |

A row whose content was later deleted by "Delete stored messages" (F8) has `body_state` `removed`, shown as "Deleted". Header lines can carry people's names (`Cc: Cy <cy@lab.test>`); that is why they count as content.

*Password emails.* WordPress passes the reset email through the filter `retrieve_password_notification_email` and the new-user email through `wp_new_user_notification_email` just before sending each (§16). `BodyPolicy` listens to both at `PHP_INT_MAX`, changes nothing, and remembers the `to` they return; the next `wp_mail()` call in the same request with that `to` is line 1. (WordPress changes the subject after both filters, with `wp_specialchars_decode()` and, for the new-user email, `sprintf()`, in 6.8 and trunk; so the match is on the recipient alone, as §15.3 says.) The row itself (recipient, subject, result) is logged like any other.

The switch is offered once, on a card at the top of the Log tab (F7 describes the card), and lives on the Settings tab afterwards, with this text beside it: "Stored messages can include order details and personal information. Anyone who can read this site's database or its backups can read them. Password emails are never stored." Switching it off stops storing; content already stored stays until its row is deleted, or until the owner presses "Delete stored messages".

- [ ] Given default settings, when an email with a 2,000-byte body is sent, then `body` and `headers` are null and `body_state` is `off`.
- [ ] Given `store_bodies` on and the same email with the headers `array( 'Reply-To: shop@lab.test' )`, then `body` equals the body byte for byte, `headers` is `Reply-To: shop@lab.test`, and `body_state` is `stored`.
- [ ] Given `store_bodies` on and a 150,000-byte body, then `body` is at most 102,400 bytes and `body_state` is `cut`.
- [ ] Given `store_bodies` on, when `retrieve_password()` sends its email to the fixture user, then that row has `body` null and `body_state` `skipped`, and the next ordinary email in the same request is `stored`.
- [ ] Given `store_bodies` on and a `perfmail_store_body` callback returning `false` for one subject, then that email is `skipped` and others are `stored`.
- [ ] Given three `stored` rows, when `store_bodies` is switched off and a fourth email is sent, then the three still have their content and the fourth is `off`.

**F4 The Log tab: list, search, view, delete.** Code: `Admin\LogTable`, `Admin\EmailView`, `Admin\Screen`, `Rest`. The list is rendered by the server, 50 rows a page, newest first (`created`, then `id`, both descending). Columns: Time (the site's time zone), To (the first To address, with "+n" when there are more recipients), Subject, Result (the label; for a failure also the cause's label), Source. Filters: result (All, Sent, Failed, No result), from and to dates (whole days in the site's time zone, both included), and a search box that matches part of a recipient address (`addresses`) or of the subject. The search text is trimmed and, for the address match, lower-cased. Row actions: View, Send again (only where F6 allows it), Delete. Bulk action: Delete, for the ticked rows of the page. Delete asks once ("Delete this email from the log? This can't be undone.") and removes the rows at once. At 390 px a collapsed row shows its checkbox and Subject only; opening it shows Time and To (core hides only the cells after the primary one, so this is our rule, added in `Screen::enqueue()`).

*The email view* (`&email=<id>` on our screen, rendered by the server) shows every stored field: time, result with its F2 text, origin, source, mailer, From, To, Cc, Bcc, subject, attachment names, the `body_state` label, and for a `resend` row a link to the row it repeats. With content stored: the header lines as text, and the body. A `text/plain` body is shown as escaped text. Any other content type is shown two ways: **Preview**, in an `<iframe sandbox="" srcdoc="…">` whose document begins with a `Content-Security-Policy` meta tag of `default-src 'none'; style-src 'unsafe-inline'; img-src data:`, so no script runs and no image, font, style sheet or frame loads from anywhere; and **Source**, the body as escaped text.

| State | Shown |
| --- | --- |
| No rows at all | "No email logged yet. Every email this site sends from now on appears here. Send a test email to see it work." with the F5 form |
| Rows exist, none match the filters | "No emails match." with "Clear filters" |
| The table does not exist and could not be created | no list and no filters; the status header's red main line gives the database error (F10). The test drops the table with `lab-nocreate` active |
| `&email=<id>` for a row that doesn't exist | "This email is no longer in the log." with a link back to the list |

- [ ] Given the fixture's 40 rows (30 `sent`, 7 `failed`, 3 `unknown`), when the Failed filter is chosen, then exactly 7 rows are listed, newest first.
- [ ] Given a search for `ann@`, then exactly the rows with a recipient containing `ann@` are listed; a search for `invoice` lists the rows whose subject contains it; a search for `cc` lists only rows with `cc` in an address or in the subject, not every row.
- [ ] Given a from date and a to date of the same day, then only that day's rows (site time zone) are listed.
- [ ] Given a stored HTML body containing `<script>`, an `<img>` from another host and a `<link>` to a style sheet on another host, when its view is opened, then the request log shows no request to any host but the site, and no script from the message ran (the lab's script would have set a marker on the page).
- [ ] Given 3 ticked rows and the bulk Delete, then exactly those 3 rows are gone and the others remain.
- [ ] Given each line of the states table, then that text is shown.
- [ ] Given a subscriber, then the screen answers 403 and every REST route 403; given a logged-out request, then the screen redirects to the login page (302) with nothing of the log in the answer, and every REST route answers 401.
- [ ] Given keyboard-only use and a screen reader (axe-core: no serious or critical violations), then the list, filters, row actions and the email view are reachable in order.

**F5 Send a test email.** Code: `TestEmail`, `Rest` (`POST /test`). A form on the Log tab (and in the empty state): an address field, filled with the current user's address, and "Send test email". It calls `wp_mail()` once with the subject "Test email from <site title>" and a two-line plain-text body saying when and from which site it was sent. The row has `origin` `test`. The result is shown under the form from that row: for `sent`, the F2 line for sent, plus "Check that inbox, and its spam folder."; for `failed`, the cause, fix and error; for `unknown`, the F2 text. When the test email left no row (the table is missing, or a `perfmail_record` callback returned `false`), the route answers 200 with `logged` false and what `wp_mail()` returned, and the form shows "WordPress reported success." or "WordPress reported a failure." followed by "This email could not be logged." Out of scope: checking the inbox; choosing a mailer.

- [ ] Given the mail lab, when a test is sent to `owner@lab.test`, then exactly one email is handed to the mailer, one row exists with `origin` `test` and `status` `sent`, and the F2 line for sent is shown.
- [ ] Given a test sent to the lab's `connect@lab.test`, then the row is `failed` with `cause` `connect` and the form shows that cause and fix.
- [ ] Given the address `not-an-address`, then the route answers 400 `perfmail_bad_address`, no email is sent and no row is written.
- [ ] Given the table has been dropped with `lab-nocreate` active (so that opening the screen can't bring it back), when a test is sent to `owner@lab.test`, then exactly one email is handed to the mailer and the form shows "WordPress reported success. This email could not be logged."

**F6 Send again.** Code: `Resend`, `Rest` (`POST /emails/<id>/resend`). Offered on a row, and in its view, only when no line of this table applies; when one does, the view says why:

| # | Refused when | `reason` in the 409 answer | Shown in the view |
| --- | --- | --- | --- |
| 1 | the row's `origin` is `alert` | `alert` | "Alerts aren't sent again." |
| 2 | `body_state` is `off`, `skipped` or `removed` | `no-body` | "Can't be sent again: the message content was not stored." |
| 3 | `body_state` is `cut` | `cut` | "Can't be sent again: only part of the message was stored." |
| 4 | the row lists attachments | `attachments` | "Can't be sent again: it had attachments, which are not kept. Send it again from where it was created." |
| 5 | the row's recipients have a `"more"` key | `recipients` | "Can't be sent again: it had more than 50 recipients, and only 50 are kept." |
| 6 | the row's `mailer` is null or `plugin`, and its stored header lines hold no `Content-Type:` line | `type` | "Can't be sent again: whether this email was plain text or HTML was not recorded." |

The first matching line decides. A resend goes to everyone the original went to. The confirmation names every address: "Send this email again? To: <the To addresses>. Cc: <the Cc addresses>. Bcc: <the Bcc addresses>." (a part with no address is left out). After the owner confirms, `Resend` calls `wp_mail()` once with the row's To addresses, subject and body, and the stored header lines exactly as stored, `Cc:` and `Bcc:` lines included (To addresses go without names, which are not kept; Cc and Bcc keep the names their header lines hold). For that one call `Resend` adds a `wp_mail_content_type` filter at `PHP_INT_MAX` that returns the row's `content_type`, and removes it afterwards, so an HTML email whose type was set by that filter the first time, with no `Content-Type:` header line, goes out as HTML again. Line 6 exists because that type is only known when the email reached the mailer object (F1 step 3) or carried the header line; a row settled in `pre_wp_mail`, or left `unknown`, has neither, and sending an HTML body as plain text would show the recipient markup. The new row has `origin` `resend` and `resent_from` set to the original's id; the original is not changed. The answer and what is shown follow F5: the route answers 200 with the new row's id and result, or with `logged` false and what `wp_mail()` returned when the resend left no row; the view shows the F2 text for that result (for a failure the cause, fix and error) with a link to the new row, or F5's two sentences. Out of scope: editing anything before sending; sending several at once.

- [ ] Given a `stored` row with no attachments, To `ann@lab.test` and the header line `Cc: Cy <cy@lab.test>`, when Send again is pressed, then the confirmation names `ann@lab.test` and `cy@lab.test`; when it is confirmed, `wp_mail()` is called exactly once with the same To address, subject, body and header lines, the lab records `cy@lab.test` as a Cc recipient, and a new row exists with `origin` `resend` and `resent_from` equal to the original's id.
- [ ] Given a `stored` row whose `content_type` is `text/html` and whose header lines hold no `Content-Type:`, when it is sent again, then the lab records the content type `text/html`, and an ordinary email sent in the same request afterwards is `text/plain`.
- [ ] Given each of the six lines of the table, then the row has no Send again action, the view shows that line's text, and the route answers 409 `perfmail_cannot_resend` with that `reason`; given a row with `mailer` `plugin` whose stored header lines hold `Content-Type: text/html; charset=UTF-8`, then line 6 does not apply.
- [ ] Given a `stored` row to `connect@lab.test`, when it is sent again, then the route answers 200 with the new row's id and `status` `failed`, the view shows the `connect` cause and fix with a link to the new row, and the original row is unchanged.
- [ ] Given an id that doesn't exist, then the route answers 404 `perfmail_not_found`.

**F7 Being told when an email fails.** Code: `Alerts`, `Jobs\AlertJob`. Failures always show on our screen (F10). The alert email is off until the owner switches it on (STANDARDS N13):

*The card.* Until it is answered, a card sits at the top of the Log tab with two unticked boxes and two buttons: "Keep message content, so you can read an email and send it again" (F3, with its warning text); "Email me when an email fails", with an address field filled with the current user's address; **Save** and **No thanks**. Either button sets `offer_done`, and the card never returns. The same two switches are on the Settings tab. Under the email box: "If the site can't send any email, this alert can't arrive either. This screen still shows the failures."

*The alert email.* Only failures with `origin` `site` count. `perfmail_state` holds `alert_last_id` (the highest row id already covered; turning the switch on sets it to the table's highest id and clears `alert_due` and `alert_error`, so earlier failures are never mailed), `alert_last_sent`, `alert_due` and `alert_error`.
1. When such a failure is recorded while `alert_email` is on and `alert_due` is empty (an `alert_due` more than 10 minutes in the past counts as empty: its scheduled run was lost), `Alerts` sets `alert_due` to the later of "now plus 5 minutes" and "`alert_last_sent` plus 60 minutes", and schedules one `AlertJob` run for that time through the job runner (CORE C5: a single scheduled event on Action Scheduler or WP-Cron, whichever the runner uses).
2. `AlertJob` clears `alert_due` and stops without sending when the switch is off or no failure with `origin` `site` has an id above `alert_last_id`. Otherwise it sends one plain-text email to `alert_address` through `wp_mail()`: subject "[<site title>] <n> emails failed to send" ("1 email failed to send" for one); the first and last failure times; for the 10 newest failures the time, the subject cut to 80 characters and the cause's label; "and <m> more" when there are more; a link to the Log tab filtered to Failed; and the line "You asked for this on the Email Log screen. At most one of these an hour." It names no recipient.
3. It then sets `alert_last_id` to the highest id it covered, `alert_last_sent` to now and clears `alert_due`. The alert's own row has `origin` `alert`. When that row's result is `failed`, `alert_error` gets the error and the status header shows it as a note under the main line (F10); a `sent` alert clears `alert_error`. A failed alert schedules nothing.

- [ ] Given default settings, when 3 emails fail, then no email of ours is sent and no `AlertJob` is scheduled.
- [ ] Given the card is shown, when "No thanks" is pressed, then both switches are off, `offer_done` is true, and the card is absent on the next visit.
- [ ] Given `alert_email` on for `owner@lab.test` and a test clock, when emails fail at 10:00 and 10:02, then one `AlertJob` is scheduled for 10:05 and, when it runs, exactly one alert email is sent, listing 2 failures and no recipient address.
- [ ] Given that alert was sent at 10:05, when emails fail at 10:20 and 10:40, then one `AlertJob` is scheduled for 11:05 and sends exactly one email listing those 2 failures: 2 alert emails in all.
- [ ] Given 14 failures before the job runs, then the email lists the 10 newest and says "and 4 more".
- [ ] Given the alert email itself fails, then its row is `failed` with `origin` `alert`, no further `AlertJob` is scheduled by it, and the status header shows its main line for the failures (red or amber) with the alert note of F10 under it.
- [ ] Given a failed email with `origin` `test`, then no `AlertJob` is scheduled.

**F8 Limits: retention, the cap, emptying.** Code: `Log`, `Jobs\CleanupJob`, `Jobs\PurgeJob`.
- **Retention.** The setting `retention_days` is 7, 30 (default), 90 or 365. `CleanupJob` runs once a day, at once on activation, and at once when the setting is lowered: it deletes rows whose `created` is older than the setting, 500 rows or 20 seconds per batch, then trims the table to the cap, oldest first, stores its time in `perfmail_state`, and writes one event-log entry with the two counts. With nothing to delete it makes two indexed queries, stores its time, writes no event-log entry, and ends.
- **The cap.** 10,000 rows (filter `perfmail_max_rows`; a value under 100 counts as 100). Besides the daily trim, every insert whose new id is a multiple of 100 is followed by one `DELETE` of the rows whose id is at most that id minus the cap. Ids only grow, so the table never holds more than the cap plus 99 rows, at the cost of one query per hundred emails and no counting.
- **Delete stored messages** (Settings tab, with a confirmation that names the number of rows): `PurgeJob` sets `body` and `headers` to null and `body_state` to `removed` on every `stored` or `cut` row, 500 per batch.
- **Empty the log** (Settings tab, with the confirmation "Delete all <n> logged emails? This can't be undone."): `PurgeJob` deletes every row, 500 per batch.

One `PurgeJob` runs at a time (a second start answers 409 `perfmail_busy`); `CleanupJob` may run beside it. Both purge actions show progress on the Settings tab (rows done of total, from `GET /status`); `CleanupJob` shows none. Cancel stops a `PurgeJob` after its current batch; what it already changed stays changed.

- [ ] Given `retention_days` 30, a row created 31 days ago and one created 29 days ago, when `CleanupJob` runs, then the first is gone and the second remains.
- [ ] Given `perfmail_max_rows` filtered to 200 and 350 emails logged on an empty table, then exactly 250 rows remain (ids 101 to 350); after the 400th email, exactly 200 (ids 201 to 400).
- [ ] Given the same 350 emails, when `CleanupJob` runs, then exactly 200 rows remain (ids 151 to 350).
- [ ] Given 1,200 `stored` rows, when "Delete stored messages" finishes, then no row has a `body` or `headers`, all 1,200 are `removed`, and no row was deleted.
- [ ] Given "Empty the log" is cancelled after its first batch of 500 on 1,200 rows, then 700 rows remain and a second "Empty the log" may start.
- [ ] Given a `PurgeJob` is running, when another is started, then the route answers 409 `perfmail_busy`.

**F9 Personal data: export and erase.** Code: `Privacy` (CORE C13). The plugin registers one exporter and one eraser with WordPress's privacy tools, keyed by email address as those tools are (§16), and privacy-policy text saying what is logged and for how long. A row *matches* an address when the address, lower-cased, is exactly one of its To, Cc or Bcc addresses: `addresses` contains it with a space on each side.
- **Export** (500 matching rows a page, by id): for each row the time, the subject, the result's label, and whether the address was To, Cc or Bcc. When the row has stored content, the body (never the header lines) is included only if the address is the row's only recipient; otherwise the item says "Message stored; not included because it was sent to several people." A row without stored content has no message line.
- **Erase** (500 matching rows a page): every matching row is deleted whole, whoever else it was sent to. `items_removed` is true when at least one row was deleted, `items_retained` is always false, and `done` is true when fewer than 500 rows matched on that page. One event-log entry records the number of rows, never the address.

- [ ] Given four rows: to `ann@lab.test` alone with content stored; to `ann@lab.test` and `bob@lab.test` with content stored; to `bob@lab.test` with `ann@lab.test` in Cc and no content; and to `joann@lab.test`. When the exporter runs for `Ann@Lab.test`, then it returns exactly 3 items: the first with its body, the second with the "not included" line, the third with neither, each naming To or Cc correctly; and nothing from the `joann@lab.test` row.
- [ ] Given the same rows, when the eraser runs for `ann@lab.test`, then those 3 rows are gone, the `joann@lab.test` row remains, and the answer has `items_removed` true and `done` true.
- [ ] Given 1,200 matching rows, then the eraser is called 3 times (500, 500, 200 rows) and `done` is true only on the third.

**F10 Screen, status, WP-CLI.** Code: `Admin\Screen` (CORE C3), `Status`, `Rest`, `Cli`. Tools → Email Log, one screen with two tabs, rendered by the server; REST routes carry the actions and job progress.
- **Status header** (`Status`), above the tabs. It has two parts. **The main line** is the first matching line of the first table. **The notes** are shown under it: every line of the second table that applies, in that order, each on its own line. The header's colour is the main line's, except that a green or grey main line with at least one note is amber. Counts cover the last 24 hours and leave out rows with `origin` `alert`.

| Colour | Main line: condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the table does not exist and creating it failed (creation is tried on each visit to the screen, so a table that was only dropped comes back and this line does not show) | "The plugin's table could not be created: <database error>" | creation succeeds |
| red | at least one `failed` and no `sent` | "No email was sent in the last 24 hours: all <n> failed. Latest cause: <cause label>." with the fix and "Send a test email" | an email is `sent`, or the failures are older than 24 hours |
| amber | at least one `failed` | "<n> of <m> emails failed in the last 24 hours." (m counts every result) with a link to the Failed filter | no failure is within 24 hours |
| amber | at least one `unknown` and no `sent` | "<k> emails in the last 24 hours ended with no result." with the F2 text for No result | an email is `sent`, or those rows are older than 24 hours |
| green | at least one `sent` | "<n> emails sent in the last 24 hours, none failed." and, when some are `unknown`, "<k> ended with no result." | — |
| grey | otherwise | with rows: "No email was sent in the last 24 hours."; without: the F4 empty state | — |

| Note: condition | Text | Cleared when |
| --- | --- | --- |
| an error of ours is stored (F1) that is newer than the newest row | "The last email could not be logged: <error>" | a newer email is logged |
| `alert_error` is set | "The alert email to <address> could not be sent: <error>. Failed emails still show on this screen." | an alert is `sent`, or the email alert is switched off |
| `wp_mail()` is defined in a file other than WordPress's own | "Another plugin (<its name>) replaces WordPress's mail function. Emails it sends may not appear here." | the function is WordPress's own (read on each visit to the screen) |

- **Log tab:** the card (F7) until answered, the test form (F5), the list (F4).
- **Settings tab** (design-guidance 13: these are the only settings): Keep message content (off) with its warning and "Delete stored messages"; Keep logged emails for 7, 30, 90 or 365 days (30); Email me when an email fails (off) with the address; "Empty the log". Saving the email alert without a valid address answers 400 `perfmail_bad_address` naming the field.
- **Foot of the screen, both tabs:** "Keep the log and settings when the plugin is deleted" (off), with "The log is then no longer emptied automatically"; and Copy diagnostics (CORE C8), also in Site Health → Info: rows in the table; counts by result and by cause for the last 24 hours; the two switches as on or off (never the alert address); the retention setting and the cap; the newest row's mailer; whether `wp_mail()` is WordPress's own, and if not the folder of the plugin that defines it; the last `CleanupJob` time. It holds no address, subject, message text or error text (Must never 8), and the event-log lines it includes carry counts and kinds only.

WP-CLI (a person at the shell counts as the owner):
- `wp performant-email-log list [--status=<sent|failed|unknown>] [--search=<text>] [--after=<YYYY-MM-DD>] [--before=<YYYY-MM-DD>] [--limit=<n>] [--format=table|json|csv]`; `--after` and `--before` are whole days in the site's time zone, both included, as the screen's date filter; `--limit` is 1 to 1,000, default 50; columns `id`, `created` (UTC), `status`, `to` (the To addresses, comma-separated), `subject`, `cause`, `error`, `source`, `origin`.
- `wp performant-email-log test <address>`: F5; prints the result. When the email left no row it prints the two sentences of F5 instead.
- `wp performant-email-log prune [--days=<n>] [--all]`: without options, what `CleanupJob` does, run to the end in the CLI process; `--days` (0 to 365) deletes rows older than that many days instead of the setting; `--all` empties the log. Prints the number of rows deleted.
- `wp performant-email-log status`: the status header's colour, main line and notes, and the 24-hour counts by result.
- Exit codes: 0 when the command finished (`list` with no rows and `status` of any colour included); 1 when it stopped on an error (the table can't be read, the test email's result is `failed` or `unknown`, or the test email left no row and `wp_mail()` returned false); 2 for a value we check and refuse (an unknown `--status` or `--format`, a `--limit` or `--days` out of range, a date that isn't a date, an address that isn't one, `--days` together with `--all`); WP-CLI's own argument errors exit 1 before our code runs.

- [ ] Given each line of the main-line table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given each note's condition, then its text is shown under the main line; given 2 `failed` and none `sent` together with a stored `alert_error` and the lab's own `wp_mail()`, then the header is red with the "all 2 failed" main line and both notes under it, in the table's order; given 3 `sent`, none failed and a stored `alert_error`, then the header is amber with the green line's text and the alert note.
- [ ] Given 3 `sent` and 1 `failed` rows in the last 24 hours, then the header is amber: "1 of 4 emails failed in the last 24 hours."; given 2 `failed` and none `sent`, red: "all 2 failed".
- [ ] Given the lab defines `wp_mail()` in `lab-mailer/lab-mailer.php` before WordPress does, then the header's "replaces WordPress's mail function" note names that plugin.
- [ ] Given `wp performant-email-log list --status=failed --format=csv` on the fixture, then the output is valid CSV with the nine columns and exactly the 7 failed rows.
- [ ] Given `wp performant-email-log test auth@lab.test` (the lab's sign-in failure), then the cause is printed and the exit code is 1; with `--limit=0` on `list`, the exit code is 2.
- [ ] Given the Copy diagnostics block on the fixture, then it contains none of the fixture's addresses, subjects or error texts.

**F11 Export the log to a CSV file (v0.2).** Code: `Export` (the file's rows and cells), `LogQuery` (a read of one batch of rows after a given id), `Admin\LogTable` (the link), `Admin\ExportRequest` (the request's handler, CORE C3; kept out of `Admin\Screen`, which is near the file-size guide). v0.2 is done when every box of this flow is ticked.

*The link.* On the Log tab, beside the filters, an "Export to CSV" link that carries the current filters (result, from and to dates, search text) and a nonce, to `admin-post.php?action=perfmail_export`. It adds no query: the list's total (F4) is already known. When the total is more than 10,000 the link reads "Export the newest 10,000 to CSV" and a line under it says "The file holds the newest 10,000 of <total>. Narrow the dates to get the rest."

*The file.* The handler checks the capability (`manage_options`, filter `perfmail_capability`) and the nonce, then sends `text/csv; charset=utf-8` with `Content-Disposition: attachment; filename="email-log-<YYYY-MM-DD>.csv"` (the date in the site's time zone) and `Cache-Control: no-store`. It reads the rows with the filters of F4, newest first (`created`, then `id`, both descending), 500 at a time by id, and writes each row as it reads it, so memory does not grow with the log. The first line holds the column names; then one line per row; at most 10,000 rows. Columns, in this order: `id`, `created` (UTC, `YYYY-MM-DD HH:MM:SS`), `status`, `origin`, `to`, `cc`, `bcc` (addresses, separated by a space inside the cell), `from`, `subject`, `cause`, `error`, `source`, `mailer`, `attachments` (file names, separated by a space). It never holds `body`, `headers` or `body_state`, whether or not content was stored (Must never 2): message content leaves the log only on the owner's own screen. A cell whose text begins with `=`, `+`, `-`, `@`, a tab or a carriage return gets a single quote put in front of it, so a spreadsheet does not run it as a formula (the subject and the error come from outside the site). Cells with a comma, a quote or a line break are quoted, and a quote inside is doubled. The plugin stores no copy of the file, and makes no request: the file is the answer to the owner's own request. One event-log entry records the number of rows, never an address or a subject.

| State | Shown |
| --- | --- |
| No rows at all, or none match the filters | no link; the empty state of F4 is shown, so there is nothing to export |
| The table does not exist and could not be created | no link (F4's state) |
| Rows match | the link, as above |
| A request without a valid nonce | 403 "The link has expired. Go back to the Log tab and try again." |
| A subscriber | 403; a logged-out request is redirected to the login page (302) with nothing of the log in the answer |
| A filter value that is not valid (a date that isn't a date, an unknown result) | 400 "That filter isn't valid." and no file; the link the screen builds never has one |
| A database error while reading | the file stops after the last whole batch already sent and the event log gets one entry with the error kind; nothing is written to `debug.log` from our files |

Out of scope: choosing columns, other formats (JSON, Excel), a scheduled or emailed export, exporting message content, and a REST route (the screen's link is the only way; WP-CLI's `list --format=csv` of F10 already writes the same rows for a person at the shell).

- [ ] Given the fixture's 40 rows and no filter, when the link is followed, then the file has 41 lines (the names, then 40 rows), newest first, with the 14 columns above in that order, and `Content-Disposition` names `email-log-` and the site's date.
- [ ] Given the Failed filter, then the file holds exactly the 7 failed rows; given a search for `ann@`, exactly the rows the list shows for it; given the same day as from and to date, exactly that day's rows (site time zone).
- [ ] Given rows with content stored, then no header line or body text appears in the file, and no column is named `body`, `headers` or `body_state`.
- [ ] Given a row whose subject is `=HYPERLINK("http://lab.test","x")` and another whose error begins with `@`, then each cell starts with a single quote, and a subject of `Order, "rush"` and a subject with a line break are quoted and read back whole by a CSV parser.
- [ ] Given 10,000 rows (the large fixture), then the file has 10,000 rows, no more, the Log tab's link says "newest 10,000", and the request made 20 queries of ours to read the rows, at 500 rows each.
- [ ] Given each line of the states table, then that answer or text is shown; given no nonce, 403 and no row in the answer.
- [ ] Given the request log, then the export makes no request to any host but the site, and the Log tab with the link makes the same number of queries of ours as without it.

## 9. Design

- **Components** (19, one job each; CORE excluded): `Capture` (the five mail hooks, the in-memory list, the catch-all), `Message` (arguments to a record: recipients, subject, attachments), `Source` (which plugin, theme or core file called), `BodyPolicy` (whether and how much content is stored; the two password-email filters), `Log` (the table's writes: insert, result, delete, the cap), `LogQuery` (read-only queries of the table: one row, the list, counts, failures, privacy matches), `Causes` (error to cause key, label, fix, guide link), `Alerts` (when an alert is due; the alert state), `TestEmail`, `Resend`, `Privacy` (exporter, eraser, policy text), `Jobs` (the job definitions on CORE C5: `CleanupJob`, `AlertJob`, `PurgeJob`), `Admin\Screen` (the two tabs, the card, the settings), `Admin\LogTable` (the list, filters and search), `Admin\EmailView` (one email and its sandboxed preview), `Rest` (the routes), `Status` (the status header, the diagnostics block's content), `Cli`, `Lifecycle` (activation, migrations, per-site tables, uninstall).
- **Components added in v0.2** (1): `Export` (F11: the columns, the cell escaping and the batch loop that writes the CSV file; read-only, one job) and `Admin\ExportRequest` (F11: the download request's checks and headers). The total is 21.
- **CORE:** C1, C2, C3, C4, C5, C6, C8, C12, C13. C7 (safe HTTP) is not used: the plugin makes no HTTP request. How CORE reaches this repo is settled when the repo is created. No third-party library is bundled.
- **The mail hooks are the only integration.** The plugin reads no other plugin's options, tables or classes (STANDARDS N9); it works with a mail plugin because that plugin sends through `wp_mail()`.
- **Table** `{prefix}perfmail_log`, cap 10,000 rows (`perfmail_max_rows`):

| Column | Type | Values |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED, auto-increment, primary key | |
| `created` | DATETIME (UTC) | when the `wp_mail` filter ran |
| `status` | VARCHAR(10) | `unknown`, `sent`, `failed` (F2) |
| `origin` | VARCHAR(10) | `site`, `test`, `resend`, `alert` |
| `recipients` | TEXT | the JSON of F1 |
| `addresses` | TEXT | the plain copy of F1, for search and the privacy tools |
| `subject` | VARCHAR(255) | |
| `from_email` | VARCHAR(254), null | |
| `content_type` | VARCHAR(50) | default `text/plain` |
| `mailer` | VARCHAR(50), null | `mail`, `smtp`, `sendmail`, `qmail`, `plugin`, or a mail plugin's own name |
| `source` | VARCHAR(100) | F1 |
| `attachments` | TEXT, null | JSON list of file names |
| `cause` | VARCHAR(20), null | the keys of F2; null unless `failed` |
| `error` | VARCHAR(500), null | |
| `body_state` | VARCHAR(10) | `off`, `stored`, `cut`, `skipped`, `removed` (F3) |
| `headers` | TEXT, null | F3 |
| `body` | MEDIUMTEXT, null | F3 |
| `resent_from` | BIGINT UNSIGNED, null | F6 |

Indexes: the primary key (the cap's delete, the eraser's and exporter's paging, `alert_last_id`); `created` (`created`): the default list, the date filter, retention; `status_created` (`status`, `created`): the result filter and the 24-hour counts. Search uses `LIKE` on `addresses` and `subject`, and the privacy tools' address match uses `LIKE` on `addresses`; both read the table without an index; the cap bounds that, and §10 measures it at the cap. List queries never select `body` or `headers`.

- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Logged emails | table `{prefix}perfmail_log` | empty | yes unless "Keep" |
| Settings: `store_bodies`, `retention_days`, `alert_email`, `alert_address` (254 characters at most), `offer_done` | option `perfmail_settings` (autoload on; one array) | off, 30, off, empty, false | yes unless "Keep" |
| Schema version | option `perfmail_db_version` (autoload on; CORE C12) | set on activation | yes |
| Run state: the last write error and its time, `alert_last_id`, `alert_last_sent`, `alert_due`, `alert_error`, the last `CleanupJob` time | option `perfmail_state` (autoload off) | empty | yes |
| Keep on uninstall | option `perfmail_keep_data` (autoload off) | off | yes |
| Job progress | CORE C5: option `perfmail_jobs` (autoload off; per job the last run, last error, progress and stop flag) and `perfmail_joblock_<name>` while a run holds its lock (autoload off) | none | yes |
| Event log: clean-up counts, purges, alert sends and their result, erasures (counts only) | CORE C6: option `perfmail_events` (autoload off), 30 days, cap 1,000 | empty | yes unless "Keep" |

No transient is used. The in-memory list of entries in `Capture` lives for one request only.

- **REST**, under `performant-email-log/v1`. Every route needs `manage_options` and the REST nonce; errors use CORE C4's shape. The screens are rendered by the server; routes are for actions and progress.

| Method and path | Who | Does | Refuses with |
| --- | --- | --- | --- |
| `POST /test` (`to`) | admin | F5; returns the new row's result, or `logged` false with `wp_mail()`'s return value | 400 `perfmail_bad_address` |
| `POST /emails/<id>/resend` | admin | F6; returns the new row's id and result, or `logged` false with `wp_mail()`'s return value | 404 `perfmail_not_found`; 409 `perfmail_cannot_resend` with `reason` |
| `DELETE /emails/<id>` | admin | deletes one row | 404 `perfmail_not_found` |
| `POST /emails/delete` (`ids`, 1 to 50) | admin | deletes those rows; ids that don't exist are ignored | 400 `perfmail_bad_ids` |
| `POST /purge` (`what`: `bodies` or `all`) | admin | starts `PurgeJob` | 409 `perfmail_busy`; 400 `perfmail_bad_value` |
| `POST /jobs/cancel` | admin | stops a running `PurgeJob` | 200 even when none runs |
| `GET /status` | admin | the status header (colour, main line, notes), job progress, the 24-hour counts | — |
| `POST /settings` | admin | the Settings tab, the card's answer, "Keep" | 400 `perfmail_bad_address` or `perfmail_bad_value`, naming the field |

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfmail_capability`; `perfmail_max_rows`; `perfmail_record( array|false $record, array $args )`; `perfmail_store_body( bool $store, array $args )`. Action: `perfmail_result( int $id, string $status, array $record )`.
- **Admin UI.** One submenu, Tools → Email Log (STANDARDS N2). No dashboard widget, no admin-bar item, no notice outside our screen, and no Site Health test. The one thing outside it is the Copy diagnostics section in Site Health → Info (CORE C8), which is always there and holds what F10 lists.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Capture.php`, `src/Message.php`, `src/Source.php` | F1, F2, F3, F5, F6, F7 | administrator; any visitor whose action sends an email (the lost-password form) |
| `src/BodyPolicy.php` | F3, F6 | administrator, logged-out visitor (lost password) |
| `src/Log.php` | F1, F2, F4, F8 | administrator |
| `src/LogQuery.php` | F4, F6, F7, F8, F9, F10 | administrator |
| `src/Causes.php` | F2, F5, F7, F10 | administrator |
| `src/Alerts.php` | F7 | administrator |
| `src/TestEmail.php` | F5 | administrator, shell user |
| `src/Resend.php` | F6 | administrator |
| `src/Privacy.php` | F9 | administrator (Tools → Export and Erase Personal Data) |
| `src/Jobs/*` | F7, F8 | administrator |
| `src/Admin/Screen.php`, `src/Admin/LogTable.php`, `src/Admin/EmailView.php` | F3, F4, F5, F6, F7, F8, F10 | administrator, subscriber (refused) |
| `src/Rest.php` | F4 to F8, F10 | administrator, subscriber and logged-out (refused) |
| `src/Status.php` | F10, F7 | administrator |
| `src/Cli.php` | F10 | shell user |
| `src/Export.php`, `src/Admin/ExportRequest.php` (v0.2) | F11 | administrator, subscriber and logged-out (refused) |
| `src/Lifecycle.php` | §14, F1 (a site without the table) | administrator, network administrator |

## 10. Performance budget

"Queries of ours" are database queries that code in our namespace causes, counted by the perf mu-plugin's per-caller count: our own `$wpdb` calls, and each read or write of an option of ours that reaches the database. An autoloaded option is read from memory and costs none; `perfmail_state` is not autoloaded, so its first read in a request is one query and a write is one. Queries the job runner makes to schedule or track a job are not counted.

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page, and any admin screen but ours and Site Health → Info, that sends no email (active vs inactive) | +0 queries, and no script, style or markup of ours apart from our one menu entry in the admin (PR gate); time judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| A request that sends one email | exactly 2 queries of ours (INSERT, UPDATE); 1 more when the new id is a multiple of 100; no HTTP request; one `debug_backtrace` of 20 frames at most | a test on that request with the mail lab |
| A failed email while the email alert is on | at most 2 more queries of ours (read and write `perfmail_state`), plus the job runner's own scheduling | the same test with an email to the lab's `connect@lab.test` |
| The Log tab at 10,000 rows | 8 queries of ours or fewer; under 300 ms (nightly) | large product fixture |
| A search at 10,000 rows | 2 list queries (the rows and the total), inside the Log tab's 8; under 500 ms (nightly) | large product fixture |
| `CleanupJob`, `PurgeJob` | 500 rows or 20 seconds per batch; `CleanupJob` with nothing to do: 4 queries of ours (two indexed queries that find nothing, and the read and write of `perfmail_state` for its time) | job runner test |
| Exporter and eraser | 500 matching rows a page | PHPUnit |
| **v0.2** The CSV export (F11), a request of its own | one query of ours per 500 rows, 20 at most for 10,000 rows, no `body` or `headers` selected; memory does not grow with the row count; the Log tab with its link: still 8 queries or fewer, 0 more than without | PHPUnit `ExportTest` with a query counter; large product fixture |
| Site Health → Info (the Copy diagnostics section, F10) | 5 queries of ours or fewer | a test on that screen |
| Autoloaded options | the two autoloaded values together under 600 bytes with the alert address at its maximum length | autoload test (STANDARDS §4.3) |
| The release zip | under 1 MB | the build's size check |

The small product fixture `tests/fixtures/emails` holds the 40 rows of F4; the large one holds 10,000 rows, half of them with a 20 KB stored body.

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix. On WordPress 6.8 the `embeds` argument does not exist and is treated as empty.
- Runs alongside the factory conflict set, plus, each in its own nightly run, in its default configuration and with the mail lab active so that no email leaves the machine: WP Mail SMTP, FluentSMTP, Easy WP SMTP, Post SMTP, GoSMTP (a test email gets at most one row and is never changed or stopped by us; the row's expected result per plugin is recorded as §15.1 says), WP Mail Logging (both plugins log the email; neither changes it), WooCommerce (an order email with a PDF attachment is logged with the file's name), Contact Form 7 (a submission's notification is logged with `source` `plugin:contact-form-7`).
- Multisite: supported, each site with its own table, settings and log. The table for a new site is created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` does everything activation does (the table, `perfmail_db_version`, the daily `CleanupJob` and its first run) the first time an email is sent there, our screen is opened, or a WP-CLI command of ours runs there. An email sent while switched to another site is logged in that site's table.
- Editors, themes and builders: nothing of ours runs on the front end or in an editor.
- WooCommerce: nothing specific; its emails pass through `wp_mail()`.

## 12. Tests that prove it

**The mail lab.** No test sends real email. A dev-only mu-plugin replaces WordPress's mailer object with one that sends nothing, keeps the mailer name `mail`, and answers by the recipient's address: `ok@…` and any other address succeed; `connect@`, `auth@`, `mailfn@`, `from@` and `badrcpt@lab.test` each throw the recorded error for that cause (the recordings come from the PHPMailer bundled with each WordPress version in the matrix, §15.2); `die@lab.test` ends the request during sending. Lab plugins, switched on per test: `lab-sender` (calls `wp_mail()`), `lab-takeover` (answers `pre_wp_mail` with true or false), `lab-mailer` (defines `wp_mail()` itself), `lab-nested` (sends one email from its `wp_mail_failed` callback, the first time it runs), `lab-double` (takes over, through `pre_wp_mail`, any email whose subject begins `double:`, fires `wp_mail_failed` itself with the error "lab-double error", then returns `false`), `lab-nocreate` (breaks our `CREATE TABLE` statement through WordPress's `query` filter, so the table cannot be created). Every handed-over email is recorded with its exact arguments and with the mailer object's To, Cc and Bcc recipients and content type, so tests can compare them with and without our plugin. A test clock moves time for alerts and retention; a request log records every host the browser and the site contact.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1, F4 | PHPUnit `CaptureTest`, `MessageTest`, `SourceTest`, `LogTest`; Playwright `log.spec`, `fresh-install.spec` | every F1 and F4 criterion; a fresh install logs the next email with no setup; no licence code is in the build |
| P2, F2, F7 | PHPUnit `CausesTest`, `AlertsTest`; Playwright `alerts.spec` | every F2 and F7 criterion: the timings, the counts, nothing sent while off |
| P3 | the org pain suite (`tests/e2e/org/`) | one submenu, no notices, no promotion, nothing asks for an address |
| P4, Must never 1 | PHPUnit `CaptureFailureTest`; the perf job; the build's size check | with the table dropped, an exception thrown inside each of our five callbacks in turn, and a database error on insert and on update, the lab records identical arguments and `wp_mail()` returns the same value as with the plugin inactive; §10's query counts; the zip under 1 MB |
| P5, Must never 2 | PHPUnit `BodyPolicyTest`; Playwright `content.spec` | every F3 criterion; with default settings no row of the fixture run has a `body` or `headers` |
| Must never 3, F8 | PHPUnit `RetentionTest`, `CapTest`; large fixture nightly | every F8 criterion; the cap-plus-99 bound holds after 25,000 logged emails |
| Must never 4 | request log; `no-outbound.spec` | activation, every screen, every flow and every job make no HTTP request; the only emails of ours are those of F5, F6 and F7 |
| Must never 5 | PHPUnit `AlertsTest` | no alert while off; two alerts at most in the 10:00 to 11:05 example; none caused by an `alert` row |
| Must never 6 | PHPUnit `CaptureTest` with the lab mailer's user name and password set to marker strings | neither marker is in any row, option, event-log entry or the diagnostics block |
| Must never 7 | Playwright `preview.spec` with the request log | F4's preview criterion |
| Must never 8 | Playwright `permissions.spec`; PHPUnit `StatusTest` | a subscriber gets 403 on the screen and every route; a logged-out request is redirected to the login page by the screen and gets 401 from every route; the diagnostics criterion of F10 |
| Must never 9 | PHPUnit `StringsTest` | no translatable string of ours contains "deliver" |
| F5, F6 | PHPUnit `TestEmailTest`, `ResendTest`; Playwright `resend.spec` | every F5 and F6 criterion |
| F9 | PHPUnit `PrivacyTest` | every F9 criterion |
| F10 | Playwright `screen.spec`; PHPUnit `StatusTest`, `CliTest` | both status-header tables, the notes shown together with a red main line; exit codes; CSV output |
| F11 (v0.2) | PHPUnit `ExportTest` (columns, escaping, filters, the 10,000 limit, no content); Playwright `export.spec` | every F11 criterion; the file read back by a CSV parser equals the rows; a subscriber and a missing nonce get 403 |
| §11 | nightly conflict and multisite suites | the §11 lines; a new site, an older site and a switched-site email each log to the right table; after a network deactivate and reactivate, every site has its daily `CleanupJob` scheduled |
| §14 | upgrade and uninstall suites (CORE C12, C14) | the leftover scan is empty after uninstall; with "Keep", only the table, `perfmail_settings` and the event log remain |

Edge cases to test, each with its expected result: `to` as a list with one empty string (one row, `recipients.to` holds one empty entry, result as the mailer reports); a subject of 300 characters with emoji (the first 255 characters, no broken character); headers passed as one string with `\r\n` line ends (Cc and Bcc found); a `Cc:` line with three addresses (three entries); an address in upper case (stored lower-cased, matched by the eraser); a body that is exactly 102,400 bytes (`stored`) and one byte more (`cut`); an email sent during `wp-cron.php` and one from WP-CLI (logged, `source` from the backtrace); two emails in one request (two rows, 4 queries of ours); the 100th email (3 queries); `perfmail_max_rows` filtered to 50 (treated as 100); the job runner on Action Scheduler and on plain WP-Cron; the eraser for an address that matches nothing (`items_removed` false, `done` true).

## 13. Privacy, security and outside connections

- **Outside connections: none.** The plugin makes no HTTP request, loads nothing from another host, and sends nothing to us (STANDARDS N4). The readme's "External services" section says so.
- **Emails the plugin itself creates,** all through the site's own `wp_mail()` and whatever mailer the site uses: the test email, when the owner presses "Send test email", to the address they typed; "Send again", when the owner presses and confirms it, to the original recipients (To, Cc and Bcc), each named in the confirmation; the failure alert, only while the owner has "Email me when an email fails" on, to the address they set, at most one in 60 minutes.
- **Personal data stored.** For every logged email: the recipients' addresses, the subject, the From address, attachment file names, the result. With "Keep message content" on: the body and header lines, which can hold anything the site wrote to that person. No IP address, no user id and no name outside stored header lines. Kept for the retention setting (30 days by default) and the cap (10,000 rows); exported and erased through WordPress's own tools by email address (F9). `Privacy` registers privacy-policy text (CORE C13): what is logged, whether content is kept, for how long, and that nothing leaves the site.
- **The CSV export (v0.2, F11)** is a download to the administrator who asked for it, built from rows already in the log, with no message content. The plugin keeps no copy and sends the file nowhere; what the owner does with the downloaded file is theirs. It stores no new personal data and makes no request, so §13's first line and the readme's "External services" section do not change.
- **While the plugin is deactivated** nothing is logged and nothing is deleted, so rows can outlast the retention setting until it is activated again (the first `CleanupJob` runs at once) or deleted.
- **Security beyond STANDARDS §3.** Every stored value came from an email and is treated as untrusted on the way out: escaped as text everywhere, and a body is rendered only inside the sandboxed preview of F4. Search text goes through `$wpdb->esc_like()` and `prepare()`. "Send again" sends only what the row holds, to the row's own To, Cc and Bcc recipients; no route accepts a recipient, a subject or a body except the test email's address. The mailer's user name and password are never read (Must never 6). The alert address is a setting only an administrator can change.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the table, sets `perfmail_db_version`, schedules the daily `CleanupJob` and runs it once. Sends no email, makes no request, shows no notice. Logging starts with the next email; both switches are off.
- **Upgrade:** versioned, idempotent migrations keyed on `perfmail_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** stops the jobs, including a scheduled `AlertJob`, and clears `alert_due`. Keeps the table, the settings and the rest of the state.
- **Uninstall:** drops the table and deletes every option, the event log and the scheduled jobs. With "Keep the log and settings" ticked, the table, `perfmail_settings` and the event log stay, and the rest goes.
- **Multisite:** as §11. Network activation does the Activate steps on every site, and network deactivation the Deactivate steps on every site, 100 sites at a time, as uninstall does. The Activate steps are safe to repeat, so after a network deactivate and reactivate every site has its daily `CleanupJob` again.

## 15. Open questions

1. **What each mail plugin lets us see.** Some mail plugins send through WordPress's mailer object, some take over through `pre_wp_mail`, and one may define `wp_mail()` itself; which of our five hooks run with each of the five plugins in §11 was not tested. *The developer records it in the conflict suite (milestone 5) and writes the outcome per plugin into the readme's FAQ; a plugin under which every email ends as `unknown` or is not logged, or under which emails can't be sent again (F6 line 6), is listed there by name.* **Answered (2026-12-24, #63):** recorded by `tests/e2e/conflict/` in each plugin's default setup. WP Mail SMTP and Easy WP SMTP replace the mailer object: `wp_mail`, `pre_wp_mail`, `phpmailer_init` and the result hook run, and the row has the result and `mailer` `mail`. FluentSMTP and GoSMTP leave `wp_mail()` to WordPress: all four run as without them. Post SMTP defines `wp_mail()` itself: `pre_wp_mail`, `wp_mail` and the result hook run, `phpmailer_init` doesn't, the row's `mailer` is null, so its emails can't be sent again without a `Content-Type:` line (F6 line 6); the readme's FAQ ("Does it work with my mail plugin?") names it. None leaves every email `unknown` or unlogged.
2. **The mailer's error texts.** The first five causes of F2 are recognised from PHPMailer's error messages, which were not read for this spec, and WordPress may translate them into the site's language. *The developer records the messages from the PHPMailer bundled with WordPress 6.8 and the newest version, decides whether to match the English text or the translated text, and writes the patterns into the Causes issue (milestone 3).*
3. **Password emails.** That WordPress calls `wp_mail()` with exactly the `to` and `subject` the two filters of F3 return is what their documentation describes, not something read in the source. *The developer confirms it in WordPress's source for the matrix versions, and if it differs matches on the recipient alone within the same request (milestone 2).*
4. **Opening the CSV in a spreadsheet (v0.2, F11).** Whether Excel and other spreadsheets show accents and emoji in a UTF-8 file with no byte-order mark was not tested, and it is not known here what each one does. *The developer opens the file from the large fixture in the spreadsheets the team has, decides whether to write the mark, and records the result in the F11 issue before milestone 6 is closed.* **Answered (2026-12-25, #116):** the file starts with the UTF-8 byte-order mark; not checked in a spreadsheet by hand.

## 16. Sources

- WP Mail SMTP: https://wordpress.org/plugins/wp-mail-smtp/ (version 4.11.0, installs, ratings by star, the free connections, the features listed as Pro; page copy of 2026-12-19). Last-updated 2026-11-24 from factory `research/performant-email-log.md` (API, 2026-12-06).
- FluentSMTP: https://wordpress.org/plugins/fluent-smtp/ (version 2.5.0, installs, ratings by star, features, alert channels, the hosts its page lists; page copy of 2026-12-18). Installs of 700,000+ from the factory research (API, 2026-12-06).
- Easy WP SMTP: https://wordpress.org/plugins/easy-wp-smtp/ (version 2.16.0, installs, ratings by star, free and Pro features; page copy of 2026-12-19).
- WP Mail Logging: https://wordpress.org/plugins/wp-mail-logging/ (version 1.17.1, installs, ratings by star, description, FAQ and changelog; page copy of 2026-12-17).
- Check & Log Email: https://wordpress.org/plugins/check-email/ (version 2.0.20, installs, ratings by star, features; page copy of 2026-12-16).
- Email Log: https://wordpress.org/plugins/email-log/ (version 2.64, installs, ratings by star, free features and Pro add-ons; page copy of 2026-12-18).
- Low-star review themes and the linked reviews: factory `research/performant-email-log.md` (300 reviews, 2026-12-06; the newest 30 of 203 read 2026-12-17).
- `wp_mail()`: the order of its hooks, the early return after `pre_wp_mail`, the arguments each hook receives, the `embeds` argument from 6.9.0, and that a true return does not mean the email arrived: https://developer.wordpress.org/reference/functions/wp_mail/ (page copy of 2026-12-18) and https://developer.wordpress.org/reference/hooks/wp_mail_succeeded/ (introduced in 5.9.0; page copy of 2026-12-06).
- The password-email filters: https://developer.wordpress.org/reference/hooks/retrieve_password_notification_email/ (since 6.0.0; page copy of 2026-12-16) and https://developer.wordpress.org/reference/hooks/wp_new_user_notification_email/ (since 4.9.0; page copy of 2026-12-06).
- WordPress's personal-data tools (registration filters, the email address as key, paging, the answer's keys): https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-exporter-to-your-plugin/ (page copy of 2026-12-16) and https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-eraser-to-your-plugin/ (read 2026-12-19).
- Google's scope classes for Gmail (`https://mail.google.com/` restricted, `gmail.send` sensitive): https://developers.google.com/workspace/gmail/api/auth/scopes (page copy of 2026-12-19); what restricted-scope verification asks for: https://developers.google.com/identity/protocols/oauth2/production-readiness/restricted-scope-verification (page copy of 2026-12-19); app passwords need 2-Step Verification and are not recommended by Google: https://support.google.com/accounts/answer/185833 (page copy of 2026-12-19).
- Microsoft's timeline for basic sign-in on SMTP in Exchange Online (off by default for existing tenants at the end of December 2026, unavailable by default for new tenants after that, a final removal date to be announced in the second half of 2027): https://techcommunity.microsoft.com/blog/Exchange/updated-exchange-online-smtp-auth-basic-authentication-deprecation-timeline/4489835 (post of 2026-01-27, updated 2026-01-29; read 2026-12-19).
