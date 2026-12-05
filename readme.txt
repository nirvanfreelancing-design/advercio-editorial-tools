=== Advercio Editorial Tools ===
Contributors: advercio
Tags: newsroom, editorial workflow, assignments, editorial calendar, corrections
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Newsroom management and editorial workflow: reporters, assignments, review and approval, revisions, calendar, notifications, audit log, corrections and reports.

== Description ==

Advercio Editorial Tools gives a newsroom one place to plan, assign, review, schedule and correct its journalism inside WordPress.

* **Editorial dashboard** with live counts and filters. Reporters see only their own work.
* **Reporter profiles**, with private contact details visible only to authorised staff and optional public profile pages.
* **Assignments** with deadlines in the site time zone, priorities, briefs, reference links, attachments, progress and notes. Statuses run from Assigned to Completed.
* **Review and approval workflow** built on standard WordPress statuses. When approval is required, unapproved articles cannot be published from any editor or API.
* **Revision requests** with deadlines and responses, shown as a timeline.
* **Editorial calendar** with month, week, day and list views and drag-and-drop rescheduling.
* **Notifications** in the dashboard and by email, with per-user preferences.
* **Audit log** of editorial actions. It contains no credentials, IP addresses or contact details.
* **Correction history**, with optional public correction notices on articles.
* **Reports** with CSV export, permission-checked and logged. There are no rankings or scores.
* **Capability-based roles**: Administrator, Managing Editor, Editor, Reporter, Contributor, configurable from Settings.

The plugin is self-contained: it does not require any other plugin or contact third-party services. The only outbound request is the update check against the plugin's GitHub releases.

== Installation ==

1. Upload `advercio-editorial-tools.zip` from the GitHub release via Plugins → Add New → Upload Plugin, then activate it.
2. Go to Editorial → Settings and review the workflow, roles, notification and privacy settings.
3. Create reporter profiles under Editorial → Reporters and link them to WordPress users.

== Frequently Asked Questions ==

= Does it add custom post statuses? =

No. The editorial state is stored in post meta alongside the normal draft, pending, future and publish statuses, so themes and other plugins keep working.

= What happens to my data if I deactivate or delete the plugin? =

Deactivating keeps everything. Deleting the plugin also keeps everything unless an administrator has turned on "Delete all plugin data when the plugin is deleted" under Settings → Privacy & data retention. Even then, articles and users are never deleted.

= Can editors still publish directly? =

Yes. Users allowed to approve can publish directly, and the plugin records that as an approval. Users who are not allowed to approve have the article held for review.

= How do updates work? =

The plugin checks its GitHub releases and offers updates on the normal Updates screen. For a private repository, define `AET_GITHUB_TOKEN` in wp-config.php.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
