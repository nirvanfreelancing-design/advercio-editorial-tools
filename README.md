# Advercio Editorial Tools

Newsroom management and editorial workflow for WordPress: reporter profiles, assignments, review and approval, revision requests, an editorial calendar, notifications, an audit log, corrections and reports.

- **Developer:** Advercio
- **Requires:** WordPress 6.4+, PHP 8.2+
- **Tested with:** WordPress 6.4.15 and 6.9.4, MariaDB 10.11 and SQLite, PHP 8.3; CI adds PHP 8.2/8.4 and MySQL 8.0 (see [Testing](#testing))
- **Licence:** GPL-2.0-or-later
- **Text domain:** `advercio-editorial-tools` · **Namespace:** `Advercio\EditorialTools`

The plugin is fully independent. It does not require, extend or modify any other Advercio product or third-party plugin.

---

## Contents

1. [Installation](#installation)
2. [Features](#features)
3. [Roles and capabilities](#roles-and-capabilities)
4. [How the workflow uses WordPress statuses](#how-the-workflow-uses-wordpress-statuses)
5. [Data model](#data-model)
6. [Data retention, upgrades and uninstall](#data-retention-upgrades-and-uninstall)
7. [Updates from GitHub](#updates-from-github)
8. [REST API](#rest-api)
9. [Hooks for developers](#hooks-for-developers)
10. [Theme functions and shortcodes](#theme-functions-and-shortcodes)
11. [Security](#security)
12. [Testing](#testing)
13. [Building a release](#building-a-release)

---

## Installation

1. Download `advercio-editorial-tools.zip` from the [GitHub releases](https://github.com/nirvanfreelancing-design/advercio-editorial-tools/releases). Use the release asset, not the "Source code" archive: the source archive has no `vendor/` folder and cannot update itself.
2. In WordPress go to **Plugins → Add New → Upload Plugin**, choose the ZIP and activate it.
3. Open **Editorial → Settings** to configure:
   - post types
   - the review requirement
   - notifications
   - roles
   - privacy and retention
4. Create reporter profiles under **Editorial → Reporters**. Link each profile to a WordPress user so assignments and notifications reach them.

When activated, the plugin:
- creates seven custom tables;
- creates two roles, **Managing Editor** and **Reporter**;
- grants plugin capabilities to the existing core roles;
- schedules two cron events, hourly reminders and daily clean-up.

It changes no existing posts.

## Features

| Module | What it does |
|---|---|
| **Dashboard** | Eight live counts: assigned articles, drafts, pending review, revision requested, approved, scheduled, published, overdue assignments. It also shows the user's own assignments, pending reviews, recent articles and upcoming deadlines. Filters: date range, author, reporter, editor, category, status. Reporters see only their own work. |
| **Reporters** | A private custom post type (`aet_reporter`) for profiles. Fields: photo, designation, department, bio, email, phone, social links, experience and coverage areas, linked WordPress user, and public/private visibility. Email and phone are visible and editable only with `aet_view_private_contact`, and the phone number is never shown publicly. Public profile pages list the reporter's published articles. Private profiles return 404. |
| **Assignments** | Each assignment holds a title, brief, instructions, reporter, editor, category, deadline (entered in site time, stored in UTC), word count, priority, reference links, attachments and progress. Statuses: Assigned → Accepted / Declined → In Progress → Submitted → Under Review → Revision Required → Completed / Cancelled. Reporters and editors have separate transition rules. Notes can be shared or private, and an article draft can be started straight from the assignment. |
| **Review workflow** | Editorial states: Draft, Submitted, Under Review, Revision Required, Rejected, Approved, Scheduled, Published. Editors can assign a reviewer, start a review, comment, approve, reject (a reason is required by default), request revisions and schedule. When review is required, publishing without approval is blocked on the server for every route: the classic editor, the block editor/REST API, Quick Edit, XML-RPC and code. |
| **Revisions** | Revision requests carry a summary, instructions and a deadline. The reporter responds and can resubmit in the same step. Each request has a status (open, responded, resolved, cancelled), and the full history appears as a timeline alongside core post revisions. |
| **Calendar** | Month, week, day and list views. Shows scheduled, published and pending articles plus assignment and revision deadlines. Filters: reporter, editor, category. Drag and drop moves an item to another day and keeps its time of day; articles are rescheduled through WordPress's own scheduled publishing. All times are in the site time zone. |
| **Notifications** | An in-dashboard inbox and unread badge, plus optional email through `wp_mail()`. Covers 13 events, with per-user email preferences. Duplicates are suppressed for 12 hours, and the person who acted is never notified about their own action. |
| **Audit log** | Append-only record of who did what, to what and when, with field-level changes. Passwords, tokens, nonces, emails and phone numbers are stripped before storage, and IP addresses are never recorded. |
| **Corrections** | Records corrections on published articles. Each has a reason (factual, name, quote, figure, attribution, image, update, clarification, other), a description, and an optional public notice shown above or below the article. Can optionally update the "modified" date. |
| **Reports** | Articles by author, by reporter and by reviewing editor; pending reviews; overdue assignments; revision requests; publication activity; and an editorial activity summary. Can be filtered and exported to CSV (a separate capability, with formula-injection protection; every export is logged). The activity summary is deliberately **unranked**: story counts are not a measure of journalistic quality. |
| **Settings** | Workflow, assignments, reminders, notifications, roles (capability matrix), corrections, calendar, reports, privacy and data retention. Built on the WordPress Settings API. |

## Roles and capabilities

The plugin uses its own primitive capabilities (prefix `aet_`), granted to roles through a matrix you can edit under **Editorial → Settings → Roles**.

| Role | Default access |
|---|---|
| Administrator | Everything, including `aet_manage_settings` (only administrators can hold this one) |
| Managing Editor *(new role, based on Editor)* | All editorial capabilities except settings |
| Editor | Assignments (all), review, approve, schedule, calendar, corrections, reports, private notes |
| Reporter *(new role: can write and upload, cannot publish)* | Own assignments, submit articles, calendar |
| Author | Same as Reporter |
| Contributor | Own assignments, submit articles |

Per-object checks are mapped meta capabilities:

| Meta capability | Rule |
|---|---|
| `aet_view_assignment`, `aet_edit_assignment`, `aet_work_assignment` | Only the assignee may accept or progress an assignment. A creator or assignee may view it. Viewing anyone else's requires `aet_view_all_assignments`. |
| `aet_submit_post`, `aet_review_post`, `aet_approve_post`, `aet_schedule_post`, `aet_correct_post` | The plugin capability **and** WordPress's own `edit_post` (plus `publish_post` for scheduling). |

The optional **Prevent self-approval** setting stops an editor approving their own article. Administrators are exempt.

**Capability safety.** The plugin records every capability it grants in a ledger (option `aet_granted_caps`). When the matrix changes, or on uninstall, it revokes only capabilities from that ledger. A capability you granted by hand, or that another plugin granted, is never removed.

## How the workflow uses WordPress statuses

The plugin adds **no custom post statuses**, so themes, feeds, sitemaps and other plugins keep working. The editorial state is stored in post meta (`_aet_state`) alongside the core status:

| Editorial state | WordPress status |
|---|---|
| Draft, Revision Required, Rejected | `draft` |
| Submitted, Under Review, Approved | `pending` |
| Scheduled | `future` |
| Published | `publish` |

When *Require editorial approval* is on:
- A user who cannot approve and tries to publish or schedule gets the article held as `pending`. It is recorded as a submission and a notice explains why.
- A user who can approve and publishes directly is recorded as an implicit approval in the audit log.
- Changes to articles that are already published are never blocked.

## Data model

Editorial records live in custom tables. They need ordered, filtered and joined queries that post meta cannot serve efficiently. All dates are stored in UTC and shown in the site time zone.

| Table (`{prefix}aet_…`) | Contents |
|---|---|
| `assignments` | Assignments and their status |
| `notes` | Shared and private notes on assignments and articles |
| `reviews` | Review rounds and decisions |
| `revision_requests` | Revision requests and responses |
| `activity` | Audit log |
| `corrections` | Correction history |
| `notifications` | In-dashboard notifications |

Plugin post meta is prefixed `_aet_`:
- `_aet_state`, the editorial state
- `_aet_reporter_id`, the credited reporter profile
- `_aet_assignment_id`, the linked assignment
- profile fields

Options:
- `aet_settings`
- `aet_db_version`
- `aet_granted_caps`
- `aet_activated_at`

## Data retention, upgrades and uninstall

- **Upgrades never delete data.** Each schema version is an additive, idempotent migration run through `dbDelta()`. The installed version is tracked in `aet_db_version`. Pending migrations run automatically on the first request after an update, in order. If one fails, the version stays at the last successful step and is retried. No migration contains `DROP`, `TRUNCATE` or `DELETE` (a unit test enforces this).
- **Deactivation** only clears the plugin's cron events. All data, roles and capabilities stay.
- **Uninstall (Plugins → Delete)** keeps all data by default. Data is removed only if an administrator first enables **Settings → Privacy & data retention → Delete all plugin data when the plugin is deleted**. In that case the plugin:
  - drops the seven tables;
  - deletes reporter profiles, the plugin's post meta and user meta, its options and transients;
  - revokes only ledger-recorded capabilities;
  - removes the two custom roles, moving their users to Editor (Managing Editors) or Contributor (Reporters).

  Articles, users and core data are never deleted. On multisite this runs for every site.
- **Retention.** The audit log is kept forever unless you set a retention period. Read notifications are purged after 90 days by default. Both are configurable, and the purge runs daily.

## Updates from GitHub

Updates are delivered with [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) (bundled in `vendor/`). The plugin checks this repository's **GitHub releases** and installs the attached `advercio-editorial-tools.zip`, so updates appear on the normal **Dashboard → Updates** screen.

- Public repository: nothing to configure.
- Private repository: add a read-only, fine-grained token to `wp-config.php`. Never put it in plugin code or commit it:

  ```php
  define( 'AET_GITHUB_TOKEN', 'github_pat_…' );
  ```

- Forks can redirect updates with the `aet_update_repository` filter and change the branch with `aet_update_branch`.

## REST API

Namespace: `advercio-editorial/v1`. Every route requires a logged-in user with the stated capability, and services repeat the per-object checks. Responses never include private reporter contact fields.

| Method | Route | Capability |
|---|---|---|
| GET, POST | `/assignments` | view / create assignments |
| GET, PUT/PATCH | `/assignments/{id}` | view (edit checked per object) |
| POST | `/assignments/{id}/status`, `/progress`, `/notes`, `/article` | view; `aet_work_assignment` or `aet_edit_assignment` per object |
| GET | `/assignments/{id}/notes` | view |
| POST | `/articles/{id}/submit` | `aet_submit_articles` |
| POST | `/articles/{id}/reviewer`, `/start-review`, `/revisions` | `aet_review_articles` |
| POST | `/articles/{id}/approve`, `/reject` | `aet_approve_articles` |
| POST | `/articles/{id}/schedule` | `aet_schedule_articles` |
| POST | `/articles/{id}/comments` | dashboard; plus `aet_review_post` or `aet_submit_post` per object (private notes need `aet_view_private_notes`) |
| GET | `/articles/{id}/timeline`, `/corrections` | dashboard, plus `edit_post` per object |
| POST | `/articles/{id}/corrections` | `aet_manage_corrections` |
| POST | `/revisions/{id}/respond` | the user the request was sent to, or anyone who may submit and edit that article |
| POST | `/revisions/{id}/resolve`, `/cancel` | `aet_review_articles` |
| GET | `/calendar?from=Y-m-d&to=Y-m-d` | `aet_view_calendar` |
| POST | `/calendar/move` | calendar; the move is then checked by the scheduling or assignment service for that item |
| GET, POST | `/notifications`, `/notifications/read` | dashboard (own notifications only) |
| GET | `/reporters` | dashboard |

## Hooks for developers

**Actions**

| Hook | Arguments |
|---|---|
| `aet_loaded` | — |
| `aet_assignment_created` | `$id, $assignment` |
| `aet_assignment_updated` | `$id, $assignment, $changes` |
| `aet_assignment_status_changed` | `$id, $new_status, $old_status` |
| `aet_article_submitted` | `$post_id, $round` |
| `aet_article_approved` | `$post_id` |
| `aet_revision_requested` | `$request_id, $post_id` |
| `aet_correction_recorded` | `$correction_id, $post_id` |
| `aet_activity_logged` | `$action, $row` |
| `aet_reporter_profile_before`, `aet_reporter_profile_after` | `$profile` (public profile data array) |

**Filters**

| Hook | Purpose |
|---|---|
| `aet_notification_recipients` | Change who receives a notification |
| `aet_notification_email` | Change an email (to, subject, message, headers) before `wp_mail()` |
| `aet_correction_notice_html` | Change the public correction notice markup |
| `aet_reporter_profile_html` | Change the public profile markup |
| `aet_reporter_profile_article_count` | Number of articles listed on a profile |
| `aet_auto_profile_content` | Disable the automatic profile content on reporter pages |
| `aet_reporter_slug` | URL base for reporter pages (default `reporter`) |
| `aet_enqueue_public_css` | Disable the plugin's front-end stylesheet |
| `aet_update_repository`, `aet_update_branch` | Update source |

## Theme functions and shortcodes

```php
aet_get_article_reporter( $post_id );   // ?array — public profile data for the credited reporter
aet_the_reporter_profile( $reporter_id );
aet_get_editorial_state( $post_id );    // e.g. 'approved'
aet_get_public_corrections( $post_id ); // array of public corrections
```

- `[aet_reporter id="123"]`: a reporter profile card.
- `[aet_byline]`: the current article's reporter byline.

## Security

- Every form uses a nonce, and every state change checks a capability.
- Every REST route has a `permission_callback`, and services repeat the per-object checks.
- All SQL against custom tables uses `$wpdb->prepare()`. Table names come only from `$wpdb->prefix`.
- Input is sanitised and validated by type and against allow-lists; output is escaped at render time.
- Redirects use `wp_safe_redirect()`.
- CSV cells starting with `= + - @`, tab or CR are neutralised.
- No credentials, IP addresses or contact details are written to the audit log.
- The plugin never contacts third-party services. The only outbound request is the update check to GitHub.

## Testing

There are two separate layers. They test different things and are reported separately.

### 1. Isolated unit tests (no WordPress)

`tests/Unit` runs with [Brain Monkey](https://giuseppe-mazzapica.gitbook.io/brain-monkey/), with WordPress functions stubbed. They cover the pure logic:
- capability matrix and ledger planning
- the publication-gate decision table
- workflow and assignment state machines
- overdue detection
- the migration plan and schema (including "no destructive SQL")
- settings sanitisation
- time-zone conversion, including DST
- CSV injection protection and audit-log redaction
- REST route permissions

```bash
composer install
composer run lint      # php -l on every file
composer run phpcs     # WordPress Coding Standards + PHPCompatibilityWP (PHP 8.2+)
composer run phpstan   # PHPStan level 5 with WordPress extension
composer run test      # PHPUnit unit suite
```

### 2. WordPress integration smoke test (real WordPress)

`tests/Integration/smoke-test.php` loads a **real WordPress install** with the plugin and exercises it end to end:
- activation, tables and roles;
- the assignment lifecycle;
- the publication gate blocking a reporter;
- review, revision, resubmission, approval, scheduling and calendar drag-and-drop;
- publishing and a public correction notice;
- REST permission responses (401/403);
- every report and the audit log contents;
- a settings capability round-trip;
- deactivation, then uninstall both with and without data deletion.

It creates and deletes data, so it refuses to run unless `AET_SMOKE_DISPOSABLE=1` is set. Only point it at a throwaway site:

```bash
bin/setup-test-wordpress.sh /tmp/aet-wp "$PWD"     # disposable WordPress on SQLite
AET_SMOKE_DISPOSABLE=1 php tests/Integration/smoke-test.php /tmp/aet-wp

# or against a throwaway MySQL/MariaDB database (it is emptied first)
TEST_DB=mysql TEST_DB_NAME=aet_test TEST_DB_USER=… TEST_DB_PASSWORD=… WP_VERSION=6.4.15 \
  bin/setup-test-wordpress.sh /tmp/aet-wp "$PWD"
```

The GitHub Actions workflow (`.github/workflows/tests.yml`) runs:
- the quality checks on PHP 8.2, 8.3 and 8.4;
- then the integration smoke test on WordPress 6.4.15 and 6.9.4, with MySQL 8.0 and SQLite. Those jobs fail if the plugin writes anything to `debug.log`.

The smoke test also checks outgoing email: it captures `wp_mail()` through `pre_wp_mail`, so nothing is sent. Before a production rollout, also follow [`docs/STAGING-CHECKLIST.md`](docs/STAGING-CHECKLIST.md) on a staging copy of your real site, with MySQL or MariaDB, your theme and your plugins.

## Building a release

```bash
bin/build-zip.sh   # → dist/advercio-editorial-tools.zip (runtime deps only)
php bin/make-pot.php   # refresh languages/advercio-editorial-tools.pot
```

Release process (maintainers):
1. Bump the version in the plugin header, `const VERSION` and `readme.txt` "Stable tag".
2. Update `CHANGELOG.md`.
3. Tag `vX.Y.Z` and publish a GitHub release.

`.github/workflows/release.yml` checks that the three version numbers match the tag, builds the ZIP and attaches it to the release.
