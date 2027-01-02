# Credential storage and exposure remediation

The checkout must not contain working API keys, database exports, credential logs
or a remotely accessible `.git` directory. Apache denies these paths as a second
layer of protection. Equivalent rules are required when using another web server.

## Server configuration

For a simple installation, put database and provider settings directly in the
ignored site `.env` and leave `APP_PRIVATE_DIR` unset. SMS settings saved through
the portal use the ignored `.env.sms.json` beside it. Apache denies `.env` and
all `.env.*` files, including temporary settings files. Keep these rules active
and use file permission 0600 with PHP able to read/write the settings file.

Alternatively, set `APP_PRIVATE_DIR` to an absolute directory **outside the document root**, owned
by the application service account. The local ignored `.env` should contain only
that pointer. Put environment configuration in `APP_PRIVATE_DIR/application.env`,
or configure environment variables directly in the service manager. Real service
environment variables take precedence over local files.

When a private directory is configured, SMS settings saved in the portal are stored as `APP_PRIVATE_DIR/sms_settings.json`.
The tracked `config/sms_settings.json` contains only public defaults. Blank key
fields preserve existing values; configured secrets are never sent back in HTML.
Optional `ARKESEL_API_KEY`, `SMS_HUBTEL_API_KEY` and `SMS_HUBTEL_API_SECRET` environment
variables override stored SMS credentials and must be updated on the server.

Allow only the service account and designated administrators to read the private
directory. Unix directories/files use modes 0700/0600. On Windows, enforce the
equivalent NTFS ACLs. Do not publish or commit private storage or its backups.

Birthday SMS now runs only through PHP CLI, including the existing
`scripts/run_birthday_sms.bat` scheduled-task wrapper. Web cron URLs no longer work.
Do not test the actual task by executing it unless sending birthday messages is
intended.

## Required provider actions

Revoke and replace exposed Hubtel credentials, Arkesel credentials, Paystack test
secrets and any reused historical Hikvision/device credentials at their issuers.
Moving a credential or rewriting Git does **not** revoke it. Review provider access
logs. The current OpenAI key was not found in the reviewed Git history; it has been
moved to private storage along with the other local environment configuration.

Repeat the web-server protections and private-storage configuration on production;
changing this local checkout does not update another server. Old exports and logs
were preserved in private quarantine, outside the document root. Review retention
and dispose of those copies securely after incident handling is complete.

## Git history and future checks

Run `python scripts/security/scan_secrets.py` before committing, or add `--staged`
for an index-only check. The GitHub workflow scans committed files with read-only
repository permissions and without persisting its checkout credentials. Use
`--history` to audit historical objects; results never include matched values.
Pattern scanning cannot guarantee detection of every credential format.
Known credential values should also be checked exactly against the resulting
history, including old guides, plain text files and ignored local diagnostics.

`scripts/security/prepare_clean_history.py` prepares an isolated, sanitized mirror
outside the web root. It includes the current security fixes, removes historical
environment files, credential logs and all root-level SQL exports, and redacts retained literal
credentials. The working repository and its remotes remain untouched. It needs a
local installation of [git-filter-repo](https://github.com/newren/git-filter-repo)
(tested with 2.47.0); it never pushes to a remote.
Use `--replacement-file` for private exact-match expressions identified during
the audit. Such files contain secrets and must remain outside the repository.

Review and scan the prepared mirror before any coordinated history replacement.
Rewriting published history changes commit IDs: coordinate branch protection,
collaborator re-clones, tags, forks and cached pull-request objects. Remove any
remaining provider credentials revealed by a full rescan before publishing the
sanitized history. Keep incident evidence private. Do not force-push the old
working repository after migration, as that would restore the exposed objects.
