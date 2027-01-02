# Test the security update on cPanel

Branch: `security-cpanel-test`. This is a normal branch from the existing `main`;
neither `main` nor published history is rewritten. This branch does not remove
previously exposed credentials from historical commits. Provider revocation and
rotation are still required.

## Use a separate staging installation

Clone the existing repository into a separate cPanel staging directory and check
out `security-cpanel-test`. Give it a staging subdomain/document root. Do not
switch the production checkout away from `main` for this test.

Use a separate test database and database user. Install the normal Composer
dependencies, including `vlucas/phpdotenv`, if `vendor/` is not already present.
Do not copy the local XAMPP database defaults or Windows private-directory path.

In the staging application directory create an ignored `.env` with the
**staging** URL and database settings. No private folder is required; leave
`APP_PRIVATE_DIR` unset. Use file permission 600 and allow PHP to read it.
Use `.env.example` as the variable reference. Values below
are placeholders to replace on the server, not working credentials:

```dotenv
APP_URL=https://staging.example.org
APP_TIMEZONE=Africa/Accra
DB_HOST=localhost
DB_PORT=3306
DB_NAME=CPANEL_USERNAME_test_database
DB_USER=CPANEL_USERNAME_test_user
DB_PASS=REPLACE_ON_SERVER
```

Leave SMS credentials unconfigured unless deliberately testing a send to a
designated test recipient. Use payment-provider test credentials when testing
checkout. Do not copy live payment/SMS credentials or production callback URLs.
Do not enable birthday SMS or other sending cron jobs on the staging site.

The SMS settings screen saves credentials in the ignored `.env.sms.json` in the
site directory, never in tracked `config/sms_settings.json`. PHP needs permission
to create/update that file. Apache blocks `.env` and `.env.*`; verify both return
403. These files are excluded from Git pushes. An external private directory is
still supported as an optional configuration.

## Verify the staging deployment

- Login and normal pages load using the test database.
- SMS settings show only configured/not-configured messages, with blank secret
  inputs. An unchanged save preserves existing private credentials.
- Requests for `.git/HEAD`, `.env`, database `.sql` exports, `encoder.php`, tests
  and the birthday SMS web endpoint return HTTP 403.
- No private files, database exports or old logs are uploaded beneath the staging
  document root.
- `python scripts/security/scan_secrets.py` passes if Python is available. This
  checks the current tree; an audit of the unchanged old history will still find
  the historical exposures.

No database migration is required for this security update. Keep the new branch
unmerged until the cPanel staging checks are satisfactory.

For a database login failure, run from the staging directory in cPanel Terminal:

```sh
php scripts/security/check_database.php --connect
```

This prints the effective database host, name and user, indicates whether an
existing server environment variable overrides `.env`, and hides the password.
It then attempts a login and a read-only `SELECT 1`. The script is CLI-only.
The password key is `DB_PASS`, not `DB_PASSWORD`. Connection failures return a
generic web page; the PHP error log records the numeric database error code.
The CLI check reports the PHP version and MySQLi availability, and connection
failures include a numeric error code and a fixed explanation without driver
messages or passwords. A missing MySQLi CLI extension must be resolved before
this command can test credentials; the website may use a different PHP binary.
