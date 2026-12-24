# Church Management System

## Stack
- PHP
- MySQL
- Bootstrap

## Structure
- `assets/`: CSS, JS, images
- `config/`: Configuration files
- `includes/`: Common page parts
- `modules/`: Core app modules
- `api/`: AJAX endpoints
- `templates/`: Page templates
- `uploads/`: Uploaded files
- `logs/`: Log files

## Setup
1. Import `mysql.sql` into your MySQL server.
2. Configure DB credentials in `config/config.php`.
3. Place project in your web server root.
4. Access via browser.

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
