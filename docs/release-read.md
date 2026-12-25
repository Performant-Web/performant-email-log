# Release read: v0.1 against SPEC

Read on 2026-12-24 at commit `07ad239`, for issue #100.

## What was read

All of `src/` (including `Admin/`, `Core/`, `Jobs/`), `uninstall.php` and `performant-email-log.php`, against SPEC §6 first, then §8 and the parity table in §4. Security pass over every route, form handler and CLI command.

Read directly: `src/Rest.php`, `src/Admin/LogTable.php`, `src/Admin/EmailView.php`, `uninstall.php`, every SQL statement in `src/` (by search, then by reading the ones that build a `WHERE`), every `$_GET`/`$_POST` use, every output call in `EmailView`, the CLI `prune` path. The other files were read for structure and the Must-never lines, less closely.

## Security look

- **Routes.** Eight routes under `performant-email-log/v1`; all use `Rest::can()` (`Screen::capability()`, `manage_options` unless filtered) as the permission callback. WordPress's cookie auth supplies the `wp_rest` nonce. No public route.
- **Input.** `ids` (1 to 50 positive integers), `retention_days` (allow-list), booleans (strict type), `alert_address` and test `to` (`is_email`, 254 characters), `what` (allow-list). Unknown settings keys are ignored. Resend takes no parameters.
- **Forms.** The screen has no `admin-post` or `admin-ajax` handler; saving goes through REST. The only `$_GET` reads are `tab`, `email` and the list filters, each compared to a fixed value or sanitised; the filters are checked against formats.
- **SQL.** Every statement in `src/` goes through `$wpdb->prepare()` with `%i`, `%d` or `%s`. The two dynamic `WHERE` strings (`LogQuery::list()` and `count()`) are built from fixed fragments with placeholders; search text goes through `esc_like()`.
- **Output.** Stored values in `EmailView` and `LogTable` are escaped with `esc_html`/`esc_attr`/`esc_url`. A body appears only in a `<pre>` (escaped) and in an iframe with `sandbox=""` and a CSP prefix.
- **WP-CLI.** `list`, `test`, `prune`, `status`: run by whoever has shell access; numbers and dates are checked (`number()`, `date()`).
- **Multisite.** Not exercised by hand. Covered by `MultisiteTest` (run in the gate).
- **Uninstall.** `uninstall.php` exits unless `WP_UNINSTALL_PLUGIN` is set and checks requirements before loading code.

No security defect was found.

## Must never (SPEC §6)

"Proof" is the test SPEC §12 names for the line. I confirmed each file exists. I did not run them one by one; they run in `bin/check --gate`.

| # | Line | What proves it |
| --- | --- | --- |
| 1 | Stop, delay or change an email | PHPUnit `CaptureFailureTest`, `CaptureTest`, `MailLabTest`; the conflict specs in `tests/e2e/conflict/` |
| 2 | Store content not asked for | PHPUnit `BodyPolicyTest`; `CaptureTest` |
| 3 | Keep the log past its limits | PHPUnit `RetentionTest`; `CapTest` (`test_inserts_keep_the_table_within_the_cap_plus_99`, `test_the_job_trims_to_the_cap`); `LargeLogTest` |
| 4 | Send anything off the site | PHPUnit `NoOutboundTest`; Playwright `org/no-outbound.spec.ts`. By hand: the log screen made no request to another host except core's Gravatar image (which fails offline here and is WordPress's own, not ours) |
| 5 | Email the owner uninvited, or flood them | PHPUnit `AlertsTest` (`test_two_alerts_in_the_ten_to_eleven_example`, `test_a_failed_alert_sets_its_error_and_schedules_nothing`) |
| 6 | Touch mail credentials | PHPUnit `CaptureTest`; read: no code in `src/` reads another plugin's options (search) |
| 7 | Load or run anything from a stored message | PHPUnit `EmailViewTest`; Playwright `preview.spec.ts`; read: `sandbox=""` and CSP in `EmailView` |
| 8 | Show the log to anyone but an administrator | PHPUnit `RestTest`, `StatusRestTest`, `SettingsRestTest`; Playwright `org/security.spec.ts`; read: `Rest::can()` on every route |
| 9 | Say "delivered" | PHPUnit `StringsTest::test_no_translated_string_says_deliver`. By hand: no such word on the screens seen |

## Parity table (SPEC §4), v0.1 rows

| Row | What proves it |
| --- | --- |
| Logs on activation, no configuration | Playwright `fresh-install.spec.ts`; by hand: two emails sent with WP-CLI right after activation appeared |
| Date, receiver, subject | `CaptureTest`, `MessageTest`; seen in the list |
| Header addresses (To, Cc, Bcc, From) | `MessageTest`; seen in the email view (Cc shown) |
| Content, when switched on | `BodyPolicyTest` |
| Attachments, file names only | `MessageTest`, `CaptureTest` |
| Error message with cause and fix | `CausesTest`; seen: "The From address was refused. Use a From address on your own domain…" |
| Resend | `ResendTest`; Playwright `resend.spec.ts` (not repeated by hand: the dev mail lab fails every address, so no row had stored content) |
| Search and filters | `LogTableTest` |
| HTML preview and raw view | `EmailViewTest`; `preview.spec.ts` |
| Remote images blocked in previews | `EmailViewTest`, `preview.spec.ts` |
| Bulk delete | `RestTest`; `log.spec.ts` |
| Automatic deletion, on by default | `RetentionTest`, `PurgeTest` |
| Administrators only, with a capability filter | `LogTableTest::test_capability_is_filterable` |
| UTF-8, long subjects, "Name <address>" | `MessageTest`; seen: a subject with an emoji and 100 repeated characters showed whole in the list and the view |
| A filter before saving; an action when saved | `LogTest` |
| States the delivery limit on the screen | `StatusTest`, `StringsTest` |
| Send a test email | `TestEmailTest`; `test-email.spec.ts` |
| Notification when emails fail | `AlertsTest`; `settings.spec.ts` |
| Which plugin sent the email | `SourceTest` |
| WP-CLI command to prune | `CliTest` |

## Used by hand

Dev site, Chrome through DevTools, admin user. Not a committed script.

Activated (already active); sent two emails with WP-CLI: a plain one to one address and an HTML one with three recipients, a Cc, an emoji and a 100-character-long subject. The dev mail lab refuses every From address, so both logged as failed.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Log tab: status line, first-run card, test email box, filters, list | Seen whole. Red status line with the cause and "Send a test email". The card's two switches, address field, Save and "No thanks" are clear. The list shows time, to ("b@example.com +2"), subject, result, source. | No sideways scroll. The page reads in one column. **The list shows only the time and a ▼ toggle per row; subject, recipient and result are hidden until a row is opened** (issue #101). |
| One email's view | Not screenshotted at this width. | Seen. Subject, time, result with the cause, fix and mailer error, origin, source, From, To, Cc, Bcc all readable; nothing cut off. |
| Settings tab | Not screenshotted at this width. | Seen. Retention select, "Empty the log", message content switch (with the delete button disabled and "No message content is stored"), failure alert, Save, "Keep the log and settings", Copy diagnostics. Nothing cut off. |
| Deactivate | Plugin deactivated with WP-CLI: an email sent while off was not logged (the table still held 2 rows); no cleanup event was scheduled. | n/a |
| Reactivate | Activated again without notice. | n/a |
| Uninstall | Ran `uninstall.php` (not `wp plugin uninstall`, which would delete the plugin files from the dev site): the table and every `perfmail_` option were gone. | n/a |

Slow or moving: one navigation to the email view timed out at 10 seconds on the first load (the next load of the settings tab was fine). I did not reproduce it or time it, so I cannot say it is the plugin. Nothing visibly moved while the pages loaded.

## Visual baselines

Read on 2026-12-25 for issue #112, from the `log-failed` ltr and rtl images that #113 regenerated after the row actions moved to the Subject cell (#103). Both were compared as images with the pair they replaced (the parent of #113's merge). The only pixels that differ are the seven Subject links in each image, sitting about 2 px higher (ltr x 463–535, rtl x 564–635, rows from y 775 to 1096). Header, filters, the table frame, the other columns and the rest of the page are unchanged. The Time column is masked in the baseline, and the row actions are hidden until hover, so neither shows. The dev site had no seeded rows to inspect in the DOM, so the 2 px shift is explained by the row actions being in the Subject cell, not measured. The next nightly's `log-failed` result is the real check; it runs after merge.

## Found

- Issue #101: at phone width the list hides subject, recipient and result behind a per-row toggle, because the time column is the primary one. Filed with Decisions and `ready`. Not fixed here: it moves the row actions and changes the visual snapshots.
- No security defect, no Must-never breach, no PHP notice seen.

## Not checked

- Sending again, bulk delete, the "Empty the log" job, the test email button and a failure alert by hand. The sandbox mail lab fails every address, so no stored-content row existed and no email could succeed. These rest on the PHPUnit and Playwright tests above.
- Multisite by hand, and a network activation.
- The screen at 1280 px for the email view and Settings tab (only the log tab was screenshotted at that width).
- The tests listed were not run one by one; they run in `bin/check --gate`.
- Keyboard and screen-reader use beyond `org/a11y.spec.ts`.
