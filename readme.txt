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

== For developers ==

* Filter `perfmail_record( $record, $args )`: change `recipients`, `subject`, `attachments` or `source` before an email is logged, or return `false` to not log it. `$args` is what WordPress passed to `wp_mail`.
* Action `perfmail_result( $id, $status, $record )`: runs after a `sent` or `failed` result is saved. `$record` is the saved row as an array, without the plain address copy, the message and the header lines.

== Changelog ==

= 0.1.0 =
* In development.
* Background jobs (Action Scheduler when present, otherwise WP-Cron) and an event log of counts only; deactivation stops the jobs, uninstall removes them.
