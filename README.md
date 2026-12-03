# USM Service

Local URL: `http://localhost/usm-service/`

## Main pages

- `index.php` routes users to sign-in or Active Requests.
- `aktif.php` manages active service requests and their status actions.
- `reports.php` displays Pay and Return outcomes and exports Excel reports.
- `rekod.php` contains the single-page new-record form.
- `payments/index.php` handles pickup and payment confirmation.

## Setup

- `config/database.php` creates the PDO connection. The default XAMPP settings are `127.0.0.1:3306`, user `root`, and a blank password. Use the `USM_DB_*` environment variables to override them; do not commit real passwords.
- For a new database, import `usm-service.sql`. Existing databases may need `migration_english.sql` and `migration_return_status.sql` applied once, if they have not already been run.
- Run `composer install` to install the PhpSpreadsheet library used by Excel export.

The site uses one shared stylesheet (`assets/css/app.css`) and one shared interaction script (`assets/js/app.js`).
