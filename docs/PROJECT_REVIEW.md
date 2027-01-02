# Project review and repository cleanup

Review date: 2027-01-02. Baseline: `37dfe7a` on `main`.

## Completed cleanup

493 files totaling 44,725,804 bytes (42.65 MiB) were archived and removed from
the working project. Of these, 488 were tracked and five were ignored local
documents/Office files. Git history is unchanged. No database rows or migrations
were executed, and no uploaded member/church/event/financial records were removed.

| Category | Files | Decision |
| --- | ---: | --- |
| Duplicate asset backup tree | 273 | Remove `assets/_backup/`; active asset trees remain |
| Third-party demo pages and upstream CI | 73 | Remove `AdminLTE/pages/` and `AdminLTE/.github/` |
| Template demo entry pages | 20 | Remove unused root HTML demos from `AdminLTE/` and `assets/` |
| Alternate/backup PHP implementations | 40 | Remove unreferenced copies; retain canonical pages |
| Generated report/HTTP captures | 49 | Remove `tmp` HTML, CSV and header captures |
| Obsolete browser/payment/API diagnostics and console test | 12 | Remove test gateways, raw schema/config diagnostics, calendar debug pages and localhost API console |
| Bulk source rewrite/old permission audit utilities | 9 | Remove one-time scripts that rewrite application source or audit obsolete patterns |
| Reference documents and Office temporary files | 7 | Archive originals outside the web root |
| Superseded documents/placeholders | 6 | Remove old status summaries, staging-branch guide and placeholder readme |
| Generated runtime logs | 3 | Archive existing logs; ignore regenerated logs |
| Ad hoc permission export | 1 | Remove `views/43 access_dashboard.txt` |

The archive contains the root Word requirements documents and Bible Class Excel
reference. These documents were classified as non-runtime material, not as
unimportant requirements. Their originals remain recoverable. No PowerPoint or
PDF files were found in the reviewed project tree. Requirements traceability in
the retained migration documentation still identifies the original source titles;
those original files are now in the external archive.

Every archived file was checked against its original SHA-256 checksum before
cleanup. The local recovery archive is:

```text
C:\Users\Ekow\church-cleanup-archives\20270102T111525Z\removed-project-files.zip
```

The archive and its detailed JSON manifest are outside the repository/web root.
Five formerly ignored originals are also retained beside the ZIP under
`originals/`. They are not included in pushes or deployments. Treat the archive
as sensitive because historical logs/report captures can contain personal data.

## Inventories

- [Removed-file manifest](cleanup_removed_files.csv): every removed path, reason,
  tracking status, size and SHA-256 checksum.
- [Document inventory](document_inventory.csv): reviewed Word/Excel/reference,
  Markdown, text and license documents, with keep/remove decisions.
- [Test inventory](test_inventory.csv): retained tests/fixtures and the two
  archived test/status files, including Git tracking status.
- [Views inventory](views_restructure_inventory.csv): every retained view,
  proposed module, responsibility, destination and migration phase.
- [Implementation plan](VIEWS_RESTRUCTURE_PLAN.md): staged restructuring and
  compatibility requirements. Relocation is planned, not performed in this cleanup.

## Evidence and boundaries

The application originally contained 5,494 tracked files. The review covered
first-party source, root documents, tracked/ignored test files, migration/runbook
documents, temporary artifacts, template demos and duplicate assets. Vendor
trees were inspected for usage/provenance and inventory; they were not treated
as first-party dead code. Runtime uploads and credential files were excluded
from content cleanup. Git internals were not altered.

Before deleting alternate pages, retained PHP/JS/HTML/SQL code was searched for
references to their filenames/paths. References confined to other removed files
did not make them production dependencies. The local database's 111 menu URLs
were checked read-only; none targeted the obsolete backup/test routes.
This is evidence for the local project, not proof that production has no custom
bookmarks, menu entries or external calls. Check those against the removal
manifest before deploying. No live server was accessed during this cleanup.

Active view paths and payment callback URLs remain unchanged. Compatibility
routes such as `menu_management_fixed.php`, `role_api.php`,
`role_permission_api.php`, `setup_menu_management.php`, and the retired
`controllers/debug_menu_api.php` response are deliberately retained. Tests
exercise their redirects or safe retirement responses. The current protected
database diagnostic and secret-scanning tools are retained.

## Material retained

| Area | Why it remains |
| --- | --- |
| `AdminLTE/dist`, `AdminLTE/plugins`, `assets/vendor`, application JS/CSS | The layout, reports, tables, charts and forms reference these paths |
| Third-party licenses, dependency manifests, build sources | Preserve attribution, dependency provenance and the ability to rebuild assets |
| `uploads/` and `.env` / `.env.sms.json` | Application data and deployment-specific credentials |
| `database/`, `migrations/`, `sql/` | Schema history, rollback, migration manifests and verification may be required for upgrades |
| 98 current tests and fixtures | Regression coverage for current workflows, security, reports, payments and assets |
| CLI cron and SRN maintenance tools/evidence | Operational schedules, migrations and recovery must not be inferred obsolete from their age |
| Sample import CSV files in `views` | Existing upload forms link to these downloads |
| Current API and security documentation | Still describes active interfaces and deployment requirements |

Tests were reviewed by purpose and setup, not removed merely because they have
`test` in their filename. `tests/api_test.php` was retired with its browser console:
it assumed a fixed Super Admin session and hard-coded localhost URL. The static
November 2025 results document is not evidence of current test health and was
removed. RBAC regression suites and browser export fixtures remain useful.

## Issues identified for follow-up

1. **Views mix responsibilities.** 376 retained files remain, with 313 directly
   in `views/`. They include pages, JSON endpoints, mutations, exports, provider
   callbacks, partials, client assets and import templates. The CSV map and plan
   address each role without changing routes in this cleanup.
2. **Ignored source creates a deployment gap.** At review time, 80 retained test
   files and 363 migration-directory files existed locally without being tracked.
   Many are explicitly ignored by `.gitignore`. Preserve them; review their
   readiness/checksums and tracking deliberately before promising reproducible
   migrations or comprehensive CI. Two stale source/renderer checks were updated
   and explicitly added to Git during this review; 78 retained tests remain local
   only. Migration files were not added, deleted or run.
3. **Legacy regression suites need isolation.** Some tests connect to MySQL,
   create temporary tables or exercise writes. Do not run the entire test folder
   against production. See `tests/README.md` for the selected checks used here.
4. **Dependency duplication needs a separate migration.** Both AdminLTE and the
   Bootstrap/SB Admin asset bundle are referenced. Consolidating them requires
   browser coverage for CSS order, DataTables extensions, Select2, charts, fonts
   and exports. The unused `_backup` tree was removable; live bundles were not.
5. **Database-driven routes require live validation.** Local reference scanning
   cannot observe production-only menu URLs, old external links or cron settings.
   Keep compatibility routes until their use is measured.
6. **Old secrets remain historical.** This cleanup removes current artifacts;
   it does not rewrite Git history or rotate provider keys.

## Prevention and validation

Generated logs, report captures, Office files in the root, known duplicate-view
patterns and retired template demo locations are ignored. Apache denies scripts,
tests, documentation and temporary captures; CLI execution and PHP includes are
unaffected. Dependency manifests and licenses remain with their libraries.

## Validation results

- PHP syntax validation: 662 first-party PHP files, no failures. The two updated
  test files were linted again after their assertions changed.
- Nine selected PHP regression suites passed: database configuration, site-local
  settings, optional private storage, view output integrity, RBAC administration,
  operational action routes, asset lifecycle transitions, report pagination and
  report branding. The Python secret-scanner suite's four tests also passed.
- The two stale source checks were repaired: layout matching now accepts valid
  include/require formatting, scripts are checked against the actual buffer
  boundary, and pagination checks follow shared local report renderers.
  Production view code was not changed to satisfy these assertions.
- Current-tree and staged secret scans: zero findings.
- Archive verification: all 493 originals match their recorded checksums.
- Retained-code reference scan: no references to removed implementations after
  excluding log destinations and the deliberately archived reference documents.
- Views plan: all 376 retained files are mapped; proposed destinations have no
  collisions.
- Local Apache: 21 unauthenticated HTTP checks passed. Credentials, Git metadata,
  tests, scripts, documentation and temporary captures are denied; retired demos
  are absent; required library assets, import samples and payment JavaScript
  return 200; protected pages retain their login redirects.
- Git whitespace checks passed. No live-server rollout, browser-authenticated
  workflow test, provider send, or database mutation was performed by this review.
