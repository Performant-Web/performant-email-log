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

Performant Email Log keeps a record of every email your WordPress site sends, and shows which ones failed and why.

Site owners use it to see what was sent today, what failed and why, and to be told by email when something fails. Developers and agencies use it to find out whether an email was sent at all, which plugin sent it, and what the mail server answered: one row for each email, with its source and the mailer's error.

Each logged email shows when it was sent, to whom, its subject, its result and, when it failed, the mailer's error. A failure is shown with a cause and a fix beside the error message.

What version 0.1 does:

* Logs every email the site sends, up to 10,000 emails and 30 days by default.
* Shows failed emails with a cause and a fix.
* Keeps message content, only when you switch "Keep message content" on.
* Search, filters, a view of each email, and delete.
* Exports the listed emails to a CSV file (newest 10,000, no message content).
* Sends a test email from the Log tab to an address you choose.
* Sends a logged email again, when its content was stored whole and it had no attachments and 50 recipients at most. You confirm first, and the recipients are named.
* Emails you a failure alert, only when you switch it on.
* Deletes old emails automatically, caps the number of logged emails, and has "Empty the log".
* Works with WordPress's personal-data export and erase tools.
* Has WP-CLI commands, and a Copy diagnostics block for support.

What it does not do:

* It does not send email and does not replace a mail plugin. It records what WordPress sends through whatever the site already uses, and stores no mail server password.
* It does not check that an email arrived. It records only that the mailer accepted the email.
* It does not try failed emails again automatically.

== Privacy ==

For each logged email the plugin stores when it was sent, the recipients' addresses (To, Cc and Bcc), the subject, the From address, the names of any attachment files, the result and the mailer's error when it failed.

With "Keep message content" on, it also stores the body and the header lines of each email. These can hold anything the site wrote to that person. The plugin stores no user ID and no name except inside those stored header lines, and no IP address.

Logged emails are deleted once they are older than the number of days you choose on the Settings tab (7, 30, 90 or 365; 30 by default). The log keeps at most 10,000 emails, and the oldest are deleted first. "Delete stored messages" removes stored content and keeps the rest of each row.

Nothing leaves the site. The plugin sends no data to its authors or to any other service.

Tools → Export Personal Data and Tools → Erase Personal Data cover the log. Each finds the logged emails that name an email address. The export includes a message only when that address was its only recipient.

== External services ==

This plugin connects to no external service. It makes no HTTP request, loads nothing from another host, and sends nothing to its authors.

It creates three emails itself, all through the site's own mailer:

* The test email, when you press "Send test email": to the address you typed.
* A repeat of a logged email, when you press "Send again" and confirm it: to that email's original To, Cc and Bcc recipients.
* The failure alert, only while "Email me when an email fails" is on: to the address you set, at most one an hour.

== Frequently Asked Questions ==

= Does it work with my mail plugin? =

Yes. In each plugin's default setup, with no mail service connected, a test email was logged once, and we did not change or stop it:

* WP Mail SMTP (4.11.0): every email is logged with its result (Sent, or Failed with the mailer's error).
* FluentSMTP (2.6.0): every email is logged with its result.
* Easy WP SMTP (2.16.0): every email is logged with its result (Sent, or Failed with the mailer's error).
* GoSMTP (1.2.6): every email is logged with its result.
* Post SMTP (4.0.4): every email is logged with its result, but Post SMTP sends without WordPress's mailer, so whether an email was plain text or HTML is not recorded, and its emails can't be sent again unless they carried a Content-Type header line.

With none of them was the test email left as "No result" or unlogged.

None of the first four adds a reason against sending an email again. The usual limits still apply: content stored whole, no attachments, 50 recipients at most.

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
* FAQ: "Does it work with my mail plugin?" gives the tested result with WP Mail SMTP, FluentSMTP, Easy WP SMTP, GoSMTP and Post SMTP.
* At the foot of both tabs: "Keep the log and settings when the plugin is deleted" (off; deleting the plugin removes everything unless you tick it), and a Copy diagnostics block for support, also shown in Tools → Site Health → Info. The block lists versions, active plugins and theme, counts, switches and job state; it never holds an address, a subject, message text or an error text.
* WP-CLI: `wp performant-email-log list` (filters, `--limit`, `--format=table|json|csv`), `test <address>`, `prune [--days=<n>] [--all]` and `status`. Exit codes: 0 finished, 1 stopped on an error, 2 a value refused.
* Failure alert by email, off until you switch it on ("Email me when an email fails" on the Settings tab, with the address to send it to): while it is on, failed emails send one plain-text alert to the address you set, at most one an hour, listing the 10 newest failures with their cause, and never naming a recipient. A failed alert is shown, never alerted about. Deactivating stops a scheduled alert. When the alert itself can't be sent, the status header says so; switching the alert off clears that note.
* A card at the top of the Log tab, shown until you answer it, offers "Keep message content" and the failure alert, both unticked: Save or No thanks.
* Send again: a logged email whose message content was stored whole, with no attachments and 50 recipients at most, can be sent once more to the same To, Cc and Bcc recipients, after a confirmation that names every address. The new email is logged as "Sent again" with a link to the original; when an email can't be sent again, its view says why.
* Send a test email from the Log tab to an address you choose, and see at once whether WordPress handed it to the mailer, with the cause and fix when it failed.
* A failed email shows its cause and a fix beside the mailer's error, word for word: in the list, in the email view and in the red status header.
* On a phone (390 px wide), a collapsed row in the Log list shows its checkbox and Subject only; "Show more details" shows Time and To with their labels.
* The status header shows notes under its main line: when the last email could not be logged, and when another plugin replaces WordPress's mail function. A green or grey header with a note turns amber.
* The email view: one logged email with every stored field and a sandboxed HTML preview that makes no request and runs no script.
* Background jobs (Action Scheduler when present, otherwise WP-Cron) and an event log of counts only; deactivation stops the jobs, uninstall removes them.
* Retention: logged emails older than the Settings tab's "Keep logged emails for" (7, 30, 90 or 365 days; 30 by default) are deleted once a day, and the log keeps at most 10,000 emails, oldest deleted first.
* Settings tab: "Empty the log" and "Delete stored messages", each after a confirmation that names the number of emails, run in the background 500 rows at a time with progress and a Cancel button.
* Message content: "Keep message content" on the Settings tab (off by default) stores each email's body and header lines, up to 100 KB of the body and 4,000 bytes of header lines. WordPress's password-reset and new-user emails are never stored. Switching it off stops storing; content already stored stays until deleted.
* Privacy: Tools → Export Personal Data and Erase Personal Data cover the log. Export lists each logged email sent to the address (time, subject, result, To, Cc or Bcc), with the message only when that address was its sole recipient; erase deletes every logged email that names the address. Suggested privacy-policy text says what is logged, for how long, and that nothing leaves the site.
