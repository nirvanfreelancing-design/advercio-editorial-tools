# Contributing

Thank you for helping improve Advercio Editorial Tools.

## Ground rules

- The plugin must stay **independent**. Do not add a dependency on any other Advercio product or third-party plugin.
- **Never commit credentials.** Tokens such as `AET_GITHUB_TOKEN` belong in `wp-config.php` on the server only. `.env` and `auth.json` are git-ignored.
- **Preserve user data.** Schema changes are new, additive migrations in `Installer::migrations()`. Never edit a released migration, and never drop or truncate tables or columns in an upgrade.
- Every state-changing path needs:
  - a nonce (forms) or a REST `permission_callback`;
  - a capability check, including a per-object meta capability where relevant;
  - sanitised input and escaped output.
- Raw SQL must use `$wpdb->prepare()`. Table names come only from `Installer::table()`.
- Dates are stored in UTC (`Util::now()`, `Util::local_to_utc()`) and displayed in the site time zone.
- Reports must not rank or score individual journalists.

## Development setup

```bash
composer install
composer run lint
composer run phpcs      # vendor/bin/phpcbf fixes most formatting issues
composer run phpstan
composer run test
```

Integration smoke test against a **disposable** WordPress on SQLite:

```bash
bin/setup-test-wordpress.sh /tmp/aet-wp "$PWD"
AET_SMOKE_DISPOSABLE=1 php tests/Integration/smoke-test.php /tmp/aet-wp
```

When you report results, keep **unit** results (isolated, WordPress stubbed) separate from **integration** results (real WordPress). Never describe a check as passing unless you ran it.

## Code layout

| Path | Purpose |
|---|---|
| `advercio-editorial-tools.php` | Bootstrap: constants, autoloader, activation hooks |
| `includes/class-*.php` | One class per module, namespace `Advercio\EditorialTools`. Services return `WP_Error` on failure and are shared by admin forms and the REST API |
| `admin/views/` | Admin templates (escape everything) |
| `admin/js/admin.js` | Vanilla JS; talks to the REST API through `wp.apiFetch` |
| `tests/Unit/` | Isolated PHPUnit tests |
| `tests/Integration/` | Real-WordPress smoke test |
| `bin/` | Build, POT and test-site scripts (not shipped) |

## Translations

All strings use the `advercio-editorial-tools` text domain. Refresh the template with:

```bash
php bin/make-pot.php
```

## Pull requests

1. Branch from `main`.
2. Keep changes focused; add or adjust tests.
3. Make sure all checks above pass locally.
4. Update `CHANGELOG.md` under *Unreleased*.

Releases are tagged and published by maintainers only.
