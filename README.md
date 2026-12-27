# LS.eu Newsstand

Personal-use PDF newspaper and magazine reader.

## Requirements

- PHP 8.2 or later with `pdo_mysql`, `fileinfo`, `openssl`, `mbstring`, `gd` (or `imagick`) and `exec()` enabled
- MariaDB 10.11 or compatible
- Composer 2
- Apache `mod_rewrite` enabled for the application routes
- Ghostscript is optional and is used for PDF thumbnails

## Installation

1. Clone the repository.
2. Run `composer install --no-dev --optimize-autoloader`.
3. Set the website document root to the project root. Enable HTTPS and ensure the application directory can be written by PHP during initial setup so the installer can create `.env`. The root `.htaccess` rewrites requests into `public/` and redirects `/public/...` to clean URLs. Set `APP_BASE_URL` to the canonical site URL (for example, `https://reader.example.com`), without `/public`. The host must apply the root `.htaccess` and support `mod_rewrite`; if it cannot, do not use the project root as the document root—point the document root directly to `public/` instead.
4. Create a one-time token outside `public/`: `TOKEN="$(php -r 'echo bin2hex(random_bytes(32));')" && printf '%s\n' "$TOKEN" > .install-token && chmod 600 .install-token && printf '%s\n' "$TOKEN"`. Keep the printed value for the setup form; never commit or publish it.
5. Visit the HTTPS site. The first-run setup page asks for the one-time token, MariaDB connection details, the site URL, and the first administrator account. It creates the database if the account has permission, installs the schema from `database/schema.sql`, generates `APP_KEY`, writes `.env` outside the web root, and removes `.install-token`.
6. On shared hosting, create the database and database user in the hosting control panel first if the account cannot create databases. Give that user permission to create tables.
7. After setup, confirm `storage/` is not reachable through the web server.

## Configuration

Admin settings are stored in the `settings` table. SMTP settings are configured from the Mail admin page.

## Security Notes

- Only `public/` is web-visible when the root `.htaccess` is applied; it requires Apache `mod_rewrite`.
- Never commit `.env`.
- Serve the app over HTTPS. When TLS terminates at a proxy, configure PHP/server variables so the app can identify secure requests; do not rely on client-supplied forwarding headers.
- The one-time `.install-token` is required for first setup and is removed after successful installation.
- Rotate `APP_KEY` only after re-encrypting `smtp_password_enc`.
