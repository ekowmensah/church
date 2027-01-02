# Regression tests

Keep tests that protect current behavior. The project cleanup retained 98 test
and fixture files and retired only the obsolete localhost API console test and
its historical results document. The per-file review is in
`docs/test_inventory.csv`.

Tests and their browser fixtures are denied over HTTP. Run checks through PHP
CLI or Python. Some tests load the configured database, create temporary tables,
or perform integration writes. Use a disposable test database for database suites;
do not run a wildcard loop over this directory against production. The old
`integration_test.php` and `rbac_test.php` are retained regression references,
not deployment smoke commands.

Selected configuration/security checks:

```sh
php tests/database_configuration_smoke.php
php tests/security_site_settings_smoke.php
php tests/security_secret_storage_smoke.php
python -B tests/security_secret_scanner_test.py
python -B scripts/security/scan_secrets.py
```

The private-storage test needs an external `APP_PRIVATE_DIR` test parent and
creates/removes a temporary child there. It is not a requirement for site-local
production configuration. Do not run sending jobs or live gateway checkout
helpers as test probes.

Additional source/route checks selected for the cleanup include
`view_output_integrity_smoke.php`, `rbac_administration_integrity_smoke.php`,
`operational_action_route_integrity_smoke.php`, and report/client-asset checks.
Many feature checks are currently ignored local files: the cleanup inventory
records that gap rather than silently claiming they run in GitHub CI.

Before adding a database test to CI, isolate its fixtures and document cleanup,
required migrations and external calls. Keep helper runners and browser fixtures
with their dependent tests; a helper that is not directly executable is not dead
code.
