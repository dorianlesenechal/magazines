# PDF Reader

Personal-use PDF newspaper and magazine reader.

## Requirements

- PHP 8.5 or later with `pdo_mysql`, `fileinfo`, `gd` (or `imagick`), and `exec()` enabled
- MariaDB 10.11
- Composer 2
- Ghostscript (optional, for thumbnails)
- Infomaniak Web Hosting

## Installation

1. Clone the repository: `<TODO: git clone command>`
2. Install dependencies: `<TODO: composer install --no-dev --optimize-autoloader>`
3. Copy the environment file: `<TODO: cp .env.example .env>`
4. Fill in the values in `.env`: `<TODO: DB_*, APP_KEY, APP_BASE_URL, GS_*, UPLOAD_MAX_MB>`
5. Generate `APP_KEY`: `<TODO: generation command>`
6. Create the database and import the schema: `<TODO: import database/schema.sql>`
7. Point the domain document root to `public/`: `<TODO: Infomaniak hosting setting>`
8. Create the first admin account: `<TODO: step>`
9. Verify that `storage/` is not reachable from the web: `<TODO: URL check>`

## Configuration

<TODO: describe settings table keys and SMTP setup>

## Security Notes

- Only `public/` is web-visible.
- Never commit `.env`.
- Rotate `APP_KEY` only after re-encrypting `smtp_password_enc`.

## License

<TODO>
