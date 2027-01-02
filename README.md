# Church Management System

## Stack
- PHP
- MySQL
- Bootstrap

## Structure
- `views/`: Current page entry points, reports, partials and legacy AJAX handlers.
- `controllers/`, `services/`, `models/`, `helpers/`: Application behavior and data access.
- `api/`: API endpoints.
- `includes/`, `templates/`, `modules/`: Shared rendering and existing module code.
- `assets/`, `AdminLTE/`: Application assets and required third-party libraries.
- `config/`: Configuration bootstrap and public defaults.
- `database/`, `migrations/`, `sql/`: Schema history, migration runners and verification.
- `scripts/`: CLI maintenance and cron commands; HTTP access is blocked.
- `tests/`: Regression tests and their fixtures; HTTP access is blocked.
- `uploads/`, `logs/`, `tmp/`: Runtime data; generated logs and temporary files stay out of Git.
- `docs/`: Deployment, security, cleanup review and the views restructuring plan.

## Setup
1. Install the dependencies using `composer install --no-dev`.
2. Copy `.env.example` to the ignored `.env` and configure the deployment URL,
   timezone and `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` settings.
3. For an existing installation, use the production database and its reviewed
   migration process. For a fresh installation, obtain an approved database
   baseline and follow `migrations/2026_upgrade/README.md`; no `mysql.sql` baseline
   is bundled in this repository. Never import staging data over production.
4. Enable the supplied Apache access rules and make required runtime directories writable.
5. Verify the database using `php scripts/security/check_database.php --connect`.

An external private directory is optional. Site-local SMS settings use the
ignored `.env.sms.json`; environment variables override stored settings. Never
commit credential files or copy a staging `.env` into production.

See [deployment](docs/DEPLOYMENT.md), [credential security](docs/CREDENTIAL_SECURITY.md),
[cleanup review](docs/PROJECT_REVIEW.md), and [views restructuring plan](docs/VIEWS_RESTRUCTURE_PLAN.md).

# Hubtel transaction-status configuration

Hubtel checkout and Transaction Status may use different credential profiles.
Configure the status service explicitly in the deployment `.env`:

```dotenv
HUBTEL_STATUS_CLIENT_ID=your_status_client_id
HUBTEL_STATUS_CLIENT_SECRET=your_status_client_secret
HUBTEL_COLLECTION_ACCOUNT_NUMBER=your_collection_account_number
```

The hosting server's public outbound IP must also be whitelisted for the
Transaction Status service by Hubtel. HTTP 401 indicates rejected status
credentials; HTTP 403 normally indicates that the outbound IP is not allowed.
