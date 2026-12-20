=== Performant Email Log ===
Tags: email log, mail log, email logging, wp mail, failed emails
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Logs every email your site sends and shows which ones failed, and why. Message content is kept only if you switch it on.

== Description ==

Performant Email Log is in development and not yet released.

== Frequently Asked Questions ==

= "Could not instantiate mail function." =

PHP's mail() function could not be started. This server can't send email by itself. Ask your host to enable it, or set up a mail plugin that sends through a mail service.

= "SMTP Error: Could not connect to SMTP host." =

The site could not connect to the mail server, or the connection timed out. Check the server name and port in your mail plugin. Some hosts block outgoing mail ports: ask yours. The same applies to "SMTP connect() failed."

= "SMTP Error: Could not authenticate." =

The mail server rejected the user name or password. Check them in your mail plugin. Gmail and Microsoft accounts may need an app password or a sign-in connection.

= "The following From address failed:" =

The From address is invalid or was rejected. Use a From address on your own domain that your mail service allows. "Invalid address: (From)" means the same.

= "SMTP Error: The following recipients failed:" =

An address is invalid, was rejected, or no recipient was given ("Invalid address:", "You must provide at least one recipient email address."). Check the address. The email was not sent to anyone.

== For developers ==

* Filter `perfmail_record( $record, $args )`: change `recipients`, `subject`, `attachments` or `source` before an email is logged, or return `false` to not log it. `$args` is what WordPress passed to `wp_mail`.
* Filter `perfmail_max_rows`: the most rows the log keeps (10,000 by default; a value under 100 counts as 100).
* Filter `perfmail_store_body( $store, $args )`: return `false` to not store the content of one email while "Keep message content" is on. `$args` is what WordPress passed to `wp_mail`.
* Action `perfmail_result( $id, $status, $record )`: runs after a `sent` or `failed` result is saved. `$record` is the saved row as an array, without the plain address copy, the message and the header lines.

== Changelog ==

= 0.1.0 =
* In development.
* At the foot of both tabs: "Keep the log and settings when the plugin is deleted" (off; deleting the plugin removes everything unless you tick it), and a Copy diagnostics block for support, also shown in Tools → Site Health → Info. The block lists versions, active plugins and theme, counts, switches and job state; it never holds an address, a subject, message text or an error text.
* WP-CLI: `wp performant-email-log list` (filters, `--limit`, `--format=table|json|csv`), `test <address>`, `prune [--days=<n>] [--all]` and `status`. Exit codes: 0 finished, 1 stopped on an error, 2 a value refused.
* Failure alert by email, off until you switch it on ("Email me when an email fails" on the Settings tab, with the address to send it to): while it is on, failed emails send one plain-text alert to the address you set, at most one an hour, listing the 10 newest failures with their cause, and never naming a recipient. A failed alert is shown, never alerted about. Deactivating stops a scheduled alert. When the alert itself can't be sent, the status header says so; switching the alert off clears that note.
* A card at the top of the Log tab, shown until you answer it, offers "Keep message content" and the failure alert, both unticked: Save or No thanks.
* Send again: a logged email whose message content was stored whole, with no attachments and 50 recipients at most, can be sent once more to the same To, Cc and Bcc recipients, after a confirmation that names every address. The new email is logged as "Sent again" with a link to the original; when an email can't be sent again, its view says why.
* Send a test email from the Log tab to an address you choose, and see at once whether WordPress handed it to the mailer, with the cause and fix when it failed.
* A failed email shows its cause and a fix beside the mailer's error, word for word: in the list, in the email view and in the red status header.
* The status header shows notes under its main line: when the last email could not be logged, and when another plugin replaces WordPress's mail function. A green or grey header with a note turns amber.
* The email view: one logged email with every stored field and a sandboxed HTML preview that makes no request and runs no script.
* Background jobs (Action Scheduler when present, otherwise WP-Cron) and an event log of counts only; deactivation stops the jobs, uninstall removes them.
* Retention: logged emails older than the Settings tab's "Keep logged emails for" (7, 30, 90 or 365 days; 30 by default) are deleted once a day, and the log keeps at most 10,000 emails, oldest deleted first.
* Settings tab: "Empty the log" and "Delete stored messages", each after a confirmation that names the number of emails, run in the background 500 rows at a time with progress and a Cancel button.
* Message content: "Keep message content" on the Settings tab (off by default) stores each email's body and header lines, up to 100 KB of the body and 4,000 bytes of header lines. WordPress's password-reset and new-user emails are never stored. Switching it off stops storing; content already stored stays until deleted.
* Privacy: Tools → Export Personal Data and Erase Personal Data cover the log. Export lists each logged email sent to the address (time, subject, result, To, Cc or Bcc), with the message only when that address was its sole recipient; erase deletes every logged email that names the address. Suggested privacy-policy text says what is logged, for how long, and that nothing leaves the site.
