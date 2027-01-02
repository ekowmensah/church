# Views restructuring implementation plan

## Starting point and outcome

After cleanup, `views/` has 376 files; 313 sit directly in its root. The retained
inventory contains 216 pages, 21 partials, 64 AJAX/API endpoints, 29 mutation
handlers, 18 exports, three authorized file/image responses, four provider
callbacks/returns, four compatibility entry points, six client assets, six import
templates, three directory placeholders, one error template and one HTML guard.

Move rendering into feature directories, move response handlers to the existing
API/controller layers, and keep shared assets/templates in their respective
directories. Preserve existing external URLs while modules migrate. The CSV
`views_restructure_inventory.csv` assigns every retained file a proposed module,
role, destination and phase. Its role classifications are review aids; confirm
mixed GET/POST forms and compatibility contracts before implementing each move.

This document is the implementation plan. No active page, callback, export or
import-template URL is relocated by the cleanup commit.

## Target organization

```text
views/
  account/
  administration/
  assets/
  attendance/
  bible_classes/
  churches/
  communication/
  dashboards/
  events/
  health/
  members/
  organizations/
  payments/
  registration/
  reports/
    details/
    partials/
  sunday_school/
  transfers/
  visitors/
  shared/
  errors/
api/<module>/                 JSON/AJAX endpoints
controllers/<module>/         mutations and protected file/image responses
controllers/<module>/exports/ CSV, Excel, PDF and print/download responses
assets/js/<module>/           scripts currently embedded as standalone view files
assets/css/<module>/          module styles
templates/imports/            the six linked sample CSV templates
services/                     business rules and data access reused by handlers
```

Keep the current basenames during the first module moves. Place partials in each
module's `partials/` directory. Keep shared errors in `views/errors`. Existing
legacy URLs can be small entry-point adapters while the actual implementation
lives in its module. Shrink the root further only after those adapters are no
longer needed. Do not rename pages and change their routing mechanism in the
same module migration.

| Module | Retained inventory files | Main scope |
| --- | ---: | --- |
| Reports | 55 | Report center, detail reports, dropdowns and exports |
| Payments | 53 | Payments, cash denominations, gateway/cheque workflows |
| Members | 45 | Staff/member profiles, directory, status and member lookups |
| Communication | 37 | Announcements, noticeboard, chat, feedback, SMS and notifications |
| Administration | 35 | RBAC, menus, access, audits, users and AI settings |
| Assets | 25 | Register, requests, approvals, movements and documents |
| Bible Classes | 21 | Classes, groups, leaders and class-related workflows |
| Organizations | 19 | Groups, leaders, membership and scoped attendance |
| Events | 17 | Posters, event board and registration |
| Visitors | 13 | Visitors, adherents, history, follow-up and messaging |
| Health | 11 | Encounters, patient records, vitals, charts and print helpers |
| Sunday School | 9 | Enrollment, records, transfer and reporting |
| Churches | 8 | Church information, officers and statistical registers |
| Registration | 8 | Initial creation, completion and duplicate/approval lifecycle |
| Attendance | 6 | Attendance scheduling, marking, histories and lookup |
| Dashboards | 5 | Admin, member and scoped leader dashboards |
| Account | 3 | Profile and password maintenance |
| Transfers | 3 | Transfer entry and management |
| Shared | 3 | Directory/error guard files |

Files can serve overlapping domains. Keep one implementation and call its
service from related modules. The CSV's module indicates the primary owner.

## Phase 1: Establish paths and routing contracts

Deliverables:

1. Introduce one application-root path/bootstrap helper so a file moved two
   levels deeper can still load configuration, authentication and services.
   Keep the existing shared database connection and timezone initialization.
2. Add an explicit route map/helper for application links. Use an allowlist and
   named routes; never include a user-supplied file path. Resolve public URLs
   against `BASE_URL` so the app works in a subdirectory and on a subdomain.
3. Capture the current routes and contracts: method, query/body fields, response
   type, status/redirect behavior, login context, permission and CSRF requirement.
   Include direct PHP entry points, `DashboardController` includes, both
   sidebars, member links in SMS/notifications, import links and database menu URLs.
4. Export/check production `menu_items.url` values read-only and identify
   external payment callback URLs and scheduled CLI jobs before moving code.
5. Add route/render/export checks for the selected first module. Use isolated
   session and database fixtures and prohibit external SMS/payment calls.

Acceptance: existing entry points still work; the root/URL helpers pass tests
on XAMPP and cPanel-style paths; permission decisions and JSON responses are
unchanged. Deploy this foundation separately from large file moves.

## Phase 2: Extract shared assets, templates and partials

Move the six standalone JS/CSS files from `views` to module asset directories;
update script/style tags and source assertions in their dependent tests.
Change relative AJAX paths inside scripts to URLs provided by the route helper.

Move the six sample CSV downloads to `templates/imports` and update upload
forms' download URLs. Keep a download adapter or an explicit redirect for
existing sample URLs. Serve only intended sample files; never expose application
templates through a general filesystem download parameter.

Group the 21 partial/helper files by module. Inspect `health_form_prefill.php`
as an include helper and confirm whether it is still used before moving it.
Move browser print/graph/export helpers with their owning health module.
Preserve escaping, image paths, cache headers and inclusion context. Keep
standalone JSON, downloads and print output out of the shared page layout.

Acceptance: registration/upload samples, payment bulk UI, SMS Select2, member
extended fields, health charts/printing and report branding load their assets
without missing requests. CSV headers/content remain unchanged.

## Phase 3: Migrate page rendering in small module batches

Suggested batch order:

1. Churches and visitors: directory filters, officer assignment modal/contacts,
   visitor creation, invitation filters and follow-up.
2. Events and communication: posters, in-page image previews, expiry, unread
   counts, member/admin separation, chat and feedback.
3. Members, registration, Sunday School and transfers: staff/member identity,
   CRN/SRN profile links, titles/nationality, profile approval and upload forms.
4. Bible Classes, organizations and attendance: multiple leadership scopes,
   member-unit boundaries, calendar schedules and linked reports.
5. Health and assets: encounters, repeated-reading averages, real-time vital
   alerts, scoped patient history and asset approval/document workflows.
6. Dashboards, administration and account: role-aware menus, contextual member
   access, mandatory password changes, RBAC, menu management and audits.
7. Reports and payments: detailed contracts described in Phase 4 and Phase 5.

For each batch, create the module directory, move the implementation, repair
filesystem includes, normalize links and update the route map. Keep an explicit
old-path adapter that invokes the new implementation. For POST forms, an include
adapter preserves the request body; a GET redirect must not replace a POST
mutation path. Keep the current basename while migrating its implementation.

Check `$_SERVER['SCRIPT_NAME']`, `REQUEST_URI`, relative form actions, redirect
targets, sidebar active matching and direct dashboard inclusion. Moving a PHP
file changes `__DIR__`; it does not automatically change the browser's URL.

Acceptance per batch: authorized and unauthorized cases, staff/member scopes,
pagination/filter/export links, modal lookups, CSRF rejection, uploads and browser
asset requests pass. Commit and deploy one batch before starting the next.

## Phase 4: Separate handlers and response types

Move the 64 AJAX/API endpoints to `api/<module>` and the 29 mutation handlers to
`controllers/<module>`, after checking mixed form/handler files individually.
Keep response field names, HTTP statuses, pagination and error semantics stable.
Handler bootstraps must not render navigation or send HTML before JSON.

Move the 18 exports and three authorized file/image responses into their owning
controller directories. Keep streaming behavior, encoding, filenames, content
disposition, branding, scope checks and caching unchanged. `event_poster.php`,
`communication_attachment.php` and `asset_document_download.php` enforce access
and are response handlers; relocating their implementation must not turn them
into publicly readable static files.

Extract duplicated operations into existing domain services as needed. Introduce
shared handler helpers only where multiple migrated handlers use them. Keep
authentication, permission checks and CSRF at every entry point. Update inline
AJAX calls and module scripts through the route map instead of hard-coded paths.

Acceptance: JSON parses cleanly; HTTP methods and CSRF protections match the
baseline; member/church scoping remains intact; exports match the filtered data;
old URLs and new implementations behave identically using the same fixtures.

## Phase 5: Payment callbacks and permanent compatibility

Retain these current public entry URLs:

- `views/hubtel_callback.php`
- `views/hubtel_callback_v2.php`
- `views/paystack_callback.php`
- `views/member_payment_return.php`
- `api/hubtel_shortcode_webhook.php`

The last endpoint is already outside `views` and is included here because it is
part of the external gateway contract. Implementation can delegate to the
existing payment services without changing any provider-configured URL.

Keep provider reference validation, server verification, amount matching,
idempotent posting, approval queues, notification deduplication and audit history
covered by isolated fixtures. Protect denomination edit history and checked-state
locking. Use provider test facilities only when deliberately testing an external
integration; general regression tests must not send SMS or create live payments.

Acceptance: replayed callbacks never create duplicate payments, cross-church and
member access is denied, checked cash remains locked, and legacy return URLs
continue to reach the correct payment summary.

## Phase 6: Retire adapters and strengthen release checks

Measure use of compatibility URLs and update database-backed menus,
notification/SMS link builders and external bookmarks deliberately. Keep
provider callbacks and active public registration links available as required.
Remove an adapter only after its callers have migrated and monitoring confirms
the old route is no longer needed. Document any intentional permanent aliases.

Review the remaining 78 ignored tests (80 at the review baseline) and 363
ignored migration-directory files before
normalizing Git tracking. Preserve applied migration content/checksums; do not
renumber or rewrite old migrations during a directory cleanup. Add runnable,
isolated regression suites to CI in manageable groups. Retire exact source-string
assertions only when behavior tests replace their coverage.

Release checks: PHP lint, dependency/reference checks, permission/CSRF/scope
tests, API schema and export checks, mobile/browser smoke coverage, current-tree
secret scan, and a cPanel staging smoke pass. Keep generated artifacts, local
credentials and uploaded data outside commits.

## Rollback and delivery

Use `main` as requested. Each batch is a small, reviewable commit, tested before
push and staged on cPanel before applying to the live checkout. The restructuring
foundation and page moves should require no schema changes; any later menu data
update gets its own reversible migration.

Rollback a module migration by reverting its commit while preserving deployment
`.env`, SMS settings and uploads. Keep adapters until the replacement has passed
staging and live smoke checks. The cleanup archive is a recovery reference and
must not be copied back into a public document root wholesale.
