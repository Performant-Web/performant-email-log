# Rolling back Performant Email Log

This note covers how to go back to an earlier version and what the plugin leaves behind at each step. Checked against `uninstall.php`, `src/Lifecycle.php` (activation, deactivation, uninstall), `src/Core/Jobs.php` and `src/Core/Events.php` at 0.1.0.

## Going back to the previous zip

0.1.0 is the first release, so there is no earlier zip to return to. Until a second version ships, rolling back means taking the plugin off the site:

1. **Deactivate** it on the Plugins screen (or `wp plugin deactivate performant-email-log`). This stops logging and every scheduled job. The log and the settings stay in the database.
2. **Delete** it (or `wp plugin delete performant-email-log`) only if you also want the data gone. Deleting runs `uninstall.php`, described below.

Once a later version exists, keep its zip before you upgrade. Installing an earlier zip over a later one is a downgrade: the stored schema version (`perfmail_db_version`) stays where the newer version left it, so read that version's notes before you go back.

## What deactivating does

- Stops logging: WordPress no longer calls the plugin's mail hooks, so new emails are not recorded. Emails are still sent as usual; the plugin never changes or stops an email.
- Unschedules every job of the plugin: the daily `CleanupJob` (retention), any scheduled `AlertJob`, and any running `PurgeJob`, on Action Scheduler or WP-Cron.
- Clears the due time of a scheduled alert (`alert_due` in `perfmail_state`).
- Keeps everything else: the `perfmail_log` table and all its rows, `perfmail_settings`, `perfmail_state`, the event log and the version option.
- On a multisite network-wide deactivation, the same happens on every site.

## What uninstalling does

Deleting the plugin runs `uninstall.php`, which does nothing unless WordPress says the plugin is being uninstalled.

With **"Keep the log and settings when the plugin is deleted" unticked** (the default), on every site:

- Drops the table `{prefix}perfmail_log` with every row.
- Deletes the options `perfmail_settings` (the settings), `perfmail_events` (the event log), `perfmail_jobs` (job state), `perfmail_state` (counts, the last cleanup and alert state), `perfmail_db_version` and `perfmail_keep_data`.
- Deletes the job lock options `perfmail_joblock_*`.
- Removes the plugin's scheduled jobs, and its Action Scheduler actions, log lines and group `perfmail`.

With **"Keep the log and settings" ticked**, the same happens except that the table `{prefix}perfmail_log`, the option `perfmail_settings` and the event log (`perfmail_events`) stay. The other options and the scheduled jobs are still removed, so a reinstall starts with a fresh state and finds the kept table and settings.

## What is left in the database after each step

| Item | Name | Deactivate | Uninstall, keep ticked | Uninstall, keep unticked |
| --- | --- | --- | --- | --- |
| Log table (one per site) | `{prefix}perfmail_log` | kept | kept | dropped |
| Settings | option `perfmail_settings` | kept | kept | deleted |
| Event log | option `perfmail_events` | kept | kept | deleted |
| State: counts, cleanup and alert times | option `perfmail_state` | kept | deleted | deleted |
| Job state | option `perfmail_jobs` | kept | deleted | deleted |
| Schema version | option `perfmail_db_version` | kept | deleted | deleted |
| Keep switch | option `perfmail_keep_data` | kept | deleted | deleted |
| Job locks | options `perfmail_joblock_*` | kept | deleted | deleted |
| Scheduled jobs | hooks `perfmail_*` and Action Scheduler group `perfmail` | removed | removed | removed |

The keep switch is removed along with the rest, so it must be ticked again before a later uninstall to keep the data.

## Reinstalling after a keep-data uninstall

Activation creates the table if it is missing and keeps any rows already in it (`dbDelta` is safe to repeat), sets the schema version again, and schedules the daily cleanup. The kept settings and the kept rows come back with the plugin.
