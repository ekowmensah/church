# Deploying main on cPanel

The release branch is `main`. The temporary `security-cpanel-test` branch was
merged and deleted. Use separate production and staging checkouts and databases,
even when both checkouts track `main`.

## Preserve deployment settings

Keep the deployment's ignored `.env` in place. Its database keys are `DB_HOST`,
`DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS`. Put passwords containing spaces or
special characters inside single quotes. Do not copy staging credentials into
the live site. PHP needs the Composer dependencies, including `vlucas/phpdotenv`.

SMS settings saved through the portal live in `.env.sms.json`. Both `.env` and
`.env.*` are denied by Apache and ignored by Git. Give credential files mode 0600
and let the application service account access them. An optional
`APP_PRIVATE_DIR` continues to support installations that use external storage.
Leave that variable unset when using the site-local configuration.

Before updating an older installation that still stores credentials in tracked
`config/sms_settings.json`, preserve them in `.env.sms.json`, merging with any
existing local SMS settings. Only then restore the tracked JSON defaults and pull.
The tracked JSON contains public defaults and is not a credential store.

## Pull and verify

Work in the Repository Path configured for the intended site:

```sh
git status --short
git branch --show-current
```

Resolve and preserve local changes before pulling. Never use `reset --hard` or
`clean` to bypass a conflict. Once the worktree is ready:

```sh
git switch main
git pull --ff-only origin main
composer install --no-dev
php scripts/security/check_database.php --connect
```

The database check is CLI-only and hides the password. Confirm the public URL
serves this checkout. If cPanel keeps the repository separate from the document
root, use the site's existing reviewed deployment process to copy the release;
this repository does not include a `.cpanel.yml` deployment recipe.

Check login, the member dashboard, church list, payments and saved SMS provider
indicators. Do not trigger a payment or send an SMS as a general smoke check.
No database migration is introduced by the repository cleanup release.

## Cleanup release checks

The deleted-path manifest is `docs/cleanup_removed_files.csv`. Compare custom
live menu URLs and external integrations against removed PHP paths before
deploying. The local development database's 111 menu entries had no references
to the retired backup/test pages; production data has not been queried remotely.
Canonical page URLs, production callbacks and existing compatibility redirects
are retained. No functional view has been relocated in this release.

If cPanel reports modified generated `error_log` files during the first cleanup
pull, preserve those logs outside the checkout before restoring only the affected
tracked log paths. New generated logs are ignored after the update.

Keep the supplied `.htaccess` files. Confirm HTTP requests for `.env`,
`.env.sms.json`, `.git/HEAD`, tests, scripts, docs and temporary captures are
denied. CLI scripts, cron jobs and PHP includes remain available. Non-Apache
deployments need equivalent access rules.

Run birthday and notification jobs through PHP CLI only. Do not enable sending
jobs in staging. If a scheduler currently fetches a script through an HTTP URL,
change it to a PHP CLI command before deploying the scripts access restriction.
Previously exposed provider credentials still need revocation
and rotation; cleanup does not rewrite historical Git commits.
