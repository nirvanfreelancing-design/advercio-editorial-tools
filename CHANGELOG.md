# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.0] — 2026-12-05

### Added
- Editorial dashboard with eight live statistics, role-aware sections and filters.
- Reporter profiles (`aet_reporter` post type):
  - private contact fields and a linked user;
  - public/private visibility;
  - public profile pages, `[aet_reporter]` and `[aet_byline]` shortcodes, and theme functions.
- Assignments:
  - nine statuses, with separate transition rules for reporters and editors;
  - priorities, deadlines (stored in UTC), word counts, reference links, attachments and progress;
  - shared and private notes, and starting a linked draft from an assignment.
- Review workflow on top of core statuses:
  - submit, reviewer assignment, review, comment, approve, reject (with a reason), request revision, schedule;
  - a server-side publication gate covering the classic editor, block editor/REST, Quick Edit, XML-RPC and programmatic updates.
- Revision requests with deadlines, responses, resubmission and a revision timeline.
- Editorial calendar:
  - month, week, day and list views, with filters;
  - drag-and-drop rescheduling that keeps the time of day, in the site time zone.
- Notifications:
  - in-dashboard inbox and email (`wp_mail`);
  - per-user preferences and 12-hour deduplication;
  - deadline reminders and overdue alerts via WP-Cron.
- Audit log with field-level changes and automatic redaction of sensitive keys.
- Correction history, with optional public notices and an optional modified-date update.
- Eight reports with CSV export, permission-checked, logged and protected against formula injection. The activity summary is deliberately unranked.
- Capabilities:
  - capability matrix with Managing Editor and Reporter roles;
  - a ledger that ensures only plugin-granted capabilities are ever revoked.
- Settings API page covering workflow, assignments, reminders, notifications, roles, corrections, calendar, reports, privacy and data retention.
- REST API (`advercio-editorial/v1`) sharing the same service layer as the admin screens.
- Versioned, additive database migrations, and a data-preserving uninstall (opt-in deletion, multisite-aware).
- GitHub release updates via Plugin Update Checker, with an optional `AET_GITHUB_TOKEN` read from `wp-config.php`.
- Tooling:
  - PHPUnit unit tests (Brain Monkey);
  - WordPress integration smoke test (SQLite);
  - PHPCS (WordPress Coding Standards + PHPCompatibilityWP) and PHPStan level 5;
  - GitHub Actions for tests and releases, a release ZIP builder and a POT generator.

[Unreleased]: https://github.com/nirvanfreelancing-design/advercio-editorial-tools/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/nirvanfreelancing-design/advercio-editorial-tools/releases/tag/v1.0.0
