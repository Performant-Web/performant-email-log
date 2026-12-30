=== Performant Email Log ===
Contributors: performantweb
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

= Can editors or shop managers see the log? =

No. Only administrators (the `manage_options` capability) see the log, because it holds the address of everyone the site writes to. There is no setting for it. A developer can change the capability with the filter `perfmail_capability` (for example to `manage_woocommerce`); whoever has that capability then gets the whole screen: the log, the email view, the CSV export, the settings, Send again and Empty the log.

== For developers ==

* Filter `perfmail_capability`: the capability needed for the screen, the REST routes and the CSV export (`manage_options` by default).
* Filter `perfmail_record( $record, $args )`: change `recipients`, `subject`, `attachments` or `source` before an email is logged, or return `false` to not log it. `$args` is what WordPress passed to `wp_mail`.
* Filter `perfmail_max_rows`: the most rows the log keeps (10,000 by default; a value under 100 counts as 100).
* Filter `perfmail_store_body( $store, $args )`: return `false` to not store the content of one email while "Keep message content" is on. `$args` is what WordPress passed to `wp_mail`.
* Action `perfmail_result( $id, $status, $record )`: runs after a `sent` or `failed` result is saved. `$record` is the saved row as an array, without the plain address copy, the message and the header lines.

== Changelog ==

= 0.1.0 =
* First release. Logs every email the site sends, with when it was sent, to whom, its subject, its result and, when it failed, the mailer's error.
* A failed email shows its cause and a fix beside the mailer's error, word for word: in the list, in the email view and in the red status header at the top of the screen.
* The status header says how many emails failed in the last 24 hours, and shows a note when the last email could not be logged or another plugin replaces WordPress's mail function.
* Send a test email from the Log tab to an address you choose, and see at once whether WordPress handed it to the mailer.
* Send again: an email whose message content was stored whole, with no attachments and 50 recipients at most, can be sent once more to the same recipients. You confirm first, and every address is named. The new email is linked to the original.
* Email alert, off until you switch it on ("Email me when an email fails" on the Settings tab): at most one email an hour, listing the newest failures with their cause. It never names a recipient.
* Message content is not stored unless you switch on "Keep message content" (off by default). Password-reset and new-user emails are never stored. Stored content is cut at 100 KB of body and 4,000 bytes of header lines.
* Old emails are deleted automatically after 7, 30, 90 or 365 days (30 by default). The log keeps at most 10,000 emails, and the oldest go first.
* Settings tab: "Delete stored messages" removes stored content and keeps each row. "Empty the log" deletes every row. Both ask first, run in the background with progress, and can be cancelled.
* Search, filters, and a view of each email. The view's HTML preview loads nothing and runs no script.
* Export to CSV: the emails the Log tab's filters select, newest 10,000, without message content.
* Tools → Export Personal Data and Tools → Erase Personal Data cover the logged emails.
* WP-CLI commands: `wp performant-email-log list`, `test`, `prune` and `status`.
* Copy diagnostics: a block to paste into a support request, at the foot of both tabs and in Tools → Site Health → Info. It holds versions, plugin and theme names, counts and settings, never an address, subject, message text or error text.
* "Keep the log and settings when the plugin is deleted" at the foot of both tabs: off, so deleting the plugin removes everything unless you tick it.
* On a phone, a collapsed row in the Log list shows its checkbox and subject; "Show more details" shows the time and recipients.
