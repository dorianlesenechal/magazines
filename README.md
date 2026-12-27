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
3. Copy `.env.example` to `.env`.
4. Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `APP_KEY`, `APP_BASE_URL`, and upload settings in `.env`.
5. Generate `APP_KEY` with:
   `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`
6. Create the database and import `database/schema.sql`:
   `mariadb -u USER -p DATABASE < database/schema.sql`
7. Point the web server document root to `public/`.
8. Create a user by enabling registration, registering the first account (it becomes admin), then disabling registration if desired.
9. Confirm `storage/` is not reachable through the web server.

## Configuration

Admin settings are stored in the `settings` table. SMTP settings are configured from the Mail admin page.

## Security Notes

- Only `public/` is web-visible.
- Never commit `.env`.
- Rotate `APP_KEY` only after re-encrypting `smtp_password_enc`.
