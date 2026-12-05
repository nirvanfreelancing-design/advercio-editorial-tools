# Staging verification checklist

Run this on a **staging copy** of the production site before enabling the plugin in production. The staging copy should have the same theme, plugins, PHP version and MySQL/MariaDB version as production.

Never run these steps or `tests/Integration/smoke-test.php` against the live website.

Record the result of each step (✅ / ❌ with notes), the WordPress, PHP and database versions, and the plugin version or commit tested.

## 0. Preparation

- [ ] Take a full backup of the staging database and files.
- [ ] Set `WP_DEBUG` and `WP_DEBUG_LOG` to `true`, and `WP_DEBUG_DISPLAY` to `false`. Note the size of `wp-content/debug.log`.
- [ ] Confirm PHP is 8.2 or newer (**Tools → Site Health → Info → Server**).
- [ ] Install the release ZIP (**Plugins → Add New → Upload**). Do not use the GitHub "Source code" archive.

## 1. Activation

- [ ] Activation succeeds with no error or blank screen.
- [ ] **Editorial** appears in the admin menu, with Dashboard first and Reporters last.
- [ ] **Tools → Site Health** shows no new critical issues.
- [ ] Seven `{prefix}aet_*` tables exist (`SHOW TABLES LIKE '%aet_%';`).
- [ ] **Users → Add New → Role** lists *Managing Editor* and *Reporter*.
- [ ] Existing posts are unchanged: compare the counts of published, draft and pending posts before and after.

## 2. Roles

Create one test user per role: Managing Editor, Editor, Reporter, Contributor. Use test email addresses that you control.

- [ ] Reporter sees: Dashboard, Assignments, Calendar, Notifications. Reporter **cannot** open Settings, Reports, Activity Log or Corrections: a 403 page.
- [ ] Editor can open Review Queue, Revisions, Corrections and Reports, but **not** Settings.
- [ ] Administrator can open Settings.
- [ ] In **Settings → Roles**:
  - [ ] Untick one capability for Editor and save. The Editor loses that screen.
  - [ ] Tick it again. Access returns.
  - [ ] Any capabilities you had granted manually before installing are still present.

## 3. Reporter profiles

- [ ] Create a profile linked to the Reporter user, with department, bio, email and phone.
- [ ] As an Editor without *View private contact*, the email and phone fields are hidden.
- [ ] The public profile page (`/reporter/<slug>/`) shows the bio and articles. It never shows the phone number, and shows the email only if *Show reporter email addresses on public profiles* is on.
- [ ] Set the profile to Private. Its public URL returns 404.

## 4. Assignments

- [ ] As Editor, create an assignment for the reporter with a deadline tomorrow at a specific local time.
- [ ] The deadline displays at the same local time in the list, the detail view and the calendar.
- [ ] The reporter gets a dashboard notification, and an email if enabled. Check that the email arrives and looks right.
- [ ] As Reporter: Accept → Start article. A draft opens, linked to the assignment.
- [ ] A second reporter cannot open the first reporter's assignment URL (403).
- [ ] Add a shared note and a private note. The Reporter does not see the private note.

## 5. Review workflow and publication gate

- [ ] As Reporter, write the article and press **Publish** in the block editor. The article is saved as **Pending**, a notice explains that it was sent for review, and it is **not** publicly visible.
- [ ] Repeat with the classic editor if installed, and with Quick Edit (set the status to Published). The article stays pending.
- [ ] As Editor: start the review, add a comment, then **Request revision** with a deadline. The article returns to Draft and the reporter is notified.
- [ ] As Reporter: respond and resubmit.
- [ ] As Editor: **Approve**, then **Schedule** for a time 10 minutes ahead. The status becomes Scheduled.
- [ ] After the scheduled time, the article publishes. If the site depends on real cron, trigger `wp-cron.php`.
- [ ] As Editor, publish a new article directly. It publishes, and the Activity Log records an implicit approval.
- [ ] Editing an **already published** article still works normally for authorised users.
- [ ] If *Prevent self-approval* is on, an editor cannot approve their own article.

## 6. Calendar

- [ ] Month, week, day and list views load, and events appear on the correct local days.
- [ ] Drag an approved or scheduled article to another day. The date changes and the time of day is kept.
- [ ] Drag an assignment deadline. It updates.
- [ ] Filters for reporter, editor and category work.

## 7. Corrections

- [ ] On a published article, add a public correction. The notice appears on the single-article page (top or bottom, as configured).
- [ ] The notice does **not** appear in archive listings or feeds.
- [ ] Add a correction with *Show a public correction notice* unticked. It is recorded but not shown publicly.

## 8. Reports and exports

- [ ] Each report loads for the default date range with sensible numbers.
- [ ] Export CSV opens correctly in your spreadsheet program, with non-English text intact.
- [ ] The export appears in the Activity Log.
- [ ] A user without *Export reports* cannot export.

## 9. Notifications and cron

- [ ] The unread badge in the admin bar and menu matches the inbox. Mark all as read clears it.
- [ ] Turning off an email preference in **Profile → Editorial email notifications** stops that email.
- [ ] `wp cron event list` (or a cron-viewer plugin) shows `aet_hourly_tasks` and `aet_daily_tasks`.
- [ ] Set an assignment deadline that falls within the reminder window. A reminder is sent once, not on every cron run.

## 10. Compatibility

- [ ] The front end of key templates (home, single article, archive, author, search) renders without layout changes.
- [ ] Bylines, sitemaps, feeds, AMP and SEO plugins still output the same data.
- [ ] Any caching or CDN plugins do not serve pending or unapproved articles.
- [ ] The browser console on the Editorial screens shows no JavaScript errors.
- [ ] `debug.log` has no new entries mentioning `advercio-editorial-tools`.

## 11. Updates

- [ ] **Dashboard → Updates → Check again** completes without errors.
- [ ] To test an update: install an older release, then publish a newer test release in a fork via the `aet_update_repository` filter. The update installs and data is still there.

## 12. Deactivation and uninstall

- [ ] Deactivate. Content is still there, and the tables and roles remain.
- [ ] Reactivate. All assignments, reviews and logs are intact (migrations do not re-run destructively).
- [ ] Delete the plugin with *Delete all plugin data* **off**. The tables and options remain.
- [ ] Restore the plugin. Then, **on staging only**, enable *Delete all plugin data* and delete it:
  - [ ] the tables are gone;
  - [ ] the custom roles are gone and their users were moved to Editor or Contributor;
  - [ ] articles and users remain;
  - [ ] core role capabilities are unchanged.
- [ ] Restore the staging backup afterwards.

## Sign-off

| Item | Value |
|---|---|
| Plugin version / commit | |
| WordPress / PHP / DB versions | |
| Theme and key plugins | |
| Tested by / date | |
| Result | ✅ Ready for production / ❌ Issues (list) |
