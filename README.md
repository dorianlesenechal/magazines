# PDF Reader

Personal-use PDF newspaper and magazine reader.

## Requirements

- PHP 8.2 or later with `pdo_mysql`, `fileinfo`, `openssl`, `mbstring`, `gd` (or `imagick`) and `exec()` enabled
- MariaDB 10.11 or compatible
- Composer 2
- Ghostscript is optional and is used for PDF thumbnails

## Installation

1. Clone the repository.
2. Run `composer install --no-dev --optimize-autoloader`.
3. Point the web server document root to `public/`. Ensure the application directory can be written by PHP during initial setup so the installer can create `.env`.
4. Visit the site. The first-run setup page asks for MariaDB connection details, the site URL, and the first administrator account. It creates the database if the account has permission, installs the schema from `database/schema.sql`, generates `APP_KEY`, and writes `.env` outside the web root.
5. On shared hosting, create the database and database user in the hosting control panel first if the account cannot create databases. Give that user permission to create tables.
6. After setup, confirm `storage/` is not reachable through the web server.

## Configuration

Admin settings are stored in the `settings` table. SMTP settings are configured from the Mail admin page.

## Security Notes

- Only `public/` is web-visible.
- Never commit `.env`.
- Rotate `APP_KEY` only after re-encrypting `smtp_password_enc`.
